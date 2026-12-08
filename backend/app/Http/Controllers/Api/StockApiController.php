<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\MouvementStock;
use App\Models\Projet;
use App\Support\Erp;
use App\Support\Stock;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Stock dans l'application mobile : consultation et mouvements depuis le chantier. Les prix restent réservés aux profils autorisés. */
class StockApiController extends Controller
{
    /** Format JSON d'un article ; prix et valeur seulement avec le droit couts_stock. */
    private static function article(Article $a, bool $couts): array
    {
        return [
            'id' => $a->id, 'reference' => $a->reference, 'nom' => $a->nom, 'categorie' => $a->categorie, 'unite' => $a->unite,
            'quantite' => $a->quantite, 'seuil' => $a->seuil, 'alerte' => $a->sousSeuil(), 'rupture' => $a->enRupture(), 'emplacement' => $a->emplacement,
        ] + ($couts ? ['cmp' => round($a->cmp, 2), 'valeur' => $a->valeur()] : []);
    }

    /**
     * Articles en stock (tous, sous le seuil, en rupture) avec recherche.
     * GET /api/stock
     */
    public function index(Request $r)
    {
        $couts = $r->user()->peut('couts_stock');
        $articles = Article::where('actif', true)
            ->when($r->query('vue') === 'alerte', fn ($q) => $q->where('seuil', '>', 0)->whereColumn('quantite', '<=', 'seuil'))
            ->when($r->query('vue') === 'rupture', fn ($q) => $q->where('quantite', '<=', 0))
            ->when($r->filled('q'), function ($q) use ($r) {
                $c = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($r->q)).'%';
                $q->where(fn ($w) => $w->where('nom', 'like', $c)->orWhere('reference', 'like', $c)->orWhere('emplacement', 'like', $c));
            })
            ->orderBy('nom')->limit(200)->get();

        return ['articles' => $articles->map(fn ($a) => self::article($a, $couts))->values(), 'couts' => $couts];
    }

    /**
     * Détail d'un article et de ses derniers mouvements.
     * GET /api/stock/{article}
     */
    public function show(Request $r, Article $article)
    {
        $u = $r->user();
        $couts = $u->peut('couts_stock');

        return self::article($article, $couts) + [
            'description' => $article->description,
            'mouvements' => $article->mouvements()->with(['projet', 'user'])->limit(30)->get()->map(fn ($m) => [
                'date' => $m->date->toDateString(), 'type' => $m->type, 'libelle' => $m->libelleType(), 'quantite' => $m->quantite, 'stock_apres' => $m->stock_apres,
                'projet' => $m->projet?->nom, 'reference' => $m->reference, 'motif' => $m->motif, 'par' => $m->user?->name,
            ] + ($couts ? ['valeur' => $m->valeur] : []))->values(),
            'modifiable' => $u->peut('stock', 'w'),
            'projets' => $u->peut('stock', 'w') ? Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get(['id', 'nom']) : [],
            'couts' => $couts,
        ];
    }

    /**
     * Sortie, retour ou inventaire depuis le chantier (entrée seulement avec le droit couts_stock).
     * POST /api/stock/{article}/mouvements
     */
    public function mouvement(Request $r, Article $article)
    {
        foreach (['quantite', 'prix_unitaire'] as $c) {
            if ($r->filled($c)) {
                $r->merge([$c => (string) Erp::nombre($r->input($c), $c, $c !== 'quantite')]);
            }
        }
        $d = $r->validate([
            'type' => ['required', Rule::in(array_keys(MouvementStock::TYPES))],
            'quantite' => 'required|numeric|min:0',
            'date' => 'nullable|date|before_or_equal:today',
            'prix_unitaire' => 'nullable|required_if:type,entree|numeric|min:0',
            'projet_id' => 'nullable|required_if:type,retour|exists:projets,id',
            'reference' => 'nullable|string|max:120',
            'motif' => 'nullable|required_if:type,inventaire|string|max:255',
        ], [
            'prix_unitaire.required_if' => "Indiquez le prix d'achat unitaire de l'entrée.",
            'projet_id.required_if' => 'Indiquez le projet dont revient le matériel.',
            'motif.required_if' => "Indiquez la raison de l'écart d'inventaire.",
        ]);
        // Une entrée valorisée exige de pouvoir voir les prix
        abort_if($d['type'] === 'entree' && ! $r->user()->peut('couts_stock'), 403, "Votre profil ne permet pas de saisir des prix d'achat.");
        $d['date'] ??= today()->toDateString();
        $m = Stock::mouvement($article, $d['type'], $d);

        $texte = ['entree' => 'Entrée enregistrée', 'sortie' => 'Sortie enregistrée', 'retour' => 'Retour enregistré', 'inventaire' => 'Inventaire enregistré'][$d['type']];

        return response()->json(['message' => $texte.' : stock '.Stock::qte($m->stock_apres).' '.$article->unite]
            + self::article($article->fresh(), $r->user()->peut('couts_stock')), 201);
    }
}
