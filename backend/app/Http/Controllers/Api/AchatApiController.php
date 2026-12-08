<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\BonCommande;
use App\Models\Dette;
use App\Models\FactureFournisseur;
use App\Models\Projet;
use App\Models\Tiers;
use App\Support\Achats;
use App\Support\Erp;
use App\Support\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Achats et fournisseurs dans l'application mobile (droit « achats ») : suivi des commandes, réception au dépôt
 * (même sans réseau), saisie d'une commande ou d'une facture fournisseur. Mêmes règles que le web (App\Support\Achats).
 */
class AchatApiController extends Controller
{
    /** Résumé d'une commande pour les listes. */
    private static function resume(BonCommande $c): array
    {
        return [
            'id' => $c->id, 'numero' => $c->numero, 'fournisseur' => $c->tiers->nom, 'date' => $c->date->toDateString(),
            'livraison_prevue' => $c->livraison_prevue?->toDateString(), 'statut' => $c->statut, 'retard' => $c->enRetard(),
            'total' => $c->total, 'devise' => $c->devise, 'projet' => $c->projet?->nom,
        ];
    }

    private static function facture(FactureFournisseur $f): array
    {
        return [
            'id' => $f->id, 'numero' => $f->numero_fournisseur, 'fournisseur' => $f->tiers->nom, 'commande' => $f->commande?->numero, 'commande_id' => $f->bon_commande_id,
            'date' => $f->date->toDateString(), 'echeance' => $f->echeance->toDateString(), 'montant' => $f->montant, 'devise' => $f->devise,
            'etat' => $f->etat(), 'motif_ecart' => $f->motif_ecart, 'libelle' => $f->libelle,
        ];
    }

