<?php

namespace App\Support;

/**
 * Version de PHP du serveur face aux correctifs de sécurité connus.
 * Minimums : publications de sécurité de la PHP Foundation du 19 novembre 2026 (failles d'exécution de code
 * PHP2Shell CVE-2026-109618/109619 et phpAfterShell CVE-2026-126714). À relever à chaque nouvelle publication.
 */
class VersionPhp
{
    /** Première version corrigée, par branche ; une branche absente n'est plus maintenue. */
    public const MINIMUMS = ['8.2' => '8.2.36', '8.3' => '8.3.37', '8.4' => '8.4.28', '8.5' => '8.5.13'];

    /** null si la version est à jour ; sinon le message à afficher à l'administrateur. */
    public static function alerte(string $version = PHP_VERSION): ?string
    {
        $branche = implode('.', array_slice(explode('.', $version), 0, 2));
        $minimum = self::MINIMUMS[$branche] ?? null;
        if ($minimum === null) {
            return version_compare($version, '8.2', '<')
                ? "PHP {$version} n'est plus maintenu : il ne reçoit plus de correctifs de sécurité. Demandez à l'hébergeur de passer à PHP 8.3 ou plus récent."
                : null;
        }

        return version_compare($version, $minimum, '<')
            ? "PHP {$version} contient des failles connues, dont certaines déjà exploitées. Demandez à l'hébergeur (LWS) de passer au moins à PHP {$minimum}."
            : null;
    }
}
