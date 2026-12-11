<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EspaceClientController;
use App\Models\Actualite;
use App\Models\ActualitePhoto;
use App\Models\CompteClient;
use App\Models\Document;
use App\Models\Message;
use App\Models\Projet;
use App\Support\EspaceClient;
use App\Support\Messagerie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;

/**
 * API de l'espace client pour l'application mobile (jeton Sanctum d'un CompteClient, middleware espace_client).
 * Mêmes règles que le portail web : seulement les projets visibles du client, jamais de donnée interne.
 * Les fichiers s'ouvrent par des liens signés valables 30 minutes, revérifiés à l'ouverture.
 */
class EspaceClientApiController extends Controller
{
    /** Profil renvoyé à la connexion et par GET /api/client/moi. */
    public static function profil(CompteClient $c): array
    {
        $c->loadMissing('tiers:id,nom');

        return ['id' => $c->id, 'nom' => $c->name, 'email' => $c->email, 'telephone' => $c->telephone, 'societe' => $c->tiers?->nom,
            'notifications_email' => (bool) $c->notifications_email, 'notifications_push' => (bool) $c->notifications_push];
    }

    // --- Lien d'invitation ouvert dans l'application (sans connexion) ---

    /**
     * État du lien reçu par e-mail, pour l'écran « Choisir mon mot de passe ». L'adresse n'est donnée que
     * pour un lien encore valable.
     * GET /api/client/invitation/{jeton}
     */
    public function invitation(string $jeton)
    {
        ['etat' => $etat, 'compte' => $c] = EspaceClient::etatJeton($jeton);

        return ['etat' => $etat, 'duree' => EspaceClient::dureeInvitation()] + ($etat === 'valide'
            ? ['email' => $c->email, 'nom' => $c->name, 'premiere' => ! $c->active_le, 'expire_le' => $c->jeton_expire->toIso8601String()]
            : []);
    }

    /**
     * Le client choisit son mot de passe depuis l'application ; il se connecte ensuite avec son adresse et ce mot de passe.
     * POST /api/client/invitation/{jeton} {password, password_confirmation, accepte}
     */
    public function activer(Request $r, string $jeton)
    {
        ['etat' => $etat, 'compte' => $c] = EspaceClient::etatJeton($jeton);
        if ($etat !== 'valide') {
            return response()->json(['message' => $etat === 'expire' ? 'Ce lien a expiré. Demandez-en un nouveau.' : 'Ce lien n\'est plus valable.', 'etat' => $etat], 410);
        }
        $r->validate(['password' => EspaceClient::regleMotDePasse(), 'accepte' => $c->active_le ? 'nullable' : 'accepted'],
            ['password.min' => 'Le mot de passe doit faire au moins 8 caractères.', 'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.',
                'accepte.accepted' => 'Acceptez la politique de confidentialité pour activer votre compte.']);
        $premiere = ! $c->active_le;
        EspaceClient::definirMotDePasse($c, $r->input('password'));

        return ['ok' => true, 'email' => $c->email, 'message' => $premiere ? 'Votre compte est activé. Connectez-vous avec votre adresse e-mail et ce mot de passe.' : 'Votre mot de passe est changé. Connectez-vous avec ce nouveau mot de passe.'];
    }

    /**
     * Lien expiré : un nouveau lien part à l'adresse du compte. Même réponse dans tous les cas.
     * POST /api/client/invitation/{jeton}/renvoyer
     */
    public function renvoyer(string $jeton)
    {
        EspaceClient::renouvelerLien($jeton);

        return ['ok' => true, 'message' => 'Un nouveau lien vient de partir à l\'adresse e-mail de votre compte. Ouvrez-le sur ce téléphone.'];
    }

    /** GET /api/client/moi */
    public function moi(Request $r)
    {
        return ['client' => self::profil($r->user())];
    }

    /** GET /api/client/projets */
    public function projets(Request $r)
    {
        $c = $r->user();
        $nonLus = EspaceClient::nonLus($c);
        $projets = $c->projets()->with(['phases', 'taches'])->orderByRaw("CASE WHEN statut = 'Terminé' THEN 1 ELSE 0 END")->orderByDesc('id')->get();

        return ['projets' => $projets->map(function (Projet $p) use ($nonLus, $c) {
            $res = EspaceClient::resume($p);
            $res['photo'] = $res['photo'] ? self::lienPhoto($res['photo'], $c) : null;
            $res['non_lus'] = $nonLus[$p->id] ?? 0;

            return $res;
        })->values()];
    }

    /** GET /api/client/projets/{projet} : avancement, étapes, jalons, dernières actualités, documents et finances. */
    public function projet(Request $r, Projet $projet)
    {
        $c = $r->user();
        abort_unless($c->voitProjet($projet), 404);
        $projet->load(['phases', 'taches', 'jalons', 'chef:id,name,telephone']);
        $etapes = EspaceClient::etapes($projet);
        $finances = EspaceClient::finances($projet);
        if ($finances['devis']) {
            $finances['devis']['lien'] = self::signe('devis', $finances['devis']['id'], $c);
        }
        $finances['factures'] = array_map(fn ($f) => $f + ['lien' => self::signe('facture', $f['id'], $c)], $finances['factures']);

        return [
            'projet' => [
                'id' => $projet->id, 'nom' => $projet->nom, 'statut' => $projet->statut, 'avancement' => $projet->avancement(),
                'debut' => $projet->debut?->toDateString(), 'fin' => $projet->fin?->toDateString(),
                'chef' => $projet->chef ? ['nom' => $projet->chef->name] : null,
                'non_lus' => EspaceClient::nonLus($c)[$projet->id] ?? 0,
            ],
            'etapes' => $etapes,
            'etape_actuelle' => EspaceClient::etapeActuelle($etapes),
            'jalons' => $projet->jalons->sortBy('echeance')->values()->map(fn ($j) => ['nom' => $j->nom, 'echeance' => $j->echeance?->toDateString(), 'atteint' => (bool) $j->atteint]),
            'actualites' => $projet->actualites()->with('photos')->limit(20)->get()->map(fn ($a) => self::actualite($a, $c)),
            'documents' => Document::where('projet_id', $projet->id)->where('visible_client', true)->latest('id')->get()
                ->map(fn ($d) => ['id' => $d->id, 'nom' => $d->nom, 'date' => $d->created_at?->toDateString(), 'lien' => self::signe('document', $d->id, $c)]),
            'finances' => $finances,
        ];
    }