    /**
     * Indicateurs et commandes d'une vue (à recevoir, brouillons, reçues, toutes).
     * GET /api/achats?vue=
     */
    public function index(Request $r)
    {
        $vues = ['a_recevoir' => BonCommande::A_RECEVOIR, 'en_retard' => BonCommande::A_RECEVOIR, 'brouillons' => ['Brouillon'], 'recues' => ['Reçu'], 'toutes' => BonCommande::STATUTS];
        $vue = array_key_exists((string) $r->query('vue'), $vues) ? $r->query('vue') : 'a_recevoir';
        $aPayer = FactureFournisseur::where('annulee', false)->whereHas('dette', fn ($d) => $d->where('payee', false))->get();

        return [
            'chiffres' => [
                'a_recevoir' => BonCommande::whereIn('statut', BonCommande::A_RECEVOIR)->count(),
                'en_retard' => BonCommande::whereIn('statut', BonCommande::A_RECEVOIR)->whereDate('livraison_prevue', '<', today())->count(),
                'a_payer' => $aPayer->groupBy('devise')->map(fn ($f, $devise) => ['devise' => $devise, 'montant' => round($f->sum('montant'), 2)])->values(),
                'factures_retard' => $aPayer->filter(fn ($f) => $f->echeance->lt(today()))->count(),
            ],
            'commandes' => BonCommande::with(['tiers', 'projet'])->whereIn('statut', $vues[$vue])
                ->when($vue === 'en_retard', fn ($w) => $w->whereDate('livraison_prevue', '<', today()))
                ->when($r->filled('q'), function ($w) use ($r) {
                    $c = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($r->q)).'%';
                    $w->where(fn ($x) => $x->where('numero', 'like', $c)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $c)));
                })
                ->orderByDesc('date')->orderByDesc('id')->limit(100)->get()->map(fn ($c) => self::resume($c))->values(),
            'modifiable' => $r->user()->peut('achats', 'w'),
        ];
    }

    /**
     * Fiche d'une commande : lignes (commandé / reçu / reste), réceptions, factures, rapprochement.
     * GET /api/achats/commandes/{commande}
     */
    public function show(Request $r, BonCommande $commande)
    {
        $commande->load(['tiers', 'projet', 'auteur', 'lignes.article', 'receptions.lignes.ligne', 'receptions.auteur', 'factures.dette', 'factures.tiers']);
        $w = $r->user()->peut('achats', 'w');

        return self::resume($commande) + [
            'fournisseur_id' => $commande->tiers_id, 'telephone' => $commande->tiers->telephone, 'notes' => $commande->notes, 'auteur' => $commande->auteur?->name,
            'lignes' => $commande->lignes->map(fn ($l) => [
                'id' => $l->id, 'designation' => $l->designation, 'article' => $l->article?->nom, 'unite' => $l->article?->unite,
                'quantite' => $l->quantite, 'recue' => $l->quantite_recue, 'reste' => $l->reste(), 'prix' => $l->prix, 'montant' => $l->montant(),
            ])->values(),
            'receptions' => $commande->receptions->map(fn ($x) => [
                'date' => $x->date->toDateString(), 'reference' => $x->reference, 'par' => $x->auteur?->name, 'notes' => $x->notes,
                'detail' => $x->lignes->map(fn ($l) => Stock::qte($l->quantite).' × '.$l->ligne->designation)->implode(' ; '),
            ])->values(),
            'factures' => $commande->factures->map(fn ($f) => self::facture($f))->values(),
            'recu' => $commande->valeurRecue(), 'facture' => $commande->facture(), 'attendu' => Achats::attendu($commande),
            'actions' => [
                'commander' => $w && $commande->statut === 'Brouillon',
                'receptionner' => $w && in_array($commande->statut, BonCommande::A_RECEVOIR, true),
                'facturer' => $w && ! in_array($commande->statut, ['Brouillon', 'Annulé'], true),
                'annuler' => $w && in_array($commande->statut, ['Brouillon', 'Commandé'], true),
            ],
        ];
    }

    /**
     * Fournisseurs, articles et projets pour saisir une commande sur le téléphone.
     * GET /api/achats/reference
     */
    public function reference()
    {
        return [
            'fournisseurs' => Tiers::where('type', 'fournisseur')->orderBy('nom')->limit(500)->get(['id', 'nom', 'secteur'])->map(fn ($t) => ['id' => $t->id, 'nom' => $t->nom, 'detail' => $t->secteur])->values(),
            'articles' => Article::where('actif', true)->orderBy('nom')->limit(500)->get(['id', 'nom', 'reference', 'unite', 'cmp'])
                ->map(fn ($a) => ['id' => $a->id, 'nom' => $a->nom, 'detail' => trim(($a->reference ?? '').' · '.$a->unite, ' ·'), 'prix' => round($a->cmp, 2)])->values(),
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get(['id', 'nom'])->values(),
        ];
    }

    /**
     * Crée une commande (brouillon, ou passée directement).
     * POST /api/achats/commandes
     */
    public function store(Request $r)
    {
        $d = Achats::validerCommande($r->all());
        $lignes = Achats::lignes((array) $r->input('lignes', []));
        if (! $lignes) {
            throw ValidationException::withMessages(['lignes' => 'Ajoutez au moins une ligne à la commande.']);
        }
        $bc = DB::transaction(function () use ($d, $lignes, $r) {
            $bc = BonCommande::create($d + ['numero' => Erp::numero('BC', $d['date']), 'user_id' => $r->user()->id, 'statut' => $r->boolean('commander') ? 'Commandé' : 'Brouillon']);
            Achats::enregistrerLignes($bc, $lignes);

            return $bc;
        });
        Erp::journal('Nouveau bon de commande', 'bon_commande', $bc->id, "{$bc->numero} · ".Erp::fmt($bc->total, $bc->devise).' (mobile)');

        return response()->json(['id' => $bc->id, 'message' => "Bon de commande {$bc->numero} ".($bc->statut === 'Commandé' ? 'passé.' : 'enregistré en brouillon.')], 201);
    }

    /** POST /api/achats/commandes/{commande}/statut (action : commander | annuler) */
    public function statut(Request $r, BonCommande $commande)
    {
        $action = $r->validate(['action' => 'required|in:commander,annuler'])['action'];
        Achats::changerStatut($commande, $action);

        return ['message' => $action === 'commander' ? 'Commande passée : elle attend la livraison.' : 'Commande annulée.'];
    }

    /**
     * Réception de marchandise (envoyée plus tard si le dépôt n'a pas de réseau ; protégée contre les doublons).
     * POST /api/achats/commandes/{commande}/receptions
     */
    public function receptionner(Request $r, BonCommande $commande)
    {
        $d = $r->validate(['date' => 'nullable|date|before_or_equal:today', 'reference' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:2000', 'quantites' => 'required|array']);
        $quantites = $d['quantites'];
        unset($d['quantites']);
        $d['date'] ??= today()->toDateString();
        Achats::receptionner($commande, $quantites, $d);
        $commande->refresh();

        return ['statut' => $commande->statut, 'message' => $commande->statut === 'Reçu' ? 'Réception enregistrée : commande entièrement reçue.' : 'Réception partielle enregistrée.'];
    }

    /** GET /api/achats/factures?vue=a_payer|payees|toutes */
    public function factures(Request $r)
    {
        $vue = in_array($r->query('vue'), ['a_payer', 'payees', 'toutes'], true) ? $r->query('vue') : 'a_payer';

        return FactureFournisseur::with(['tiers', 'commande', 'dette'])
            ->when($vue === 'a_payer', fn ($w) => $w->where('annulee', false)->whereHas('dette', fn ($d) => $d->where('payee', false)))
            ->when($vue === 'payees', fn ($w) => $w->where('annulee', false)->whereHas('dette', fn ($d) => $d->where('payee', true)))
            ->orderBy($vue === 'a_payer' ? 'echeance' : 'date', $vue === 'a_payer' ? 'asc' : 'desc')->limit(100)->get()
            ->map(fn ($f) => self::facture($f))->values();
    }

    /** POST /api/achats/factures */
    public function storeFacture(Request $r)
    {
        $f = Achats::enregistrerFacture($r->all());

        return response()->json(['id' => $f->id, 'message' => "Facture {$f->numero_fournisseur} enregistrée, à payer avant le {$f->echeance->format('d/m/Y')}."], 201);
    }

    /** GET /api/achats/fournisseurs?q= */
    public function fournisseurs(Request $r)
    {
        $liste = Tiers::where('type', 'fournisseur')
            ->when($r->filled('q'), function ($w) use ($r) {
                $c = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($r->q)).'%';
                $w->where(fn ($x) => $x->where('nom', 'like', $c)->orWhere('contact', 'like', $c)->orWhere('secteur', 'like', $c));
            })->orderBy('nom')->limit(200)->get();
        $dettes = Dette::whereIn('tiers_id', $liste->pluck('id'))->where('payee', false)->get()->groupBy('tiers_id');
        $encours = BonCommande::whereIn('tiers_id', $liste->pluck('id'))->whereIn('statut', BonCommande::A_RECEVOIR)->selectRaw('tiers_id, count(*) n')->groupBy('tiers_id')->pluck('n', 'tiers_id');

        return $liste->map(fn ($t) => [
            'id' => $t->id, 'nom' => $t->nom, 'contact' => $t->contact, 'telephone' => $t->telephone, 'email' => $t->email, 'secteur' => $t->secteur, 'adresse' => $t->adresse,
            'en_cours' => (int) ($encours[$t->id] ?? 0),
            'a_payer' => ($dettes[$t->id] ?? collect())->groupBy('devise')->map(fn ($d, $devise) => ['devise' => $devise, 'montant' => round($d->sum('montant'), 2)])->values(),
        ])->values();
    }
}
