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

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
