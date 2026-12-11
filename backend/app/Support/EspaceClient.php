<?php

namespace App\Support;

use App\Mail\MessageErp;
use App\Models\Actualite;
use App\Models\CompteClient;
use App\Models\Conversation;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Message;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Espace client : comptes des clients, avancement des projets tel que le client le voit, actualités de chantier,
 * échanges avec l'équipe. Le client ne voit jamais les tâches internes, les coûts, les marges ni les noms
 * des employés (sauf celui de son chef de projet et des personnes qui lui écrivent).
 */
class EspaceClient
{
    /** Durée de validité du lien d'invitation : passé ce délai, il faut en demander un nouveau. */
    public const HEURES_INVITATION = 72;

    /** Adresse qui ouvre l'application sur l'écran « Choisir mon mot de passe » (schéma déclaré dans mobile/app.json). */
    public const SCHEMA_APPLICATION = 'ekengepilote';

    public const MINUTES_REINITIALISATION = 60;

    public const PHOTOS = 'image|mimes:jpg,jpeg,png,webp,heic|max:10240';

    // --- Comptes ---

    /** Peut inviter des contacts d'un client et gérer leurs comptes : qui gère les clients ou les projets. */
    public static function peutGerer(User $u): bool
    {
        return $u->actif && ($u->peut('prospects', 'w') || $u->peut('projets', 'w'));
    }

    /** Peut publier des actualités et choisir ce que voit le client d'un projet : qui peut modifier le projet. */
    public static function peutPublier(User $u, Projet $p): bool
    {
        return $u->actif && $p->modifiablePar($u);
    }

