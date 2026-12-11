<?php

namespace App\Http\Controllers;

use App\Models\Actualite;
use App\Models\ActualitePhoto;
use App\Models\CompteClient;
use App\Models\Document;
use App\Models\Projet;
use App\Models\Tiers;
use App\Support\Erp;
use App\Support\EspaceClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Côté équipe de l'espace client : inviter les contacts d'un client, publier des actualités de chantier,
 * choisir les documents visibles et ouvrir les échanges avec le client dans la messagerie.
 */
class ComptesClientsController extends Controller
{
    /** POST /prospects/{tiers}/comptes-clients : invite un contact du client (e-mail avec le lien d'activation). */
    public function inviter(Request $r, Tiers $tiers)
    {
        $u = $r->user();
        abort_unless(EspaceClient::peutGerer($u) && $tiers->visiblePar($u), 403);
        $d = $r->validate(['email' => 'required|email|max:190', 'nom' => 'nullable|string|max:120', 'telephone' => 'nullable|string|max:30'],
            ['email.required' => 'Indiquez l\'adresse e-mail du client.', 'email.email' => 'Adresse e-mail invalide.']);
        $c = EspaceClient::inviter($u, $tiers, $d['nom'] ?? null, $d['email'], $d['telephone'] ?? null);

        return back()->with('ok', "Invitation envoyée à {$c->email}. Le lien est valable ".EspaceClient::dureeInvitation().'.');
    }

    /** POST /comptes-clients/{compte}/inviter : renvoie le lien d'activation. */
    public function renvoyer(Request $r, CompteClient $compte)
    {
        $this->autoriser($r, $compte);
        abort_if(! $compte->actif, 422, 'Réactivez d\'abord ce compte.');
        abort_if((bool) $compte->active_le, 422, 'Ce compte est déjà activé : le client peut utiliser « mot de passe oublié ».');
        $ok = EspaceClient::envoyerInvitation($compte, $r->user());
        Erp::journal('Invitation client renvoyée', 'compte_client', $compte->id);

        return $ok ? back()->with('ok', "Nouveau lien envoyé à {$compte->email} (valable ".EspaceClient::dureeInvitation().'). L\'ancien ne fonctionne plus.')
            : back()->withErrors(['email' => 'L\'e-mail n\'a pas pu partir : vérifiez les réglages d\'envoi (Administration).']);
    }

    /** POST /comptes-clients/{compte}/activer {actif} : coupe ou rend l'accès à l'espace client. */
    public function basculer(Request $r, CompteClient $compte)
    {
        $this->autoriser($r, $compte);
        EspaceClient::basculer($r->user(), $compte, $r->boolean('actif'));

        return back()->with('ok', $r->boolean('actif') ? 'Accès rétabli.' : 'Accès à l\'espace client coupé.');
    }

    private function autoriser(Request $r, CompteClient $c): void
    {
        abort_unless(EspaceClient::peutGerer($r->user()) && $c->tiers?->visiblePar($r->user()), 403);
    }

    /** POST /projets/{projet}/visible-client {visible} : montrer ou cacher le projet dans l'espace client. */
    public function visibleProjet(Request $r, Projet $projet)
    {
        abort_unless(EspaceClient::peutPublier($r->user(), $projet), 403);
        $projet->update(['visible_client' => $r->boolean('visible')]);

        return back()->with('ok', $projet->visible_client ? 'Le client voit ce projet dans son espace.' : 'Projet caché de l\'espace client.');
    }

    /** POST /projets/{projet}/actualites {texte, photos[]} */
    public function publier(Request $r, Projet $projet)
    {
        abort_unless(EspaceClient::peutPublier($r->user(), $projet), 403);
        $r->validate(['texte' => 'required|string|max:3000', 'photos' => 'nullable|array|max:10', 'photos.*' => EspaceClient::PHOTOS],
            ['texte.required' => 'Décrivez où en est le chantier.', 'photos.max' => '10 photos au plus.', 'photos.*.image' => 'Seules des photos sont acceptées.', 'photos.*.max' => 'Une photo dépasse 10 Mo.']);
        EspaceClient::publier($r->user(), $projet, $r->input('texte'), $r->file('photos', []));
        $comptes = CompteClient::where('tiers_id', $projet->tiers_id)->where('actif', true)->whereNotNull('active_le')->count();

        return back()->with('ok', 'Actualité publiée.'.($projet->visible_client && $comptes ? ' '.pluriel($comptes, 'contact(s) du client prévenu(s)').'.' : ''));
    }

    /** POST /actualites/{actualite}/supprimer */
    public function retirer(Request $r, Actualite $actualite)
    {
        EspaceClient::retirerActualite($r->user(), $actualite);

        return back()->with('ok', 'Actualité retirée.');
    }

    /** GET /actualites/photos/{photo} : photo d'une actualité, pour l'équipe. */
    public function photo(Request $r, ActualitePhoto $photo)
    {
        Gate::authorize('view', $photo->actualite->projet);
        abort_unless(Storage::exists($photo->fichier), 404);

        return Storage::response($photo->fichier, $photo->nom, ['X-Content-Type-Options' => 'nosniff']);
    }

    /** POST /documents/{document}/visible-client {visible} : le client peut-il ouvrir ce document ? */
    public function documentVisible(Request $r, Document $document)
    {
        $p = $document->projet_id ? Projet::find($document->projet_id) : null;
        abort_unless($p && EspaceClient::peutPublier($r->user(), $p), 403);
        $document->update(['visible_client' => $r->boolean('visible')]);
        Erp::journal($document->visible_client ? 'Document montré au client' : 'Document caché au client', 'projet', $p->id, $document->nom);

        return back()->with('ok', $document->visible_client ? "« {$document->nom} » est visible du client." : "« {$document->nom} » n'est plus visible du client.");
    }

    /** POST /projets/{projet}/echanges : ouvre la conversation avec le client dans la messagerie. */
    public function echanges(Request $r, Projet $projet)
    {
        Gate::authorize('view', $projet);
        $c = EspaceClient::conversation($projet);
        // Qui voit le projet peut rejoindre les échanges (le chef de projet et la direction y sont déjà)
        DB::table('conversation_membres')->insertOrIgnore(['conversation_id' => $c->id, 'user_id' => $r->user()->id, 'dernier_lu_id' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return redirect('/messagerie/'.$c->id);
    }
}
