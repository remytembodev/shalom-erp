<?php

namespace App\Http\Controllers;

use App\Models\ContratMaintenance;
use App\Models\Equipement;
use App\Models\Intervention;
use App\Models\Tiers;
use App\Support\Erp;
use App\Support\Maintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Contrats de maintenance et parc d'équipements installés chez les clients (droit « maintenance »).
 */
class ParcController extends Controller
{
    // --- Contrats ---

    /** Liste des contrats. GET /maintenance/contrats */
    public function contrats(Request $r)
    {
        $statut = in_array($r->query('statut'), ContratMaintenance::STATUTS, true) ? $r->query('statut') : 'Actif';
        $contrats = ContratMaintenance::visibles($r->user())->with(['tiers', 'technicien'])->withCount('equipements')
            ->where('statut', $statut)->orderByRaw('prochaine_visite IS NULL')->orderBy('prochaine_visite')->paginate(30)->withQueryString();

        return view('maintenance.contrats', ['contrats' => $contrats, 'statut' => $statut, 'techniciens' => InterventionController::techniciens()]);
    }

    private static function reglesContrat(): array
    {
        return [
            'tiers_id' => 'required|exists:tiers,id', 'objet' => 'required|string|max:190',
            'periodicite_mois' => ['required', Rule::in(array_keys(ContratMaintenance::PERIODICITES))],
            'montant' => 'nullable', 'devise' => 'required|in:USD,CDF', 'date_debut' => 'required|date', 'date_fin' => 'nullable|date|after:date_debut',
            'prochaine_visite' => 'nullable|date', 'technicien_id' => ['nullable', Rule::exists('users', 'id')->where('actif', true)],
            'delai_intervention_heures' => 'nullable|integer|min:1|max:720', 'notes' => 'nullable|string|max:3000',
        ];
    }

    /** Crée un contrat. POST /maintenance/contrats */
    public function creerContrat(Request $r)
    {
        $d = $r->validate(self::reglesContrat());
        $d['montant'] = Erp::nombre($d['montant'] ?? 0);
        $d['prochaine_visite'] ??= $d['date_debut'];
        $c = DB::transaction(fn () => ContratMaintenance::create($d + ['reference' => Erp::numero('CM', $d['date_debut'] ?? null)]));
        Tiers::whereKey($c->tiers_id)->where('type', 'prospect')->update(['type' => 'client']);
        Erp::journal('Nouveau contrat de maintenance', 'contrat', $c->id, "{$c->reference} · {$c->objet}");

        return redirect("/maintenance/contrats/{$c->id}")->with('ok', "Contrat {$c->reference} créé. Ajoutez les équipements qu'il couvre.");
    }

    /** Fiche d'un contrat. GET /maintenance/contrats/{contrat} */
    public function contrat(Request $r, ContratMaintenance $contrat)
    {
        abort_unless($contrat->visiblePar($r->user()), 403);
        $contrat->load(['tiers', 'technicien', 'equipements', 'factures']);
        $interventions = $contrat->interventions()->with('technicien')->orderByDesc('id')->limit(30)->get();
        $libres = Equipement::where('tiers_id', $contrat->tiers_id)->whereNull('contrat_id')->where('statut', '!=', 'Retiré')->orderBy('designation')->get();

        return view('maintenance.contrat', ['c' => $contrat, 'interventions' => $interventions, 'libres' => $libres,
            'techniciens' => InterventionController::techniciens(), 'modifiable' => $contrat->modifiablePar($r->user())]);
    }

    /** Modifie un contrat (dont suspension ou fin). POST /maintenance/contrats/{contrat} */
    public function modifierContrat(Request $r, ContratMaintenance $contrat)
    {
        abort_unless($contrat->modifiablePar($r->user()), 403);
        $d = $r->validate(array_merge(self::reglesContrat(), ['tiers_id' => 'prohibited', 'statut' => ['required', Rule::in(ContratMaintenance::STATUTS)]]));
        $d['montant'] = Erp::nombre($d['montant'] ?? 0);
        $contrat->update($d);

        return back()->with('ok', 'Contrat mis à jour.');
    }

    /** Rattache ou détache des équipements du client à ce contrat. POST /maintenance/contrats/{contrat}/equipements */
    public function couvrir(Request $r, ContratMaintenance $contrat)
    {
        abort_unless($contrat->modifiablePar($r->user()), 403);
        $d = $r->validate(['ajouter' => 'nullable|array', 'ajouter.*' => 'integer', 'retirer' => 'nullable|integer']);
        if (! empty($d['retirer'])) {
            Equipement::whereKey($d['retirer'])->where('contrat_id', $contrat->id)->update(['contrat_id' => null]);
        }
        $n = Equipement::whereIn('id', $d['ajouter'] ?? [])->where('tiers_id', $contrat->tiers_id)->update(['contrat_id' => $contrat->id]);

        return back()->with('ok', ! empty($d['retirer']) ? 'Équipement retiré du contrat.' : "{$n} équipement(s) ajouté(s) au contrat.");
    }

