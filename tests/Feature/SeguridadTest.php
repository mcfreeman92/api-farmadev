<?php

use App\Models\User;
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
        expect($ruta->gatherMiddleware())->toContain('api');
    }

    expect(app('router')->getMiddlewareGroups()['api'])->toContain('throttle:api');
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
