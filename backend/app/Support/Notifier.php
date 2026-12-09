<?php

namespace App\Support;

use App\Mail\MessageErp;
use App\Models\Avis;
use App\Models\Demande;
use App\Models\Jalon;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Envoi des e-mails. Un échec d'envoi est journalisé mais ne bloque jamais l'action de l'utilisateur. */
class Notifier
{
    /** Utilisateurs actifs ayant au moins un des profils donnés et acceptant les e-mails. */
    public static function profils(array $roles, ?int $sauf = null)
    {
        return User::whereIn('role', $roles)->where('actif', true)
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf))->get();
    }

    /** Prévient plusieurs utilisateurs (e-mail et WhatsApp selon leurs préférences) ; renvoie le nombre de personnes prévenues. */
    public static function utilisateurs(iterable $users, MessageErp $message): int
    {
        $n = 0;
        foreach ($users as $u) {
            if ($u && self::utilisateur($u, $message)) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Envoie à un utilisateur par e-mail, WhatsApp et notification push, selon ses préférences. Renvoie true si au moins un canal a réussi.
     * L'avis est aussi inscrit dans son historique « Pour vous » (cloche du site et de l'application), sauf $historique = false
     * (récapitulatif quotidien, messages déjà signalés par la messagerie).
     */
    public static function utilisateur(User $u, MessageErp $message, ?string $resumeMobile = null, bool $historique = true): bool
    {
        if (! $u->actif) {
            return false;
        }
        if ($historique) {
            self::historiser($u, $message);
        }
        $ok = false;
        if ($u->notifications_email && $u->email) {
            $ok = self::envoyer($u->email, clone $message);
        }
        if ($u->notifications_whatsapp && $u->telephone) {
            $ok = WhatsApp::envoyer($u->telephone, $message->sujet, self::texteCourt($message)) || $ok;
        }
        if ($u->notifications_push) {
            $ok = Push::envoyer($u, $message->sujet, $message->intro, $message->lien, $resumeMobile) > 0 || $ok;
        }

        return $ok;
    }

    /**
     * Prévient les personnes concernées par un événement (attribution, décision, paiement…) : historique dans l'application,
     * e-mail et notification du téléphone selon leurs préférences. La personne qui fait l'action n'est jamais prévenue
     * de sa propre action ; chaque destinataire ne reçoit qu'un envoi. Renvoie le nombre de personnes prévenues.
     *
     * @param  iterable<User|null>|User|null  $qui
     */
    public static function prevenir(iterable|User|null $qui, string $sujet, string $texte, ?string $chemin = null, ?string $bouton = null,
        array $blocs = [], ?string $resumeMobile = null, ?User $auteur = null): int
    {
        $auteur ??= auth()->user() instanceof User ? auth()->user() : null;
        $deja = [];
        $n = 0;
        foreach ($qui instanceof User || $qui === null ? [$qui] : $qui as $u) {
            if (! $u instanceof User || $u->id === $auteur?->id || isset($deja[$u->id])) {
                continue;
            }
            $deja[$u->id] = true;
            $message = new MessageErp($sujet, $texte, $blocs, $chemin ? self::url($chemin) : null, $chemin ? ($bouton ?? 'Ouvrir') : null);
            $message->auteurId = $auteur?->id;
            if (self::utilisateur($u, $message, $resumeMobile)) {
                $n++;
            }
        }

        return $n;
    }

    /** Inscrit l'avis dans l'historique de l'utilisateur ; une erreur n'empêche jamais l'envoi. */
    private static function historiser(User $u, MessageErp $m): void
    {
        try {
            $base = rtrim((string) config('app.url'), '/');
            $lien = $m->lien && str_starts_with($m->lien, $base) ? (substr($m->lien, strlen($base)) ?: '/') : null;
            Avis::create(['user_id' => $u->id, 'titre' => mb_strimwidth($m->sujet, 0, 190, '…'), 'texte' => mb_strimwidth($m->intro, 0, 500, '…'),
                'lien' => $lien ? mb_substr($lien, 0, 250) : null, 'auteur_id' => $m->auteurId]);
        } catch (\Throwable $e) {
            Log::warning("Avis non enregistré pour l'utilisateur {$u->id} : ".$e->getMessage());
        }
    }

    /** Version courte du message pour WhatsApp : introduction, sections à la suite, puis le lien. */
    public static function texteCourt(MessageErp $m): string
    {
        $texte = $m->intro;
        foreach ($m->blocs as $titre => $lignes) {
            $texte .= ' '.mb_strtoupper($titre).' : '.implode(' ; ', array_slice($lignes, 0, 5)).(count($lignes) > 5 ? ' ; … (+'.(count($lignes) - 5).')' : '').'.';
        }

        return WhatsApp::nettoyer($texte, 680).($m->lien ? ' '.$m->lien : '');
    }

    /** Envoie un e-mail ; une erreur d'envoi est écrite dans le journal du serveur sans bloquer l'action. */
    public static function envoyer(string $adresse, MessageErp $message): bool
    {
        try {
            Mail::to($adresse)->send($message);

            return true;
        } catch (\Throwable $e) {
            Log::warning("Échec d'envoi d'e-mail à {$adresse} : ".$e->getMessage());

            return false;
        }
    }

    /** Adresse complète d'une page, pour les liens des e-mails. */
    public static function url(string $chemin): string
    {
        return rtrim(config('app.url'), '/').$chemin;
    }

    // --- Événements ---

    /** Prévient les valideurs d'une demande en attente. */
    public static function demandeCreee(Demande $d): void
    {
        if ($d->statut !== 'En attente') {
            return;
        }
        $d->loadMissing(['demandeur', 'projet']);
        self::utilisateurs(self::profils(['direction', 'admin'], $d->demandeur_id), new MessageErp(
            'Demande de dépense à valider',
            "{$d->demandeur->name} demande ".Erp::fmt($d->montant, $d->devise).' : '.$d->motif.($d->projet ? " (projet {$d->projet->nom})." : '.'),
            [], self::url('/demandes'), 'Voir les demandes',
        ));
    }

    /** Prévient le demandeur de la décision. */
    public static function demandeDecidee(Demande $d): void
    {
        $d->loadMissing(['demandeur', 'valideur']);
        self::utilisateurs([$d->demandeur], new MessageErp(
            'Votre demande de dépense : '.mb_strtolower($d->statut),
            'Votre demande de '.Erp::fmt($d->montant, $d->devise)." ({$d->motif}) a été ".mb_strtolower($d->statut).' par '.($d->valideur?->name ?? 'la direction').'.'
                .($d->statut === 'Approuvée' ? ' Le service financier peut maintenant la décaisser.' : '')
                .($d->motif_rejet ? ' Motif : '.$d->motif_rejet.'.' : ''),
            [], self::url('/demandes'), 'Voir mes demandes',
        ));
        if ($d->statut === 'Approuvée') {
            self::utilisateurs(self::profils(['financier'], $d->demandeur_id), new MessageErp(
                'Dépense approuvée à décaisser',
                "Demande n° {$d->id} de {$d->demandeur->name} : ".Erp::fmt($d->montant, $d->devise)." — {$d->motif}.",
                [], self::url('/demandes'), 'Voir les demandes',
            ));
        }
    }

    /** Prévient les profils financier et admin qu'un jalon atteint est à facturer. */
    public static function jalonAtteint(Jalon $j): void
    {
        if ($j->montant <= 0 || $j->facture_id) {
            return;
        }
        $j->loadMissing('projet.tiers');
        self::utilisateurs(self::profils(['financier', 'admin']), new MessageErp(
            'Jalon atteint : facture à émettre',
            "Le jalon « {$j->nom} » du projet {$j->projet->nom}".($j->projet->tiers ? " ({$j->projet->tiers->nom})" : '').' est atteint. Montant à facturer : '.Erp::fmt($j->montant, $j->projet->devise).'.',
            [], self::url("/factures/nouvelle?jalon={$j->id}"), 'Créer la facture',
        ));
    }
}
