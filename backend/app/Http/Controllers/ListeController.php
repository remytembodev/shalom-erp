<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Tiers;
use App\Support\Stock;
use Illuminate\Http\Request;

/**
 * Recherche pour les champs « à choisir dans une longue liste » (clients, fournisseurs, articles) :
 * le navigateur ne reçoit que les 20 premiers résultats au lieu de milliers d'options dans la page.
 */
class ListeController extends Controller
{
    private const MAX = 20;

    /**
     * Renvoie au plus 20 résultats en JSON pour le champ de recherche.
     * GET /listes/{liste}
     */
    public function chercher(Request $r, string $liste)
    {
        $u = $r->user();
        $q = trim((string) $r->query('q'));
        $comme = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        if ($liste === 'articles') {
            abort_unless($u->peut('stock'), 403);

            return Article::where('actif', true)->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nom', 'like', $comme)->orWhere('reference', 'like', $comme)))
                ->orderBy('nom')->limit(self::MAX)->get()
                ->map(fn ($a) => ['id' => $a->id, 'nom' => $a->nom, 'detail' => $a->reference.' · stock '.Stock::qte($a->quantite).' '.$a->unite]);
        }

        abort_unless(in_array($liste, ['tiers', 'fournisseurs'], true), 404);
        // Mêmes personnes qu'avant dans les formulaires de courrier, de trésorerie et de stock
        abort_unless($u->peut('courrier', 'w') || $u->peut('tresorerie', 'w') || $u->peut('stock', 'w') || $u->peut('prospects'), 403);

        return Tiers::when($liste === 'fournisseurs', fn ($w) => $w->where('type', 'fournisseur'))
            ->when($q !== '', fn ($w) => $w->where('nom', 'like', $comme))
            ->orderBy('nom')->limit(self::MAX)->get(['id', 'nom', 'type'])
            ->map(fn ($t) => ['id' => $t->id, 'nom' => $t->nom, 'detail' => ucfirst($t->type)]);
    }
}
