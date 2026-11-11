<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DemandeController;
use App\Http\Controllers\ProjetController;
use App\Models\Categorie;
use App\Models\Demande;
use App\Models\Interaction;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Connexion;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use App\Support\TableauDeBord;
use Illuminate\Http\Request;

/** API de l'application mobile (authentification par jeton Sanctum). */
class MobileController extends Controller
{
    private static function profil(User $u): array
    {
        return ['id' => $u->id, 'nom' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_libelle' => $u->libelleRole(),
            'droits' => User::DROITS[$u->role] ?? []];
    }

    public function connexion(Request $r)
    {
        [$u, $erreur] = Connexion::tenter($r->input('email'), $r->input('password'));
        if (! $u) {
            return response()->json(['message' => $erreur], 422);
        }
        if (DeuxFacteurs::obligatoire($u) && ! DeuxFacteurs::actif($u)) {
            return response()->json(['message' => "Votre profil exige la double authentification. Activez-la d'abord dans « Ma sécurité » sur la version web."], 422);
        }
        if (DeuxFacteurs::actif($u)) {
            if (! $r->filled('code')) {
                return response()->json(['message' => "Saisissez le code à 6 chiffres de votre application d'authentification.", 'code_requis' => true], 422);
            }
            if (! DeuxFacteurs::valider($u, $r->input('code'))) {
                $verrou = Connexion::echecCode($u);

                return response()->json(['message' => $verrou ? 'Trop de codes incorrects : compte verrouillé '.Connexion::VERROU_MINUTES.' minutes.' : 'Code incorrect.', 'code_requis' => ! $verrou], 422);
            }
            Connexion::reussite($u);
        }
        Erp::journal('Connexion mobile', 'utilisateur', $u->id);

        return ['token' => $u->createToken(mb_substr((string) $r->input('appareil', 'mobile'), 0, 60), ['*'], now()->addDays(30))->plainTextToken,
            'utilisateur' => self::profil($u), 'entreprise' => Erp::param('entreprise')];
    }

    public function deconnexion(Request $r)
    {
        $r->user()->currentAccessToken()->delete();

        return ['ok' => true];
    }

    public function moi(Request $r)
    {
        return ['utilisateur' => self::profil($r->user()), 'entreprise' => Erp::param('entreprise')];
    }

    public function tableauDeBord(Request $r)
    {
        return TableauDeBord::pour($r->user());
    }

