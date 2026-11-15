<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Journal;
use App\Models\Service;
use App\Models\User;
use App\Support\Erp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminController extends Controller
{
    public function index()
    {
        return view('admin.index', ['utilisateurs' => User::orderBy('name')->get(), 'params' => Erp::params(),
            'departements' => \App\Models\Departement::with('responsable')->withCount('membres')->orderBy('nom')->get(),
            'services' => Service::orderBy('nom')->get(), 'categories' => Categorie::orderBy('sens')->orderBy('nom')->get()]);
    }

    public function utilisateur(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users,email',
            'role' => ['required', Rule::in(array_keys(User::ROLES))], 'password' => ['required', Password::min(8)],
            'departement_id' => 'nullable|exists:departements,id']);
        $d['email'] = mb_strtolower($d['email']);
        $u = User::create($d);
        Erp::journal('Création d\'utilisateur', 'utilisateur', $u->id, "{$u->email} ({$u->role})");

        return back()->with('ok', 'Utilisateur créé.');
    }

    public function majUtilisateur(Request $r, User $user)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'actif' => 'nullable|boolean', 'password' => ['nullable', Password::min(8)], 'departement_id' => 'nullable|exists:departements,id']);
        $d['actif'] = $r->boolean('actif');
        // Il doit toujours rester au moins un administrateur actif
        if (($d['role'] !== 'admin' || ! $d['actif']) && $user->role === 'admin' && User::where('role', 'admin')->where('actif', true)->where('id', '!=', $user->id)->doesntExist()) {
            return back()->withErrors(['role' => 'Il doit rester au moins un administrateur actif.']);
        }
        if (empty($d['password'])) {
            unset($d['password']);
        }
        $user->update($d + ['echecs' => 0, 'verrou_jusqua' => null]);
        if (! $d['actif'] || isset($d['password'])) {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $r->session()->getId())->delete();
        }
        Erp::journal('Modification d\'utilisateur', 'utilisateur', $user->id, "{$user->email} ({$user->role})".($d['actif'] ? '' : ' désactivé'));

        return back()->with('ok', 'Utilisateur mis à jour.');
    }

    /** Téléphone perdu : l'utilisateur devra configurer à nouveau son application à la prochaine connexion. */
    public function reinitialiserDeuxFacteurs(Request $r, User $user)
    {
        abort_if($user->id === $r->user()->id, 422, 'Un administrateur ne peut pas réinitialiser sa propre double authentification.');
        \App\Support\DeuxFacteurs::desactiver($user);
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Erp::journal('Réinitialisation de la double authentification', 'utilisateur', $user->id, $user->email);

        return back()->with('ok', "Double authentification de {$user->name} réinitialisée : à sa prochaine connexion, il devra la configurer à nouveau.");
    }

    public function emailTest(Request $r)
    {
        $ok = \App\Support\Notifier::envoyer($r->user()->email, new \App\Mail\MessageErp(
            'E-mail de test', "Si vous lisez ce message, l'envoi d'e-mails d'Ekenge Pilote fonctionne.", [], \App\Support\Notifier::url('/')));
        if (! $ok) {
            return back()->withErrors(['email' => "L'envoi a échoué. Vérifiez les réglages MAIL_ du fichier .env (voir le README) et le journal storage/logs/laravel.log."]);
        }

        return back()->with('ok', config('mail.default') === 'log'
            ? "E-mail généré, mais Ekenge Pilote est en mode « log » : il est écrit dans storage/logs/laravel.log au lieu d'être envoyé. Configurez MAIL_MAILER=smtp (voir le README)."
            : "E-mail de test envoyé à {$r->user()->email}.");
    }

    public function parametres(Request $r)
    {
        $d = $r->validate(['entreprise' => 'required|string|max:190', 'adresse' => 'nullable|string|max:250', 'telephone' => 'nullable|string|max:60',
            'email' => 'nullable|email|max:190', 'mentions' => 'nullable|string|max:1000', 'seuil_validation_usd' => 'required|numeric|min:0',
            'taux_defaut' => 'required|numeric|min:1', 'delai_paiement_jours' => 'required|integer|min:0|max:365']);
        // Assouplissements de la séparation des tâches : cases à cocher (absentes = règle stricte)
        $d['caissier_decaisse_sa_demande'] = $r->boolean('caissier_decaisse_sa_demande') ? '1' : '0';
        $d['valideur_peut_decaisser'] = $r->boolean('valideur_peut_decaisser') ? '1' : '0';
        $d['justificatif_sorties_directes'] = $r->boolean('justificatif_sorties_directes') ? '1' : '0';
        foreach ($d as $cle => $valeur) {
            Erp::definir($cle, (string) $valeur);
        }
        Erp::journal('Modification des paramètres');

        return back()->with('ok', 'Paramètres enregistrés.');
    }

    public function service(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:190', 'prix' => 'required', 'devise' => 'required|in:USD,CDF']);
        Service::create(['nom' => $d['nom'], 'prix' => Erp::nombre($d['prix']), 'devise' => $d['devise']]);

        return back()->with('ok', 'Service ajouté au catalogue.');
    }

    public function categorie(Request $r)
    {
        Categorie::create($r->validate(['nom' => 'required|string|max:120', 'sens' => 'required|in:recette,depense']));

        return back()->with('ok', 'Catégorie ajoutée.');
    }

    public function journal(Request $r)
    {
        return view('admin.journal', ['lignes' => Journal::with('user')
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('action', 'like', '%'.$r->q.'%')->orWhere('detail', 'like', '%'.$r->q.'%')))
            ->orderByDesc('id')->paginate(50)->withQueryString()]);
    }

    /** Téléchargement d'une copie de la base (SQLite uniquement). */
    public function sauvegarde()
    {
        abort_unless(config('database.default') === 'sqlite', 404, 'Sauvegarde intégrée disponible uniquement avec SQLite.');
        $copie = storage_path('app/sauvegarde-'.now()->format('Ymd-His').'.sqlite');
        DB::statement("VACUUM INTO '".str_replace("'", "''", $copie)."'");
        Erp::journal('Téléchargement d\'une sauvegarde');

        return response()->download($copie)->deleteFileAfterSend();
    }

    /** Services internes (organigramme) : nom et chef de service. */
    public function departement(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:120|unique:departements,nom', 'responsable_id' => 'nullable|exists:users,id']);
        $dep = \App\Models\Departement::create($d);
        if ($dep->responsable_id) {
            User::whereKey($dep->responsable_id)->whereNull('departement_id')->update(['departement_id' => $dep->id]);
        }
        Erp::journal('Création de service', 'departement', $dep->id, $dep->nom);

        return back()->with('ok', 'Service « '.$dep->nom.' » créé.');
    }

    public function majDepartement(Request $r, \App\Models\Departement $departement)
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
        return view('admin.droits', ['matrice' => \App\Support\Permissions::matrice(), 'modifie' => DB::table('permissions')->exists()]);
    }

    public function enregistrerDroits(Request $r)
    {
        $r->validate(['droits' => 'required|array']);
        $avant = \App\Support\Permissions::matrice();
        \App\Support\Permissions::enregistrer($r->input('droits'));
        $apres = \App\Support\Permissions::matrice();
        $changes = [];
        foreach ($apres as $role => $modules) {
            foreach ($modules as $module => $v) {
                $a = $avant[$role][$module] ?? [];
                if (($a['niveau'] ?? null) !== ($v['niveau'] ?? null) || ($a['portee'] ?? null) !== ($v['portee'] ?? null)) {
                    $changes[] = User::ROLES[$role].' / '.\App\Support\Permissions::MODULES[$module][0].' : '.(\App\Support\Permissions::NIVEAUX[$v['niveau']] ?? $v['niveau'])
                        .(! empty($v['portee']) && $v['niveau'] !== 'aucun' ? ' ('.\App\Support\Permissions::PORTEES[$v['portee']].')' : '');
                }
            }
        }
        Erp::journal('Modification des droits', 'permissions', null, $changes ? implode(' ; ', $changes) : 'aucun changement');

        return back()->with('ok', $changes ? count($changes).' droit(s) modifié(s).' : 'Aucun changement.');
    }

    public function reinitialiserDroits()
    {
        \App\Support\Permissions::reinitialiser();
        Erp::journal('Réinitialisation des droits', 'permissions', null, 'Retour aux valeurs par défaut');

        return back()->with('ok', 'Droits remis aux valeurs par défaut.');
    }
}