    /** Crée tout de suite la prochaine visite préventive (sans attendre la tâche du matin). POST /maintenance/contrats/{contrat}/visite */
    public function planifierVisite(Request $r, ContratMaintenance $contrat)
    {
        abort_unless($contrat->modifiablePar($r->user()), 403);
        abort_unless($contrat->enVigueur(), 422, "Ce contrat n'est pas en vigueur.");
        abort_if($contrat->interventions()->where('type', 'preventive')->whereIn('statut', Intervention::OUVERTES)->exists(), 422, 'Une visite préventive est déjà prévue pour ce contrat.');
        $i = Maintenance::creer(['tiers_id' => $contrat->tiers_id, 'contrat_id' => $contrat->id, 'type' => 'preventive',
            'titre' => "Visite préventive · {$contrat->objet}", 'technicien_id' => $contrat->technicien_id,
            'date_prevue' => ($contrat->prochaine_visite ?? today())->copy()->setTime(9, 0)], $r->user());

        return redirect("/interventions/{$i->id}")->with('ok', "Visite {$i->numero} planifiée.");
    }

    /** Renouvelle le contrat pour une durée égale à celle d'origine. POST /maintenance/contrats/{contrat}/renouveler */
    public function renouveler(Request $r, ContratMaintenance $contrat)
    {
        abort_unless($contrat->modifiablePar($r->user()), 403);
        Maintenance::renouveler($contrat);

        return back()->with('ok', "Contrat {$contrat->reference} renouvelé jusqu'au {$contrat->date_fin->format('d/m/Y')}.");
    }

    // --- Équipements ---

    /** Parc installé, avec recherche. GET /maintenance/equipements */
    public function equipements(Request $r)
    {
        $q = trim((string) $r->query('q'));
        $comme = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $equipements = Equipement::visibles($r->user())->with(['tiers', 'contrat'])
            ->when($r->query('client'), fn ($w, $id) => $w->where('tiers_id', $id))
            ->when($r->query('garantie') === 'fin', fn ($w) => $w->whereBetween('fin_garantie', [today(), today()->addDays(60)]))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('designation', 'like', $comme)->orWhere('numero_serie', 'like', $comme)
                ->orWhere('marque', 'like', $comme)->orWhere('emplacement', 'like', $comme)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $comme))))
            ->orderBy('tiers_id')->orderBy('designation')->paginate(40)->withQueryString();

        return view('maintenance.equipements', ['equipements' => $equipements, 'q' => $q]);
    }

    private static function reglesEquipement(): array
    {
        return [
            'designation' => 'required|string|max:190', 'marque' => 'nullable|string|max:80', 'modele' => 'nullable|string|max:80',
            'numero_serie' => 'nullable|string|max:120', 'emplacement' => 'nullable|string|max:190', 'date_pose' => 'nullable|date',
            'fin_garantie' => 'nullable|date', 'projet_id' => 'nullable|exists:projets,id', 'notes' => 'nullable|string|max:3000',
        ];
    }

    /** Ajoute un équipement au parc d'un client. POST /maintenance/equipements */
    public function creerEquipement(Request $r)
    {
        $d = $r->validate(self::reglesEquipement() + ['tiers_id' => 'required|exists:tiers,id', 'contrat_id' => 'nullable|exists:contrats_maintenance,id']);
        if (! empty($d['contrat_id']) && ContratMaintenance::find($d['contrat_id'])->tiers_id !== (int) $d['tiers_id']) {
            return back()->withInput()->withErrors(['contrat_id' => "Ce contrat n'est pas celui de ce client."]);
        }
        $e = Equipement::create($d);

        return back()->with('ok', "Équipement « {$e->designation} » ajouté au parc.");
    }

    /** Fiche d'un équipement et son historique. GET /maintenance/equipements/{equipement} */
    public function equipement(Request $r, Equipement $equipement)
    {
        abort_unless($equipement->visiblePar($r->user()), 403);
        $equipement->load(['tiers', 'contrat', 'projet', 'interventions.technicien']);

        return view('maintenance.equipement', ['e' => $equipement, 'modifiable' => $r->user()->peut('maintenance', 'w'),
            'contrats' => ContratMaintenance::where('tiers_id', $equipement->tiers_id)->orderBy('reference')->get(), 'techniciens' => InterventionController::techniciens()]);
    }

    /** Modifie un équipement. POST /maintenance/equipements/{equipement} */
    public function modifierEquipement(Request $r, Equipement $equipement)
    {
        abort_unless($equipement->visiblePar($r->user()), 403);
        $d = $r->validate(self::reglesEquipement() + ['statut' => ['required', Rule::in(Equipement::STATUTS)], 'contrat_id' => 'nullable|exists:contrats_maintenance,id']);
        if (! empty($d['contrat_id']) && ContratMaintenance::find($d['contrat_id'])->tiers_id !== $equipement->tiers_id) {
            return back()->withErrors(['contrat_id' => "Ce contrat n'est pas celui de ce client."]);
        }
        $equipement->update($d);

        return back()->with('ok', 'Équipement mis à jour.');
    }
}
