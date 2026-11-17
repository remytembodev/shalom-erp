<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envoi de notifications WhatsApp par l'API officielle « WhatsApp Cloud » de Meta.
 *
 * Un message envoyé à l'initiative de l'entreprise doit utiliser un modèle approuvé par Meta.
 * Le modèle attendu (WHATSAPP_MODELE) a un corps à deux variables : {{1}} = titre, {{2}} = texte.
 * En mode « log » (par défaut), rien n'est envoyé : le message est écrit dans storage/logs/laravel.log.
 */
class WhatsApp
{
    /** Mode d'envoi : log (rien n'est envoyé) ou meta (API WhatsApp Business). */
    public static function mode(): string
    {
        return (string) config('services.whatsapp.mode', 'log');
    }

    /** Vrai si l'envoi réel est configuré (mode meta, jeton et identifiant du numéro). */
    public static function configure(): bool
    {
        return self::mode() === 'meta' && config('services.whatsapp.token') && config('services.whatsapp.numero_id');
    }

    /** Numéro au format international sans « + » ni espaces (ex. 243810000000) ; null s'il est invalide. */
    public static function numero(?string $saisie): ?string
    {
        $n = preg_replace('/\D/', '', (string) $saisie);
        $n = preg_replace('/^00/', '', $n);

        return strlen($n) >= 9 && strlen($n) <= 15 && $n[0] !== '0' ? $n : null;
    }

    /** Une variable de modèle ne peut contenir ni retour à la ligne, ni tabulation, ni longue suite d'espaces. */
    public static function nettoyer(string $texte, int $max): string
    {
        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $texte)), 0, $max, '…');
    }

    /** Envoie un message modèle WhatsApp ; renvoie faux sans erreur si l'envoi n'est pas possible. */
    public static function envoyer(?string $numero, string $titre, string $texte): bool
    {
        $numero = self::numero($numero);
        if (! $numero) {
            return false;
        }
        $titre = self::nettoyer($titre, 120);
        $texte = self::nettoyer($texte, 800);

        if (self::mode() !== 'meta') {
            Log::info("WhatsApp (mode log, non envoyé) à {$numero} : {$titre} — {$texte}");

            return true;
        }
        if (! self::configure()) {
            Log::warning('WhatsApp : WHATSAPP_TOKEN ou WHATSAPP_NUMERO_ID manquant.');

            return false;
        }
        try {
            $reponse = Http::withToken(config('services.whatsapp.token'))->timeout(15)->acceptJson()
                ->post('https://graph.facebook.com/'.config('services.whatsapp.version').'/'.config('services.whatsapp.numero_id').'/messages', [
                    'messaging_product' => 'whatsapp',
                    'to' => $numero,
                    'type' => 'template',
                    'template' => [
                        'name' => config('services.whatsapp.modele'),
                        'language' => ['code' => config('services.whatsapp.langue')],
                        'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $titre], ['type' => 'text', 'text' => $texte]]]],
                    ],
                ]);
            if ($reponse->failed()) {
                Log::warning("WhatsApp : envoi refusé pour {$numero} (HTTP {$reponse->status()}) : ".mb_substr((string) ($reponse->json('error.message') ?? $reponse->body()), 0, 300));

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning("WhatsApp : échec d'envoi à {$numero} : ".$e->getMessage());

            return false;
        }
    }
}
