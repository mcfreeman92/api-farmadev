<?php

use App\Models\User;
use App\Modules\Integraciones\Api\AutenticarLlave;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\Route;

it('manda cabeceras de seguridad en cada respuesta', function () {
    $this->get(route('login'))
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('da a los tokens de la API un vencimiento', function () {
    expect(config('sanctum.expiration'))->toBeInt()->toBeGreaterThan(0);
});

it('limita los intentos de la API', function () {
    $api = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($ruta) => str_starts_with($ruta->uri(), 'api/'));

    expect($api)->not->toBeEmpty();

    foreach ($api as $ruta) {
        // La de integración lleva su propio límite por llave y por intentos fallidos (ApiIntegracionTest).
        expect($ruta->gatherMiddleware())->toContain(str_starts_with($ruta->uri(), 'api/integracion/') ? AutenticarLlave::class : 'api');
    }

    expect(app('router')->getMiddlewareGroups()['api'])->toContain('throttle:api');
});

it('da a cada límite por ruta su propio contador', function () {
    // throttle:N,M sin prefijo comparte el contador con todos los demás de la misma persona.
    $sinPrefijo = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn ($ruta) => collect($ruta->gatherMiddleware())->map(fn ($m) => [$ruta->uri(), $m]))
        ->filter(fn ($par) => is_string($par[1]) && preg_match('/^throttle:\d+,\d+$/', $par[1]) === 1)
        ->map(fn ($par) => $par[0])
        ->reject(fn ($uri) => $uri === 'user/confirm-password') // ruta de Fortify
        ->values();

    expect($sinPrefijo->all())->toBe([]);
});

it('no expone tareas de mantenimiento como rutas', function () {
    // api/clear-expired-carts queda por compatibilidad y no borra nada (regla 7).
    $uris = collect(Route::getRoutes()->getRoutes())->map->uri()->reject(fn ($uri) => $uri === 'api/clear-expired-carts');

    expect($uris->filter(fn ($uri) => str_contains($uri, 'clear') || str_contains($uri, 'artisan')))->toBeEmpty();
});

it('hace fallar las consultas perezosas (N+1) fuera de producción', function () {
    $sucursal = Sucursal::factory()->create();
    User::factory()->count(2)->enSucursal($sucursal)->create();

    expect(fn () => User::all()->each(fn (User $user) => $user->sucursal))
        ->toThrow(LazyLoadingViolationException::class);
});

it('no versiona archivos .env con secretos', function () {
    $versionados = array_filter(explode("\n", (string) shell_exec('git ls-files')));

    expect(array_filter($versionados, fn ($archivo) => preg_match('/(^|\/)\.env(\..+)?$/', $archivo) && ! str_ends_with($archivo, '.env.example')))
        ->toBeEmpty();
})->skip(fn () => ! is_dir(base_path('.git')), 'Sin repositorio git.');
