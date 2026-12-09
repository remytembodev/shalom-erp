<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Sondage;
use App\Models\User;
use App\Support\Messagerie;
use App\Support\Push;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

/** Messagerie sur le mobile : mêmes règles que le web (App\Support\Messagerie). */
class MessagerieApiController extends Controller
{
    /** Écran mobile d'une fiche jointe (/prospects/3 → fiche prospect), sinon null : le lien s'ouvre alors sur le web. */
    private static function cible(?string $lien): ?array
    {
        if (! $lien) {
            return null;
        }
        if (preg_match('#^/(stock|factures)/(\d+)$#', $lien, $m)) {
            return ['nom' => ['stock' => 'article', 'factures' => 'facture'][$m[1]], 'id' => (int) $m[2]];
        }

        return Push::cible($lien);
    }

    private static function message(Message $m, User $moi, ?Collection $lecteurs = null): array
    {
        $supprime = $m->estSupprime();

        return [
            'genre' => $m->genre ?? 'texte', 'duree' => $m->duree,
            'sondage' => ! $supprime && $m->genre === 'sondage' && $m->sondage ? Messagerie::resultats($m->sondage, $moi) : null,
            'reactions' => $supprime || ! $m->relationLoaded('reactions') ? [] : Messagerie::reactions($m, $moi),
            // Lu par : sur mes messages seulement
            'lecture' => $lecteurs && $m->user_id === $moi->id && ! $supprime ? Messagerie::lecture($m, $lecteurs) : null,
            'id' => $m->id, 'auteur' => $m->auteurNom(), 'auteur_id' => $m->user_id ?? -$m->compte_client_id, 'mien' => $m->user_id === $moi->id,
            'direction' => in_array($m->user?->role, ['direction', 'admin'], true),
            'date' => $m->created_at->toIso8601String(), 'texte' => $supprime ? null : $m->texte, 'supprime' => $supprime,
            'lien' => $supprime || ! $m->lien ? null : ['titre' => $m->lien_titre, 'chemin' => $m->lien, 'cible' => self::cible($m->lien), 'web' => url($m->lien)],
            'fichier' => $supprime || ! $m->fichier ? null : [
                'nom' => $m->fichier_nom, 'taille' => $m->fichier_taille, 'image' => $m->estImage(),
                'chemin' => '/messagerie/messages/'.$m->id.'/fichier',
                // Lien temporaire pour ouvrir un document (PDF, Word…) dans le navigateur du téléphone
                'url' => URL::temporarySignedRoute('messagerie.fichier', now()->addMinutes(30), ['message' => $m->id]),
            ],
            'peut_supprimer' => ! $supprime && ($m->user_id === $moi->id || $moi->estAdmin()),
            'reponses' => $m->relationLoaded('reponses') ? $m->reponses->map(fn ($r) => self::message($r, $moi, $lecteurs))->values() : [],
        ];
    }

    /**
     * Les conversations, la plus récente d'abord (les annonces toujours en tête).
     * GET /api/messagerie
     */
    public function index(Request $r)
    {
        $u = $r->user();
        $liste = Messagerie::conversations($u)->map(fn (Conversation $c) => [
            'id' => $c->id, 'type' => $c->type, 'titre' => $c->titrePour($u), 'non_lus' => $c->non_lus,
            'dernier' => $c->dernier ? ['apercu' => $c->dernier->apercu(), 'genre' => $c->dernier->estSupprime() ? 'texte' : ($c->dernier->estImage() ? 'photo' : $c->dernier->genre), 'auteur' => $c->dernier->user_id === $u->id ? 'Vous' : $c->dernier->auteurNom(), 'date' => $c->dernier->created_at->toIso8601String()] : null,
        ])->values();

        return ['conversations' => $liste, 'non_lus' => $liste->sum('non_lus'), 'direction' => Messagerie::estDirection($u)];
    }

    /** GET /api/messagerie/contacts : collègues à qui écrire. */
    public function contacts(Request $r)
    {
        return Messagerie::collegues($r->user())->map(fn ($p) => ['id' => $p->id, 'nom' => $p->name, 'role' => User::ROLES[$p->role] ?? $p->role])->values();
    }

