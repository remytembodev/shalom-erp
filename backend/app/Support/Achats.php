<?php

namespace App\Support;

use App\Models\Article;
use App\Models\BonCommande;
use App\Models\Dette;
use App\Models\FactureFournisseur;
use App\Models\Reception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Règles des achats : lignes de commande, réception (avec entrée en stock des articles suivis)
 * et facture fournisseur (rapprochée de la commande, elle crée la dette à payer).
 */
class Achats
{
    /** Écart toléré entre la facture et ce qui a été reçu, en part du montant (arrondis, frais minimes). */
    public const TOLERANCE = 0.005;

    /**
     * Nettoie les lignes saisies : sans désignation (ni article) elles sont ignorées ; la désignation de l'article sert par défaut.
     *
     * @return array<int, array{article_id: ?int, designation: string, quantite: float, prix: float}>
     */
    public static function lignes(array $saisie): array
    {
        $articles = Article::whereIn('id', collect($saisie)->pluck('article_id')->filter())->get()->keyBy('id');
        $lignes = [];
        foreach ($saisie as $l) {
            $article = $articles->get($l['article_id'] ?? null);
            $designation = trim($l['designation'] ?? '') ?: ($article?->nom ?? '');
            if ($designation === '') {
                continue;
            }
            $lignes[] = ['article_id' => $article?->id, 'designation' => mb_substr($designation, 0, 250),
                'quantite' => max(round(Erp::nombre($l['quantite'] ?? 1, 'lignes', false), 3), 0) ?: 1, 'prix' => max(Erp::nombre($l['prix'] ?? 0, 'lignes'), 0)];
        }

        return $lignes;
    }

    /** Passe la commande chez le fournisseur (brouillon → commandé) ou l'annule (tant que rien n'est reçu). */
    public static function changerStatut(BonCommande $bc, string $action): void
    {
        if ($action === 'commander') {
            if ($bc->statut !== 'Brouillon') {
                throw ValidationException::withMessages(['action' => 'Cette commande est déjà passée.']);
            }
            $bc->update(['statut' => 'Commandé']);
        } else {
            if ($bc->statut === 'Annulé' || $bc->lignes()->where('quantite_recue', '>', 0)->exists()) {
                throw ValidationException::withMessages(['action' => 'Une commande déjà reçue, même en partie, ne peut plus être annulée.']);
            }
            $bc->update(['statut' => 'Annulé']);
        }
        Erp::journal($action === 'commander' ? 'Commande passée' : 'Commande annulée', 'bon_commande', $bc->id, $bc->numero);
    }

    /** Remplace les lignes d'une commande et recalcule son total. */
    public static function enregistrerLignes(BonCommande $bc, array $lignes): void
    {
        $bc->lignes()->delete();
        $bc->lignes()->createMany($lignes);
        $bc->update(['total' => round(collect($lignes)->sum(fn ($l) => $l['quantite'] * $l['prix']), 2)]);
    }

