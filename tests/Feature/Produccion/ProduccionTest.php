<?php

use App\Modules\Sistema\Console\VerificarProduccionCommand;
use App\Modules\Sistema\Produccion\CompararEstructura;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('compara la forma de dos respuestas sin fijarse en los valores', function () {
    $resultado = (new CompararEstructura)->comparar(
        ['data' => [['id' => 1, 'nombre' => 'A', 'precio' => '10.00', 'extra' => null]], 'msg' => 'ok'],
        ['data' => [['id' => 9, 'nombre' => 'B', 'precio' => 10.5, 'extra' => 'x', 'nuevo' => true]]],
    );

    expect($resultado['faltan'])->toBe(['$.msg'])
        ->and($resultado['sobran'])->toBe(['$.data[].nuevo'])
        ->and($resultado['tipos'])->toBe(['$.data[].precio: texto → número']);
});

it('marca las rutas donde la API nueva cambió la forma o el estado', function () {
    Http::fake([
        'vieja.test/api/sucursales' => Http::response(['data' => [['id' => 1, 'nombre' => 'Centro']]]),
        'nueva.test/api/sucursales' => Http::response(['data' => [['id' => 1, 'nombre' => 'Centro', 'telefono' => null]]]),
        'vieja.test/api/rutas' => Http::response(['data' => [['id' => 1]]]),
        'nueva.test/api/rutas' => Http::response(['data' => [['clave' => 'R1']]]),
        'vieja.test/api/perfil' => Http::response(['msg' => 'Unauthenticated.'], 401),
        'nueva.test/api/perfil' => Http::response(['msg' => 'Unauthenticated.'], 401),
    ]);

    $this->artisan('farmadev:comparar-api', ['vieja' => 'https://vieja.test/api', 'nueva' => 'https://nueva.test/api', '--rutas' => 'sucursales,rutas,perfil'])
        ->expectsOutputToContain('falta $.data[].id')
        ->assertFailed();

    Http::assertSentCount(6);
    Http::assertSent(fn ($r) => $r->method() === 'GET');
});

it('da por buena una API con la misma forma', function () {
    Http::fake(['*' => Http::response(['data' => []])]);

    $this->artisan('farmadev:comparar-api', ['vieja' => 'https://vieja.test/api', 'nueva' => 'https://nueva.test/api', '--rutas' => 'sucursales'])
        ->assertSuccessful();
});

it('revisa la instalación sin mostrar secretos', function () {
    config(['app.debug' => true, 'farmadev.pasarelas' => ['paypal'], 'services.paypal.secret' => 'secreto-de-prueba', 'services.paypal.client_id' => null]);

    $this->artisan('farmadev:verificar')
        ->expectsOutputToContain('APP_DEBUG debe ser false')
        ->expectsOutputToContain('Client ID')
        ->doesntExpectOutputToContain('secreto-de-prueba')
        ->assertFailed();
});

it('pasa con una instalación lista', function () {
    app()->detectEnvironment(fn () => 'production');
    Cache::put(VerificarProduccionCommand::LATIDO, 'ok', 60);
    config([
        'app.debug' => false, 'app.url' => 'https://tienda.test', 'app.timezone' => 'America/Mexico_City',
        'queue.default' => 'database', 'mail.default' => 'smtp', 'farmadev.pasarelas' => ['transferencia'],
        'farmadev.transferencia' => ['banco' => 'Banco X', 'beneficiario' => 'Farmacia', 'clabe' => '000000000000000000'],
    ]);

    $this->artisan('farmadev:verificar')->expectsOutputToContain('lista')->assertSuccessful();
});