    /** GET /api/client/projets/{projet}/actualites?avant={id} : actualités plus anciennes (pages de 20). */
    public function actualites(Request $r, Projet $projet)
    {
        $c = $r->user();
        abort_unless($c->voitProjet($projet), 404);
        $q = $projet->actualites()->with('photos')->limit(20);
        if ($r->integer('avant')) {
            $q->where('id', '<', $r->integer('avant'));
        }

        return ['actualites' => $q->get()->map(fn ($a) => self::actualite($a, $c))];
    }

    /** GET /api/client/projets/{projet}/echanges : fil avec l'équipe (marqué lu). */
    public function echanges(Request $r, Projet $projet)
    {
        $c = $r->user();
        abort_unless($c->voitProjet($projet), 404);
        $conv = EspaceClient::conversation($projet);
        $messages = EspaceClient::messages($conv);
        EspaceClient::marquerLu($c, $conv);

        return ['messages' => $messages->map(fn (Message $m) => self::message($m, $c))->values()];
    }

    /** POST /api/client/projets/{projet}/echanges {texte, justificatif?} */
    public function ecrire(Request $r, Projet $projet)
    {
        $c = $r->user();
        abort_unless($c->voitProjet($projet), 404);
        $r->validate(['texte' => 'nullable|string|max:5000', 'justificatif' => 'nullable|file|'.Messagerie::FICHIERS], Messagerie::messagesErreur());
        $m = EspaceClient::ecrire($c, $projet, (string) $r->input('texte'), $r->file('justificatif'));

        return ['message' => self::message($m->load('compteClient:id,name'), $c)];
    }

    /** POST /api/client/mot-de-passe {actuel, password, password_confirmation} : les autres appareils sont déconnectés. */
    public function motDePasse(Request $r)
    {
        $c = $r->user();
        $r->validate(['actuel' => 'required|string', 'password' => EspaceClient::regleMotDePasse()],
            ['password.min' => 'Le mot de passe doit faire au moins 8 caractères.', 'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.']);
        abort_unless(Hash::check($r->input('actuel'), $c->password), 422, 'Mot de passe actuel incorrect.');
        EspaceClient::definirMotDePasse($c, $r->input('password'));
        $jeton = $c->createToken('mobile', ['client'], now()->addDays(30))->plainTextToken;

        return ['ok' => true, 'token' => $jeton];
    }

    /** POST /api/client/notifications {notifications_email, notifications_push} */
    public function preferences(Request $r)
    {
        $c = $r->user();
        $c->forceFill(['notifications_email' => $r->boolean('notifications_email', $c->notifications_email), 'notifications_push' => $r->boolean('notifications_push', $c->notifications_push)])->save();

        return ['client' => self::profil($c)];
    }

    /** POST /api/client/deconnexion */
    public function deconnexion(Request $r)
    {
        $r->user()->currentAccessToken()?->delete();

        return ['ok' => true];
    }

    // --- Mise en forme ---

    private static function actualite(Actualite $a, CompteClient $c): array
    {
        return ['id' => $a->id, 'texte' => $a->texte, 'date' => $a->created_at?->toIso8601String(),
            'photos' => $a->photos->map(fn (ActualitePhoto $ph) => self::lienPhoto($ph->id, $c))->values()];
    }

    private static function message(Message $m, CompteClient $c): array
    {
        $supprime = $m->estSupprime();

        return [
            'id' => $m->id, 'moi' => $m->compte_client_id === $c->id, 'client' => $m->compte_client_id !== null,
            'auteur' => $m->compte_client_id ? ($m->compteClient?->name ?? 'Client') : ($m->user?->name ?? 'L\'équipe'),
            'texte' => $supprime ? null : $m->texte, 'supprime' => $supprime, 'date' => $m->created_at?->toIso8601String(),
            'fichier' => ! $supprime && $m->fichier ? ['nom' => $m->fichier_nom, 'image' => $m->estImage(), 'vocal' => $m->estVocal(), 'duree' => $m->duree, 'lien' => self::signe('message', $m->id, $c)] : null,
        ];
    }

    private static function lienPhoto(int $id, CompteClient $c): string
    {
        return self::signe('photo', $id, $c);
    }

    /** Lien signé (30 minutes) vers un fichier, lié au compte ; EspaceClientController::fichierSigne revérifie les droits. */
    public static function signe(string $type, int $id, CompteClient $c): string
    {
        return URL::temporarySignedRoute('client.fichier', now()->addMinutes(30), ['type' => $type, 'id' => $id, 'compte' => $c->id]);
    }
}
