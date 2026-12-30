<?php

use App\Models\User;
use App\Modules\Pagos\Configuracion\CredencialesDePasarelas;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\PasarelasActivas;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->admin = User::factory()->administrador()->create();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
});

function datosPayPal(array $campos = [], bool $activa = true): array
{
    return ['activa' => $activa, 'campos' => ['modo' => 'sandbox', 'client_id' => 'cliente-1', 'secret' => 'secreto-falso', 'webhook_id' => 'WH-1', ...$campos]];
}

it('guarda las credenciales cifradas y las aplica sin tocar el .env', function () {
    $this->put(route('pagos.update', 'paypal'), datosPayPal())->assertSessionHasNoErrors();

    expect(config('services.paypal.secret'))->toBe('secreto-falso')
        ->and(PasarelasActivas::todas())->toBe([Pasarela::PayPal])
        ->and(DB::table('pasarelas_configuracion')->value('credenciales'))->not->toContain('secreto-falso')
        ->and(json_encode(Cache::get('farmadev.pasarelas')))->not->toContain('secreto-falso')
        ->and(json_encode(DB::table('activity_log')->get()))->not->toContain('secreto-falso');

    // Un arranque nuevo lee lo guardado.
    config(['services.paypal.secret' => null, 'farmadev.pasarelas' => []]);
    app(CredencialesDePasarelas::class)->aplicar();
    expect(config('services.paypal.secret'))->toBe('secreto-falso')
        ->and(config('farmadev.pasarelas'))->toBe(['paypal']);
});

it('nunca manda los secretos al navegador y conserva el guardado si llega vacío', function () {
    $this->put(route('pagos.update', 'paypal'), datosPayPal());

    $this->get(route('pagos.index'))
        ->assertInertia(fn ($page) => $page->component('pagos/index')
            ->where('pasarelas.0.campos.1.valor', 'cliente-1')
            ->where('pasarelas.0.campos.2.valor', '')
            ->where('pasarelas.0.campos.2.guardado', true))
        ->assertDontSee('secreto-falso');

    $this->put(route('pagos.update', 'paypal'), datosPayPal(['secret' => '', 'client_id' => 'cliente-2']))->assertSessionHasNoErrors();

    expect(config('services.paypal.client_id'))->toBe('cliente-2')->and(config('services.paypal.secret'))->toBe('secreto-falso');
});

it('no enciende una forma de pago incompleta', function () {
    $this->put(route('pagos.update', 'openpay'), ['activa' => true, 'campos' => ['modo' => 'sandbox', 'merchant_id' => 'm1']])
        ->assertSessionHasErrors(['campos.llave_publica', 'campos.llave_privada']);
    $this->put(route('pagos.update', 'transferencia'), ['activa' => true, 'campos' => ['banco' => 'B', 'beneficiario' => 'F', 'clabe' => '123']])
        ->assertSessionHasErrors('campos.clabe');
    $this->put(route('pagos.update', 'transferencia'), ['activa' => false, 'campos' => ['banco' => 'B']])->assertSessionHasNoErrors();

    expect(config('farmadev.pasarelas'))->toBe([]);
    $this->put('/pagos/bitcoin', datosPayPal())->assertNotFound();
});

it('borra las credenciales y deja de ofrecer la forma de pago', function () {
    $this->put(route('pagos.update', 'paypal'), datosPayPal());
    $this->delete(route('pagos.destroy', 'paypal'))->assertRedirect();

    expect(config('services.paypal.secret'))->toBeNull()->and(config('farmadev.pasarelas'))->toBe([]);
});

it('prueba la conexión sin cobrar', function () {
    $this->put(route('pagos.update', 'paypal'), datosPayPal());
    $this->put(route('pagos.update', 'openpay'), ['activa' => false, 'campos' => ['modo' => 'live', 'merchant_id' => 'm1', 'llave_publica' => 'pk', 'llave_privada' => 'sk']]);
    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['error' => 'invalid_client'], 401),
        'api.openpay.mx/v1/m1/charges*' => Http::response([]),
    ]);

    $this->post(route('pagos.probar', 'paypal'))->assertInertiaFlash('toast.type', 'error');
    $this->post(route('pagos.probar', 'openpay'))->assertInertiaFlash('toast.type', 'success');
    $this->post(route('pagos.probar', 'transferencia'))->assertNotFound();
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && ! str_contains($r->url(), 'oauth2'));
});

it('no se cae ni ofrece la forma de pago si cambió la APP_KEY', function () {
    $this->put(route('pagos.update', 'paypal'), datosPayPal());
    Crypt::swap(new Encrypter(random_bytes(32), 'AES-256-CBC'));
    app(CredencialesDePasarelas::class)->aplicar();

    expect(config('farmadev.pasarelas'))->toBe([])->and(config('services.paypal.secret'))->toBeNull();
    $this->artisan('farmadev:verificar')->expectsOutputToContain('Credenciales de paypal');
});

it('pide permiso y confirmar la contraseña', function () {
    $this->withSession(['auth.password_confirmed_at' => 0])->get(route('pagos.index'))->assertRedirect(route('password.confirm'));

    $rol = Rol::create(['name' => 'Lector de pagos', 'guard_name' => 'web']);
    $rol->givePermissionTo([Acceso::PANEL, 'pagos.ver']);
    $this->actingAs(User::factory()->conRol($rol)->create())->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('pagos.index'))->assertOk();
    $this->put(route('pagos.update', 'paypal'), datosPayPal())->assertForbidden();
    $this->delete(route('pagos.destroy', 'paypal'))->assertForbidden();
    $this->post(route('pagos.probar', 'paypal'))->assertForbidden();
});
