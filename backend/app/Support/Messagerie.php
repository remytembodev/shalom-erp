<?php

namespace App\Support;

use App\Http\Controllers\RechercheController;
use App\Mail\MessageErp;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\Sondage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Règles de la messagerie interne.
 * - Annonces : la direction publie pour tout le monde ; chacun peut répondre sous une annonce (réponses visibles de tous).
 * - Privé : n'importe qui écrit à n'importe quel collègue, en tête à tête.
 * - Groupes : créés et composés par la direction (ex. « Commerciaux »), chaque membre écrit.
 */
class Messagerie
{
    /** Pièces jointes acceptées : photos et documents de bureau, 10 Mo au plus. */
    public const FICHIERS = 'mimes:jpg,jpeg,png,webp,heic,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv|max:10240';

    /** Messages vocaux : enregistrés par le navigateur (webm, ogg) ou le téléphone (m4a, aac, 3gp), 10 Mo au plus. */
    public const VOCAUX = 'mimetypes:audio/webm,video/webm,audio/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a,audio/m4a,audio/aac,audio/x-aac,audio/aacp,audio/mpeg,audio/wav,audio/x-wav,audio/3gpp,video/3gpp|max:10240';

    /** Relations chargées avec chaque message affiché. */
    public const AVEC = ['user:id,name,role', 'compteClient:id,name', 'sondage.options.votes.user:id,name', 'reactions.user:id,name'];

    /** Réactions rapides proposées sous un message. */
    public const REACTIONS = ['👍', '❤️', '😂', '😮', '🙏', '✅'];

    /** Peut publier une annonce et gérer les groupes : la direction et l'administrateur. */
    public static function estDirection(User $u): bool
    {
        return in_array($u->role, ['direction', 'admin'], true) && $u->actif;
    }

