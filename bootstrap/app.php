<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\ApiLegado\RespuestasDeError;
use App\Modules\ApiV2\Problema;
use App\Modules\Integraciones\Api\AutenticarLlave;
use App\Modules\Pedidos\Http\Middleware\ExigirQuePuedeComprar;
use App\Modules\Sistema\Http\Middleware\AsegurarAccesoPanel;
use App\Modules\Sistema\Http\Middleware\ModuloActivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::middleware('api')->prefix('api/v2')->group(base_path('routes/api_v2.php'));
            // Sin throttle:api: cada llave tiene su propio límite.
            Route::middleware([AutenticarLlave::class, SubstituteBindings::class])->prefix('api/integracion/v1')->group(base_path('routes/api_integracion.php'));
        },
    )
    ->withCommands([
        __DIR__.'/../app/Modules/Sistema/Console',
        __DIR__.'/../app/Modules/Carrito/Comandos',
        __DIR__.'/../app/Modules/Lealtad/Comandos',
        __DIR__.'/../app/Modules/Integraciones/Sap',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->throttleApi();

        $middleware->alias([
            'panel' => AsegurarAccesoPanel::class,
            'legado.operar' => OperarComoCliente::class,
            'modulo' => ModuloActivo::class,
            'puede.comprar' => ExigirQuePuedeComprar::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        Problema::registrar($exceptions);
        RespuestasDeError::registrar($exceptions);
    })->create();