    /**
     * Crée le compte d'un contact du client et lui envoie le lien pour choisir son mot de passe. Seule l'adresse e-mail
     * est obligatoire : sans nom, on reprend le contact de la fiche client (ou son nom).
     */
    public static function inviter(User $par, Tiers $tiers, ?string $nom, string $email, ?string $telephone = null): CompteClient
    {
        $email = mb_strtolower(trim($email));
        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Cette adresse est celle d\'un compte du personnel : utilisez une autre adresse pour le client.']);
        }
        if (CompteClient::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Un compte client existe déjà avec cette adresse.']);
        }
        $nom = trim((string) $nom) ?: (trim((string) $tiers->contact) ?: $tiers->nom);
        $c = CompteClient::create(['tiers_id' => $tiers->id, 'name' => $nom, 'email' => $email, 'telephone' => $telephone ? trim($telephone) : null, 'invite_par' => $par->id]);
        self::envoyerInvitation($c, $par);
        Erp::journal('Compte client invité', 'compte_client', $c->id, "{$c->name} ({$tiers->nom})");

        return $c;
    }

    /** Validité du lien en clair (« 72 heures »), pour les e-mails et les écrans. */
    public static function dureeInvitation(): string
    {
        return self::HEURES_INVITATION.' heures';
    }

    /**
     * Nouveau lien d'invitation (le précédent ne marche plus). Le client installe d'abord l'application, puis touche
     * le bouton de l'e-mail sur son téléphone : l'application s'ouvre sur « Choisir mon mot de passe ».
     */
    public static function envoyerInvitation(CompteClient $c, ?User $par = null): bool
    {
        $jeton = self::nouveauJeton($c, now()->addHours(self::HEURES_INVITATION));
        $c->loadMissing('tiers');
        $entreprise = Erp::param('entreprise');
        $lien = Erp::param('lien_application');

        return Notifier::envoyer($c->email, new MessageErp(
            'Votre espace client',
            "Bonjour {$c->name}, ".($par ? "{$par->name} vous invite" : $entreprise.' vous invite')." à suivre l'avancement de vos projets avec {$entreprise} : "
                .'les étapes, les photos du chantier, les documents et les factures, et un espace pour écrire à l\'équipe.',
            ['Pour activer votre compte, sur votre téléphone' => array_values(array_filter([
                '1. Installez l\'application '.Erp::APPLICATION.($lien ? ' : '.$lien : '.'),
                '2. Revenez à cet e-mail et touchez le bouton « Choisir mon mot de passe » : l\'application s\'ouvre sur la page où vous le choisissez.',
                '3. Connectez-vous ensuite avec votre adresse e-mail et ce mot de passe.',
            ])), 'Votre identifiant' => [$c->email],
                'Validité du lien' => ['Ce lien est personnel et valable '.self::dureeInvitation().'. Passé ce délai, ouvrez-le quand même : vous pourrez demander un nouveau lien.']],
            Notifier::url('/espace-client/invitation/'.$jeton), 'Choisir mon mot de passe',
        ));
    }

    /** Lien « mot de passe oublié » : envoyé seulement à un compte actif déjà activé ; réponse identique sinon. */
    public static function motDePasseOublie(string $email): void
    {
        $c = CompteClient::where('email', mb_strtolower(trim($email)))->first();
        if (! $c || ! $c->actif || ! $c->active_le) {
            return;
        }
        $jeton = self::nouveauJeton($c, now()->addMinutes(self::MINUTES_REINITIALISATION));
        Notifier::envoyer($c->email, new MessageErp(
            'Nouveau mot de passe',
            "Bonjour {$c->name}, vous avez demandé à changer le mot de passe de votre espace client. Le lien est valable ".self::MINUTES_REINITIALISATION.' minutes. Si vous n\'avez rien demandé, ignorez ce message : votre mot de passe actuel reste valable.',
            [], Notifier::url('/espace-client/invitation/'.$jeton), 'Choisir un nouveau mot de passe',
        ));
        Erp::journal('Nouveau mot de passe demandé (espace client)', 'compte_client', $c->id);
    }

    /** Seule l'empreinte du jeton est gardée : une fuite de la base ne donne aucun lien valable. */
    private static function nouveauJeton(CompteClient $c, \DateTimeInterface $expire): string
    {
        $jeton = Str::random(48);
        $c->forceFill(['jeton' => hash('sha256', $jeton), 'jeton_expire' => $expire])->save();

        return $jeton;
    }

    /** Compte correspondant à un lien d'invitation encore valable. */
    public static function parJeton(string $jeton): ?CompteClient
    {
        $e = self::etatJeton($jeton);

        return $e['etat'] === 'valide' ? $e['compte'] : null;
    }

    /**
     * État d'un lien reçu par e-mail : « valide », « expire » (le délai est passé : on peut en demander un nouveau)
     * ou « invalide » (lien inconnu, déjà utilisé ou compte désactivé).
     *
     * @return array{etat: string, compte: ?CompteClient}
     */
    public static function etatJeton(string $jeton): array
    {
        $c = preg_match('/^[A-Za-z0-9]{48}$/', $jeton) ? CompteClient::where('jeton', hash('sha256', $jeton))->first() : null;
        if (! $c || ! $c->actif || ! $c->jeton_expire) {
            return ['etat' => 'invalide', 'compte' => null];
        }

        return ['etat' => $c->jeton_expire->isFuture() ? 'valide' : 'expire', 'compte' => $c];
    }

    /**
     * Le lien a expiré : le client en demande un nouveau, envoyé à l'adresse de son compte (jamais à une autre).
     * Invitation pas encore acceptée → nouvelle invitation ; compte déjà activé → lien « nouveau mot de passe ».
     * Rien n'est envoyé pour un lien encore valable ou inconnu ; la réponse au client est la même dans tous les cas.
     */
    public static function renouvelerLien(string $jeton): void
    {
        ['etat' => $etat, 'compte' => $c] = self::etatJeton($jeton);
        if ($etat !== 'expire') {
            return;
        }
        if ($c->active_le) {
            self::motDePasseOublie($c->email);

            return;
        }
        self::envoyerInvitation($c);
        Erp::journal('Nouveau lien d\'invitation demandé par le client', 'compte_client', $c->id);
    }

    /** Adresse qui ouvre l'application directement sur le choix du mot de passe. */
    public static function lienApplication(string $jeton): string
    {
        return self::SCHEMA_APPLICATION.'://invitation/'.$jeton;
    }

    /** Fixe le mot de passe (invitation ou oubli) ; le lien ne sert qu'une fois. */
    public static function definirMotDePasse(CompteClient $c, string $mdp): void
    {
        $c->forceFill(['password' => $mdp, 'jeton' => null, 'jeton_expire' => null, 'active_le' => $c->active_le ?? now(),
            'confidentialite_acceptee_le' => $c->confidentialite_acceptee_le ?? now(), 'echecs' => 0, 'verrou_jusqua' => null])->save();
        $c->tokens()->delete();   // les anciennes sessions du téléphone sont fermées
        DB::table('appareils_push')->where('compte_client_id', $c->id)->delete();   // réinscrit à la prochaine connexion
        Erp::journal('Mot de passe défini (espace client)', 'compte_client', $c->id);
        // Le titulaire est prévenu : si ce n'est pas lui, il le signale aussitôt
        Notifier::envoyer($c->email, new MessageErp('Mot de passe de votre espace client',
            "Bonjour {$c->name}, le mot de passe de votre espace client ".Erp::APPLICATION.' a été défini le '.now()->format('d/m/Y à H:i')
            .". Si ce n'est pas vous, contactez immédiatement votre chef de projet ou ".Erp::param('entreprise').'.'));
    }

    /** Désactive ou réactive un compte ; désactivé, il perd l'accès aussitôt (téléphone compris). */
    public static function basculer(User $par, CompteClient $c, bool $actif): void
    {
        $c->forceFill(['actif' => $actif])->save();
        if (! $actif) {
            $c->tokens()->delete();
            DB::table('appareils_push')->where('compte_client_id', $c->id)->delete();
        }
        Erp::journal($actif ? 'Compte client réactivé' : 'Compte client désactivé', 'compte_client', $c->id, $c->name);
    }

    /** Règle du mot de passe d'un compte client (8 caractères au moins, à confirmer). L'équipe a sa propre règle (AppServiceProvider). */
    public static function regleMotDePasse(): array
    {
        return ['required', 'string', 'min:8', 'max:100', 'confirmed'];
    }

    // --- Avancement vu par le client ---

    /**
     * Étapes du projet (phases) avec leur état déduit des tâches : terminée quand toutes ses tâches sont terminées,
     * en cours dès qu'une tâche a commencé, sinon à venir. Les dates sont celles des tâches.
     *
     * @return array<int, array{nom: string, etat: string, avancement: int, debut: ?string, fin: ?string}>
     */
    public static function etapes(Projet $p): array
    {
        $p->loadMissing(['phases', 'taches']);
        $groupes = $p->phases->sortBy('id')->map(fn ($ph) => [$ph->nom, $p->taches->where('phase_id', $ph->id)])->values();
        if ($groupes->isEmpty() && $p->taches->isNotEmpty()) {
            $groupes = collect([['Travaux', $p->taches]]);
        }

        return $groupes->map(function ($g) {
            [$nom, $taches] = $g;
            $n = $taches->count();
            $faites = $taches->where('statut', 'Terminé')->count();
            $commencees = $taches->where('statut', 'En cours')->count();
            $debut = $taches->map(fn ($t) => $t->debut ?? $t->echeance)->filter()->min();
            $fin = $taches->pluck('echeance')->filter()->max();

            return [
                'nom' => $nom,
                'etat' => $n && $faites === $n ? 'terminee' : ($faites + $commencees > 0 ? 'en_cours' : 'a_venir'),
                'avancement' => $n ? (int) round(100 * $faites / $n) : 0,
                'debut' => $debut ? Carbon::parse($debut)->toDateString() : null,
                'fin' => $fin ? Carbon::parse($fin)->toDateString() : null,
            ];
        })->all();
    }

    /** Étape en cours (ou la prochaine) : ce que le client voit en premier. */
    public static function etapeActuelle(array $etapes): ?array
    {
        return collect($etapes)->firstWhere('etat', 'en_cours') ?? collect($etapes)->firstWhere('etat', 'a_venir') ?? (count($etapes) ? end($etapes) : null);
    }

    /** Carte d'un projet dans la liste du client. */
    public static function resume(Projet $p): array
    {
        $etapes = self::etapes($p);
        $derniere = $p->actualites()->with('photos')->first();

        return [
            'id' => $p->id, 'nom' => $p->nom, 'statut' => $p->statut, 'avancement' => $p->avancement(),
            'etape' => self::etapeActuelle($etapes)['nom'] ?? null,
            'etapes' => ['total' => count($etapes), 'terminees' => collect($etapes)->where('etat', 'terminee')->count()],
            'debut' => $p->debut?->toDateString(), 'fin' => $p->fin?->toDateString(),
            'derniere_actualite' => $derniere?->created_at?->toIso8601String(),
            'photo' => $derniere?->photos->first()?->id,
        ];
    }

    /** Devis et factures du projet, avec ce qui est payé et ce qui reste ; montants du contrat, jamais les coûts. */
    public static function finances(Projet $p): array
    {
        $factures = Facture::where('projet_id', $p->id)->where('annulee', false)->orderBy('date')->get();
        $devis = $p->devis_id ? Devis::whereKey($p->devis_id)->whereIn('statut', ['Envoyé', 'Accepté'])->first() : null;

        return [
            'devise' => $p->devise,
            'contrat' => (float) $p->montant,
            'devis' => $devis ? ['id' => $devis->id, 'numero' => $devis->numero, 'date' => $devis->date?->toDateString(), 'total' => (float) $devis->total, 'statut' => $devis->statut] : null,
            'factures' => $factures->map(fn (Facture $f) => [
                'id' => $f->id, 'numero' => $f->numero, 'date' => $f->date?->toDateString(), 'echeance' => $f->echeance?->toDateString(),
                'montant' => $f->net(), 'paye' => $f->paye(), 'reste' => $f->reste(), 'statut' => $f->statut(), 'en_retard' => $f->enRetard(), 'devise' => $f->devise,
            ])->values()->all(),
            'facture' => round($factures->sum(fn ($f) => $f->net()), 2),
            'paye' => round($factures->sum(fn ($f) => $f->paye()), 2),
            'reste' => round($factures->sum(fn ($f) => $f->reste()), 2),
        ];
    }

    // --- Actualités ---

    /** Publie une actualité (texte et photos) et prévient les contacts du client. */
    public static function publier(User $u, Projet $p, string $texte, array $photos = []): Actualite
    {
        abort_unless(self::peutPublier($u, $p), 403);
        $texte = trim($texte);
        if ($texte === '') {
            throw ValidationException::withMessages(['texte' => 'Décrivez où en est le chantier.']);
        }
        $a = DB::transaction(function () use ($u, $p, $texte, $photos) {
            $a = Actualite::create(['projet_id' => $p->id, 'user_id' => $u->id, 'texte' => $texte]);
            foreach (array_slice($photos, 0, 10) as $f) {
                /** @var UploadedFile $f */
                $a->photos()->create(['fichier' => $f->store('actualites'), 'nom' => mb_strimwidth($f->getClientOriginalName(), 0, 190)]);
            }

            return $a;
        });
        Erp::journal('Actualité publiée pour le client', 'projet', $p->id, mb_strimwidth($texte, 0, 120, '…'));
        if ($p->visible_client) {
            self::prevenirClients($p, "Nouvelles de votre projet : {$p->nom}", mb_strimwidth($texte, 0, 400, '…')
                .($a->photos()->count() ? ' ('.pluriel($a->photos()->count(), 'photo(s)').')' : ''), "/espace-client/projets/{$p->id}/actualites", 'Voir les nouvelles', 'Nouvelles de votre projet');
        }

        return $a;
    }

    /** Retire une actualité et ses photos. */
    public static function retirerActualite(User $u, Actualite $a): void
    {
        abort_unless(self::peutPublier($u, $a->projet), 403);
        foreach ($a->photos as $ph) {
            Storage::delete($ph->fichier);
        }
        $a->delete();
        Erp::journal('Actualité retirée', 'projet', $a->projet_id);
    }

    // --- Échanges client ↔ équipe ---

    /**
     * Conversation « client » du projet dans la messagerie, créée au premier usage. Côté équipe : le chef de projet
     * et la direction (tenus à jour si le chef change) ; côté client : tous les comptes actifs du client.
     */
    public static function conversation(Projet $p): Conversation
    {
        $c = Conversation::firstOrCreate(['cle' => 'client:'.$p->id], ['type' => 'client', 'nom' => $p->nom, 'projet_id' => $p->id]);
        $equipe = User::where('actif', true)->where(fn ($q) => $q->where('role', 'direction')->when($p->chef_id, fn ($q2) => $q2->orWhere('id', $p->chef_id)))->pluck('id');
        foreach ($equipe as $id) {
            DB::table('conversation_membres')->insertOrIgnore(['conversation_id' => $c->id, 'user_id' => $id, 'dernier_lu_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (CompteClient::where('tiers_id', $p->tiers_id)->where('actif', true)->pluck('id') as $id) {
            DB::table('conversation_clients')->insertOrIgnore(['conversation_id' => $c->id, 'compte_client_id' => $id, 'dernier_lu_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($c->nom !== $p->nom) {
            $c->update(['nom' => $p->nom]);
        }

        return $c;
    }

    /** Messages du fil (les plus anciens d'abord), sans les réactions ni les sondages de la messagerie interne. */
    public static function messages(Conversation $c)
    {
        return Message::where('conversation_id', $c->id)->whereNull('parent_id')->with(['user:id,name', 'compteClient:id,name'])->orderBy('id')->get();
    }

    /** Le client écrit à l'équipe (texte et/ou photo ou document) ; le chef de projet et la direction sont prévenus. */
    public static function ecrire(CompteClient $cc, Projet $p, string $texte, ?UploadedFile $fichier = null): Message
    {
        abort_unless($cc->voitProjet($p), 403);
        $texte = trim($texte);
        if ($texte === '' && ! $fichier) {
            throw ValidationException::withMessages(['texte' => 'Écrivez votre message ou joignez un fichier.']);
        }
        $c = self::conversation($p);
        $m = DB::transaction(function () use ($cc, $c, $texte, $fichier) {
            $m = Message::create([
                'conversation_id' => $c->id, 'user_id' => null, 'compte_client_id' => $cc->id, 'genre' => 'texte', 'texte' => $texte !== '' ? $texte : null,
                'fichier' => $fichier?->store('messagerie'), 'fichier_nom' => $fichier ? mb_strimwidth($fichier->getClientOriginalName(), 0, 190) : null,
                'fichier_type' => $fichier?->getMimeType(), 'fichier_taille' => $fichier?->getSize(),
            ]);
            $c->update(['dernier_message_le' => now()]);
            DB::table('conversation_clients')->where('conversation_id', $c->id)->where('compte_client_id', $cc->id)->update(['dernier_lu_id' => $m->id, 'updated_at' => now()]);

            return $m;
        });
        $message = new MessageErp("Message du client : {$cc->name}", (string) ($m->texte ?? $m->apercu()),
            ['Projet' => [$p->nom], 'Client' => [$cc->tiers?->nom ?? '']], url('/messagerie/'.$c->id), 'Répondre');
        foreach ($c->membres()->where('users.actif', true)->get() as $dest) {
            Notifier::utilisateur($dest, clone $message, 'Message d\'un client', historique: false);
        }

        return $m;
    }

    /** Le client a tout lu. */
    public static function marquerLu(CompteClient $cc, Conversation $c): void
    {
        $max = (int) Message::where('conversation_id', $c->id)->max('id');
        DB::table('conversation_clients')->where('conversation_id', $c->id)->where('compte_client_id', $cc->id)
            ->where('dernier_lu_id', '<', $max)->update(['dernier_lu_id' => $max, 'updated_at' => now()]);
    }

    /** Messages de l'équipe pas encore lus par ce compte, par projet. */
    public static function nonLus(CompteClient $cc): array
    {
        return DB::table('messages as m')
            ->join('conversation_clients as cc', fn ($j) => $j->on('cc.conversation_id', '=', 'm.conversation_id')->where('cc.compte_client_id', '=', $cc->id))
            ->join('conversations as c', 'c.id', '=', 'm.conversation_id')
            ->whereColumn('m.id', '>', 'cc.dernier_lu_id')->whereNull('m.compte_client_id')->whereNull('m.supprime_le')
            ->groupBy('c.projet_id')->selectRaw('c.projet_id, count(*) as n')->pluck('n', 'projet_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Un collègue a répondu dans la conversation d'un projet : les contacts du client sont prévenus. */
    public static function reponseEquipe(Message $m): void
    {
        $c = $m->conversation;
        $p = Projet::find($c->projet_id);
        if (! $p || ! $p->visible_client) {
            return;
        }
        self::prevenirClients($p, 'Réponse de '.($m->user?->name ?? 'l\'équipe').' : '.$p->nom, (string) ($m->texte ?? $m->apercu()),
            "/espace-client/projets/{$p->id}/echanges", 'Lire et répondre', 'Nouveau message de l\'équipe');
    }

    /** E-mail et notification sur le téléphone à tous les comptes actifs du client du projet. */
    private static function prevenirClients(Projet $p, string $sujet, string $texte, string $chemin, string $bouton, string $mobile): void
    {
        foreach (CompteClient::where('tiers_id', $p->tiers_id)->where('actif', true)->whereNotNull('active_le')->get() as $cc) {
            if ($cc->notifications_email) {
                // Pas de lien vers un site : le client suit ses projets dans l'application
                Notifier::envoyer($cc->email, new MessageErp($sujet, "Bonjour {$cc->name}, ".$texte, ['Pour voir le détail' => ['Ouvrez l\'application '.Erp::APPLICATION.' sur votre téléphone.']]));
            }
            if ($cc->notifications_push) {
                Push::envoyer($cc, $sujet, $texte, $chemin, $mobile);
            }
        }
    }
}
