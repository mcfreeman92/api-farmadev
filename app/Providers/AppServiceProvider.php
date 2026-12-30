<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\ApiLegado\ContextoCliente;
use App\Modules\Integraciones\Sap\ConfiguracionSap;
use App\Modules\Pagos\Configuracion\CredencialesDePasarelas;
use App\Modules\Pedidos\Eventos\AlCambiarPedido;
use App\Modules\Precios\ListasDePrecios;
use App\Modules\Sistema\Configuracion\Ajustes;
use App\Modules\Sistema\Correos\ControlDeCorreos;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Cliente de la petición en la API legado (ya resuelto el "operar como").
        $this->app->scoped(ContextoCliente::class, function ($app) {
            $usuario = $app['request']->user();

            return new ContextoCliente($usuario instanceof User ? $usuario : null);
        });

        $this->app->singleton(Ajustes::class);
        $this->app->singleton(CredencialesDePasarelas::class);
        $this->app->scoped(ListasDePrecios::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimiting();
        $this->configurePasswordReset();
        $this->configureEvents();

        $this->aplicarConfiguracionDelPanel();

        // Los procesos de la cola viven horas: leen lo guardado antes de cada trabajo.
        Queue::before(function (JobProcessing $evento) {
            if ($evento->connectionName !== 'sync') {
                $this->aplicarConfiguracionDelPanel();
            }
        });
    }

    private function aplicarConfiguracionDelPanel(): void
    {
        $this->app->make(Ajustes::class)->aplicar();
        $this->app->make(CredencialesDePasarelas::class)->aplicar();
        $this->app->make(ConfiguracionSap::class)->aplicar();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Fuera de producción, una consulta perezosa (N+1) o un atributo que no
        // existe hace fallar la prueba en lugar de pasar en silencio.
        Model::preventLazyLoading(! app()->isProduction());
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());

        if (app()->isProduction()) {
            URL::forceHttps();
        }

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * El Administrador tiene todos los permisos ("modulo.accion"). Las
     * políticas siguen corriendo para sus reglas propias, como no borrar
     * un rol fijo.
     */
    protected function configureAuthorization(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if (str_contains($ability, '.') && $user->esAdministrador()) {
                return true;
            }

            return null;
        });
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });
    }

    /**
     * Los clientes del ecommerce cambian su contraseña en el front si la
     * instalación tiene su dirección; si no, en la pantalla del panel.
     */
    private function configurePasswordReset(): void
    {
        ResetPassword::createUrlUsing(function (User $usuario, string $token): string {
            $front = config('farmadev.api_legado.url_restablecer');

            if (is_string($front) && $front !== '' && $usuario->esCliente()) {
                return $front.(str_contains($front, '?') ? '&' : '?').http_build_query([
                    'token' => $token,
                    'email' => $usuario->getEmailForPasswordReset(),
                ]);
            }

            return route('password.reset', ['token' => $token, 'email' => $usuario->getEmailForPasswordReset()]);
        });
    }

    /**
     * Reacciones de los módulos a lo que pasa en otros (pedidos, correos).
     */
    private function configureEvents(): void
    {
        Event::subscribe(AlCambiarPedido::class);
        Event::listen(NotificationSending::class, [ControlDeCorreos::class, 'alEnviar']);
        Event::listen(NotificationSent::class, [ControlDeCorreos::class, 'alEnviarse']);
        Event::listen(JobFailed::class, [ControlDeCorreos::class, 'alFallarTrabajo']);
    }
}
