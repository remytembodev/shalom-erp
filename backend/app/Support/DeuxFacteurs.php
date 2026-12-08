<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Double authentification par code à 6 chiffres (TOTP, RFC 6238) compatible Google Authenticator, Microsoft Authenticator, etc. */
class DeuxFacteurs
{
    /** Profils pour lesquels la double authentification est obligatoire (cahier des charges NF-07). */
    public const OBLIGATOIRE = ['direction', 'financier', 'admin'];

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIODE = 30;

    /** Vrai si le profil doit activer la 2FA : direction, financier, administrateur, ou tous si l'administrateur l'a décidé. */
    public static function obligatoire(User $u): bool
    {
        // Comptes de démonstration : dispensés seulement sur un poste de développement (APP_ENV=local), jamais en ligne
        if (app()->environment('local') && str_ends_with(mb_strtolower((string) $u->email), '@demo.local')) {
            return false;
        }

        return in_array($u->role, self::OBLIGATOIRE, true) || Erp::param('deux_facteurs_tous') === '1';
    }

    /** Vrai si l'utilisateur a activé la 2FA. */
    public static function actif(User $u): bool
    {
        return $u->deux_facteurs_actif_le !== null && $u->deux_facteurs_secret !== null;
    }

    /** Secret TOTP aléatoire (base32). */
    public static function nouveauSecret(): string
    {
        $s = '';
        foreach (str_split(random_bytes(20)) as $octet) {
            $s .= self::BASE32[ord($octet) & 31];
        }

        return $s; // 32 caractères base32 = 160 bits
    }

    /** Décode un secret base32 en octets. */
    private static function decoder(string $base32): string
    {
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $base32))) as $c) {
            $bits .= str_pad(decbin(strpos(self::BASE32, $c)), 5, '0', STR_PAD_LEFT);
        }
        $octets = '';
        foreach (str_split($bits, 8) as $o) {
            if (strlen($o) === 8) {
                $octets .= chr(bindec($o));
            }
        }

        return $octets;
    }

    /** Code TOTP à 6 chiffres pour un pas de temps de 30 s (RFC 6238). */
    public static function code(string $secret, int $pas): string
    {
        $h = hash_hmac('sha1', pack('J', $pas), self::decoder($secret), true);
        $o = ord($h[19]) & 0x0F;
        $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);

        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Renvoie le pas de temps du code s'il est valide (tolérance ± 30 s), sinon null. */
    public static function verifierCode(string $secret, string $code, ?int $dernierPas = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return null;
        }
        $maintenant = intdiv(time(), self::PERIODE);
        foreach ([0, -1, 1] as $d) {
            $pas = $maintenant + $d;
            if (($dernierPas === null || $pas > $dernierPas) && hash_equals(self::code($secret, $pas), $code)) {
                return $pas;
            }
        }

        return null;
    }

    /**
     * Vérifie un code d'application ou un code de secours pour un utilisateur dont la double authentification est active.
     * Un code de secours n'est utilisable qu'une fois ; un code d'application ne peut pas être rejoué.
     */
    public static function valider(User $u, ?string $saisie): bool
    {
        $saisie = trim((string) $saisie);
        if ($saisie === '' || ! self::actif($u)) {
            return false;
        }
        $pas = self::verifierCode(decrypt($u->deux_facteurs_secret), $saisie, $u->deux_facteurs_dernier_pas);
        if ($pas !== null) {
            $u->forceFill(['deux_facteurs_dernier_pas' => $pas])->save();

            return true;
        }
        $secours = $u->deux_facteurs_secours ? json_decode(decrypt($u->deux_facteurs_secours), true) : [];
        $normalise = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $saisie));
        foreach ($secours as $i => $hache) {
            if (Hash::check($normalise, $hache)) {
                unset($secours[$i]);
                $u->forceFill(['deux_facteurs_secours' => encrypt(json_encode(array_values($secours)))])->save();
                Erp::journal('Connexion avec un code de secours', 'utilisateur', $u->id, pluriel(count($secours), 'code(s) de secours restant(s)'));

                return true;
            }
        }

        return false;
    }

    /** Génère 8 codes de secours ; seuls leurs hachages sont conservés. */
    public static function nouveauxCodesSecours(User $u): array
    {
        $codes = collect(range(1, 8))->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))->all();
        $u->forceFill(['deux_facteurs_secours' => encrypt(json_encode(array_map(fn ($c) => Hash::make(str_replace('-', '', $c)), $codes)))])->save();

        return $codes;
    }

    /** Lien otpauth:// lu par Google ou Microsoft Authenticator. */
    public static function lienApplication(User $u, string $secret): string
    {
        $emetteur = rawurlencode(Erp::APPLICATION);

        return "otpauth://totp/{$emetteur}:".rawurlencode($u->email)."?secret={$secret}&issuer={$emetteur}&algorithm=SHA1&digits=6&period=30";
    }

    /** QR code SVG du lien d'activation. */
    public static function qrSvg(string $contenu): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($contenu);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /** Efface le secret et les codes de secours. */
    public static function desactiver(User $u): void
    {
        $u->forceFill(['deux_facteurs_secret' => null, 'deux_facteurs_secours' => null, 'deux_facteurs_actif_le' => null, 'deux_facteurs_dernier_pas' => null])->save();
    }
}
