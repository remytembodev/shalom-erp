<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // La matrice des droits est gardée en mémoire le temps d'une requête : on repart de zéro à chaque test
        \App\Support\Permissions::oublier();
    }
}
