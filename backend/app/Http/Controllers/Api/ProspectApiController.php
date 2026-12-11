<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TiersRequest;
use App\Models\Interaction;
use App\Models\Relance;
use App\Models\Tiers;
use App\Support\Erp;
use App\Support\Historique;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Prospects et clients sur le mobile : liste, création sur le terrain, fiche, échanges et relances. */
class ProspectApiController extends Controller
{
    private static function tiers(Tiers $t): array
    {
        return ['id' => $t->id, 'type' => $t->type, 'nom' => $t->nom, 'contact' => $t->contact, 'telephone' => $t->telephone, 'email' => $t->email,
            'adresse' => $t->adresse, 'secteur' => $t->secteur, 'origine' => $t->origine, 'commercial' => $t->commercial?->name];
    }

    /**
     * Liste des prospects et clients visibles (100 au plus), avec recherche.
     * GET /api/prospects
     */
    public function prospects(Request $r)
    {
        return Tiers::visibles($r->user())->with('commercial')->whereIn('type', ['prospect', 'client'])
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nom', 'like', '%'.$r->q.'%')->orWhere('telephone', 'like', '%'.$r->q.'%')->orWhere('contact', 'like', '%'.$r->q.'%')))
            ->when($r->boolean('miens'), fn ($q) => $q->where('commercial_id', $r->user()->id))
            ->orderByDesc('id')->limit(100)->get()->map(fn ($t) => self::tiers($t));
    }

    /**
     * Crée une fiche depuis le terrain (avec détection des doublons).
     * POST /api/prospects
     */
    public function creerProspect(TiersRequest $r)
    {
        $d = $r->donnees() + ['telephone' => null, 'email' => null];
        $doublon = Tiers::where(function ($q) use ($d) {
            $q->whereRaw('LOWER(nom) = ?', [mb_strtolower($d['nom'])]);
            if ($d['telephone']) {
                $q->orWhere('telephone', $d['telephone']);
            }
            if ($d['email']) {
                $q->orWhere('email', $d['email']);
            }
        })->first();
        if ($doublon && ! $r->boolean('forcer')) {
            return response()->json(['message' => "Doublon possible : « {$doublon->nom} » existe déjà.", 'doublon' => self::tiers($doublon)], 409);
        }
        $t = Tiers::create($d + ['type' => 'prospect', 'commercial_id' => $r->user()->id]);
        Erp::journal('Création de tiers (mobile)', 'tiers', $t->id, $t->nom);

        return response()->json(self::tiers($t), 201);
    }

    /**
     * Détail d'une fiche : échanges, courriers et documents, relances, opportunités.
     * GET /api/prospects/{tiers}
     */
    public function prospect(Request $r, Tiers $tiers)
    {
        Gate::authorize('view', $tiers);
        $tiers->load(['commercial', 'opportunites', 'interactions.user', 'relances']);

        return self::tiers($tiers) + [
            'modifiable' => $tiers->modifiablePar($r->user()),
            'opportunites' => $tiers->opportunites->map(fn ($o) => ['id' => $o->id, 'titre' => $o->titre, 'montant' => $o->montant, 'devise' => $o->devise, 'etape' => $o->etape]),
            'interactions' => $tiers->interactions->take(30)->map(fn ($i) => ['id' => $i->id, 'type' => $i->type, 'date' => $i->date->toDateString(), 'compte_rendu' => $i->compte_rendu, 'auteur' => $i->user?->name,
                'modifiable' => $tiers->modifiablePar($r->user()) && $i->modifiablePar($r->user()), 'modifie' => $i->modifie()])->values(),
            // Courriers, devis, factures et envois par e-mail liés à la fiche (mêmes droits que sur le web)
            'documents' => Historique::pour($tiers, $r->user())->where('genre', '!=', 'echange')->take(40)->map(fn ($e) => [
                'genre' => $e['genre'], 'date' => $e['date']->toDateString(), 'titre' => $e['titre'], 'texte' => $e['texte'], 'detail' => $e['detail'],
                'badge' => $e['badge'], 'ton' => $e['ton'] ?: 'neutre', 'courrier_id' => $e['courrier_id'] ?? null,
            ])->values(),
            'relances' => $tiers->relances->where('fait', false)->map(fn ($x) => ['id' => $x->id, 'libelle' => $x->libelle, 'echeance' => $x->echeance->toDateString(), 'retard' => $x->enRetard()])->values(),
        ];
    }

    /**
     * Ajoute un échange à une fiche.
     * POST /api/prospects/{tiers}/interactions
     */
    public function interaction(Request $r, Tiers $tiers)
    {
        Gate::authorize('update', $tiers);
        $d = $r->validate(['type' => 'required|in:'.implode(',', Interaction::TYPES), 'date' => 'nullable|date', 'compte_rendu' => 'required|string|max:5000']);
        $d['date'] ??= today()->toDateString();
        $tiers->interactions()->create($d + ['user_id' => $r->user()->id]);

        return response()->json(['ok' => true], 201);
    }

    /**
     * Corrige un échange déjà enregistré.
     * POST /api/interactions/{interaction}
     */
    public function modifierInteraction(Request $r, Interaction $interaction)
    {
        Gate::authorize('update', $interaction->tiers);
        abort_unless($interaction->modifiablePar($r->user()), 403, "Seul l'auteur de l'échange ou l'administrateur peut le modifier.");
        $d = $r->validate(['type' => 'required|in:'.implode(',', Interaction::TYPES), 'date' => 'required|date|before_or_equal:today', 'compte_rendu' => 'required|string|max:5000']);
        $interaction->update($d);

        return response()->json(['ok' => true]);
    }

    /**
     * Planifie une relance.
     * POST /api/prospects/{tiers}/relances
     */
    public function relance(Request $r, Tiers $tiers)
    {
        Gate::authorize('update', $tiers);
        $d = $r->validate(['libelle' => 'required|string|max:190', 'echeance' => 'required|date']);
        $tiers->relances()->create($d + ['user_id' => $r->user()->id]);

        return response()->json(['ok' => true], 201);
    }

    /**
     * Marque une relance comme faite.
     * POST /api/relances/{relance}/fait
     */
    public function relanceFaite(Request $r, Relance $relance)
    {
        Gate::authorize('update', $relance->tiers);
        $relance->update(['fait' => true]);

        return ['ok' => true];
    }
}
