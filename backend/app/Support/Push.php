<?php

namespace App\Support;

use App\Models\AppareilPush;
use App\Models\CompteClient;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/**
 * Notifications push vers les navigateurs (Web Push, chiffré de bout en bout) et les téléphones (service Expo).
 *
 * Confidentialité : le contenu d'une notification Web Push est chiffré pour le seul navigateur destinataire ;
 * celui d'une notification mobile transite en clair par Expo et Google. Le téléphone ne reçoit donc que la
 * catégorie (« Nouvelle tâche », « Demande de dépense »…), jamais le détail : il s'affiche à l'ouverture.
 * Un échec d'envoi est journalisé sans jamais bloquer l'action de l'utilisateur.
 */
class Push
{
    public const EXPO_URL = 'https://exp.host/--/api/v2/push/send';

    /** Accusés de remise (réponse de Google ou d'Apple, disponible quelques secondes après l'envoi). */
    public const EXPO_RECUS_URL = 'https://exp.host/--/api/v2/push/getReceipts';

    /** Tickets Expo du dernier envoi (pour vérifier la remise réelle lors d'une notification d'essai). */
    public static array $derniersTickets = [];

    /** Pour les tests : remplace l'envoi Web Push réel (reçoit les appareils et le contenu, renvoie les adresses expirées). */
    public static ?\Closure $simulerWeb = null;

    /** Clés VAPID : celles du .env si présentes, sinon créées une fois et gardées (clé privée chiffrée) dans les paramètres. */
    public static function cles(): array
    {
        if (config('services.webpush.public') && config('services.webpush.private')) {
            return ['publicKey' => config('services.webpush.public'), 'privateKey' => config('services.webpush.private')];
        }
        $gardees = Erp::param('vapid_public');
        if ($gardees === '') {
            $cles = VAPID::createVapidKeys();
            Erp::definir('vapid_public', $cles['publicKey']);
            Erp::definir('vapid_private', Crypt::encryptString($cles['privateKey']));

            return $cles;
        }

        return ['publicKey' => $gardees, 'privateKey' => Crypt::decryptString(Erp::param('vapid_private'))];
    }

    /** Clé publique transmise aux navigateurs pour s'abonner. */
    public static function clePublique(): string
    {
        return self::cles()['publicKey'];
    }

