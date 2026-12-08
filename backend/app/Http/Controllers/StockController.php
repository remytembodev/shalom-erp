<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\MouvementStock;
use App\Models\Projet;
use App\Support\Erp;
use App\Support\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Gestion de stock : articles, mouvements, valorisation au coût moyen pondéré. */
class StockController extends Controller
{
    /** Accepte la virgule décimale et les espaces (« 1 250,50 »), comme le reste de l'ERP. */
    private function nombres(Request $r, array $champs): void
    {
        foreach ($champs as $c) {
            if ($r->filled($c)) {
                $r->merge([$c => (string) Erp::nombre($r->input($c), $c, ! in_array($c, ['quantite', 'seuil', 'quantite_initiale'], true))]);
            }
        }
    }

    /** Listes des formulaires de mouvement : projets en cours. */
    private function listes(): array
    {
        return [
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get(['id', 'nom']),
        ];
    }

    /**
     * Liste des articles (50 par page) et indicateurs ; la valeur du stock seulement avec le droit couts_stock.
     * GET /stock
     */
    public function index(Request $r)
    {
        $tous = Article::where('actif', true)->get();
        $articles = Article::query()
            ->when($r->query('vue') !== 'inactifs', fn ($q) => $q->where('actif', true))
            ->when($r->query('vue') === 'inactifs', fn ($q) => $q->where('actif', false))
            ->when($r->query('vue') === 'alerte', fn ($q) => $q->where('seuil', '>', 0)->whereColumn('quantite', '<=', 'seuil'))
            ->when($r->query('vue') === 'rupture', fn ($q) => $q->where('quantite', '<=', 0))
            ->when($r->filled('q'), function ($q) use ($r) {
                $c = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($r->q)).'%';
                $q->where(fn ($w) => $w->where('nom', 'like', $c)->orWhere('reference', 'like', $c)->orWhere('emplacement', 'like', $c));
            })
            ->when($r->filled('categorie'), fn ($q) => $q->where('categorie', $r->categorie))
            ->orderBy('categorie')->orderBy('nom')->paginate(50)->withQueryString();
        $mois = MouvementStock::whereDate('date', '>=', today()->startOfMonth())->get();

