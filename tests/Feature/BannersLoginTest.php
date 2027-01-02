<?php

use App\Models\User;
use App\Modules\Contenido\BannerLogin;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->administrador()->enSucursal(Sucursal::factory()->create())->create();
});

function banner(array $datos = []): BannerLogin
{
    return BannerLogin::create([
        'nombre_interno' => 'Uno', 'titulo' => 'Título', 'imagen_escritorio' => 'banners-login/a.jpg', 'posicion_texto' => 'bottom-left',
        'opacidad' => 0.55, 'prioridad' => 10, 'orden' => 1, 'inicia_en' => now()->subDay(), 'termina_en' => now()->addDay(), ...$datos,
    ])->fresh();
}

function datosDeBanner(array $datos = []): array
{
    return [
        'nombre_interno' => 'Navidad', 'titulo' => 'Cierra el año', 'prioridad' => 20, 'posicion_texto' => 'top-left', 'punto_focal' => '40% 50%',
        'oscurecer' => 50, 'inicia_en' => '2026-11-01T00:00', 'termina_en' => '2027-01-06T23:59', 'activo' => true,
        'imagen_escritorio' => UploadedFile::fake()->image('a.jpg', 1200, 800), ...$datos,
    ];
}

it('entrega los banners sin sesión con la forma de Luin', function () {
    $this->travelTo('2026-12-30 12:00:00');
    banner(['nombre_interno' => 'Vencido', 'inicia_en' => now()->subDays(3), 'termina_en' => now()->subDay()]);
    banner(['nombre_interno' => 'Inactivo', 'activo' => false]);
    $programado = banner(['nombre_interno' => 'Programado', 'prioridad' => 5, 'inicia_en' => now()->addDay(), 'termina_en' => now()->addDays(2)]);
    $vigente = banner(['prioridad' => 20, 'punto_focal' => '35% 40%', 'boton_texto' => 'Ver', 'boton_enlace' => '/lealtad']);
    banner(['nombre_interno' => 'Fijo', 'predeterminado' => true, 'inicia_en' => null, 'termina_en' => null]);

    $this->getJson('/api/login-banners')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', [
            'id' => (string) $vigente->id, 'internalName' => 'Uno', 'title' => 'Título', 'description' => '', 'tag' => null,
            'desktopImage' => Storage::disk('public')->url('banners-login/a.jpg'), 'mobileImage' => Storage::disk('public')->url('banners-login/a.jpg'),
            'startsAt' => '2026-12-29T12:00:00-06:00', 'endsAt' => '2026-12-31T12:00:00-06:00', 'priority' => 20, 'active' => true,
            'ctaText' => 'Ver', 'ctaUrl' => '/lealtad', 'textPosition' => 'bottom-left', 'focalPoint' => '35% 40%', 'overlay' => 0.55,
            'order' => 1, 'isDefault' => false, 'updatedAt' => $vigente->updated_at->toIso8601String(),
        ])
        ->assertJsonPath('data.1.id', (string) $programado->id)
        ->assertJsonPath('default.internalName', 'Fijo')
        ->assertJsonPath('default.startsAt', '2000-01-01T00:00:00-06:00');

    $this->getJson('/api/v2/banners-acceso')->assertOk()
        ->assertJsonPath('datos.0.boton.enlace', '/lealtad')
        ->assertJsonPath('predeterminado.titulo', 'Título');
});

it('crea y edita un banner cuidando medidas, fechas y enlaces', function () {
    $this->actingAs($this->admin);
    $crear = fn (array $datos) => $this->post(route('banners-login.store'), datosDeBanner($datos));

    $crear(['imagen_escritorio' => UploadedFile::fake()->image('a.jpg', 600, 400)])->assertSessionHasErrors('imagen_escritorio');
    $crear(['imagen_escritorio' => null])->assertSessionHasErrors('imagen_escritorio');
    $crear(['termina_en' => '2026-10-01T00:00'])->assertSessionHasErrors('termina_en');
    $crear(['boton_texto' => 'Ver'])->assertSessionHasErrors('boton_enlace');
    $crear(['boton_texto' => 'Ver', 'boton_enlace' => 'javascript:alert(1)'])->assertSessionHasErrors('boton_enlace');
    $crear(['boton_texto' => 'Ver', 'boton_enlace' => '//otro.sitio'])->assertSessionHasErrors('boton_enlace');
    $crear(['punto_focal' => 'centro'])->assertSessionHasErrors('punto_focal');
    $crear([])->assertSessionHasNoErrors()->assertRedirect(route('banners-login.index'));

    $banner = BannerLogin::sole();
    $vieja = $banner->imagen_escritorio;
    Storage::disk('public')->assertExists($vieja);
    expect((float) $banner->opacidad)->toBe(0.5);

    $this->post(route('banners-login.update', $banner), datosDeBanner(['titulo' => 'Otro']))->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($vieja);
    $this->get(route('banners-login.index'))->assertInertia(fn ($p) => $p->where('banners.0.titulo', 'Otro')->where('historial.0.accion', 'Editado')->where('historial.0.banner', 'Navidad'));
    $this->get(route('banners-login.edit', $banner))->assertInertia(fn ($p) => $p->where('banner.inicia_en', '2026-11-01T00:00')->where('banner.oscurecer', 50));
});

it('cuida el predeterminado y permite cambiarlo', function () {
    $fijo = banner(['predeterminado' => true]);
    $otro = banner();
    $this->actingAs($this->admin);

    $this->delete(route('banners-login.destroy', $fijo))->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->patch(route('banners-login.alternar', $fijo))->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->patch(route('banners-login.predeterminar', $otro))->assertRedirect();

    expect($otro->fresh()->predeterminado)->toBeTrue()
        ->and($fijo->fresh()->predeterminado)->toBeFalse()
        ->and($fijo->fresh()->activo)->toBeFalse();
});

it('reordena, duplica y activa sin perder la imagen compartida', function () {
    Storage::disk('public')->put('banners-login/a.jpg', 'x');
    [$a, $b, $c] = [banner(['nombre_interno' => 'A']), banner(['nombre_interno' => 'B']), banner(['nombre_interno' => 'C', 'prioridad' => 5])];
    $orden = fn () => BannerLogin::query()->enOrden()->pluck('nombre_interno')->all();
    $this->actingAs($this->admin);

    $this->post(route('banners-login.mover', $b), ['hacia' => 'arriba']);
    expect($orden())->toBe(['B', 'A', 'C']);
    $this->post(route('banners-login.mover', $c), ['hacia' => 'arriba']);
    expect($orden())->toBe(['B', 'C', 'A']);
    $this->post(route('banners-login.mover', $b), ['hacia' => 'arriba']);
    expect($orden())->toBe(['B', 'C', 'A']);

    $this->post(route('banners-login.duplicar', $a));
    $copia = BannerLogin::query()->where('nombre_interno', 'A (copia)')->sole();
    expect($copia->activo)->toBeFalse();
    $this->delete(route('banners-login.destroy', $copia));
    Storage::disk('public')->assertExists('banners-login/a.jpg');
});

it('pide el permiso de contenido', function () {
    $sinPermiso = User::factory()->conRol(Rol::findOrCreate('Solo panel', 'web')->syncPermissions(['acceso.panel']))->create();
    $this->actingAs($sinPermiso)->get(route('banners-login.index'))->assertForbidden();
    $this->post(route('banners-login.store'), datosDeBanner())->assertForbidden();
});
