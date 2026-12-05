<?php

namespace App\Http\Controllers;

use App\Models\Devis;
use App\Models\Opportunite;
use App\Models\Service;
use App\Support\Erp;
use App\Support\Vente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Devis commerciaux rattachés à une opportunité. */
class DevisController extends Controller
{
    /**
     * Formulaire de devis à partir d'une opportunité.
     * GET /devis/nouveau
     */
    public function create(Request $r)
    {
        $o = Opportunite::with('tiers')->findOrFail($r->query('opportunite'));
        abort_unless($o->tiers->modifiablePar($r->user()), 403);

        return view('prospects.devis-form', ['o' => $o, 'services' => Service::orderBy('nom')->get()]);
    }

    /**
     * Enregistre un devis et ses lignes (numéro attribué automatiquement).
     * POST /devis
     */
    public function store(Request $r)
    {
        $o = Opportunite::with('tiers')->findOrFail($r->input('opportunite_id'));
        abort_unless($o->tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['devise' => 'required|in:USD,CDF', 'remise_pct' => 'nullable|numeric|min:0|max:100', 'taxe_pct' => 'nullable|numeric|min:0|max:100', 'lignes' => 'array']);
        $services = Service::all()->keyBy('id');
        $lignes = [];
        foreach ($r->input('lignes', []) as $l) {
            $s = $services[$l['service_id'] ?? null] ?? null;
            $designation = trim($l['designation'] ?? '') ?: $s?->nom;
            if (! $designation) {
                continue;
            }
            $prix = ($l['prix'] ?? '') !== '' ? Erp::nombre($l['prix'], 'lignes') : ($s ? Erp::convertir($s->prix, $s->devise, $d['devise']) : 0);
            $lignes[] = ['designation' => mb_substr($designation, 0, 250), 'quantite' => max(Erp::nombre($l['quantite'] ?? 1, 'lignes', false) ?: 1, 0), 'prix' => max($prix, 0)];
        }
        if (! $lignes) {
            return back()->withErrors(['lignes' => 'Ajoutez au moins une ligne au devis.'])->withInput();
        }
        $devis = DB::transaction(function () use ($o, $d, $lignes) {
            $devis = Devis::create(['numero' => Erp::numero('D'), 'opportunite_id' => $o->id, 'tiers_id' => $o->tiers_id, 'date' => today(),
                'devise' => $d['devise'], 'remise_pct' => $d['remise_pct'] ?? 0, 'taxe_pct' => $d['taxe_pct'] ?? 0]);
            $devis->lignes()->createMany($lignes);
            $devis->update(['total' => Vente::totalDevis($devis->load('lignes'))]);

            return $devis;
        });
        Erp::journal('Création de devis', 'devis', $devis->id, $devis->numero);

        return redirect("/devis/{$devis->id}")->with('ok', 'Devis créé.');
    }

    /**
     * Fiche d'un devis (téléchargement PDF, envoi par e-mail).
     * GET /devis/{devis}
     */
    public function show(Request $r, Devis $devis)
    {
        abort_unless($devis->tiers->visiblePar($r->user()), 403);
        $devis->load(['lignes', 'tiers', 'opportunite']);

        return view('prospects.devis', ['d' => $devis, 'modifiable' => $devis->tiers->modifiablePar($r->user())]);
    }

    /**
     * Change le statut d'un devis (envoyé, accepté, refusé…).
     * POST /devis/{devis}/statut
     */
    public function statut(Request $r, Devis $devis)
    {
        abort_unless($devis->tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['statut' => 'required|in:'.implode(',', Devis::STATUTS)]);
        $devis->update($d);
        $o = $devis->opportunite;
        if ($o && $d['statut'] === 'Envoyé' && in_array($o->etape, ['Nouveau', 'Contacté', 'Besoin qualifié'])) {
            $o->update(['etape' => 'Devis envoyé']);
        }
        if ($o && $d['statut'] === 'Accepté' && $o->ouverte()) {
            $o->update(['montant' => $devis->total, 'devise' => $devis->devise]);
        }
        Erp::journal('Statut de devis', 'devis', $devis->id, $devis->numero.' : '.$d['statut']);

        return back()->with('ok', 'Statut du devis mis à jour.');
    }
}