        return view('stock.index', $this->listes() + [
            'articles' => $articles,
            'kpi' => [
                'valeur' => round($tous->sum->valeur(), 2), 'nombre' => $tous->count(),
                'alerte' => $tous->filter->sousSeuil()->count(), 'rupture' => $tous->filter->enRupture()->count(),
                'entrees_mois' => round($mois->where('type', 'entree')->sum('valeur'), 2),
                'sorties_mois' => round(-$mois->where('type', 'sortie')->sum('valeur'), 2),
            ],
            'compteurs' => [
                'tous' => $tous->count(), 'alerte' => $tous->filter->sousSeuil()->count(), 'rupture' => $tous->filter->enRupture()->count(),
                'inactifs' => Article::where('actif', false)->count(),
            ],
        ]);
    }

    /** Règles de validation d'un article (la référence est unique). */
    private function reglesArticle(?Article $a = null): array
    {
        return [
            'reference' => ['nullable', 'string', 'max:40', Rule::unique('articles', 'reference')->ignore($a?->id)],
            'nom' => 'required|string|max:190',
            'categorie' => ['required', Rule::in(Article::CATEGORIES)],
            'unite' => ['required', Rule::in(Article::UNITES)],
            'seuil' => 'nullable|numeric|min:0',
            'emplacement' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:2000',
        ];
    }

    /**
     * Crée un article ; un stock initial exige le droit de voir les prix (prix d'achat).
     * POST /stock
     */
    public function store(Request $r)
    {
        $this->nombres($r, ['seuil', 'quantite_initiale', 'prix_initial']);
        $d = $r->validate($this->reglesArticle() + [
            'quantite_initiale' => 'nullable|numeric|min:0', 'prix_initial' => 'nullable|required_with:quantite_initiale|numeric|min:0',
        ], ['prix_initial.required_with' => "Indiquez le prix d'achat unitaire du stock initial."]);
        abort_if(! empty($d['quantite_initiale']) && ! $r->user()->peut('couts_stock'), 403);
        $article = DB::transaction(function () use ($d) {
            $a = Article::create([
                'reference' => ($d['reference'] ?? null) ?: Article::prochaineReference(), 'nom' => $d['nom'], 'categorie' => $d['categorie'], 'unite' => $d['unite'],
                'seuil' => $d['seuil'] ?? 0, 'emplacement' => $d['emplacement'] ?? null, 'description' => $d['description'] ?? null,
            ]);
            if (! empty($d['quantite_initiale']) && (float) $d['quantite_initiale'] > 0) {
                Stock::mouvement($a, 'entree', ['quantite' => $d['quantite_initiale'], 'prix_unitaire' => $d['prix_initial'], 'motif' => 'Stock initial']);
            }

            return $a;
        });
        Erp::journal("Création d'article", 'article', $article->id, $article->reference.' · '.$article->nom);

        return redirect("/stock/{$article->id}")->with('ok', "Article {$article->reference} créé.");
    }

    /**
     * Fiche article : quantité, mouvements, consommation par projet.
     * GET /stock/{article}
     */
    public function show(Article $article)
    {
        return view('stock.show', $this->listes() + [
            'a' => $article,
            'mouvements' => $article->mouvements()->with(['projet', 'tiers', 'user'])->paginate(30),
            'parProjet' => MouvementStock::with('projet')->where('article_id', $article->id)->whereNotNull('projet_id')->get()
                ->groupBy('projet_id')->map(fn ($m) => ['projet' => $m->first()->projet, 'quantite' => -$m->sum('quantite'), 'valeur' => -$m->sum('valeur')])
                ->filter(fn ($x) => $x['quantite'] > 0)->sortByDesc('valeur')->values(),
        ]);
    }

    /**
     * Modifie un article ou le désactive.
     * POST /stock/{article}
     */
    public function update(Request $r, Article $article)
    {
        $this->nombres($r, ['seuil']);
        $d = $r->validate($this->reglesArticle($article) + ['actif' => 'nullable|boolean']);
        $d['reference'] = ($d['reference'] ?? null) ?: $article->reference;
        $d['seuil'] = $d['seuil'] ?? 0;
        $d['actif'] = $r->boolean('actif', true);
        $article->update($d);
        Erp::journal("Modification d'article", 'article', $article->id, $article->reference.' · '.$article->nom);

        return back()->with('ok', 'Article mis à jour.');
    }

    /**
     * Entrée, sortie, retour ou inventaire ; les entrées exigent le droit couts_stock. Coût moyen pondéré dans App\Support\Stock.
     * POST /stock/mouvements ; POST /stock/{article}/mouvements
     */
    public function mouvement(Request $r, ?Article $article = null)
    {
        $this->nombres($r, ['quantite', 'prix_unitaire']);
        $d = $r->validate([
            'article_id' => $article ? 'nullable' : 'required|exists:articles,id',
            'type' => ['required', Rule::in(array_keys(MouvementStock::TYPES))],
            'quantite' => 'required|numeric|min:0',
            'date' => 'required|date|before_or_equal:today',
            'prix_unitaire' => 'nullable|required_if:type,entree|numeric|min:0',
            'projet_id' => 'nullable|required_if:type,retour|exists:projets,id',
            'tiers_id' => 'nullable|exists:tiers,id',
            'reference' => 'nullable|string|max:120',
            'motif' => 'nullable|required_if:type,inventaire|string|max:255',
        ], [
            'prix_unitaire.required_if' => "Indiquez le prix d'achat unitaire de l'entrée.",
            'projet_id.required_if' => 'Indiquez le projet dont revient le matériel.',
            'motif.required_if' => "Indiquez la raison de l'écart d'inventaire.",
        ]);
        abort_if($d['type'] === 'entree' && ! $r->user()->peut('couts_stock'), 403);
        $article ??= Article::findOrFail($d['article_id']);
        $m = Stock::mouvement($article, $d['type'], $d);
        $texte = ['entree' => 'Entrée enregistrée', 'sortie' => 'Sortie enregistrée', 'retour' => 'Retour enregistré', 'inventaire' => 'Inventaire enregistré'][$d['type']];

        return back()->with('ok', $texte.' : '.$article->nom.', stock '.Stock::qte($m->stock_apres).' '.$article->unite.'.');
    }

    /**
     * Journal des mouvements de stock filtrable, avec export CSV.
     * GET /stock/mouvements
     */
    public function mouvements(Request $r)
    {
        $q = MouvementStock::with(['article', 'projet', 'tiers', 'user'])
            ->when($r->filled('article'), fn ($q) => $q->where('article_id', $r->article))
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))
            ->when($r->filled('projet'), fn ($q) => $q->where('projet_id', $r->projet))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date', '>=', $r->du))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date', '<=', $r->au))
            ->orderByDesc('date')->orderByDesc('id');

        if ($r->query('format') === 'csv') {
            $lignes = $q->get();
            $couts = $r->user()->peut('couts_stock');

            return response()->streamDownload(function () use ($lignes, $couts) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\u{FEFF}");
                $prix = fn (array $l) => $couts ? $l : array_values(array_diff_key($l, [6 => 1, 7 => 1]));
                fputcsv($f, $prix(['Date', 'Type', 'Référence article', 'Article', 'Quantité', 'Unité', 'Prix unitaire USD', 'Valeur USD', 'Stock après', 'Projet', 'Fournisseur', 'Bon / référence', 'Motif', 'Saisi par']), ';');
                foreach ($lignes as $m) {
                    fputcsv($f, $prix([$m->date->format('d/m/Y'), $m->libelleType(), $m->article->reference, $m->article->nom, str_replace('.', ',', (string) $m->quantite), $m->article->unite,
                        str_replace('.', ',', (string) $m->prix_unitaire), str_replace('.', ',', (string) $m->valeur), str_replace('.', ',', (string) $m->stock_apres),
                        $m->projet?->nom, $m->tiers?->nom, $m->reference, $m->motif, $m->user?->name]), ';');
                }
                fclose($f);
            }, 'mouvements-stock.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        return view('stock.mouvements', [
            'mouvements' => $q->paginate(40)->withQueryString(),
            'articles' => Article::orderBy('nom')->get(['id', 'nom', 'reference']),
            'projetsTous' => Projet::orderBy('nom')->get(['id', 'nom']),
        ]);
    }
}
