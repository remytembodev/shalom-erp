<?php

namespace App\Support;

use App\Models\Article;
use App\Models\MouvementStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tous les mouvements de stock passent par ici : la quantité et le coût moyen pondéré (CMP)
 * de l'article sont recalculés dans la même transaction, article verrouillé.
 *
 *  - entrée     : CMP = (stock × CMP + quantité × prix) / (stock + quantité)
 *  - sortie     : valorisée au CMP du moment ; refusée si le stock est insuffisant
 *  - retour     : remise en stock au CMP du moment (matériel non utilisé sur un chantier)
 *  - inventaire : la quantité comptée remplace la quantité théorique ; l'écart est tracé
 */
class Stock
{
    /** @param array{quantite: float|string, date?: string, prix_unitaire?: float|string|null, projet_id?: int|null, tiers_id?: int|null, reference?: string|null, motif?: string|null} $d */
    public static function mouvement(Article $article, string $type, array $d): MouvementStock
    {
        if (! array_key_exists($type, MouvementStock::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Type de mouvement inconnu.']);
        }

        return DB::transaction(function () use ($article, $type, $d) {
            $a = Article::whereKey($article->id)->lockForUpdate()->firstOrFail();
            $q = round((float) $d['quantite'], 3);
            $stock = (float) $a->quantite;
            $cmp = (float) $a->cmp;

            if ($type === 'inventaire') {
                if ($q < 0) {
                    throw ValidationException::withMessages(['quantite' => 'La quantité comptée ne peut pas être négative.']);
                }
                $variation = round($q - $stock, 3);
                $prix = $cmp;
            } else {
                if ($q <= 0) {
                    throw ValidationException::withMessages(['quantite' => 'La quantité doit être supérieure à zéro.']);
                }
                if ($type === 'sortie' && $q > $stock + 0.0005) {
                    throw ValidationException::withMessages(['quantite' => 'Stock insuffisant : il reste '.self::qte($stock).' '.$a->unite.' de « '.$a->nom.' ».']);
                }
                $variation = $type === 'sortie' ? -$q : $q;
                $prix = $type === 'entree' && isset($d['prix_unitaire']) && $d['prix_unitaire'] !== '' ? max(0, (float) $d['prix_unitaire']) : $cmp;
                if ($type === 'entree') {
                    $cmp = $stock + $q > 0 ? (max($stock, 0) * $cmp + $q * $prix) / (max($stock, 0) + $q) : $prix;
                }
            }

            $apres = round($stock + $variation, 3);
            $a->update(['quantite' => $apres, 'cmp' => round($cmp, 4)]);

            $m = MouvementStock::create([
                'article_id' => $a->id, 'type' => $type, 'quantite' => $variation, 'prix_unitaire' => round($prix, 4),
                'valeur' => round($variation * $prix, 2), 'stock_apres' => $apres, 'date' => $d['date'] ?? today()->toDateString(),
                'projet_id' => $d['projet_id'] ?? null, 'tiers_id' => $d['tiers_id'] ?? null,
                'reference' => $d['reference'] ?? null, 'motif' => $d['motif'] ?? null, 'user_id' => auth()->id(),
            ]);
            Erp::journal('Mouvement de stock', 'article', $a->id, MouvementStock::TYPES[$type].' '.self::qte($variation).' '.$a->unite.' · '.$a->nom.' · stock '.self::qte($apres));
            $article->setRawAttributes($a->getAttributes(), true);

            return $m;
        });
    }

    /**
     * Annule un mouvement par un mouvement inverse (administrateur). Annuler une annulation rétablit le mouvement d'origine.
     * Le coût moyen d'une entrée annulée est recalculé ; un stock qui deviendrait négatif est refusé.
     */
    public static function annuler(MouvementStock $m, string $motif): MouvementStock
    {
        if ($m->annule) {
            throw ValidationException::withMessages(['motif' => 'Ce mouvement est déjà annulé.']);
        }

        return DB::transaction(function () use ($m, $motif) {
            $a = Article::whereKey($m->article_id)->lockForUpdate()->firstOrFail();
            $stock = (float) $a->quantite;
            $cmp = (float) $a->cmp;
            $variation = -$m->quantite;
            $apres = round($stock + $variation, 3);
            if ($apres < -0.0005) {
                throw ValidationException::withMessages(['motif' => 'Annulation impossible : le stock de « '.$a->nom.' » deviendrait négatif ('.self::qte($apres).' '.$a->unite.').']);
            }
            if ($m->type === 'entree' && $variation < 0 && $apres > 0) {
                $cmp = max(0, ($stock * $cmp + $variation * $m->prix_unitaire) / $apres); // l'entrée annulée sort du coût moyen
            }
            $a->update(['quantite' => $apres, 'cmp' => round($cmp, 4)]);
            $inverse = MouvementStock::create([
                'article_id' => $a->id, 'type' => $m->type, 'quantite' => $variation, 'prix_unitaire' => $m->prix_unitaire,
                'valeur' => round($variation * $m->prix_unitaire, 2), 'stock_apres' => $apres, 'date' => today()->toDateString(),
                'projet_id' => $m->projet_id, 'tiers_id' => $m->tiers_id, 'reference' => $m->reference,
                'motif' => ($m->annule_de ? "Rétablissement du mouvement n° {$m->annule_de}" : "Annulation du mouvement n° {$m->id}").' : '.$motif,
                'annule_de' => $m->id, 'user_id' => auth()->id(),
            ]);
            $m->update(['annule' => true]);
            if ($m->annule_de) {
                MouvementStock::whereKey($m->annule_de)->update(['annule' => false]); // annulation annulée : l'original revaut
            }
            Erp::journal($m->annule_de ? 'Rétablissement de mouvement de stock' : 'Annulation de mouvement de stock', 'article', $a->id,
                "Mouvement n° {$m->id} · {$a->nom} · stock ".self::qte($apres).' · '.$motif);

            return $inverse;
        });
    }

    /** Quantité lisible : 12, 3,5 (sans zéros inutiles). */
    public static function qte(float $q): string
    {
        return rtrim(rtrim(number_format($q, 3, ',', "\u{202F}"), '0'), ',');
    }
}
