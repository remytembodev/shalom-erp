<?php

namespace App\Http\Controllers;

use App\Models\Compte;
use App\Models\ContratMaintenance;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Intervention;
use App\Models\Jalon;
use App\Models\Operation;
use App\Models\Projet;
use App\Models\Tiers;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Vente;
use Illuminate\Http\Request;

/** Factures clients et encaissements. */
class FactureController extends Controller
{
    /**
     * Liste des factures, filtrable par statut (payée, en retard…).
     * GET /factures
     */
    public function index(Request $r)
    {
        $factures = Facture::with('tiers')->orderByDesc('id')->get()
            ->when($r->filled('statut'), fn ($c) => $c->filter(fn ($f) => $f->statut() === $r->statut));

        return view('tresorerie.factures', ['factures' => $factures]);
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
        $facture->load(['lignes', 'tiers', 'projet']);

        return view('tresorerie.facture', ['f' => $facture, 'paiements' => $facture->paiements()->with('compte')->orderBy('date')->get(), 'comptes' => Compte::orderBy('nom')->get()]);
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
     * Annule une facture sans paiement et libère le jalon associé.
     * POST /factures/{facture}/annuler
     */
    public function annuler(Facture $facture)
    {
        abort_if($facture->paye() > 0, 422, 'Annulez d\'abord les paiements reçus sur cette facture.');
        $facture->update(['annulee' => true]);
        Jalon::where('facture_id', $facture->id)->update(['facture_id' => null]);
        Erp::journal('Annulation de facture', 'facture', $facture->id, $facture->numero);

        return back()->with('ok', 'Facture annulée.');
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
