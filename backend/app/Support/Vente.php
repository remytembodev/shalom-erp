<?php

namespace App\Support;

use App\Models\Devis;
use App\Models\Facture;
use App\Models\Jalon;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Enchaînement prospect → client → projet → facture, sans ressaisie. */
class Vente
{
    /** Opportunité gagnée : le prospect devient client et le projet est créé avec ses jalons de facturation. */
    public static function gagner(Opportunite $o): Projet
    {
        return DB::transaction(function () use ($o) {
            $devis = $o->devis()->where('statut', 'Accepté')->first() ?? $o->devis()->where('statut', '!=', 'Refusé')->first();
            $devis?->update(['statut' => 'Accepté']);
            $montant = $devis ? $devis->total : $o->montant;
            $devise = $devis ? $devis->devise : $o->devise;
            $o->update(['etape' => 'Gagné', 'probabilite' => 100, 'clos_le' => today(), 'motif_perte' => null, 'montant' => $montant, 'devise' => $devise]);
            $o->tiers->update(['type' => 'client']);

            $projet = Projet::firstOrCreate(['opportunite_id' => $o->id], [
                'nom' => $o->titre, 'tiers_id' => $o->tiers_id, 'description' => $o->service, 'montant' => $montant, 'devise' => $devise,
                'debut' => today(), 'fin' => $o->date_prevue, 'devis_id' => $devis?->id, 'statut' => 'En préparation',
            ]);
            if ($projet->wasRecentlyCreated && $montant > 0) {
                // Échéancier selon les conditions du client (à défaut, celles de l'entreprise)
                $pct = min(max($o->tiers->acomptePct(), 0), 100);
                $acompte = round($montant * $pct / 100, 2);
                $taux = fn ($v) => rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
                if ($acompte > 0) {
                    Jalon::create(['projet_id' => $projet->id, 'nom' => 'Acompte à la commande ('.$taux($pct).' %)', 'echeance' => today(), 'montant' => $acompte]);
                }
                if ($montant - $acompte > 0.005) {
                    Jalon::create(['projet_id' => $projet->id, 'nom' => $acompte > 0 ? 'Solde à la livraison ('.$taux(100 - $pct).' %)' : 'Paiement à la livraison',
                        'echeance' => $o->date_prevue, 'montant' => round($montant - $acompte, 2)]);
                }
                Erp::journal('Création du projet depuis une opportunité gagnée', 'projet', $projet->id, $projet->nom);
            }

            return $projet;
        });
    }

    /** Total TTC d'un devis : remise puis taxe. */
    public static function totalDevis(Devis $d): float
    {
        return round($d->sousTotal() * (1 - $d->remise_pct / 100) * (1 + $d->taxe_pct / 100), 2);
    }

    /** Crée une facture à partir de lignes [désignation, quantité, prix]. */
    public static function facturer(array $entete, array $lignes): Facture
    {
        return DB::transaction(function () use ($entete, $lignes) {
            $ht = collect($lignes)->sum(fn ($l) => $l['quantite'] * $l['prix']);
            $entete['date'] ??= today()->toDateString();
            $entete['numero'] = Erp::numero('F', $entete['date']);
            $entete['echeance'] ??= Carbon::parse($entete['date'])->addDays(Tiers::find($entete['tiers_id'])?->delaiPaiement() ?? (int) Erp::param('delai_paiement_jours'))->toDateString();
            $entete['total'] = round($ht * (1 + ($entete['taxe_pct'] ?? 0) / 100), 2);
            $f = Facture::create($entete);
            foreach ($lignes as $l) {
                $f->lignes()->create($l);
            }
            if (! empty($entete['jalon_id'])) {
                Jalon::whereKey($entete['jalon_id'])->update(['facture_id' => $f->id, 'atteint' => true]);
            }
            Erp::journal('Création de facture', 'facture', $f->id, $f->numero.' — '.Erp::fmt($f->total, $f->devise));

            return $f;
        });
    }
}