    /**
     * Envoie une notification à tous les appareils d'un utilisateur. Renvoie le nombre d'appareils atteints.
     * $lien : chemin de la page à ouvrir (/taches/12) ; $titre complet pour le web, catégorie seule pour le mobile.
     */
    public static function envoyer(User|CompteClient $u, string $titre, string $texte, ?string $lien = null, ?string $mobile = null): int
    {
        if (! $u->actif || ! $u->notifications_push) {
            return 0;
        }
        $appareils = AppareilPush::de($u);
        if ($appareils->isEmpty()) {
            return 0;
        }
        $chemin = $lien ? (parse_url($lien, PHP_URL_PATH) ?: '/') : '/';
        $atteints = 0;
        try {
            $atteints += self::envoyerWeb($appareils->where('type', 'web'), json_encode([
                'titre' => $titre, 'texte' => mb_strimwidth($texte, 0, 180, '…'), 'lien' => $chemin,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $e) {
            Log::warning('Échec des notifications push web : '.$e->getMessage());
        }
        try {
            $atteints += self::envoyerExpo($appareils->where('type', 'expo'), $mobile ?? self::categorie($titre), $chemin);
        } catch (\Throwable $e) {
            Log::warning('Échec des notifications push mobiles : '.$e->getMessage());
        }

        return $atteints;
    }

    /** « Nouvelle tâche : Tirage câbles » → « Nouvelle tâche » (rien de confidentiel). */
    public static function categorie(string $titre): string
    {
        return trim(explode(' : ', $titre, 2)[0]) ?: 'Nouvelle notification';
    }

    /** Écran mobile correspondant à une page web, comme pour la liste des notifications de l'application. */
    public static function cible(string $chemin): ?array
    {
        if ($chemin === '/prospection') {
            return ['nom' => 'prospection'];
        }
        // Espace client : la fiche du projet, éventuellement sur l'onglet des actualités ou des échanges
        if (preg_match('#^/espace-client/projets/(\d+)(?:/(actualites|echanges))?$#', $chemin, $m)) {
            return ['nom' => 'client_projet', 'id' => (int) $m[1], 'onglet' => $m[2] ?? null];
        }
        if (preg_match('#^/reunions/(\d+)$#', $chemin, $m)) {
            return ['nom' => 'reunion', 'id' => (int) $m[1]];
        }
        if (preg_match('#^/messagerie/(\d+)$#', $chemin, $m)) {
            return ['nom' => 'conversation', 'id' => (int) $m[1]];
        }

        return preg_match('#^/(taches|projets|prospects|courriers|interventions)/(\d+)$#', $chemin, $m)
            ? ['nom' => ['taches' => 'tache', 'projets' => 'projet', 'prospects' => 'prospect', 'courriers' => 'courrier', 'interventions' => 'intervention'][$m[1]], 'id' => (int) $m[2]] : null;
    }

    /** Web Push : chiffré pour chaque navigateur ; un abonnement expiré (navigateur désinstallé…) est oublié. */
    private static function envoyerWeb($appareils, string $contenu): int
    {
        if ($appareils->isEmpty()) {
            return 0;
        }
        if (self::$simulerWeb) {
            $expirees = (self::$simulerWeb)($appareils, $contenu);
        } else {
            $cles = self::cles();
            $sujet = 'mailto:'.(config('mail.from.address') ?: 'contact@'.parse_url((string) config('app.url'), PHP_URL_HOST));
            // Journal fourni : sans lui, la bibliothèque émet des avertissements PHP (extension GMP absente…) que Laravel transforme en erreurs
            $web = new WebPush(['VAPID' => ['subject' => $sujet] + $cles], ['TTL' => 86400, 'urgency' => 'normal'], logger: Log::channel(config('logging.default')));
            $web->setReuseVAPIDHeaders(true);
            foreach ($appareils as $a) {
                $web->queueNotification(new Subscription($a->jeton, $a->cle_p256dh, $a->cle_auth, 'aes128gcm'), $contenu);
            }
            $expirees = [];
            foreach ($web->flush() as $rapport) {
                if ($rapport->isSubscriptionExpired()) {
                    $expirees[] = $rapport->getEndpoint();
                } elseif (! $rapport->isSuccess()) {
                    Log::warning('Notification push web refusée : '.$rapport->getReason());
                }
            }
        }
        foreach ($expirees as $adresse) {
            AppareilPush::where('empreinte', hash('sha256', $adresse))->delete();
        }
        AppareilPush::whereIn('id', $appareils->pluck('id'))->update(['dernier_envoi' => now()]);

        return $appareils->count() - count($expirees);
    }

    /** Service Expo (Android, iOS) : un téléphone désinstallé ou déconnecté (DeviceNotRegistered) est oublié. */
    /**
     * Vérifie la remise réelle des derniers envois au téléphone : Expo accepte d'abord la notification,
     * puis Google (Firebase) la remet ou la refuse. Renvoie null si tout est remis (ou pas encore connu),
     * sinon une explication en clair de la première erreur.
     */
    public static function verifierRemise(array $tickets): ?string
    {
        if (! $tickets) {
            return null;
        }
        $requete = Http::timeout(10)->acceptJson()->asJson();
        if ($jeton = config('services.expo.access_token')) {
            $requete = $requete->withToken($jeton);
        }
        $reponse = $requete->post(self::EXPO_RECUS_URL, ['ids' => array_values($tickets)]);
        if (! $reponse->successful()) {
            return null;
        }
        foreach ((array) $reponse->json('data', []) as $recu) {
            if (($recu['status'] ?? null) !== 'error') {
                continue;
            }
            $code = $recu['details']['error'] ?? '';
            Log::warning('Notification mobile non remise : '.$code.' '.($recu['message'] ?? ''));

            return match ($code) {
                'InvalidCredentials' => 'Google refuse la notification : la clé du compte de service Firebase n\'est pas déposée sur Expo (expo.dev → projet → Credentials → Android → FCM V1).',
                'DeviceNotRegistered' => 'Ce téléphone n\'est plus inscrit : ouvrez « Mon compte » et touchez « Activer ».',
                'MismatchSenderId' => 'Le fichier Firebase de l\'application ne correspond pas à la clé déposée sur Expo : vérifiez qu\'il s\'agit du même projet Firebase.',
                'MessageRateExceeded' => 'Trop de notifications envoyées à ce téléphone : réessayez dans quelques minutes.',
                default => 'Notification refusée par Google : '.($recu['message'] ?? $code),
            };
        }

        return null;
    }

    private static function envoyerExpo($appareils, string $categorie, string $chemin): int
    {
        if ($appareils->isEmpty()) {
            return 0;
        }
        $appareils = $appareils->values();
        $messages = $appareils->map(fn ($a) => [
            'to' => $a->jeton, 'title' => Erp::APPLICATION, 'body' => $categorie.' · touchez pour ouvrir',
            'data' => ['cible' => self::cible($chemin)], 'sound' => 'default', 'channelId' => 'defaut', 'priority' => 'high',
        ])->all();
        $atteints = 0;
        foreach (array_chunk($messages, 100, true) as $lot) {
            $requete = Http::timeout(10)->acceptJson()->asJson();
            if ($jeton = config('services.expo.access_token')) {
                $requete = $requete->withToken($jeton);
            }
            $reponse = $requete->post(self::EXPO_URL, array_values($lot));
            if (! $reponse->successful()) {
                Log::warning('Service Expo indisponible : '.$reponse->status());

                continue;
            }
            foreach (array_values(array_keys($lot)) as $i => $indice) {
                $etat = $reponse->json("data.$i");
                if (($etat['status'] ?? null) === 'ok') {
                    $atteints++;
                    if (! empty($etat['id'])) {
                        self::$derniersTickets[] = $etat['id'];
                    }
                } elseif (($etat['details']['error'] ?? null) === 'DeviceNotRegistered') {
                    $appareils[$indice]->delete();
                } else {
                    Log::warning('Notification push mobile refusée : '.($etat['message'] ?? 'raison inconnue'));
                }
            }
        }
        AppareilPush::whereIn('id', $appareils->pluck('id'))->update(['dernier_envoi' => now()]);

        return $atteints;
    }
}
