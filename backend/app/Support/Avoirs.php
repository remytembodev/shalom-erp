<?php

namespace App\Support;

use App\Models\Avoir;
use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Facture;
use App\Models\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Avoirs (notes de crédit) et remboursements au client.
 *
 * Une facture émise ne se modifie pas : pour la réduire (remise accordée après coup, prestation non rendue,
 * erreur de prix), on émet un avoir numéroté AV-aaaa-nnnn qui diminue le montant dû. Si le client avait
 * déjà payé plus que le nouveau montant dû, le trop-perçu peut lui être remboursé par une sortie de caisse
 * rattachée à la facture.
 */
class Avoirs
{
    /** Émet un avoir sur une facture, dans la limite du montant encore dû après les avoirs précédents. */
    public static function emettre(Facture $facture, float $montant, string $motif, string $date): Avoir
    {
        return DB::transaction(function () use ($facture, $montant, $motif, $date) {
            $f = Facture::whereKey($facture->id)->lockForUpdate()->firstOrFail();
            $montant = round($montant, 2);
            if ($f->annulee) {
                throw ValidationException::withMessages(['montant' => 'Facture annulée : un avoir n\'a plus d\'objet.']);
            }
            if ($montant <= 0 || $montant > $f->net() + 0.005) {
                throw ValidationException::withMessages(['montant' => 'Le montant de l\'avoir doit être compris entre 0 et '.Erp::fmt($f->net(), $f->devise).' (montant de la facture après les avoirs déjà émis).']);
            }
            if ($date < $f->date->toDateString()) {
                throw ValidationException::withMessages(['date' => 'L\'avoir ne peut pas être daté d\'avant la facture ('.$f->date->format('d/m/Y').').']);
            }
            $avoir = Avoir::create(['numero' => Erp::numero('AV', $date), 'facture_id' => $f->id, 'date' => $date,
                'montant' => $montant, 'motif' => $motif, 'user_id' => auth()->id()]);
            Erp::journal('Avoir émis', 'facture', $f->id, "{$avoir->numero} sur {$f->numero} — ".Erp::fmt($montant, $f->devise)." — {$motif}");

            return $avoir;
        });
    }

    /** Annule un avoir (motif obligatoire) : la facture redevient due d'autant. L'avoir reste visible, barré. */
    public static function annuler(Avoir $avoir, string $motif): void
    {
        if ($avoir->annule) {
            throw ValidationException::withMessages(['motif' => 'Cet avoir est déjà annulé.']);
        }
        $avoir->update(['annule' => true, 'motif_annulation' => $motif]);
        Erp::journal('Avoir annulé', 'facture', $avoir->facture_id, "{$avoir->numero} — {$motif}");
    }

    /**
     * Rembourse au client le trop-perçu d'une facture : sortie de caisse rattachée à la facture,
     * enregistrée en négatif dans ses encaissements. Mêmes contrôles qu'une sortie (solde, journée clôturée).
     */
    public static function rembourser(Facture $facture, Compte $compte, float $montant, string $date, ?string $mode): Operation
    {
        $montant = round($montant, 2);
        $trop = $facture->fresh()->tropPercu();
        if ($montant <= 0 || $montant > $trop + 0.005) {
            throw ValidationException::withMessages(['montant' => 'Le remboursement doit être compris entre 0 et le trop-perçu ('.Erp::fmt($trop, $facture->devise).').']);
        }

        return Caisse::enregistrer([
            'compte_id' => $compte->id, 'sens' => 'sortie', 'date' => $date, 'mode' => $mode,
            'montant' => Erp::convertir($montant, $facture->devise, $compte->devise, $date),
            'facture_id' => $facture->id, 'montant_facture' => -$montant, 'tiers_id' => $facture->tiers_id, 'projet_id' => $facture->projet_id,
            'categorie_id' => Categorie::where('sens', 'depense')->value('id'),
            'libelle' => "Remboursement trop-perçu facture {$facture->numero}",
        ]);
    }
}