    public function reference(Request $r)
    {
        $u = $r->user();

        return [
            'origines' => Tiers::ORIGINES, 'types_interaction' => Interaction::TYPES, 'postes' => Projet::POSTES, 'devises' => Erp::DEVISES,
            'statuts_tache' => Tache::STATUTS, 'seuil_validation_usd' => (float) Erp::param('seuil_validation_usd'),
            'categories' => Categorie::where('sens', 'depense')->orderBy('nom')->get(['id', 'nom']),
            'projets' => $u->peut('demandes') ? Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get()
                ->filter(fn ($p) => $p->modifiablePar($u) || $u->peut('tresorerie', 'w'))->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom])->values() : [],
        ];
    }

    // --- Prospects ---
    private static function tiers(Tiers $t): array
    {
        return ['id' => $t->id, 'type' => $t->type, 'nom' => $t->nom, 'contact' => $t->contact, 'telephone' => $t->telephone, 'email' => $t->email,
            'adresse' => $t->adresse, 'secteur' => $t->secteur, 'origine' => $t->origine, 'commercial' => $t->commercial?->name];
    }

    public function prospects(Request $r)
    {
        return Tiers::with('commercial')->whereIn('type', ['prospect', 'client'])
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nom', 'like', '%'.$r->q.'%')->orWhere('telephone', 'like', '%'.$r->q.'%')->orWhere('contact', 'like', '%'.$r->q.'%')))
            ->when($r->boolean('miens'), fn ($q) => $q->where('commercial_id', $r->user()->id))
            ->orderByDesc('id')->limit(100)->get()->map(fn ($t) => self::tiers($t));
    }

    public function creerProspect(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:190', 'contact' => 'nullable|string|max:190', 'telephone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:190', 'adresse' => 'nullable|string|max:250', 'secteur' => 'nullable|string|max:120', 'origine' => 'nullable|string|max:120']);
        $d['telephone'] = isset($d['telephone']) ? preg_replace('/[^\d+]/', '', $d['telephone']) : null;
        $d['email'] = isset($d['email']) ? mb_strtolower($d['email']) : null;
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

    public function prospect(Request $r, Tiers $tiers)
    {
        $tiers->load(['commercial', 'opportunites', 'interactions.user', 'relances']);

        return self::tiers($tiers) + [
            'modifiable' => $tiers->modifiablePar($r->user()),
            'opportunites' => $tiers->opportunites->map(fn ($o) => ['id' => $o->id, 'titre' => $o->titre, 'montant' => $o->montant, 'devise' => $o->devise, 'etape' => $o->etape]),
            'interactions' => $tiers->interactions->take(30)->map(fn ($i) => ['id' => $i->id, 'type' => $i->type, 'date' => $i->date->toDateString(), 'compte_rendu' => $i->compte_rendu, 'auteur' => $i->user?->name])->values(),
            'relances' => $tiers->relances->where('fait', false)->map(fn ($x) => ['id' => $x->id, 'libelle' => $x->libelle, 'echeance' => $x->echeance->toDateString(), 'retard' => $x->enRetard()])->values(),
        ];
    }

    public function interaction(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['type' => 'required|in:'.implode(',', Interaction::TYPES), 'date' => 'nullable|date', 'compte_rendu' => 'required|string|max:5000']);
        $d['date'] ??= today()->toDateString();
        $tiers->interactions()->create($d + ['user_id' => $r->user()->id]);

        return response()->json(['ok' => true], 201);
    }

    public function relance(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['libelle' => 'required|string|max:190', 'echeance' => 'required|date']);
        $tiers->relances()->create($d + ['user_id' => $r->user()->id]);

        return response()->json(['ok' => true], 201);
    }

    public function relanceFaite(Request $r, Relance $relance)
    {
        abort_unless($relance->tiers->modifiablePar($r->user()), 403);
        $relance->update(['fait' => true]);

        return ['ok' => true];
    }

    // --- Demandes de dépense ---
    private static function demande(Demande $d): array
    {
        return ['id' => $d->id, 'date' => $d->date->toDateString(), 'montant' => $d->montant, 'devise' => $d->devise, 'motif' => $d->motif,
            'statut' => $d->statut, 'projet' => $d->projet?->nom, 'demandeur' => $d->demandeur?->name];
    }

    public function demandes(Request $r)
    {
        $u = $r->user();

        return Demande::with(['projet', 'demandeur'])->when(! $u->peut('valider') && ! $u->peut('tresorerie'), fn ($q) => $q->where('demandeur_id', $u->id))
            ->orderByDesc('id')->limit(100)->get()->map(fn ($d) => self::demande($d));
    }

    public function creerDemande(Request $r)
    {
        return response()->json(self::demande(DemandeController::creer($r->validate(DemandeController::REGLES), $r->user())->load(['projet', 'demandeur'])), 201);
    }

    public function deciderDemande(Request $r, Demande $demande)
    {
        abort_unless($demande->statut === 'En attente', 422, 'Cette demande a déjà été traitée.');
        $d = $r->validate(['decision' => 'required|in:Approuvée,Rejetée']);
        $demande->update(['statut' => $d['decision'], 'valideur_id' => $r->user()->id]);
        Erp::journal('Décision sur demande de dépense (mobile)', 'demande', $demande->id, $d['decision']);
        \App\Support\Notifier::demandeDecidee($demande);

        return self::demande($demande->load(['projet', 'demandeur']));
    }

    // --- Projets ---
    public function projets(Request $r)
    {
        return Projet::with(['tiers', 'taches', 'budgets'])->whereNotIn('statut', ['Annulé'])->orderByDesc('id')->get()->filter->visiblePar($r->user())
            ->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom, 'client' => $p->tiers?->nom, 'statut' => $p->statut, 'avancement' => $p->avancement(),
                'retards' => $p->taches->filter->enRetard()->count(), 'fin' => $p->fin?->toDateString()])->values();
    }

    public function projet(Request $r, Projet $projet)
    {
        $projet->load(['tiers', 'chef', 'taches.responsable', 'jalons', 'budgets', 'factures']);
        $u = $r->user();
        abort_unless($projet->visiblePar($u), 403);
        $modifiable = $projet->modifiablePar($u);
        $d = ['id' => $projet->id, 'nom' => $projet->nom, 'client' => $projet->tiers?->nom, 'chef' => $projet->chef?->name, 'statut' => $projet->statut,
            'description' => $projet->description, 'debut' => $projet->debut?->toDateString(), 'fin' => $projet->fin?->toDateString(), 'avancement' => $projet->avancement(),
            'taches' => $projet->taches->sortBy('echeance')->map(fn ($t) => ['id' => $t->id, 'titre' => $t->titre, 'statut' => $t->statut, 'priorite' => $t->priorite,
                'echeance' => $t->echeance?->toDateString(), 'retard' => $t->enRetard(), 'responsable' => $t->responsable?->name,
                'modifiable' => $modifiable || $t->responsable_id === $u->id])->values(),
            'jalons' => $projet->jalons->map(fn ($j) => ['id' => $j->id, 'nom' => $j->nom, 'echeance' => $j->echeance?->toDateString(), 'atteint' => $j->atteint])->values(),
        ];
        // Les chiffres financiers ne sont pas communiqués au profil commercial
        if ($u->role !== 'commercial') {
            $f = ProjetController::finances($projet);
            $d['finances'] = ['devise' => $projet->devise, 'contrat' => $projet->montant, 'budget' => $f['budget'], 'depenses' => $f['depenses'],
                'facture' => $f['facture'], 'encaisse' => $f['encaisse'], 'marge' => $f['marge'], 'alerte' => $f['alerte']];
        }

        return $d;
    }

    public function majTache(Request $r, Tache $tache)
    {
        abort_unless($tache->projet->modifiablePar($r->user()) || $tache->responsable_id === $r->user()->id, 403);
        $d = $r->validate(['statut' => 'required|in:'.implode(',', Tache::STATUTS)]);
        $tache->load('precedente');
        abort_if($d['statut'] !== 'À faire' && $tache->precedente && $tache->precedente->statut !== 'Terminé', 422, "Cette tâche dépend de « {$tache->precedente?->titre} », qui n'est pas terminée.");
        $tache->update($d);

        return ['ok' => true, 'statut' => $tache->statut];
    }
}