    /**
     * Enregistre une réception : quantités par ligne (au plus le reste attendu), entrée en stock des articles,
     * statut de la commande mis à jour.
     *
     * @param  array<int|string, mixed>  $quantites  id de ligne => quantité reçue
     */
    public static function receptionner(BonCommande $bc, array $quantites, array $entete): Reception
    {
        if (! in_array($bc->statut, BonCommande::A_RECEVOIR, true)) {
            throw ValidationException::withMessages(['quantites' => 'Cette commande ne peut plus être réceptionnée.']);
        }

        return DB::transaction(function () use ($bc, $quantites, $entete) {
            $bc->load('lignes.article');
            $reception = null;
            foreach ($bc->lignes as $l) {
                $q = round(Erp::nombre($quantites[$l->id] ?? 0, 'quantites', false), 3);
                if ($q <= 0) {
                    continue;
                }
                if ($q > $l->reste() + 0.0005) {
                    throw ValidationException::withMessages(['quantites' => "« {$l->designation} » : on attend encore ".Stock::qte($l->reste()).', pas '.Stock::qte($q).'.']);
                }
                $reception ??= $bc->receptions()->create($entete + ['user_id' => auth()->id()]);
                $mouvement = $l->article ? Stock::mouvement($l->article, 'entree', [
                    'quantite' => $q, 'prix_unitaire' => Erp::convertir($l->prix, $bc->devise, 'USD', $reception->date->toDateString()),
                    'date' => $reception->date->toDateString(), 'projet_id' => $bc->projet_id, 'tiers_id' => $bc->tiers_id,
                    'reference' => $bc->numero, 'motif' => 'Réception commande '.$bc->numero.($reception->reference ? ' (BL '.$reception->reference.')' : ''),
                ]) : null;
                $reception->lignes()->create(['bon_commande_ligne_id' => $l->id, 'quantite' => $q, 'mouvement_stock_id' => $mouvement?->id]);
                $l->update(['quantite_recue' => round($l->quantite_recue + $q, 3)]);
            }
            if (! $reception) {
                throw ValidationException::withMessages(['quantites' => 'Indiquez au moins une quantité reçue.']);
            }
            $complet = $bc->lignes->every(fn ($l) => $l->reste() <= 0);
            $bc->update(['statut' => $complet ? 'Reçu' : 'Reçu partiellement']);
            Erp::journal('Réception de commande', 'bon_commande', $bc->id, $bc->numero.($complet ? ' (complète)' : ' (partielle)'));

            return $reception;
        });
    }

    /**
     * Montant attendu pour la facture d'une commande : ce qui a été reçu, moins ce qui est déjà facturé
     * (à défaut de réception, le total commandé).
     */
    public static function attendu(BonCommande $bc, ?int $sauf = null): float
    {
        $bc->loadMissing(['lignes', 'factures']);
        $base = $bc->valeurRecue() > 0 ? $bc->valeurRecue() : $bc->total;
        $deja = $bc->factures->where('annulee', false)->where('id', '!=', $sauf)->sum('montant');

        return round(max($base - $deja, 0), 2);
    }

    /** Écart entre un montant facturé et l'attendu, null s'il reste dans la tolérance. */
    public static function ecart(BonCommande $bc, float $montant): ?float
    {
        $attendu = self::attendu($bc);
        $ecart = round($montant - $attendu, 2);

        return abs($ecart) > max(0.01, $attendu * self::TOLERANCE) ? $ecart : null;
    }

    /** En-tête d'un bon de commande validé (mêmes règles sur le web et le mobile). */
    public static function validerCommande(array $saisie): array
    {
        return Validator::make($saisie, [
            'tiers_id' => ['required', Rule::exists('tiers', 'id')->where('type', 'fournisseur')], 'date' => 'required|date',
            'livraison_prevue' => 'nullable|date|after_or_equal:date', 'devise' => 'required|in:USD,CDF',
            'projet_id' => 'nullable|exists:projets,id', 'notes' => 'nullable|string|max:3000',
        ], ['tiers_id.exists' => 'Choisissez un fournisseur.', 'tiers_id.required' => 'Choisissez un fournisseur.',
            'livraison_prevue.after_or_equal' => 'La livraison prévue ne peut pas précéder la date de commande.'])->validate();
    }

