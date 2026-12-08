<?php

namespace App\Support;

use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Dette;
use App\Models\Facture;
use App\Models\Operation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Écritures de trésorerie. Aucune écriture n'est supprimée : une erreur se corrige par annulation. */
class Caisse
{
    /**
     * Enregistre une opération de trésorerie (conversion en USD, contrôle du solde, journal).
     * Le compte est verrouillé le temps de l'écriture : deux sorties simultanées ne peuvent pas passer
     * toutes les deux sur un solde qui n'en couvre qu'une. Une date déjà clôturée est refusée.
     */
    public static function enregistrer(array $d): Operation
    {
        return DB::transaction(function () use ($d) {
            $compte = Compte::whereKey($d['compte_id'])->lockForUpdate()->firstOrFail();
            $date = $d['date'] ?? today()->toDateString();
            $d['date'] = $date;
            $d['montant'] = round((float) $d['montant'], 2);
            $d['montant_usd'] = Erp::versUsd($d['montant'], $compte->devise, $date);
            $d['user_id'] ??= auth()->id();
            if ($d['montant'] <= 0) {
                throw ValidationException::withMessages(['montant' => 'Le montant doit être supérieur à zéro.']);
            }
            self::verifierPeriodeOuverte($compte, $date);
            if ($d['sens'] === 'sortie' && $compte->solde() < $d['montant']) {
                throw ValidationException::withMessages(['montant' => "Solde insuffisant sur le compte {$compte->nom} (".Erp::fmt($compte->solde(), $compte->devise).').']);
            }
            $op = Operation::create($d);
            Erp::journal($d['sens'] === 'entree' ? 'Encaissement' : 'Décaissement', 'operation', $op->id, Erp::fmt($op->montant, $compte->devise).' — '.($op->libelle ?? ''));

            return $op;
        });
    }

    /**
     * Refuse une écriture datée d'un jour déjà clôturé sur ce compte : le solde arrêté et compté ne doit plus bouger.
     * Pour corriger une journée close, l'administrateur annule d'abord la clôture (avec un motif, tracé au journal).
     */
    public static function verifierPeriodeOuverte(Compte $compte, string $date): void
    {
        $close = $compte->clotureLe();
        if ($close && substr($date, 0, 10) <= $close) {
            throw ValidationException::withMessages(['date' => "Le compte {$compte->nom} est clôturé jusqu'au ".Carbon::parse($close)->format('d/m/Y')
                .' : aucune écriture ne peut plus être datée de ce jour ou d\'avant. Datez-la d\'un jour ouvert, ou faites annuler la clôture par l\'administrateur.']);
        }
    }

    /** Le seuil au-delà duquel une dépense doit être approuvée par la direction. */
    public static function depasseSeuil(float $montant, string $devise): bool
    {
        return Erp::versUsd($montant, $devise) > (float) Erp::param('seuil_validation_usd');
    }

    /** Transfert entre deux comptes : une sortie et une entrée liées, avec conversion si les devises diffèrent. */
    public static function transferer(Compte $de, Compte $vers, float $montant, ?float $montantRecu, string $date, ?string $libelle): void
    {
        if ($de->id === $vers->id) {
            throw ValidationException::withMessages(['vers_id' => 'Choisissez deux comptes différents.']);
        }
        $recu = $de->devise === $vers->devise ? $montant : ($montantRecu ?: Erp::convertir($montant, $de->devise, $vers->devise, $date));
        DB::transaction(function () use ($de, $vers, $montant, $recu, $date, $libelle) {
            $lib = $libelle ?: "Transfert {$de->nom} → {$vers->nom}";
            $sortie = self::enregistrer(['compte_id' => $de->id, 'sens' => 'sortie', 'montant' => $montant, 'date' => $date, 'libelle' => $lib]);
            $entree = self::enregistrer(['compte_id' => $vers->id, 'sens' => 'entree', 'montant' => $recu, 'date' => $date, 'libelle' => $lib]);
            Operation::whereIn('id', [$sortie->id, $entree->id])->update(['transfert_id' => $sortie->id]);
        });
    }