    /** Le canal « Annonces », créé au premier usage ; l'utilisateur y est inscrit pour suivre ce qu'il a lu. */
    public static function annonces(?User $u = null): Conversation
    {
        $c = Conversation::firstOrCreate(['cle' => 'annonces'], ['type' => 'annonces', 'nom' => 'Annonces']);
        if ($u) {
            DB::table('conversation_membres')->insertOrIgnore(['conversation_id' => $c->id, 'user_id' => $u->id, 'dernier_lu_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $c;
    }

    /** Membre inscrit de la conversation (groupe ou fil privé). */
    public static function estMembre(User $u, Conversation $c): bool
    {
        return DB::table('conversation_membres')->where('conversation_id', $c->id)->where('user_id', $u->id)->exists();
    }

    /** Tout le monde lit les annonces ; une conversation privée ou un groupe seulement ses membres. */
    public static function peutVoir(User $u, Conversation $c): bool
    {
        return $u->actif && ($c->estAnnonces() || self::estMembre($u, $c));
    }

    /** Conversations de l'utilisateur, les annonces en premier puis les plus récentes, avec le nombre de messages non lus. */
    public static function conversations(User $u): Collection
    {
        self::annonces($u);
        $liste = Conversation::query()
            ->whereIn('id', DB::table('conversation_membres')->where('user_id', $u->id)->select('conversation_id'))
            ->with(['membres:id,name,role,actif', 'projet:id,nom,tiers_id', 'projet.tiers:id,nom'])
            ->get();
        $nonLus = self::nonLusParConversation($u);
        $derniers = Message::whereIn('id', Message::selectRaw('max(id)')->whereIn('conversation_id', $liste->pluck('id'))->groupBy('conversation_id'))
            ->with(['user:id,name', 'compteClient:id,name'])->get()->keyBy('conversation_id');

        return $liste->each(function (Conversation $c) use ($nonLus, $derniers) {
            $c->non_lus = (int) ($nonLus[$c->id] ?? 0);
            $c->dernier = $derniers[$c->id] ?? null;
        })->sort(function ($a, $b) {
            if ($a->estAnnonces() !== $b->estAnnonces()) {
                return $a->estAnnonces() ? -1 : 1;
            }

            return ($b->dernier_message_le?->timestamp ?? $b->created_at->timestamp) <=> ($a->dernier_message_le?->timestamp ?? $a->created_at->timestamp);
        })->values();
    }

    /** @return array<int,int> conversation_id => messages non lus (écrits par les autres) */
    public static function nonLusParConversation(User $u): array
    {
        return DB::table('messages as m')
            ->join('conversation_membres as cm', fn ($j) => $j->on('cm.conversation_id', '=', 'm.conversation_id')->where('cm.user_id', '=', $u->id))
            ->whereColumn('m.id', '>', 'cm.dernier_lu_id')->where(fn ($q) => $q->whereNull('m.user_id')->orWhere('m.user_id', '!=', $u->id))->whereNull('m.supprime_le')
            ->groupBy('m.conversation_id')->selectRaw('m.conversation_id, count(*) as n')->pluck('n', 'conversation_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** Nombre total de messages non lus (pastille du menu). */
    public static function nonLus(User $u): int
    {
        self::annonces($u);

        return array_sum(self::nonLusParConversation($u));
    }

    /** Marque tout le fil comme lu par l'utilisateur. */
    public static function marquerLu(User $u, Conversation $c): void
    {
        $max = (int) Message::where('conversation_id', $c->id)->max('id');
        DB::table('conversation_membres')->where('conversation_id', $c->id)->where('user_id', $u->id)
            ->where('dernier_lu_id', '<', $max)->update(['dernier_lu_id' => $max, 'updated_at' => now()]);
    }

    /** Conversation privée avec un collègue : la même à chaque fois. */
    public static function prive(User $moi, User $autre): Conversation
    {
        if ($moi->id === $autre->id || ! $autre->actif) {
            throw ValidationException::withMessages(['user_id' => 'Choisissez un collègue dont le compte est actif.']);
        }
        $ids = [min($moi->id, $autre->id), max($moi->id, $autre->id)];

        return DB::transaction(function () use ($ids, $moi) {
            $c = Conversation::firstOrCreate(['cle' => 'prive:'.implode('-', $ids)], ['type' => 'prive', 'auteur_id' => $moi->id]);
            foreach ($ids as $id) {
                DB::table('conversation_membres')->insertOrIgnore(['conversation_id' => $c->id, 'user_id' => $id, 'dernier_lu_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $c;
        });
    }

    /** Crée un groupe (la direction) ; son auteur en fait toujours partie. */
    public static function creerGroupe(User $auteur, string $nom, array $membres): Conversation
    {
        abort_unless(self::estDirection($auteur), 403);

        return DB::transaction(function () use ($auteur, $nom, $membres) {
            $c = Conversation::create(['type' => 'groupe', 'nom' => trim($nom), 'auteur_id' => $auteur->id]);
            self::composer($c, $auteur, $membres);
            Erp::journal('Groupe de messagerie créé', 'conversation', $c->id, $c->nom);

            return $c;
        });
    }

    /** Renomme un groupe et fixe ses membres (la direction). Les personnes retirées ne voient plus le fil. */
    public static function modifierGroupe(User $u, Conversation $c, string $nom, array $membres): void
    {
        abort_unless(self::estDirection($u) && $c->type === 'groupe', 403);
        DB::transaction(function () use ($u, $c, $nom, $membres) {
            $c->update(['nom' => trim($nom)]);
            self::composer($c, $u, $membres);
        });
        Erp::journal('Groupe de messagerie modifié', 'conversation', $c->id, $c->nom);
    }

    private static function composer(Conversation $c, User $auteur, array $membres): void
    {
        $ids = User::where('actif', true)->whereIn('id', array_map('intval', $membres))->pluck('id')->push($auteur->id)->unique();
        if ($ids->count() < 2) {
            throw ValidationException::withMessages(['membres' => 'Choisissez au moins une autre personne.']);
        }
        DB::table('conversation_membres')->where('conversation_id', $c->id)->whereNotIn('user_id', $ids)->delete();
        foreach ($ids as $id) {
            DB::table('conversation_membres')->insertOrIgnore(['conversation_id' => $c->id, 'user_id' => $id, 'dernier_lu_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Règles de saisie d'un message (texte, pièce jointe, lien vers une fiche). */
    public static function regles(): array
    {
        return [
            'texte' => 'nullable|string|max:5000',
            'fichier' => 'nullable|file|'.self::FICHIERS,
            'lien' => ['nullable', 'string', 'max:190', 'regex:#^/[A-Za-z0-9][A-Za-z0-9/_\-]*$#'],
            'lien_titre' => 'nullable|string|max:190',
            'parent_id' => 'nullable|integer',
            'vocal' => 'nullable|file|'.self::VOCAUX,
            'duree' => 'nullable|integer|min:0|max:3600',
            'sondage' => 'nullable|array',
            'sondage.question' => 'required_with:sondage|nullable|string|max:300',
            'sondage.options' => 'required_with:sondage|array|max:10',
            'sondage.options.*' => 'nullable|string|max:150',
            'sondage.multiple' => 'nullable|boolean',
        ];
    }

    /** Messages d'erreur en clair, communs au web et au mobile. */
    public static function messagesErreur(): array
    {
        return [
            'fichier.mimes' => 'Joignez une photo ou un document (PDF, Word, Excel, PowerPoint, texte).',
            'fichier.max' => 'Le fichier dépasse 10 Mo.', 'lien.regex' => 'Choisissez la fiche dans la liste proposée.',
            'vocal.mimetypes' => 'Ce message vocal n\'a pas pu être lu. Réessayez l\'enregistrement.', 'vocal.max' => 'Le message vocal dépasse 10 Mo.',
            'sondage.question.required_with' => 'Écrivez la question du sondage.', 'sondage.options.max' => '10 réponses au plus.',
        ];
    }

    /**
     * Enregistre un message et prévient les destinataires.
     * Annonces : un message sans parent est une annonce (direction seulement) ; avec parent, une réponse sous l'annonce.
     */
    public static function envoyer(User $u, Conversation $c, array $d, ?UploadedFile $fichier = null, ?UploadedFile $vocal = null): Message
    {
        abort_unless(self::peutVoir($u, $c), 403);
        $texte = trim((string) ($d['texte'] ?? ''));
        $lien = $d['lien'] ?? null;
        $sondage = self::sondageSaisi($d['sondage'] ?? null);
        if ($vocal) {
            $fichier = $vocal;   // le vocal occupe la place de la pièce jointe
        }
        if ($texte === '' && ! $fichier && ! $lien && ! $sondage) {
            throw ValidationException::withMessages(['texte' => 'Écrivez un message, joignez un fichier ou une fiche.']);
        }
        if ($c->estClient() && ($sondage || $lien)) {
            throw ValidationException::withMessages(['texte' => 'Le client voit ce fil : les sondages et les fiches internes n\'y sont pas possibles.']);
        }
        if ($sondage && ! empty($d['parent_id'])) {
            throw ValidationException::withMessages(['sondage.question' => 'Un sondage ne peut pas être une réponse : publiez-le dans la conversation.']);
        }
        $parent = null;
        if ($c->estAnnonces()) {
            if (! empty($d['parent_id'])) {
                $parent = Message::where('conversation_id', $c->id)->whereNull('parent_id')->whereNull('supprime_le')->find($d['parent_id']);
                if (! $parent) {
                    throw ValidationException::withMessages(['texte' => 'Cette annonce n\'existe plus.']);
                }
            } elseif (! self::estDirection($u)) {
                throw ValidationException::withMessages(['texte' => 'Seule la direction publie des annonces. Répondez sous une annonce ou écrivez en privé.']);
            }
        }

        $m = DB::transaction(function () use ($u, $c, $texte, $lien, $d, $fichier, $parent, $vocal, $sondage) {
            $nom = $vocal ? 'Message vocal.'.($vocal->guessExtension() ?: 'webm') : $fichier?->getClientOriginalName();
            $m = Message::create([
                'conversation_id' => $c->id, 'user_id' => $u->id, 'parent_id' => $parent?->id,
                'genre' => $sondage ? 'sondage' : ($vocal ? 'vocal' : 'texte'),
                'duree' => $vocal ? min(3600, max(0, (int) ($d['duree'] ?? 0))) : null,
                'texte' => $texte !== '' ? $texte : null,
                'lien' => $lien, 'lien_titre' => $lien ? (trim((string) ($d['lien_titre'] ?? '')) ?: $lien) : null,
                'fichier' => $fichier?->store('messagerie'), 'fichier_nom' => $fichier ? mb_strimwidth((string) $nom, 0, 190) : null,
                'fichier_type' => $fichier?->getMimeType(), 'fichier_taille' => $fichier?->getSize(),
            ]);
            if ($sondage) {
                $so = $m->sondage()->create(['question' => $sondage['question'], 'multiple' => $sondage['multiple']]);
                foreach ($sondage['options'] as $i => $libelle) {
                    $so->options()->create(['libelle' => $libelle, 'ordre' => $i]);
                }
            }
            $c->update(['dernier_message_le' => now()]);
            DB::table('conversation_membres')->where('conversation_id', $c->id)->where('user_id', $u->id)->update(['dernier_lu_id' => $m->id, 'updated_at' => now()]);

            return $m;
        });
        self::prevenir($m->setRelation('conversation', $c)->setRelation('user', $u), $parent);

        return $m;
    }

    /** Efface un message (son auteur, ou l'administrateur) : le texte et la pièce jointe disparaissent, la trace reste. */
    public static function supprimer(User $u, Message $m): void
    {
        abort_unless($m->user_id === $u->id || $u->estAdmin(), 403);
        if ($m->fichier) {
            Storage::delete($m->fichier);
        }
        $m->sondage()?->delete();
        $m->reactions()->delete();
        $m->update(['texte' => null, 'lien' => null, 'lien_titre' => null, 'fichier' => null, 'fichier_nom' => null, 'fichier_type' => null, 'fichier_taille' => null, 'duree' => null, 'supprime_le' => now()]);
        Erp::journal('Message supprimé', 'message', $m->id);
    }

    /**
     * Notifications : une annonce va à tout le monde (e-mail, WhatsApp et téléphone selon les préférences) ;
     * une réponse à l'auteur de l'annonce et à ceux qui ont déjà répondu ; un message privé ou de groupe aux autres membres (téléphone).
     */
    public static function prevenir(Message $m, ?Message $parent = null): void
    {
        $c = $m->conversation;
        $auteur = $m->user;
        $lien = '/messagerie/'.$c->id;
        if ($c->estAnnonces() && ! $parent) {
            $message = new MessageErp('Annonce de '.$auteur->name, (string) ($m->texte ?? $m->apercu()), [], url($lien), 'Lire l\'annonce');
            foreach (User::where('actif', true)->where('id', '!=', $auteur->id)->get() as $dest) {
                Notifier::utilisateur($dest, $message, 'Nouvelle annonce', historique: false);
            }

            return;
        }
        if ($parent) {
            $ids = Message::where('parent_id', $parent->id)->pluck('user_id')->push($parent->user_id);
            $destinataires = User::where('actif', true)->whereIn('id', $ids->unique())->where('id', '!=', $auteur->id)->get();
            $titre = 'Réponse à une annonce : '.$auteur->name;
            $mobile = 'Réponse à une annonce';
        } else {
            $destinataires = $c->membres()->where('users.actif', true)->where('users.id', '!=', $auteur->id)->get();
            $titre = match ($c->type) {
                'groupe' => "Message dans {$c->nom} : {$auteur->name}",
                'client' => "Échanges client {$c->nom} : {$auteur->name}",
                default => 'Message de '.$auteur->name,
            };
            $mobile = 'Nouveau message';
        }
        foreach ($destinataires as $dest) {
            Push::envoyer($dest, $titre, $m->apercu(), $lien, $mobile);
        }
        if ($c->estClient()) {
            EspaceClient::reponseEquipe($m);
        }
    }

    /** Question et réponses d'un sondage saisi, nettoyées (réponses vides et doublons retirés), ou null s'il n'y a pas de sondage. */
    private static function sondageSaisi(?array $s): ?array
    {
        if (! $s || trim((string) ($s['question'] ?? '')) === '') {
            return null;
        }
        $options = collect($s['options'] ?? [])->map(fn ($o) => trim((string) $o))->filter()->unique(fn ($o) => mb_strtolower($o))->values()->all();
        if (count($options) < 2) {
            throw ValidationException::withMessages(['sondage.options' => 'Proposez au moins deux réponses.']);
        }

        return ['question' => trim($s['question']), 'options' => array_slice($options, 0, 10), 'multiple' => ! empty($s['multiple'])];
    }

    /** Vote (ou change son vote) : une seule réponse, ou plusieurs si le sondage le permet ; aucune réponse retire le vote. */
    public static function voter(User $u, Sondage $s, array $optionIds): void
    {
        $m = $s->message;
        abort_unless($m && ! $m->estSupprime() && self::peutVoir($u, $m->conversation), 403);
        if ($s->estClos()) {
            throw ValidationException::withMessages(['options' => 'Ce sondage est clos.']);
        }
        $ids = $s->options()->whereIn('id', array_map('intval', $optionIds))->pluck('id');
        if (! $s->multiple && $ids->count() > 1) {
            throw ValidationException::withMessages(['options' => 'Une seule réponse possible.']);
        }
        DB::transaction(function () use ($u, $s, $ids) {
            $s->votes()->where('user_id', $u->id)->delete();
            foreach ($ids as $id) {
                $s->votes()->create(['option_id' => $id, 'user_id' => $u->id]);
            }
        });
    }

    /** Clôt (ou rouvre) un sondage : son auteur ou l'administrateur. */
    public static function clore(User $u, Sondage $s, bool $clore = true): void
    {
        abort_unless($s->message && ($s->message->user_id === $u->id || $u->estAdmin()), 403);
        $s->update(['clos_le' => $clore ? now() : null]);
    }

    /** Résultats d'un sondage pour l'affichage (web et mobile) : nombre de voix, pourcentage, votants, ce que j'ai choisi. */
    public static function resultats(Sondage $s, User $moi): array
    {
        $s->loadMissing('options.votes.user:id,name');
        $votants = $s->options->flatMap(fn ($o) => $o->votes->pluck('user_id'))->unique();
        $total = max(1, $votants->count());

        return [
            'id' => $s->id, 'question' => $s->question, 'multiple' => $s->multiple, 'clos' => $s->estClos(),
            'votants' => $votants->count(), 'a_vote' => $votants->contains($moi->id),
            'peut_clore' => $s->message && ($s->message->user_id === $moi->id || $moi->estAdmin()),
            'options' => $s->options->map(fn ($o) => [
                'id' => $o->id, 'libelle' => $o->libelle, 'voix' => $o->votes->count(),
                'pourcentage' => (int) round($o->votes->count() * 100 / $total),
                'mien' => $o->votes->contains('user_id', $moi->id),
                'noms' => $o->votes->map(fn ($v) => $v->user?->name)->filter()->values()->all(),
            ])->values()->all(),
        ];
    }

    /** Ajoute ou retire une réaction de l'utilisateur sur un message. */
    public static function reagir(User $u, Message $m, string $emoji): void
    {
        abort_unless(! $m->estSupprime() && self::peutVoir($u, $m->conversation), 403);
        if (! in_array($emoji, self::REACTIONS, true)) {
            throw ValidationException::withMessages(['emoji' => 'Réaction inconnue.']);
        }
        $deja = MessageReaction::where(['message_id' => $m->id, 'user_id' => $u->id, 'emoji' => $emoji])->first();
        $deja ? $deja->delete() : MessageReaction::create(['message_id' => $m->id, 'user_id' => $u->id, 'emoji' => $emoji]);
    }

    /** Réactions regroupées : [['emoji' => '👍', 'nombre' => 3, 'mien' => true, 'noms' => [...]]]. */
    public static function reactions(Message $m, User $moi): array
    {
        return $m->reactions->groupBy('emoji')->map(fn ($l, $e) => [
            'emoji' => $e, 'nombre' => $l->count(), 'mien' => $l->contains('user_id', $moi->id),
            'noms' => $l->map(fn ($r) => $r->user_id === $moi->id ? 'Vous' : $r->user?->name)->filter()->values()->all(),
        ])->values()->all();
    }

    /**
     * Qui a lu jusqu'où : [user_id => [nom, dernier_lu_id]] des membres actifs.
     * Les annonces comptent tous les comptes actifs (ceux qui n'ont jamais ouvert la messagerie n'ont rien lu).
     */
    public static function lecteurs(Conversation $c): Collection
    {
        $lus = DB::table('conversation_membres')->where('conversation_id', $c->id)->pluck('dernier_lu_id', 'user_id');
        $gens = User::where('actif', true)->when(! $c->estAnnonces(), fn ($q) => $q->whereIn('id', $lus->keys()))->get(['id', 'name']);
        $liste = $gens->mapWithKeys(fn ($p) => [$p->id => ['nom' => $p->name, 'lu' => (int) ($lus[$p->id] ?? 0)]]);
        if ($c->estClient()) {
            // Clés « c12 » : jamais confondues avec un identifiant de collègue
            foreach (DB::table('conversation_clients as x')->join('comptes_clients as cc', 'cc.id', '=', 'x.compte_client_id')->where('x.conversation_id', $c->id)->where('cc.actif', true)->whereNotNull('cc.active_le')
                ->get(['cc.id', 'cc.name', 'x.dernier_lu_id']) as $cl) {
                $liste['c'.$cl->id] = ['nom' => $cl->name.' (client)', 'lu' => (int) $cl->dernier_lu_id];
            }
        }

        return $liste;
    }

    /** Pour un message : ['lus' => n, 'total' => n, 'noms' => [...]] (hors auteur). */
    public static function lecture(Message $m, Collection $lecteurs): array
    {
        $autres = $lecteurs->except(array_filter([$m->user_id, $m->compte_client_id ? 'c'.$m->compte_client_id : null]));
        $lus = $autres->filter(fn ($l) => $l['lu'] >= $m->id);

        return ['lus' => $lus->count(), 'total' => $autres->count(), 'noms' => $lus->pluck('nom')->sort()->values()->all()];
    }

    /**
     * Renvoie la pièce jointe (affichée, ou téléchargée). Fichier local : la lecture par morceaux (Range) est possible,
     * ce qui permet d'avancer dans un message vocal, y compris sur iPhone.
     */
    public static function servirFichier(Message $m, bool $telecharger = false)
    {
        abort_unless($m->fichier && Storage::exists($m->fichier), 404);
        $entetes = ['Content-Type' => $m->fichier_type ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'];
        $disque = Storage::disk();
        if (method_exists($disque, 'path') && is_file($chemin = $disque->path($m->fichier))) {
            $r = response()->file($chemin, $entetes);
            $nom = str_replace(['/', '\\', '%'], '-', (string) $m->fichier_nom) ?: 'fichier';
            $r->setContentDisposition($telecharger ? 'attachment' : 'inline', $nom, preg_replace('/[^\x20-\x7E]/', '_', Str::ascii($nom)));

            return $r;
        }

        return $telecharger ? Storage::download($m->fichier, $m->fichier_nom) : Storage::response($m->fichier, $m->fichier_nom);
    }

    /**
     * Empreinte de l'état d'un fil : change quand un message arrive ou est supprimé, quand quelqu'un lit,
     * réagit ou vote. La page web se met à jour dès qu'elle change.
     */
    public static function version(Conversation $c): string
    {
        $ids = Message::where('conversation_id', $c->id)->select('id');
        $parts = [
            Message::where('conversation_id', $c->id)->max('id'),
            Message::where('conversation_id', $c->id)->whereNotNull('supprime_le')->count(),
            DB::table('conversation_membres')->where('conversation_id', $c->id)->sum('dernier_lu_id'),
            DB::table('conversation_clients')->where('conversation_id', $c->id)->sum('dernier_lu_id'),
            DB::table('message_reactions')->whereIn('message_id', $ids)->selectRaw('count(*) as n, max(id) as m')->first(),
            DB::table('sondage_votes')->join('sondages', 'sondages.id', '=', 'sondage_votes.sondage_id')->whereIn('sondages.message_id', $ids)->selectRaw('count(*) as n, max(sondage_votes.id) as m')->first(),
            DB::table('sondages')->whereIn('message_id', $ids)->whereNotNull('clos_le')->count(),
        ];

        return substr(md5(json_encode($parts)), 0, 12);
    }

    /** « Aujourd'hui », « Hier », « mardi 8 décembre » (et l'année si ce n'est pas l'année en cours). */
    public static function jourLisible(\DateTimeInterface $d): string
    {
        $d = Carbon::instance($d);
        if ($d->isToday()) {
            return 'Aujourd\'hui';
        }
        if ($d->isYesterday()) {
            return 'Hier';
        }
        $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

        return $jours[$d->dayOfWeek].' '.$d->day.' '.$mois[$d->month - 1].($d->year !== now()->year ? ' '.$d->year : '');
    }

    /** Teinte stable d'un avatar (0 à 5) d'après le nom. */
    public static function teinte(?string $nom): int
    {
        return crc32((string) $nom) % 6;
    }

    /** Fiches que l'utilisateur peut joindre à un message (mêmes résultats et mêmes droits que la recherche). */
    public static function fiches(User $u, string $q): array
    {
        $res = [];
        foreach (RechercheController::chercher($u, $q) as $groupe => $lignes) {
            foreach ($lignes as $l) {
                if (preg_match('#^/[A-Za-z0-9][A-Za-z0-9/_\-]*$#', $l['lien'])) {
                    // id / nom / detail : format du champ de choix « choix-distant » du web
                    $res[] = ['id' => $l['lien'], 'nom' => $l['titre'], 'detail' => $groupe.($l['detail'] ? ' · '.$l['detail'] : ''), 'lien' => $l['lien'], 'titre' => $l['titre']];
                }
            }
        }

        return array_slice($res, 0, 20);
    }

    /** Collègues à qui écrire (comptes actifs, sauf soi). */
    public static function collegues(User $u): Collection
    {
        return User::where('actif', true)->where('id', '!=', $u->id)->orderBy('name')->get(['id', 'name', 'role']);
    }
}
