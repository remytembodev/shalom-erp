<?php

namespace Tests\Feature;

use App\Support\Permissions;
use App\Support\VersionPhp;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Protections ajoutées après la revue des vulnérabilités de 2026 (PHP, dompdf, droits en cas de panne). */
class VulnerabilitesTest extends TestCase
{
    public function test_une_version_de_php_sans_les_correctifs_est_signalee(): void
    {
        $this->assertNotNull(VersionPhp::alerte('8.3.36'));   // corrigée pour PHP2Shell, pas pour phpAfterShell
        $this->assertNull(VersionPhp::alerte('8.3.37'));
        $this->assertNull(VersionPhp::alerte('8.4.30'));
        $this->assertNotNull(VersionPhp::alerte('8.5.12'));
        $this->assertStringContainsString("n'est plus maintenu", VersionPhp::alerte('8.1.31'));
    }

    public function test_les_pdf_ne_chargent_ni_donnees_inline_ni_ressources_distantes_ni_javascript(): void
    {
        $this->assertSame(['file://'], array_keys(config('dompdf.options.allowed_protocols')));
        $this->assertFalse(config('dompdf.options.enable_remote'));
        $this->assertFalse(config('dompdf.options.enable_javascript'));
        $this->assertFalse(config('dompdf.options.enable_php'));
    }

    public function test_si_la_base_ne_repond_pas_les_droits_sont_refuses(): void
    {
        Permissions::oublier();
        DB::shouldReceive('table')->andThrow(new \RuntimeException('base injoignable'));
        $matrice = Permissions::matrice();
        $this->assertSame('aucun', $matrice['direction']['tresorerie']['niveau']);
        $this->assertSame('aucun', $matrice['commercial']['prospects']['niveau']);
        Permissions::oublier();
    }
}
