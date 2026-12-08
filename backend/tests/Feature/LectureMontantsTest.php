<?php

namespace Tests\Feature;

use App\Support\Erp;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Lecture des nombres saisis : jamais d'erreur d'un facteur 1 000 silencieuse. */
class LectureMontantsTest extends TestCase
{
    public function test_les_ecritures_courantes_sont_lues_correctement(): void
    {
        foreach ([
            '1234,56' => 1234.56, '1 234,56' => 1234.56, "1\u{a0}234,56" => 1234.56, "1\u{202f}234,56" => 1234.56,
            '1.234,56' => 1234.56, '1,234.56' => 1234.56, '1.234.567' => 1234567.0, '1 234 567' => 1234567.0,
            '12.5' => 12.5, '12,5' => 12.5, '0,5' => 0.5, '15' => 15.0, '-3,5' => -3.5, '2 850' => 2850.0,
            '1500' => 1500.0, '1500,00' => 1500.0, '1.500,00' => 1500.0, '' => 0.0,
        ] as $saisie => $attendu) {
            $this->assertSame($attendu, Erp::nombre((string) $saisie), "Saisie « {$saisie} »");
        }
        $this->assertSame(0.0, Erp::nombre(null));
        $this->assertSame(42.0, Erp::nombre(42));
    }

    public function test_les_saisies_ambigues_ou_invalides_sont_refusees(): void
    {
        foreach (['1.500', '1,500', '12.345', 'abc', '12a', '1.23.4', '1,2,3', '1.234,5.6', '.5', '5.', '1.2345,6'] as $saisie) {
            try {
                Erp::nombre($saisie, 'montant');
                $this->fail("« {$saisie} » aurait dû être refusé.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('montant', $e->errors());
            }
        }
    }

    public function test_le_message_d_ambiguite_propose_les_deux_lectures(): void
    {
        try {
            Erp::nombre('1.500', 'usd_cdf');
            $this->fail('Refus attendu');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1500', $e->errors()['usd_cdf'][0]);
            $this->assertStringContainsString('1,5', $e->errors()['usd_cdf'][0]);
        }
    }

    public function test_les_quantites_acceptent_trois_decimales(): void
    {
        $this->assertSame(1.5, Erp::nombre('1,500', 'quantite', false));
        $this->assertSame(1.25, Erp::nombre('1.250', 'quantite', false));
    }
}