    /** Annule une écriture par une écriture inverse, tracée dans le journal. */
    public static function annuler(Operation $op, string $motif): void
    {
        if ($op->annulee || $op->annule_de) {
            throw ValidationException::withMessages(['motif' => 'Cette écriture est déjà annulée.']);
        }
        DB::transaction(function () use ($op, $motif) {
            $lot = $op->transfert_id ? Operation::where('transfert_id', $op->transfert_id)->get() : collect([$op]);
            foreach ($lot as $o) {
                self::verifierPeriodeOuverte(Compte::whereKey($o->compte_id)->lockForUpdate()->firstOrFail(), today()->toDateString());
                Operation::create([
                    'date' => today()->toDateString(), 'compte_id' => $o->compte_id, 'sens' => $o->sens === 'entree' ? 'sortie' : 'entree',
                    'montant' => $o->montant, 'montant_usd' => $o->montant_usd, 'categorie_id' => $o->categorie_id, 'projet_id' => $o->projet_id,
                    'libelle' => "Annulation de l'écriture n° {$o->id} : {$motif}", 'transfert_id' => $o->transfert_id,
                    'annule_de' => $o->id, 'user_id' => auth()->id(),
                ]);
                $o->update(['annulee' => true]);
                if ($o->dette_id) {
                    Dette::whereKey($o->dette_id)->update(['payee' => false]);
                }
                // La demande redevient à payer ; le lien est gardé pour un éventuel rétablissement
                Demande::where('operation_id', $o->id)->update(['statut' => 'Approuvée', 'operation_id' => null, 'operation_annulee_id' => $o->id]);
                Erp::journal('Annulation d\'écriture', 'operation', $o->id, $motif);
            }
        });
    }

    /**
     * Rétablit une écriture annulée par erreur (administrateur) : l'écriture d'annulation est à son tour
     * annulée par une écriture inverse. Rien n'est supprimé ; les soldes, la dette et la demande payée reviennent.
     */
    public static function retablir(Operation $op, string $motif): void
    {
        if (! $op->annulee || $op->annule_de) {
            throw ValidationException::withMessages(['motif' => 'Seule une écriture annulée peut être rétablie.']);
        }
        DB::transaction(function () use ($op, $motif) {
            $lot = $op->transfert_id ? Operation::where('transfert_id', $op->transfert_id)->whereNull('annule_de')->where('annulee', true)->get() : collect([$op]);
            foreach ($lot as $o) {
                $annulation = Operation::where('annule_de', $o->id)->where('annulee', false)->latest('id')->first();
                if (! $annulation) {
                    throw ValidationException::withMessages(['motif' => "L'écriture d'annulation de l'opération n° {$o->id} est introuvable."]);
                }
                // Une demande payée à nouveau entre-temps ne peut pas l'être deux fois
                $demande = Demande::where('operation_annulee_id', $o->id)->first();
                if ($demande && $demande->operation_id) {
                    throw ValidationException::withMessages(['motif' => "La demande liée a déjà été payée par l'opération n° {$demande->operation_id} : annulez d'abord celle-ci."]);
                }
                self::verifierPeriodeOuverte(Compte::whereKey($o->compte_id)->lockForUpdate()->firstOrFail(), today()->toDateString());
                Operation::create([
                    'date' => today()->toDateString(), 'compte_id' => $o->compte_id, 'sens' => $o->sens,
                    'montant' => $o->montant, 'montant_usd' => $o->montant_usd, 'categorie_id' => $o->categorie_id, 'projet_id' => $o->projet_id,
                    'libelle' => "Rétablissement de l'écriture n° {$o->id} : {$motif}", 'transfert_id' => $o->transfert_id,
                    'annule_de' => $annulation->id, 'user_id' => auth()->id(),
                ]);
                $annulation->update(['annulee' => true]);
                $o->update(['annulee' => false]);
                if ($o->dette_id) {
                    Dette::whereKey($o->dette_id)->update(['payee' => true]);
                }
                $demande?->update(['statut' => 'Payée', 'operation_id' => $o->id, 'operation_annulee_id' => null]);
                Erp::journal("Rétablissement d'écriture", 'operation', $o->id, $motif);
            }
        });
    }

    /** Catégorie de recette des encaissements de factures : celle choisie dans l'administration, sinon « Prestations de services ». */
    public static function categorieEncaissement(): ?int
    {
        $choisie = (int) Erp::param('categorie_encaissement');
        $recettes = Categorie::where('sens', 'recette');

        return ($choisie ? (clone $recettes)->whereKey($choisie)->value('id') : null)
            ?? (clone $recettes)->where('nom', 'Prestations de services')->value('id')
            ?? $recettes->orderBy('id')->value('id');
    }

    /** Encaisse un paiement (total ou partiel) sur une facture ; le compte peut être dans une autre devise. */
    public static function payerFacture(Facture $f, Compte $compte, float $montant, string $date, ?string $mode): Operation
    {
        $montant = round($montant, 2);
        if ($montant <= 0 || $montant > $f->reste() + 0.005) {
            throw ValidationException::withMessages(['montant' => 'Le montant doit être compris entre 0 et le reste à payer ('.Erp::fmt($f->reste(), $f->devise).').']);
        }

        return self::enregistrer([
            'compte_id' => $compte->id, 'sens' => 'entree', 'date' => $date, 'mode' => $mode,
            'montant' => Erp::convertir($montant, $f->devise, $compte->devise, $date),
            'facture_id' => $f->id, 'montant_facture' => $montant, 'tiers_id' => $f->tiers_id, 'projet_id' => $f->projet_id,
            'categorie_id' => self::categorieEncaissement(),
            'libelle' => "Paiement facture {$f->numero}",
        ]);
    }
}
