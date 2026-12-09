<?php

namespace App\Support;

use App\Http\Controllers\RechercheController;
use App\Mail\MessageErp;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            ->with('membres:id,name,role,actif')
            ->get();
        $nonLus = self::nonLusParConversation($u);
        $derniers = Message::whereIn('id', Message::selectRaw('max(id)')->whereIn('conversation_id', $liste->pluck('id'))->groupBy('conversation_id'))
            ->with('user:id,name')->get()->keyBy('conversation_id');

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
            ->whereColumn('m.id', '>', 'cm.dernier_lu_id')->where('m.user_id', '!=', $u->id)->whereNull('m.supprime_le')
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
        ];
    }

    /**
     * Enregistre un message et prévient les destinataires.
     * Annonces : un message sans parent est une annonce (direction seulement) ; avec parent, une réponse sous l'annonce.
     */
    public static function envoyer(User $u, Conversation $c, array $d, ?UploadedFile $fichier = null): Message
    {
        abort_unless(self::peutVoir($u, $c), 403);
        $texte = trim((string) ($d['texte'] ?? ''));
        $lien = $d['lien'] ?? null;
        if ($texte === '' && ! $fichier && ! $lien) {
            throw ValidationException::withMessages(['texte' => 'Écrivez un message, joignez un fichier ou une fiche.']);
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

        $m = DB::transaction(function () use ($u, $c, $texte, $lien, $d, $fichier, $parent) {
            $m = Message::create([
                'conversation_id' => $c->id, 'user_id' => $u->id, 'parent_id' => $parent?->id,
                'texte' => $texte !== '' ? $texte : null,
                'lien' => $lien, 'lien_titre' => $lien ? (trim((string) ($d['lien_titre'] ?? '')) ?: $lien) : null,
                'fichier' => $fichier?->store('messagerie'), 'fichier_nom' => $fichier ? mb_strimwidth($fichier->getClientOriginalName(), 0, 190) : null,
                'fichier_type' => $fichier?->getMimeType(), 'fichier_taille' => $fichier?->getSize(),
            ]);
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
        $m->update(['texte' => null, 'lien' => null, 'lien_titre' => null, 'fichier' => null, 'fichier_nom' => null, 'fichier_type' => null, 'fichier_taille' => null, 'supprime_le' => now()]);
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
                Notifier::utilisateur($dest, $message, 'Nouvelle annonce');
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
            $titre = $c->type === 'groupe' ? "Message dans {$c->nom} : {$auteur->name}" : 'Message de '.$auteur->name;
            $mobile = 'Nouveau message';
        }
        foreach ($destinataires as $dest) {
            Push::envoyer($dest, $titre, $m->apercu(), $lien, $mobile);
        }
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
