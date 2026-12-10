<?php

namespace App\Http\Controllers;

use App\Models\Devis;
use App\Models\Opportunite;
use App\Models\Service;
use App\Support\Erp;
use App\Support\Vente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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
        Gate::authorize('update', $o->tiers);

        return view('prospects.devis-form', ['o' => $o, 'services' => Service::orderBy('nom')->get()]);
    }

    /**
     * Enregistre un devis et ses lignes (numéro attribué automatiquement).
     * POST /devis
     */
    public function store(Request $r)
    {
        $o = Opportunite::with('tiers')->findOrFail($r->input('opportunite_id'));
        Gate::authorize('update', $o->tiers);
        $d = $r->validate(['devise' => 'required|in:USD,CDF', 'remise_pct' => 'nullable|numeric|min:0|max:100', 'taxe_pct' => 'nullable|numeric|min:0|max:100', 'lignes' => 'array',
            'valide_jusqu' => 'nullable|date|after_or_equal:today']);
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
                'valide_jusqu' => $d['valide_jusqu'] ?? today()->addDays((int) Erp::param('validite_devis_jours'))->toDateString(),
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
        Gate::authorize('view', $devis->tiers);
        $devis->load(['lignes', 'tiers', 'opportunite']);

        return view('prospects.devis', ['d' => $devis, 'modifiable' => $devis->tiers->modifiablePar($r->user())]);
    }

    /**
     * Prolonge (ou avance) la date de validité d'un devis, tracé au journal.
     * POST /devis/{devis}/validite
     */
    public function validite(Request $r, Devis $devis)
    {
        Gate::authorize('update', $devis->tiers);
        $d = $r->validate(['valide_jusqu' => 'required|date|after_or_equal:today']);
        $avant = $devis->valide_jusqu?->format('d/m/Y') ?? '—';
        $devis->update($d);
        Erp::journal('Validité de devis', 'devis', $devis->id, "{$devis->numero} : {$avant} → ".$devis->valide_jusqu->format('d/m/Y'));

        return back()->with('ok', 'Validité du devis mise à jour.');
    }

    /**
     * Change le statut d'un devis (envoyé, accepté, refusé…).
     * POST /devis/{devis}/statut
     */
    public function statut(Request $r, Devis $devis)
    {
        Gate::authorize('update', $devis->tiers);
        $d = $r->validate(['statut' => 'required|in:'.implode(',', Devis::STATUTS)]);
        // Un devis périmé n'engage plus l'entreprise à ce prix : on prolonge d'abord sa validité (ou on refait un devis)
        if ($d['statut'] === 'Accepté' && $devis->expire()) {
            return back()->withErrors(['statut' => "Ce devis n'est plus valable depuis le ".$devis->valide_jusqu->format('d/m/Y')
                .' : vérifiez que les prix tiennent toujours, prolongez sa validité, puis marquez-le accepté.']);
        }
        // Le devis et son opportunité changent ensemble ou pas du tout
        DB::transaction(function () use ($devis, $d) {
            $devis->update($d);
            $o = $devis->opportunite;
            if ($o && $d['statut'] === 'Envoyé' && in_array($o->etape, ['Nouveau', 'Contacté', 'Besoin qualifié'])) {
                $o->update(['etape' => 'Devis envoyé']);
            }
            if ($o && $d['statut'] === 'Accepté' && $o->ouverte()) {
                $o->update(['montant' => $devis->total, 'devise' => $devis->devise]);
            }
        });
        Erp::journal('Statut de devis', 'devis', $devis->id, $devis->numero.' : '.$d['statut']);

        return back()->with('ok', 'Statut du devis mis à jour.');
    }
}
