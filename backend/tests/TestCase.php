<?php

namespace Tests;

use App\Models\User;
use App\Support\Confidentialite;
use App\Support\Erp;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // La matrice des droits est gardée en mémoire le temps d'une requête : on repart de zéro à chaque test
        Permissions::oublier();
        Erp::oublier(); // de même pour les paramètres de l'entreprise
        User::creating(function ($u) {
            $u->confidentialite_version ??= Confidentialite::VERSION;
            $u->confidentialite_acceptee_le ??= now();
        });
    }
}