    /**
     * Le fil (100 derniers messages ; pour les annonces, chaque annonce avec ses réponses) ; marque tout comme lu.
     * GET /api/messagerie/{conversation}
     */
    public function show(Request $r, Conversation $conversation)
    {
        $u = $r->user();
        abort_unless(Messagerie::peutVoir($u, $conversation), 403);
        $conversation->load('membres:id,name,role');
        $messages = Message::with(Messagerie::AVEC)->where('conversation_id', $conversation->id)
            ->when($conversation->estAnnonces(), fn ($q) => $q->whereNull('parent_id')->with(array_map(fn ($x) => 'reponses.'.$x, Messagerie::AVEC)))
            ->orderByDesc('id')->limit(100)->get()->reverse()->values();
        Messagerie::marquerLu($u, $conversation);
        $autre = $conversation->interlocuteur($u);
        $lecteurs = Messagerie::lecteurs($conversation);

        return [
            'conversation' => [
                'id' => $conversation->id, 'type' => $conversation->type, 'titre' => $conversation->titrePour($u),
                'sous_titre' => match ($conversation->type) {
                    'annonces' => Messagerie::estDirection($u) ? 'Ce que vous publiez est envoyé à toute l\'équipe.' : 'Les messages de la direction à toute l\'équipe.',
                    'groupe' => $conversation->membres->pluck('name')->sort()->implode(', '),
                    'client' => 'Le client lit ce fil depuis son espace client',
                    default => $autre ? (User::ROLES[$autre->role] ?? $autre->role).' · conversation privée' : 'Conversation privée',
                },
                // Annonces : seule la direction publie ; les autres répondent sous une annonce
                'peut_ecrire' => ! $conversation->estAnnonces() || Messagerie::estDirection($u),
            ],
            'messages' => $messages->map(fn ($m) => self::message($m, $u, $lecteurs))->values(),
            'reactions' => Messagerie::REACTIONS,
        ];
    }

    /** POST /api/messagerie/{conversation}/messages (texte, fichier, lien, lien_titre, parent_id) */
    public function envoyer(Request $r, Conversation $conversation)
    {
        // L'application envoie ses fichiers sous le nom « justificatif » (envoi commun avec la file hors ligne) ;
        // genre=vocal indique un message vocal
        $fichier = $r->file('fichier');
        $vocal = $r->file('vocal');
        if ($r->hasFile('justificatif') && ! $fichier && ! $vocal) {
            $r->input('genre') === 'vocal' ? $vocal = $r->file('justificatif') : $fichier = $r->file('justificatif');
        }
        $d = Validator::make($r->except(['justificatif', 'fichier', 'vocal']) + array_filter(['fichier' => $fichier, 'vocal' => $vocal]),
            Messagerie::regles(), Messagerie::messagesErreur())->validate();
        $m = Messagerie::envoyer($r->user(), $conversation, $d, $fichier, $vocal);

        return response()->json(self::message($m->load(Messagerie::AVEC), $r->user()), 201);
    }

    /** POST /api/messagerie/prive {user_id} → la conversation privée avec ce collègue. */
    public function prive(Request $r)
    {
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id']);

        return ['id' => Messagerie::prive($r->user(), User::findOrFail($d['user_id']))->id];
    }

    /** POST /api/messagerie/messages/{message}/supprimer */
    public function supprimer(Request $r, Message $message)
    {
        Messagerie::supprimer($r->user(), $message);

        return ['ok' => true];
    }

    /** GET /api/messagerie/messages/{message}/fichier : photo affichée dans le fil (jeton de session). */
    public function fichier(Request $r, Message $message)
    {
        abort_unless($message->fichier && Messagerie::peutVoir($r->user(), $message->conversation), 404);

        return Messagerie::servirFichier($message);
    }

    /** POST /api/messagerie/sondages/{sondage}/voter {options: [id…]} → résultats à jour */
    public function voter(Request $r, Sondage $sondage)
    {
        $d = $r->validate(['options' => 'nullable|array', 'options.*' => 'integer']);
        Messagerie::voter($r->user(), $sondage, $d['options'] ?? []);

        return Messagerie::resultats($sondage->fresh(), $r->user());
    }

    /** POST /api/messagerie/sondages/{sondage}/clore {rouvrir?} */
    public function clore(Request $r, Sondage $sondage)
    {
        Messagerie::clore($r->user(), $sondage, ! $r->boolean('rouvrir'));

        return Messagerie::resultats($sondage->fresh(), $r->user());
    }

    /** POST /api/messagerie/messages/{message}/reagir {emoji} */
    public function reagir(Request $r, Message $message)
    {
        Messagerie::reagir($r->user(), $message, (string) $r->input('emoji'));

        return ['reactions' => Messagerie::reactions($message->load('reactions.user:id,name'), $r->user())];
    }

    /** GET /messagerie/fichier-signe/{message} : document ouvert par le navigateur du téléphone, avec un lien signé de 30 minutes. */
    public function fichierSigne(Message $message)
    {
        abort_unless($message->fichier, 404);

        return Messagerie::servirFichier($message);
    }

    /** GET /api/messagerie/fiches?q= : fiches à joindre. */
    public function fiches(Request $r)
    {
        return collect(Messagerie::fiches($r->user(), trim((string) $r->query('q'))))
            ->map(fn ($f) => ['titre' => $f['titre'], 'detail' => $f['detail'], 'lien' => $f['lien']])->values();
    }
}
