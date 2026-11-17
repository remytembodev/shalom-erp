<?php

namespace App\Http\Controllers;

use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Erp;
use App\Support\Vente;
use Illuminate\Http\Request;

/** Opportunités commerciales et pipeline. */
class OpportuniteController extends Controller
{
    /**
     * Pipeline commercial en colonnes par étape (25 cartes par colonne), glisser-déposer pour changer d'étape.
     * GET /pipeline
     */
    public function pipeline(Request $r)
    {
        $opps = Opportunite::with(['tiers', 'commercial'])->whereIn('tiers_id', Tiers::visibles($r->user())->select('id'))
            ->when($r->filled('commercial'), fn ($q) => $q->where('commercial_id', $r->commercial))
            ->where(fn ($q) => $q->whereNotIn('etape', ['Gagné', 'Perdu'])->orWhere('clos_le', '>=', today()->subDays(60)))
            ->orderBy('date_prevue')->get();

        return view('prospects.pipeline', [
            'colonnes' => collect(Opportunite::ETAPES)->mapWithKeys(fn ($e) => [$e => $opps->where('etape', $e)]),
            'commerciaux' => User::whereIn('role', ['commercial', 'direction', 'admin'])->orderBy('name')->get(),
        ]);
    }

    /** Valide les champs d'une opportunité. */
    private function donnees(Request $r): array
    {
        $d = $r->validate([
            'titre' => 'required|string|max:190', 'service' => 'nullable|string|max:250', 'montant' => 'required',
            'devise' => 'required|in:USD,CDF', 'probabilite' => 'required|integer|min:0|max:100', 'date_prevue' => 'nullable|date',
        ]);
        $d['montant'] = Erp::nombre($d['montant']);

        return $d;
    }

    /**
     * Crée une opportunité sur une fiche client ou prospect.
     * POST /opportunites
     */
    public function store(Request $r)
    {
        $tiers = Tiers::findOrFail($r->input('tiers_id'));
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $o = Opportunite::create($this->donnees($r) + ['tiers_id' => $tiers->id, 'commercial_id' => $tiers->commercial_id ?: $r->user()->id]);
        Erp::journal('Création d\'opportunité', 'opportunite', $o->id, $o->titre);

        return redirect("/opportunites/{$o->id}")->with('ok', 'Opportunité créée.');
    }

    /**
     * Fiche d'une opportunité et de ses devis.
     * GET /opportunites/{opportunite}
     */
    public function show(Request $r, Opportunite $opportunite)
    {
        abort_unless($opportunite->tiers->visiblePar($r->user()), 403);
        $opportunite->load(['tiers', 'devis', 'commercial']);

        return view('prospects.opportunite', [
            'o' => $opportunite, 'modifiable' => $opportunite->tiers->modifiablePar($r->user()),
            'projet' => Projet::where('opportunite_id', $opportunite->id)->first(),
        ]);
    }

    /**
     * Modifie une opportunité.
     * POST /opportunites/{opportunite}
     */
    public function update(Request $r, Opportunite $opportunite)
    {
        abort_unless($opportunite->tiers->modifiablePar($r->user()), 403);
        $opportunite->update($this->donnees($r));

        return back()->with('ok', 'Opportunité mise à jour.');
    }

    /**
     * Change l'étape ; « Gagné » crée le projet (App\Support\Vente), « Perdu » exige un motif.
     * POST /opportunites/{opportunite}/etape
     */
    public function etape(Request $r, Opportunite $opportunite)
    {
        abort_unless($opportunite->tiers->modifiablePar($r->user()), 403);
        $d = $r->validate([
            'etape' => 'required|in:'.implode(',', Opportunite::ETAPES),
            'motif_perte' => 'required_if:etape,Perdu|nullable|in:'.implode(',', Opportunite::MOTIFS),
        ], ['motif_perte.required_if' => 'Indiquez le motif de la perte.']);

        if ($d['etape'] === 'Gagné') {
            $projet = Vente::gagner($opportunite);
            Erp::journal('Opportunité gagnée', 'opportunite', $opportunite->id, $opportunite->titre);

            $message = "Opportunité gagnée : le prospect est devenu client et le projet « {$projet->nom} » a été créé.";
            if ($r->expectsJson()) {
                session()->flash('ok', $message);

                return ['ok' => true, 'message' => $message, 'projet_id' => $projet->id];
            }

            return redirect("/opportunites/{$opportunite->id}")->with('ok', $message);
        }
        $perdu = $d['etape'] === 'Perdu';
        $opportunite->update(['etape' => $d['etape'], 'motif_perte' => $perdu ? $d['motif_perte'] : null, 'clos_le' => $perdu ? today() : null]);
        Erp::journal('Changement d\'étape', 'opportunite', $opportunite->id, $d['etape'].($perdu ? " ({$d['motif_perte']})" : ''));

        if ($r->expectsJson()) {
            return ['ok' => true, 'message' => "« {$opportunite->titre} » passe à l'étape {$d['etape']}."];
        }

        return back()->with('ok', 'Étape mise à jour.');
    }
}