    /**
     * Vérifie puis enregistre une facture fournisseur (web et mobile) : doublon refusé, commande du même fournisseur
     * et dans la même devise, écart avec l'attendu justifié par un motif.
     */
    public static function enregistrerFacture(array $saisie): FactureFournisseur
    {
        $saisie['montant'] = Erp::nombre($saisie['montant'] ?? null);
        $d = Validator::make($saisie, [
            'tiers_id' => ['required', Rule::exists('tiers', 'id')->where('type', 'fournisseur')], 'bon_commande_id' => 'nullable|exists:bons_commande,id',
            'numero_fournisseur' => 'required|string|max:100', 'date' => 'required|date', 'echeance' => 'required|date|after_or_equal:date',
            'devise' => 'required|in:USD,CDF', 'montant' => 'required|numeric|gt:0', 'libelle' => 'nullable|string|max:250', 'motif_ecart' => 'nullable|string|max:500',
        ], ['tiers_id.exists' => 'Choisissez un fournisseur.', 'tiers_id.required' => 'Choisissez un fournisseur.', 'montant.gt' => 'Indiquez le montant de la facture.',
            'echeance.after_or_equal' => "L'échéance ne peut pas précéder la date de la facture."])->validate();
        $refus = fn (string $champ, string $message) => throw ValidationException::withMessages([$champ => $message]);

        if (FactureFournisseur::where('tiers_id', $d['tiers_id'])->where('numero_fournisseur', $d['numero_fournisseur'])->where('annulee', false)->exists()) {
            $refus('numero_fournisseur', 'Cette facture de ce fournisseur est déjà enregistrée.');
        }
        if (! empty($d['bon_commande_id'])) {
            $bc = BonCommande::with('tiers')->findOrFail($d['bon_commande_id']);
            if ($bc->tiers_id != $d['tiers_id']) {
                $refus('bon_commande_id', "Cette commande a été passée chez {$bc->tiers->nom}, pas chez ce fournisseur.");
            }
            if ($bc->statut === 'Annulé') {
                $refus('bon_commande_id', 'Cette commande est annulée.');
            }
            if ($bc->devise !== $d['devise']) {
                $refus('devise', "La commande est en {$bc->devise} : saisissez la facture dans la même devise.");
            }
            // Rapprochement : facture ≠ ce qui a été reçu (ou commandé) → motif obligatoire
            if (($ecart = self::ecart($bc, $d['montant'])) !== null && trim($d['motif_ecart'] ?? '') === '') {
                $refus('motif_ecart', 'La facture '.($ecart > 0 ? 'dépasse de '.Erp::fmt($ecart, $bc->devise).' le montant attendu' : 'est inférieure de '.Erp::fmt(-$ecart, $bc->devise).' au montant attendu')
                    .' ('.Erp::fmt(self::attendu($bc), $bc->devise).'). Précisez le motif de l\'écart ou corrigez le montant.');
            }
        } else {
            $d['motif_ecart'] = null;
        }

        return self::facturer($d);
    }

    /** Enregistre la facture fournisseur et la dette correspondante (payée ensuite depuis l'échéancier). */
    public static function facturer(array $d): FactureFournisseur
    {
        return DB::transaction(function () use ($d) {
            $f = FactureFournisseur::create($d + ['user_id' => auth()->id()]);
            $f->load(['tiers', 'commande']);
            $dette = Dette::create([
                'tiers_id' => $f->tiers_id, 'montant' => $f->montant, 'devise' => $f->devise, 'echeance' => $f->echeance,
                'projet_id' => $f->commande?->projet_id,
                'libelle' => mb_substr("Facture {$f->numero_fournisseur} — {$f->tiers->nom}".($f->commande ? " ({$f->commande->numero})" : ''), 0, 250),
            ]);
            $f->update(['dette_id' => $dette->id]);
            Erp::journal('Facture fournisseur enregistrée', 'facture_fournisseur', $f->id, "{$f->numero_fournisseur} · {$f->tiers->nom} · ".Erp::fmt($f->montant, $f->devise));

            return $f;
        });
    }

    /** Annule une facture fournisseur pas encore payée : sa dette disparaît de l'échéancier. */
    public static function annuler(FactureFournisseur $f): void
    {
        if ($f->annulee || $f->payee()) {
            throw ValidationException::withMessages(['facture' => 'Une facture déjà payée ou annulée ne peut pas être annulée.']);
        }
        DB::transaction(function () use ($f) {
            $f->dette?->delete();
            $f->update(['annulee' => true, 'dette_id' => null]);
            Erp::journal('Facture fournisseur annulée', 'facture_fournisseur', $f->id, $f->numero_fournisseur);
        });
    }
}
