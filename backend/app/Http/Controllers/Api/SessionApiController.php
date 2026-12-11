<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DeconnexionInactivite;
use App\Models\Categorie;
use App\Models\CleBiometrique;
use App\Models\CompteClient;
use App\Models\Courrier;
use App\Models\CourrierAnnotation;
use App\Models\Departement;
use App\Models\Interaction;
use App\Models\Intervention;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Confidentialite;
use App\Support\Connexion;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use App\Support\Permissions;
use App\Support\TableauDeBord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

/** Session de l'application mobile : connexion par jeton Sanctum, profil, tableau de bord et listes de référence. */
class SessionApiController extends Controller
{
    /** Profil envoyé au mobile : identité, droits, et indicateur de l'onglet « Mes tâches ». */
    private static function profil(User $u): array
    {
        return ['id' => $u->id, 'nom' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_libelle' => $u->libelleRole(),
            'droits' => Permissions::droits($u->role),
            'confidentialite' => Confidentialite::acceptee($u),
            // Onglet « Mes tâches » pour qui reçoit des tâches sans avoir accès aux projets
            'taches' => $u->role === 'technicien' || Tache::where('responsable_id', $u->id)->exists(),
            'interventions' => $u->peut('maintenance') || Intervention::where('technicien_id', $u->id)->exists(),
            // Déconnexion de l'application après ce nombre de minutes sans activité
            'inactivite' => DeconnexionInactivite::minutes()];
    }

    /**
     * Connexion du mobile : renvoie un jeton Sanctum (code 2FA demandé si elle est active).
     * POST /api/connexion
     */
    public function connexion(Request $r)
    {
        [$u, $erreur] = Connexion::tenter($r->input('email'), $r->input('password'), clients: true);
        if (! $u) {
            return response()->json(['message' => $erreur], 422);
        }
        // Compte de l'espace client : l'application affiche les écrans client
        if ($u instanceof CompteClient) {
            Erp::journal('Connexion mobile (espace client)', 'compte_client', $u->id);

            return ['type' => 'client', 'token' => $u->createToken(mb_substr((string) $r->input('appareil', 'mobile'), 0, 60), ['client'], now()->addDays(30))->plainTextToken,
                'client' => EspaceClientApiController::profil($u), 'entreprise' => Erp::param('entreprise')];
        }
        if (DeuxFacteurs::obligatoire($u) && ! DeuxFacteurs::actif($u)) {
            return response()->json(['message' => "Activez d'abord la double authentification depuis la version web (Ma sécurité)."], 422);
        }
        if (DeuxFacteurs::actif($u)) {
            if (! $r->filled('code')) {
                return response()->json(['message' => "Saisissez le code à 6 chiffres de votre application d'authentification.", 'code_requis' => true], 422);
            }
            if (! DeuxFacteurs::valider($u, $r->input('code'))) {
                $verrou = Connexion::echecCode($u);

                return response()->json(['message' => $verrou ? Connexion::MSG_ATTENDRE : 'Code incorrect.', 'code_requis' => ! $verrou], 422);
            }
            Connexion::reussite($u);
        }
        Erp::journal('Connexion mobile', 'utilisateur', $u->id);

        return self::sessionMobile($u, (string) $r->input('appareil', 'mobile'));
    }

    /** Ouvre une session mobile (jeton de 30 jours) ; partagé avec la connexion par empreinte. */
    public static function sessionMobile(User $u, string $appareil): array
    {
        return ['token' => $u->createToken(mb_substr($appareil, 0, 60), ['*'], now()->addDays(30))->plainTextToken,
            'utilisateur' => self::profil($u), 'entreprise' => Erp::param('entreprise')];
    }

    /**
     * Supprime le jeton du téléphone.
     * POST /api/deconnexion
     */
    public function deconnexion(Request $r)
    {
        $r->user()->currentAccessToken()->delete();

        return ['ok' => true];
    }

    /**
     * Changement de mot de passe depuis l'application (« Mon compte »). Ce téléphone reste connecté ;
     * les autres appareils, sessions web et clés d'empreinte sont révoqués.
     * POST /api/mot-de-passe {actuel, password, password_confirmation}
     */
    public function motDePasse(Request $r)
    {
        $r->validate(
            ['actuel' => 'required|current_password:sanctum', 'password' => ['required', 'confirmed', Password::defaults()]],
            ['actuel.current_password' => 'Le mot de passe actuel est incorrect.', 'password.confirmed' => 'Les deux nouveaux mots de passe ne sont pas identiques.'],
        );
        $u = $r->user();
        abort_if(Hash::check($r->input('password'), $u->password), 422, 'Le nouveau mot de passe doit être différent de l\'actuel.');
        $u->update(['password' => $r->input('password')]);
        $jeton = $u->currentAccessToken();
        $u->tokens()->when($jeton instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($jeton->getKey()))->delete();
        CleBiometrique::where('user_id', $u->id)->delete();
        DB::table('sessions')->where('user_id', $u->id)->delete();
        Erp::journal('Changement de mot de passe (application mobile)', 'utilisateur', $u->id);

        return ['ok' => true, 'message' => 'Mot de passe modifié. Vos autres appareils devront se reconnecter.'];
    }

    /**
     * Profil et droits à jour (relus à chaque ouverture de l'application).
     * GET /api/moi
     */
    public function moi(Request $r)
    {
        return ['utilisateur' => self::profil($r->user()), 'entreprise' => Erp::param('entreprise')];
    }

    /**
     * Tableau de bord du mobile (mêmes données que le web).
     * GET /api/tableau-de-bord
     */
    public function tableauDeBord(Request $r)
    {
        return TableauDeBord::pour($r->user(), (string) $r->query('periode', 'mois'));
    }

    /**
     * Listes de référence pour les formulaires du mobile, limitées aux droits de l'utilisateur.
     * GET /api/reference
     */
    public function reference(Request $r)
    {
        $u = $r->user();

        return [
            'origines' => Tiers::ORIGINES, 'types_interaction' => Interaction::TYPES, 'postes' => Projet::POSTES, 'devises' => Erp::DEVISES,
            'statuts_tache' => Tache::STATUTS, 'seuil_validation_usd' => (float) Erp::param('seuil_validation_usd'),
            'categories' => Categorie::where('sens', 'depense')->orderBy('nom')->get(['id', 'nom']),
            'projets' => $u->peut('demandes') ? Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get()
                ->filter(fn ($p) => $p->modifiablePar($u) || $u->peut('tresorerie', 'w'))->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom])->values() : [],
            // Courrier : listes pour l'enregistrement et l'annotation, organigramme pour la réaffectation
            'courrier' => $u->peut('courrier') ? [
                // L'organigramme (services et membres) ne sert qu'à qui peut orienter ou réaffecter un courrier
                'types' => Courrier::TYPES, 'modes' => Courrier::MODES, 'mentions' => CourrierAnnotation::MENTIONS,
                'services' => ! ($u->peut('courrier', 'w') || in_array($u->role, Courrier::VOIENT_CONFIDENTIEL, true) || Departement::where('responsable_id', $u->id)->exists()) ? [] : Departement::with(['responsable', 'membres' => fn ($q) => $q->where('actif', true)->orderBy('name')])->where('actif', true)->orderBy('nom')->get()
                    ->map(fn ($d) => ['id' => $d->id, 'nom' => $d->nom, 'chef' => $d->responsable?->name,
                        'personnes' => collect([$d->responsable])->filter()->merge($d->membres)->unique('id')->map(fn ($x) => ['id' => $x->id, 'nom' => $x->name])->values()])->values(),
            ] : null,
        ];
    }
}
