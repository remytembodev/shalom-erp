<?php

namespace App\Http\Controllers;

use App\Mail\MessageErp;
use App\Models\Categorie;
use App\Models\Departement;
use App\Models\Journal;
use App\Models\Service;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use App\Support\Notifier;
use App\Support\Permissions;
use App\Support\Sauvegarde;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Administration : comptes, services internes, paramètres, catalogue, droits et journal (profil Administrateur).
 */
class AdminController extends Controller
{
    /**
     * Écran d'administration : utilisateurs, services internes, paramètres de l'entreprise, catalogue et catégories.
     * GET /admin
     */
    public function index()
    {
        return view('admin.index', ['utilisateurs' => User::orderBy('name')->get(), 'params' => Erp::params(),
            'departements' => Departement::with('responsable')->withCount('membres')->orderBy('nom')->get(),
            'services' => Service::orderBy('nom')->get(), 'categories' => Categorie::orderBy('sens')->orderBy('nom')->get()]);
    }

    /**
     * Crée un compte utilisateur (profil, service, mot de passe initial).
     * POST /admin/utilisateurs
     */
    public function utilisateur(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users,email',
            'role' => ['required', Rule::in(array_keys(User::ROLES))], 'password' => ['required', Password::defaults()],
            'departement_id' => 'nullable|exists:departements,id']);
        $d['email'] = mb_strtolower($d['email']);
        // Créer un compte administrateur : l'administrateur confirme avec son propre mot de passe
        if ($d['role'] === 'admin' && ! self::motDePasseConfirme($r)) {
            return back()->withInput($r->except('password', 'confirmation'))->withErrors(['confirmation' => self::MESSAGE_CONFIRMATION]);
        }
        $u = User::create($d);
        Erp::journal('Création d\'utilisateur', 'utilisateur', $u->id, "{$u->email} ({$u->role})");

        return back()->with('ok', 'Utilisateur créé.');
    }

    /**
     * Modifie un compte ; une désactivation ou un nouveau mot de passe coupe ses sessions et ses jetons mobiles.
     * POST /admin/utilisateurs/{user}
     */
    public function majUtilisateur(Request $r, User $user)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'actif' => 'nullable|boolean', 'password' => ['nullable', Password::defaults()], 'departement_id' => 'nullable|exists:departements,id']);
        $d['actif'] = $r->boolean('actif');
        // Compte administrateur activé, désactivé, promu, rétrogradé ou dont le mot de passe change : confirmation par mot de passe
        $sensible = ($user->role === 'admin' || $d['role'] === 'admin')
            && ($d['actif'] !== (bool) $user->actif || $d['role'] !== $user->role || ! empty($d['password']));
        if ($sensible && ! self::motDePasseConfirme($r)) {
            return back()->withErrors(['confirmation' => self::MESSAGE_CONFIRMATION]);
        }
        // Il doit toujours rester au moins un administrateur actif
        if (($d['role'] !== 'admin' || ! $d['actif']) && $user->role === 'admin' && User::where('role', 'admin')->where('actif', true)->where('id', '!=', $user->id)->doesntExist()) {
            return back()->withErrors(['role' => 'Il doit rester au moins un administrateur actif.']);
        }
        if (empty($d['password'])) {
            unset($d['password']);
        }
        $user->update($d + ['echecs' => 0, 'verrou_jusqua' => null]);
        if (! $d['actif'] || isset($d['password'])) {
            $user->revoquerAppareils();
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $r->session()->getId())->delete();
        }
        Erp::journal('Modification d\'utilisateur', 'utilisateur', $user->id, "{$user->email} ({$user->role})".($d['actif'] ? '' : ' désactivé').($sensible ? ' · confirmé par mot de passe' : ''));

        return back()->with('ok', 'Utilisateur mis à jour.');
    }

    private const MESSAGE_CONFIRMATION = 'Pour un compte administrateur, confirmez avec votre propre mot de passe.';

    /** Le mot de passe de l'administrateur connecté est-il confirmé (champ « confirmation ») ? 5 essais par minute. */
    private static function motDePasseConfirme(Request $r): bool
    {
        $cle = 'confirmation-admin:'.$r->user()->id;
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            return false;
        }
        $ok = Hash::check((string) $r->input('confirmation'), $r->user()->password);
        if (! $ok) {
            RateLimiter::hit($cle, 60);
            Erp::journal('Confirmation par mot de passe refusée', 'utilisateur', $r->user()->id);
        }

        return $ok;
    }

    /** Téléphone perdu : l'utilisateur devra configurer à nouveau son application à la prochaine connexion. */
    public function reinitialiserDeuxFacteurs(Request $r, User $user)
    {
        abort_if($user->id === $r->user()->id, 422, 'Un administrateur ne peut pas réinitialiser sa propre double authentification.');
        DeuxFacteurs::desactiver($user);
        $user->revoquerAppareils();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Erp::journal('Réinitialisation de la double authentification', 'utilisateur', $user->id, $user->email);

        return back()->with('ok', "Double authentification de {$user->name} réinitialisée : à sa prochaine connexion, il devra la configurer à nouveau.");
    }

    /**
     * Envoie un e-mail de test à l'administrateur pour vérifier la configuration d'envoi.
     * POST /admin/email-test
     */
    public function emailTest(Request $r)
    {
        $ok = Notifier::envoyer($r->user()->email, new MessageErp(
            'E-mail de test', "Si vous lisez ce message, l'envoi d'e-mails d'Ekenge Pilote fonctionne.", [], Notifier::url('/')));
        if (! $ok) {
            return back()->withErrors(['email' => "L'envoi a échoué. Vérifiez les réglages MAIL_ du fichier .env (voir le README) et le journal storage/logs/laravel.log."]);
        }

        return back()->with('ok', config('mail.default') === 'log'
            ? "E-mail généré, mais Ekenge Pilote est en mode « log » : il est écrit dans storage/logs/laravel.log au lieu d'être envoyé. Configurez MAIL_MAILER=smtp (voir le README)."
            : "E-mail de test envoyé à {$r->user()->email}.");
    }

    /**
     * Enregistre les paramètres de l'entreprise (coordonnées, mentions, seuil de validation, taux par défaut…).
     * POST /admin/parametres
     */
    public function parametres(Request $r)
    {
        $d = $r->validate(['entreprise' => 'required|string|max:190', 'adresse' => 'nullable|string|max:250', 'telephone' => 'nullable|string|max:60',
            'email' => 'nullable|email|max:190', 'mentions' => 'nullable|string|max:1000', 'seuil_validation_usd' => 'required|numeric|min:0',
            'taux_defaut' => 'required|numeric|min:1', 'delai_paiement_jours' => 'required|integer|min:0|max:365',
            'acompte_pct' => 'nullable|numeric|min:0|max:100', 'validite_devis_jours' => 'nullable|integer|min:1|max:365',
            'inactivite_minutes' => 'nullable|integer|min:5|max:480', 'lien_application' => 'nullable|url:https|max:250',
            'categorie_encaissement' => ['nullable', Rule::exists('categories', 'id')->where('sens', 'recette')]]);
        foreach (['acompte_pct', 'validite_devis_jours', 'categorie_encaissement'] as $cle) {
            if (($d[$cle] ?? null) === null) {
                unset($d[$cle]); // champ absent ou vide : la valeur actuelle est conservée
            }
        }
        if (empty($d['inactivite_minutes'])) {
            unset($d['inactivite_minutes']); // champ absent : la valeur actuelle est conservée
        }
        // Assouplissements de la séparation des tâches : cases à cocher (absentes = règle stricte)
        $d['caissier_decaisse_sa_demande'] = $r->boolean('caissier_decaisse_sa_demande') ? '1' : '0';
        $d['valideur_peut_decaisser'] = $r->boolean('valideur_peut_decaisser') ? '1' : '0';
        $d['justificatif_sorties_directes'] = $r->boolean('justificatif_sorties_directes') ? '1' : '0';
        $d['deux_facteurs_tous'] = $r->boolean('deux_facteurs_tous') ? '1' : '0';
        $activation2fa = $d['deux_facteurs_tous'] === '1' && Erp::param('deux_facteurs_tous') !== '1';
        foreach ($d as $cle => $valeur) {
            Erp::definir($cle, (string) $valeur);
        }
        // 2FA désormais exigée de tous : les téléphones connectés sans 2FA devront se reconnecter (et l'activer d'abord)
        if ($activation2fa) {
            User::whereNull('deux_facteurs_actif_le')->each(fn ($u) => $u->revoquerAppareils());
            Erp::journal('Double authentification obligatoire pour tous');
        }
        Erp::journal('Modification des paramètres');

        return back()->with('ok', 'Paramètres enregistrés.');
    }

    /**
     * Ajoute un service au catalogue (utilisé dans les devis et factures).
     * POST /admin/services
     */
    public function service(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:190', 'prix' => 'required', 'devise' => 'required|in:USD,CDF']);
        Service::create(['nom' => $d['nom'], 'prix' => Erp::nombre($d['prix'], 'prix'), 'devise' => $d['devise']]);

        return back()->with('ok', 'Service ajouté au catalogue.');
    }

    /**
     * Ajoute une catégorie de recette ou de dépense pour la trésorerie.
     * POST /admin/categories
     */
    public function categorie(Request $r)
    {
        Categorie::create($r->validate(['nom' => 'required|string|max:120', 'sens' => 'required|in:recette,depense']));

        return back()->with('ok', 'Catégorie ajoutée.');
    }

    /**
     * Journal des actions sensibles (qui a fait quoi), avec recherche.
     * GET /admin/journal
     */
    public function journal(Request $r)
    {
        return view('admin.journal', ['lignes' => Journal::with('user')
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('action', 'like', '%'.$r->q.'%')->orWhere('detail', 'like', '%'.$r->q.'%')))
            ->orderByDesc('id')->paginate(50)->withQueryString()]);
    }

    /**
     * Sauvegardes : liste des archives, création immédiate.
     * GET /admin/sauvegardes ; POST /admin/sauvegardes
     */
    public function sauvegardes(Request $r)
    {
        if ($r->isMethod('post')) {
            $nom = Sauvegarde::creer($r->boolean('complete'));

            return back()->with('ok', "Sauvegarde créée : $nom.");
        }

        return view('admin.sauvegardes', ['archives' => Sauvegarde::liste()]);
    }

    /**
     * Téléchargement d'une archive de sauvegarde (nom contrôlé strictement), tracé dans le journal.
     * GET /admin/sauvegardes/{nom}
     */
    public function telechargerSauvegarde(string $nom)
    {
        $chemin = Sauvegarde::chemin($nom);
        abort_unless($chemin, 404);
        Erp::journal('Téléchargement d\'une sauvegarde', null, null, $nom);

        return response()->download($chemin);
    }

    /** Services internes (organigramme) : nom et chef de service. */
    public function departement(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:120|unique:departements,nom', 'responsable_id' => 'nullable|exists:users,id']);
        $dep = Departement::create($d);
        if ($dep->responsable_id) {
            User::whereKey($dep->responsable_id)->whereNull('departement_id')->update(['departement_id' => $dep->id]);
        }
        Erp::journal('Création de service', 'departement', $dep->id, $dep->nom);

        return back()->with('ok', 'Service « '.$dep->nom.' » créé.');
    }

    /**
     * Renomme un service interne ou change son chef.
     * POST /admin/departements/{departement}
     */
    public function majDepartement(Request $r, Departement $departement)
    {
        $d = $r->validate(['nom' => ['required', 'string', 'max:120', Rule::unique('departements', 'nom')->ignore($departement->id)],
            'responsable_id' => 'nullable|exists:users,id', 'actif' => 'nullable|boolean']);
        $d['actif'] = $r->boolean('actif');
        $departement->update($d);
        if ($departement->responsable_id) {
            User::whereKey($departement->responsable_id)->whereNull('departement_id')->update(['departement_id' => $departement->id]);
        }
        Erp::journal('Modification de service', 'departement', $departement->id, $departement->nom);

        return back()->with('ok', 'Service mis à jour.');
    }

    /** Matrice des droits : qui voit quoi, et sur quel périmètre. */
    public function droits()
    {
        return view('admin.droits', ['matrice' => Permissions::matrice(), 'modifie' => DB::table('permissions')->exists()]);
    }

    /**
     * Enregistre la matrice des droits modifiée et trace chaque changement dans le journal.
     * POST /admin/droits
     */
    public function enregistrerDroits(Request $r)
    {
        $r->validate(['droits' => 'required|array']);
        $avant = Permissions::matrice();
        Permissions::enregistrer($r->input('droits'));
        $apres = Permissions::matrice();
        $changes = [];
        foreach ($apres as $role => $modules) {
            foreach ($modules as $module => $v) {
                $a = $avant[$role][$module] ?? [];
                if (($a['niveau'] ?? null) !== ($v['niveau'] ?? null) || ($a['portee'] ?? null) !== ($v['portee'] ?? null)) {
                    $changes[] = User::ROLES[$role].' / '.Permissions::MODULES[$module][0].' : '.(Permissions::NIVEAUX[$v['niveau']] ?? $v['niveau'])
                        .(! empty($v['portee']) && $v['niveau'] !== 'aucun' ? ' ('.Permissions::PORTEES[$v['portee']].')' : '');
                }
            }
        }
        Erp::journal('Modification des droits', 'permissions', null, $changes ? implode(' ; ', $changes) : 'aucun changement');

        return back()->with('ok', $changes ? pluriel(count($changes), 'droit(s) modifié(s).') : 'Aucun changement.');
    }

    /**
     * Revient aux droits par défaut définis dans App\Support\Permissions.
     * POST /admin/droits/reinitialiser
     */
    public function reinitialiserDroits()
    {
        Permissions::reinitialiser();
        Erp::journal('Réinitialisation des droits', 'permissions', null, 'Retour aux valeurs par défaut');

        return back()->with('ok', 'Droits remis aux valeurs par défaut.');
    }
}
