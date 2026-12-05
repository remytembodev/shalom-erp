<?php

namespace App\Http\Controllers;

use App\Models\Avoir;
use App\Models\Compte;
use App\Models\ContratMaintenance;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Intervention;
use App\Models\Jalon;
use App\Models\Operation;
use App\Models\Projet;
use App\Models\Tiers;
use App\Support\Avoirs;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Vente;
use Illuminate\Http\Request;

/** Factures clients et encaissements. */
class FactureController extends Controller
{
    /** Vues de la liste des factures (onglets), dans l'ordre d'affichage. */
    public const VUES = ['Toutes', 'Impayée', 'Partielle', 'En retard', 'Payée', 'Soldée par avoir', 'Annulée'];

    /** Factures filtrées par la recherche et les filtres de l'écran (sans le statut). */
    private function filtre(Request $r)
    {
        return Facture::query()
            ->when($r->filled('q'), function ($q) use ($r) {
                $comme = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($r->q)).'%';
                $q->where(fn ($w) => $w->where('numero', 'like', $comme)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $comme)));
            })
            ->when($r->filled('client'), fn ($q) => $q->where('tiers_id', $r->integer('client')))
            ->when(in_array($r->devise, ['USD', 'CDF'], true), fn ($q) => $q->where('devise', $r->devise))
            ->when($r->date('du'), fn ($q, $du) => $q->whereDate('date', '>=', $du))
            ->when($r->date('au'), fn ($q, $au) => $q->whereDate('date', '<=', $au));
    }

    /**
     * Liste des factures : recherche (numéro, client), filtres client / devise / période, onglets par statut,
     * totaux par devise de la sélection, pagination et export CSV. Tout est filtré et totalisé en base.
     * GET /factures
     */
    public function index(Request $r)
    {
        $vue = in_array($r->statut, self::VUES, true) ? $r->statut : 'Toutes';
        $requete = fn () => $this->filtre($r)->auStatut($vue === 'Toutes' ? null : $vue);

        if ($r->query('format') === 'csv') {
            $factures = $requete()->with('tiers')->orderBy('date')->orderBy('id')->get();

            return response()->streamDownload(function () use ($factures) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\u{FEFF}");
                fputcsv($f, ['Numéro', 'Date', 'Échéance', 'Client', 'Devise', 'Total TTC', 'Avoirs', 'Encaissé', 'Reste', 'Statut', 'En retard'], ';');
                $n = fn ($v) => number_format($v, 2, ',', '');
                foreach ($factures as $x) {
                    fputcsv($f, [$x->numero, $x->date->format('d/m/Y'), $x->echeance->format('d/m/Y'), $x->tiers?->nom, $x->devise,
                        $n($x->total), $n($x->montant_avoirs), $n($x->paye()), $n($x->reste()), $x->statut(), $x->enRetard() ? 'Oui' : ''], ';');
                }
                fclose($f);
            }, 'factures.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        // Nombre de factures par onglet, avec la recherche et les filtres en cours
        $compteurs = collect(self::VUES)->mapWithKeys(fn ($v) => [$v => $this->filtre($r)->auStatut($v === 'Toutes' ? null : $v)->count()]);

        // Totaux de la sélection par devise (les factures annulées ne comptent pas)
        $reste = 'total - montant_avoirs - montant_paye';
        $totaux = $requete()->where('annulee', false)->groupBy('devise')->orderBy('devise')
            ->selectRaw("devise, COUNT(*) AS nombre, SUM(total - montant_avoirs) AS facture, SUM(montant_paye) AS encaisse,
                SUM(CASE WHEN $reste > 0 THEN $reste ELSE 0 END) AS reste")
            ->get();

        return view('tresorerie.factures', [
            'factures' => $requete()->with('tiers')->orderByDesc('date')->orderByDesc('id')->paginate(40)->withQueryString(),
            'vue' => $vue, 'compteurs' => $compteurs, 'totaux' => $totaux,
            'clients' => Tiers::whereIn('id', Facture::select('tiers_id'))->orderBy('nom')->get(['id', 'nom']),
        ]);
    }

    /** Facture préremplie depuis un devis accepté ou un jalon de projet, ou facture libre. */
    public function create(Request $r)
    {
        $pre = ['tiers_id' => null, 'devise' => 'USD', 'taxe_pct' => 0, 'projet_id' => null, 'devis_id' => null, 'jalon_id' => null,
            'intervention_id' => null, 'contrat_id' => null, 'periode_debut' => null, 'periode_fin' => null, 'lignes' => []];
        if ($r->filled('jalon')) {
            $j = Jalon::with('projet')->findOrFail($r->jalon);
            abort_if($j->facture_id, 422, 'Ce jalon est déjà facturé.');
            $pre = array_merge($pre, ['tiers_id' => $j->projet->tiers_id, 'devise' => $j->projet->devise, 'projet_id' => $j->projet_id, 'jalon_id' => $j->id,
                'lignes' => [['designation' => "{$j->projet->nom} — {$j->nom}", 'quantite' => 1, 'prix' => $j->montant]]]);
        } elseif ($r->filled('intervention')) {
            // Dépannage hors contrat et hors garantie : prix à compléter
            $i = Intervention::with(['tiers', 'equipement'])->findOrFail($r->intervention);
            abort_unless($i->facturable(), 422, "Cette intervention n'est pas à facturer (couverte, non terminée ou déjà facturée).");
            $pre = array_merge($pre, ['tiers_id' => $i->tiers_id, 'intervention_id' => $i->id, 'lignes' => [
                ['designation' => "Intervention {$i->numero} · {$i->titre}".($i->equipement ? ' ('.$i->equipement->libelle().')' : ''), 'quantite' => 1, 'prix' => 0],
            ]]);
        } elseif ($r->filled('contrat')) {
            // Contrat de maintenance : la période qui suit la dernière facturée, au montant du contrat
            $c = ContratMaintenance::findOrFail($r->contrat);
            [$debut, $fin] = $c->prochainePeriode();
            $pre = array_merge($pre, ['tiers_id' => $c->tiers_id, 'devise' => $c->devise, 'contrat_id' => $c->id,
                'periode_debut' => $debut->toDateString(), 'periode_fin' => $fin->toDateString(), 'lignes' => [
                    ['designation' => "Contrat de maintenance {$c->reference} · {$c->objet} · du {$debut->format('d/m/Y')} au {$fin->format('d/m/Y')}", 'quantite' => 1, 'prix' => $c->montant],
                ]]);
        } elseif ($r->filled('devis')) {
            $d = Devis::with('lignes')->findOrFail($r->devis);
            $coef = 1 - $d->remise_pct / 100;
            $pre = array_merge($pre, ['tiers_id' => $d->tiers_id, 'devise' => $d->devise, 'taxe_pct' => $d->taxe_pct, 'devis_id' => $d->id,
                'projet_id' => Projet::where('devis_id', $d->id)->value('id'),
                'lignes' => $d->lignes->map(fn ($l) => ['designation' => $l->designation, 'quantite' => $l->quantite, 'prix' => round($l->prix * $coef, 2)])->all()]);
        }

        return view('tresorerie.facture-form', ['pre' => $pre, 'clients' => Tiers::whereIn('type', ['client', 'prospect'])->orderBy('nom')->get()]);
    }

    /**
     * Crée une facture et ses lignes (éventuellement pour un jalon de projet).
     * POST /factures
     */
    public function store(Request $r)
    {
        $d = $r->validate([
            'tiers_id' => 'required|exists:tiers,id', 'devise' => 'required|in:USD,CDF', 'taxe_pct' => 'nullable|numeric|min:0|max:100',
            'date' => 'required|date', 'echeance' => 'required|date|after_or_equal:date', 'projet_id' => 'nullable|exists:projets,id',
            'devis_id' => 'nullable|exists:devis,id', 'jalon_id' => 'nullable|exists:jalons,id',
            'intervention_id' => 'nullable|exists:interventions,id', 'contrat_id' => 'nullable|exists:contrats_maintenance,id',
            'periode_debut' => 'nullable|required_with:contrat_id|date', 'periode_fin' => 'nullable|required_with:contrat_id|date|after_or_equal:periode_debut',
        ], ['periode_debut.required_with' => 'Indiquez la période facturée du contrat.', 'periode_fin.required_with' => 'Indiquez la période facturée du contrat.']);
        if (empty($d['contrat_id'])) {
            unset($d['periode_debut'], $d['periode_fin']);
        } elseif ($autre = Facture::where('contrat_id', $d['contrat_id'])->where('annulee', false)
            ->where('periode_debut', '<=', $d['periode_fin'])->where('periode_fin', '>=', $d['periode_debut'])->first()) {
            // Une période de contrat ne se facture qu'une fois
            return back()->withInput()->withErrors(['periode_debut' => "Cette période est déjà facturée (facture {$autre->numero}, du {$autre->periode_debut->format('d/m/Y')} au {$autre->periode_fin->format('d/m/Y')})."]);
        }
        if (! empty($d['intervention_id']) && ! Intervention::find($d['intervention_id'])->facturable()) {
            return back()->withErrors(['lignes' => 'Cette intervention est déjà facturée ou ne doit pas l\'être.']);
        }
        $lignes = collect($r->input('lignes', []))->filter(fn ($l) => trim($l['designation'] ?? '') !== '')
            ->map(fn ($l) => ['designation' => mb_substr(trim($l['designation']), 0, 250), 'quantite' => Erp::nombre($l['quantite'] ?? 1, 'lignes', false) ?: 1, 'prix' => max(Erp::nombre($l['prix'] ?? 0, 'lignes'), 0)])->values()->all();
        if (! $lignes) {
            return back()->withInput()->withErrors(['lignes' => 'Ajoutez au moins une ligne à la facture.']);
        }
        if (! empty($d['jalon_id']) && Jalon::find($d['jalon_id'])->facture_id) {
            return back()->withErrors(['lignes' => 'Ce jalon est déjà facturé.']);
        }
        $d['taxe_pct'] ??= 0;
        Tiers::whereKey($d['tiers_id'])->where('type', 'prospect')->update(['type' => 'client']);
        $f = Vente::facturer($d, $lignes);

        return redirect("/factures/{$f->id}")->with('ok', "Facture {$f->numero} créée.");
    }

    /**
     * Fiche d'une facture : lignes, paiements reçus, reste à encaisser.
     * GET /factures/{facture}
     */
    public function show(Facture $facture)
    {
        $facture->load(['lignes', 'tiers', 'projet', 'avoirs.user']);

        return view('tresorerie.facture', ['f' => $facture, 'paiements' => $facture->paiements()->with('compte')->orderBy('date')->orderBy('id')->get(), 'comptes' => Compte::orderBy('nom')->get()]);
    }

    /**
     * Enregistre un encaissement sur la facture (crée l'opération de trésorerie et le reçu).
     * POST /factures/{facture}/paiements
     */
    public function paiement(Request $r, Facture $facture)
    {
        abort_if($facture->annulee, 422, 'Facture annulée.');
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id', 'montant' => 'required', 'date' => 'required|date|before_or_equal:today',
            'mode' => 'nullable|in:'.implode(',', Operation::MODES)]);
        $op = Caisse::payerFacture($facture, Compte::find($d['compte_id']), Erp::nombre($d['montant']), $d['date'], $d['mode'] ?? null);

        return redirect("/factures/{$facture->id}")->with('ok', 'Paiement enregistré.')->with('recu', $op->id);
    }

    /**
     * Annule une facture sans paiement et libère le jalon associé. Le motif est obligatoire :
     * il est conservé sur la facture et au journal (une facture numérotée ne disparaît jamais).
     * POST /factures/{facture}/annuler
     */
    public function annuler(Request $r, Facture $facture)
    {
        $d = $r->validate(['motif' => 'required|string|min:3|max:250'], ['motif.required' => 'Indiquez le motif de l\'annulation.']);
        if ($facture->annulee) {
            return back()->withErrors(['motif' => 'Cette facture est déjà annulée.']);
        }
        if ($facture->paye() > 0.005) {
            return back()->withErrors(['motif' => 'Des paiements ont été reçus sur cette facture : annulez-les d\'abord, ou émettez un avoir.']);
        }
        $facture->update(['annulee' => true, 'motif_annulation' => $d['motif']]);
        Jalon::where('facture_id', $facture->id)->update(['facture_id' => null]);
        Erp::journal('Annulation de facture', 'facture', $facture->id, "{$facture->numero} — {$d['motif']}");

        return back()->with('ok', 'Facture annulée.');
    }

    /**
     * Émet un avoir qui réduit la facture (remise après coup, prestation non rendue, erreur de prix).
     * POST /factures/{facture}/avoirs
     */
    public function avoir(Request $r, Facture $facture)
    {
        $d = $r->validate(['montant' => 'required', 'motif' => 'required|string|min:3|max:250', 'date' => 'required|date|before_or_equal:today'],
            ['motif.required' => 'Indiquez le motif de l\'avoir : il figure sur le document remis au client.']);
        $avoir = Avoirs::emettre($facture, Erp::nombre($d['montant']), $d['motif'], $d['date']);
        $message = "Avoir {$avoir->numero} émis.";
        if (($trop = $facture->fresh()->tropPercu()) > 0) {
            $message .= ' Le client a payé '.Erp::fmt($trop, $facture->devise).' de trop : vous pouvez le rembourser depuis cette page.';
        }

        return redirect("/factures/{$facture->id}")->with('ok', $message)->with('avoir', $avoir->id);
    }

    /**
     * Rembourse au client le trop-perçu (après un avoir sur une facture déjà payée).
     * POST /factures/{facture}/remboursements
     */
    public function rembourser(Request $r, Facture $facture)
    {
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id', 'montant' => 'required', 'date' => 'required|date|before_or_equal:today',
            'mode' => 'nullable|in:'.implode(',', Operation::MODES)]);
        Avoirs::rembourser($facture, Compte::find($d['compte_id']), Erp::nombre($d['montant']), $d['date'], $d['mode'] ?? null);

        return redirect("/factures/{$facture->id}")->with('ok', 'Remboursement enregistré en sortie de caisse.');
    }

    /**
     * Annule un avoir (administrateur, motif obligatoire) : la facture redevient due d'autant.
     * POST /avoirs/{avoir}/annuler
     */
    public function annulerAvoir(Request $r, Avoir $avoir)
    {
        $d = $r->validate(['motif' => 'required|string|min:3|max:250'], ['motif.required' => 'Indiquez le motif de l\'annulation.']);
        Avoirs::annuler($avoir, $d['motif']);

        return back()->with('ok', "Avoir {$avoir->numero} annulé.");
    }

    /**
     * Reçu d'un paiement (version écran).
     * GET /recus/{operation}
     */
    public function recu(Operation $operation)
    {
        abort_unless($operation->facture_id, 404);
        $operation->load(['facture.tiers', 'compte', 'user']);

        return view('tresorerie.recu', ['op' => $operation, 'f' => $operation->facture]);
    }
}
