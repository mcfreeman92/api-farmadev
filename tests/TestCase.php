<?php

namespace Tests;

use Database\Seeders\AccesoSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Cada prueba que refresca la base arranca con los permisos y roles fijos.
     */
    protected bool $seed = true;

    protected string $seeder = AccesoSeeder::class;

    /**
     * Las pruebas del backend no dependen de que el panel esté compilado.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
