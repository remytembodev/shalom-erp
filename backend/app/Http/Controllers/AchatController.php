<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\BonCommande;
use App\Models\Dette;
use App\Models\FactureFournisseur;
use App\Models\Projet;
use App\Models\Tiers;
use App\Support\Achats;
use App\Support\Erp;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Achats et fournisseurs (droit « achats », la direction seulement par défaut) :
 * bons de commande, réceptions, factures fournisseur et fiches fournisseurs.
 */
class AchatController extends Controller
{
    // --- Bons de commande ---

    /** Liste des commandes par statut. GET /achats */
    public function index(Request $r)
    {
        $vues = ['À recevoir' => BonCommande::A_RECEVOIR, 'Brouillon' => ['Brouillon'], 'Reçu' => ['Reçu'], 'Annulé' => ['Annulé'], 'Toutes' => BonCommande::STATUTS];
        $vue = array_key_exists((string) $r->query('vue'), $vues) ? $r->query('vue') : 'À recevoir';
        $commandes = BonCommande::with(['tiers', 'projet'])->whereIn('statut', $vues[$vue])
            ->when($r->query('q'), fn ($w, $q) => $w->where(fn ($x) => $x->where('numero', 'like', "%$q%")->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', "%$q%"))))
            ->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString();
        $aPayer = FactureFournisseur::with('dette')->where('annulee', false)->whereHas('dette', fn ($d) => $d->where('payee', false))->get();

        return view('achats.index', [
            'commandes' => $commandes, 'vue' => $vue, 'vues' => array_keys($vues),
            'chiffres' => [
                'a_recevoir' => BonCommande::whereIn('statut', BonCommande::A_RECEVOIR)->count(),
                'en_retard' => BonCommande::whereIn('statut', BonCommande::A_RECEVOIR)->whereDate('livraison_prevue', '<', today())->count(),
                'a_payer' => $aPayer->groupBy('devise')->map(fn ($f) => $f->sum('montant')),
                'factures_retard' => $aPayer->filter(fn ($f) => $f->echeance->lt(today()))->count(),
            ],
        ]);
    }

    /** Formulaire de commande (nouvelle ou brouillon à modifier). */
    private function formulaire(?BonCommande $bc, Request $r)
    {
        $fournisseur = $bc?->tiers ?? ($r->query('fournisseur') ? Tiers::where('type', 'fournisseur')->find($r->query('fournisseur')) : null);

        return view('achats.commande-form', [
            'bc' => $bc, 'fournisseur' => $fournisseur,
            'articles' => Article::where('actif', true)->orderBy('nom')->get(['id', 'nom', 'reference', 'unite', 'cmp']),
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get(['id', 'nom']),
        ]);
    }

    /** GET /achats/commandes/nouvelle */
    public function nouvelle(Request $r)
    {
        return $this->formulaire(null, $r);
    }

    /** GET /achats/commandes/{commande}/modifier */
    public function modifier(Request $r, BonCommande $commande)
    {
        abort_unless($commande->modifiable(), 403, 'Seul un brouillon se modifie.');

        return $this->formulaire($commande->load('lignes'), $r);
    }

    private function valider(Request $r): array
    {
        $d = $r->validate([
            'tiers_id' => ['required', Rule::exists('tiers', 'id')->where('type', 'fournisseur')], 'date' => 'required|date',
            'livraison_prevue' => 'nullable|date|after_or_equal:date', 'devise' => 'required|in:USD,CDF',
            'projet_id' => 'nullable|exists:projets,id', 'notes' => 'nullable|string|max:3000', 'lignes' => 'array',
        ], ['tiers_id.exists' => 'Choisissez un fournisseur.']);
        unset($d['lignes']);

        return $d;
    }

    /** Enregistre une commande (brouillon, ou envoyée tout de suite). POST /achats/commandes */
    public function store(Request $r)
    {
        $d = $this->valider($r);
        $lignes = Achats::lignes($r->input('lignes', []));
        if (! $lignes) {
            return back()->withInput()->withErrors(['lignes' => 'Ajoutez au moins une ligne à la commande.']);
        }
        $bc = \DB::transaction(function () use ($d, $lignes, $r) {
            $bc = BonCommande::create($d + ['numero' => Erp::numero('BC'), 'user_id' => $r->user()->id, 'statut' => $r->boolean('commander') ? 'Commandé' : 'Brouillon']);
            Achats::enregistrerLignes($bc, $lignes);

            return $bc;
        });
        Erp::journal('Nouveau bon de commande', 'bon_commande', $bc->id, "{$bc->numero} · ".Erp::fmt($bc->total, $bc->devise));

        return redirect("/achats/commandes/{$bc->id}")->with('ok', "Bon de commande {$bc->numero} ".($bc->statut === 'Commandé' ? 'enregistré comme commandé.' : 'enregistré en brouillon.'));
    }

    /** Modifie un brouillon. POST /achats/commandes/{commande} */
    public function update(Request $r, BonCommande $commande)
    {
        abort_unless($commande->modifiable(), 403, 'Seul un brouillon se modifie.');
        $d = $this->valider($r);
        $lignes = Achats::lignes($r->input('lignes', []));
        if (! $lignes) {
            return back()->withInput()->withErrors(['lignes' => 'Ajoutez au moins une ligne à la commande.']);
        }
        \DB::transaction(function () use ($commande, $d, $lignes, $r) {
            $commande->update($d + ($r->boolean('commander') ? ['statut' => 'Commandé'] : []));
            Achats::enregistrerLignes($commande, $lignes);
        });
        Erp::journal('Modification de bon de commande', 'bon_commande', $commande->id, $commande->numero);

        return redirect("/achats/commandes/{$commande->id}")->with('ok', 'Commande enregistrée.');
    }

    /** Fiche d'une commande : lignes, réceptions, factures, rapprochement. GET /achats/commandes/{commande} */
    public function show(BonCommande $commande)
    {
        $commande->load(['tiers', 'projet', 'auteur', 'lignes.article', 'receptions.lignes.ligne', 'receptions.auteur', 'factures.dette']);

        return view('achats.commande', ['bc' => $commande, 'attendu' => Achats::attendu($commande)]);
    }

    /** Passe la commande (brouillon → commandé) ou l'annule. POST /achats/commandes/{commande}/statut */
    public function statut(Request $r, BonCommande $commande)
    {
        $action = $r->validate(['action' => 'required|in:commander,annuler'])['action'];
        if ($action === 'commander') {
            abort_unless($commande->statut === 'Brouillon', 422, 'Cette commande est déjà passée.');
            $commande->update(['statut' => 'Commandé']);
        } else {
            abort_if($commande->lignes()->where('quantite_recue', '>', 0)->exists() || $commande->statut === 'Annulé', 422, 'Une commande déjà (partiellement) reçue ne peut pas être annulée.');
            $commande->update(['statut' => 'Annulé']);
        }
        Erp::journal($action === 'commander' ? 'Commande passée' : 'Commande annulée', 'bon_commande', $commande->id, $commande->numero);

        return back()->with('ok', $action === 'commander' ? 'Commande passée : elle attend la livraison.' : 'Commande annulée.');
    }

    /** Enregistre une réception de marchandise. POST /achats/commandes/{commande}/receptions */
    public function receptionner(Request $r, BonCommande $commande)
    {
        $d = $r->validate(['date' => 'required|date|before_or_equal:today', 'reference' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:2000', 'quantites' => 'required|array']);
        $quantites = $d['quantites'];
        unset($d['quantites']);
        Achats::receptionner($commande, $quantites, $d);
        $commande->refresh();

        return back()->with('ok', $commande->statut === 'Reçu' ? 'Réception enregistrée : la commande est entièrement reçue.' : 'Réception partielle enregistrée.');
    }

    /** Bon de commande à envoyer au fournisseur. GET /achats/commandes/{commande}/pdf */
    public function pdf(BonCommande $commande)
    {
        $commande->load(['tiers', 'lignes', 'projet']);
        $pdf = Pdf::loadView('pdf.bon-commande', ['bc' => $commande])->setPaper('a4')->output();

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="bon-commande-'.$commande->numero.'.pdf"']);
    }

    // --- Factures fournisseur ---

    /** GET /achats/factures */
    public function factures(Request $r)
    {
        $vue = in_array($r->query('vue'), ['À payer', 'Payées', 'Annulées', 'Toutes'], true) ? $r->query('vue') : 'À payer';
        $factures = FactureFournisseur::with(['tiers', 'commande', 'dette'])
            ->when($vue === 'À payer', fn ($w) => $w->where('annulee', false)->whereHas('dette', fn ($d) => $d->where('payee', false)))
            ->when($vue === 'Payées', fn ($w) => $w->where('annulee', false)->whereHas('dette', fn ($d) => $d->where('payee', true)))
            ->when($vue === 'Annulées', fn ($w) => $w->where('annulee', true))
            ->orderBy($vue === 'À payer' ? 'echeance' : 'date', $vue === 'À payer' ? 'asc' : 'desc')->paginate(30)->withQueryString();

        return view('achats.factures', ['factures' => $factures, 'vue' => $vue]);
    }

    /** GET /achats/factures/nouvelle (?commande= pour pré-remplir) */
    public function nouvelleFacture(Request $r)
    {
        $bc = $r->query('commande') ? BonCommande::with('tiers')->find($r->query('commande')) : null;
        $fournisseur = $bc?->tiers ?? ($r->query('fournisseur') ? Tiers::where('type', 'fournisseur')->find($r->query('fournisseur')) : null);

        return view('achats.facture-form', [
            'bc' => $bc, 'fournisseur' => $fournisseur, 'attendu' => $bc ? Achats::attendu($bc) : null,
            'commandes' => BonCommande::with('tiers')->whereIn('statut', [...BonCommande::A_RECEVOIR, 'Reçu'])->orderByDesc('date')->limit(200)->get(),
        ]);
    }

    /** Enregistre la facture fournisseur et crée la dette à payer. POST /achats/factures */
    public function storeFacture(Request $r)
    {
        $r->merge(['montant' => Erp::nombre($r->input('montant'))]);
        $d = $r->validate([
            'tiers_id' => ['required', Rule::exists('tiers', 'id')->where('type', 'fournisseur')], 'bon_commande_id' => 'nullable|exists:bons_commande,id',
            'numero_fournisseur' => 'required|string|max:100', 'date' => 'required|date', 'echeance' => 'required|date|after_or_equal:date',
            'devise' => 'required|in:USD,CDF', 'montant' => 'required|numeric|gt:0', 'libelle' => 'nullable|string|max:250', 'motif_ecart' => 'nullable|string|max:500',
        ], ['tiers_id.exists' => 'Choisissez un fournisseur.', 'montant.gt' => 'Indiquez le montant de la facture.']);

        if (FactureFournisseur::where('tiers_id', $d['tiers_id'])->where('numero_fournisseur', $d['numero_fournisseur'])->where('annulee', false)->exists()) {
            return back()->withInput()->withErrors(['numero_fournisseur' => 'Cette facture de ce fournisseur est déjà enregistrée.']);
        }
        if (! empty($d['bon_commande_id'])) {
            $bc = BonCommande::findOrFail($d['bon_commande_id']);
            if ($bc->tiers_id != $d['tiers_id']) {
                return back()->withInput()->withErrors(['bon_commande_id' => "Cette commande a été passée chez {$bc->tiers->nom}, pas chez ce fournisseur."]);
            }
            if ($bc->statut === 'Annulé' || $bc->devise !== $d['devise']) {
                return back()->withInput()->withErrors(['bon_commande_id' => $bc->statut === 'Annulé' ? 'Cette commande est annulée.' : "La commande est en {$bc->devise} : saisissez la facture dans la même devise."]);
            }
            // Rapprochement : facture ≠ ce qui a été reçu (ou commandé) → motif obligatoire
            if (($ecart = Achats::ecart($bc, $d['montant'])) !== null && trim($d['motif_ecart'] ?? '') === '') {
                return back()->withInput()->withErrors(['motif_ecart' => 'La facture '.($ecart > 0 ? 'dépasse de '.Erp::fmt($ecart, $bc->devise).' le montant attendu' : 'est inférieure de '.Erp::fmt(-$ecart, $bc->devise).' au montant attendu')
                    .' (attendu : '.Erp::fmt(Achats::attendu($bc), $bc->devise).'). Précisez le motif de l\'écart ou corrigez le montant.']);
            }
        } else {
            $d['motif_ecart'] = null;
        }
        $f = Achats::facturer($d);

        return redirect($f->bon_commande_id ? "/achats/commandes/{$f->bon_commande_id}" : '/achats/factures')
            ->with('ok', "Facture {$f->numero_fournisseur} enregistrée : elle apparaît dans l'échéancier, à payer avant le {$f->echeance->format('d/m/Y')}.");
    }

    /** POST /achats/factures/{facture}/annuler */
    public function annulerFacture(FactureFournisseur $facture)
    {
        Achats::annuler($facture);

        return back()->with('ok', 'Facture fournisseur annulée et retirée de l\'échéancier.');
    }

    // --- Fournisseurs ---

    /** GET /achats/fournisseurs */
    public function fournisseurs(Request $r)
    {
        $fournisseurs = Tiers::where('type', 'fournisseur')
            ->when($r->query('q'), fn ($w, $q) => $w->where(fn ($x) => $x->where('nom', 'like', "%$q%")->orWhere('contact', 'like', "%$q%")->orWhere('secteur', 'like', "%$q%")))
            ->orderBy('nom')->paginate(30)->withQueryString();
        $ids = $fournisseurs->pluck('id');
        $encours = BonCommande::whereIn('tiers_id', $ids)->whereIn('statut', BonCommande::A_RECEVOIR)->selectRaw('tiers_id, count(*) n')->groupBy('tiers_id')->pluck('n', 'tiers_id');
        $dettes = Dette::whereIn('tiers_id', $ids)->where('payee', false)->get()->groupBy('tiers_id');

        return view('achats.fournisseurs', ['fournisseurs' => $fournisseurs, 'encours' => $encours, 'dettes' => $dettes]);
    }

    private static function reglesFournisseur(): array
    {
        return ['nom' => 'required|string|max:190', 'contact' => 'nullable|string|max:190', 'telephone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:190', 'adresse' => 'nullable|string|max:250', 'secteur' => 'nullable|string|max:190'];
    }

    /** POST /achats/fournisseurs */
    public function creerFournisseur(Request $r)
    {
        $d = $r->validate(self::reglesFournisseur());
        if (Tiers::where('type', 'fournisseur')->where('nom', $d['nom'])->exists()) {
            return back()->withInput()->withErrors(['nom' => 'Un fournisseur porte déjà ce nom.']);
        }
        $t = Tiers::create($d + ['type' => 'fournisseur']);
        Erp::journal('Nouveau fournisseur', 'tiers', $t->id, $t->nom);

        return redirect("/achats/fournisseurs/{$t->id}")->with('ok', "Fournisseur {$t->nom} créé.");
    }

    /** Fiche fournisseur : coordonnées, commandes, factures, dettes. GET /achats/fournisseurs/{fournisseur} */
    public function fournisseur(Tiers $fournisseur)
    {
        abort_unless($fournisseur->type === 'fournisseur', 404);

        return view('achats.fournisseur', [
            't' => $fournisseur,
            'commandes' => BonCommande::where('tiers_id', $fournisseur->id)->orderByDesc('date')->orderByDesc('id')->limit(50)->get(),
            'factures' => FactureFournisseur::with(['dette', 'commande'])->where('tiers_id', $fournisseur->id)->orderByDesc('date')->limit(50)->get(),
            'dettes' => Dette::where('tiers_id', $fournisseur->id)->where('payee', false)->get()->groupBy('devise')->map(fn ($d) => $d->sum('montant')),
        ]);
    }

    /** POST /achats/fournisseurs/{fournisseur} */
    public function modifierFournisseur(Request $r, Tiers $fournisseur)
    {
        abort_unless($fournisseur->type === 'fournisseur', 404);
        $fournisseur->update($r->validate(self::reglesFournisseur()));
        Erp::journal('Modification de fournisseur', 'tiers', $fournisseur->id, $fournisseur->nom);

        return back()->with('ok', 'Fournisseur enregistré.');
    }
}
