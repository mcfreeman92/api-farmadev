<?php

use App\Models\User;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Marca\Color;
use App\Modules\Sistema\Marca\Tema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->administrador()->create();
});

it('convierte colores ida y vuelta sin perderlos', function (string $hex) {
    expect(Color::deHex($hex)->hex())->toBe($hex);
})->with(['#0f7c82', '#ffffff', '#000000', '#ffe100', '#c2255c', '#808080']);

it('deja legible cualquier paleta en claro y oscuro', function (array $colores) {
    $tema = new Tema($colores);

    foreach ([$tema->claro(), $tema->oscuro()] as $v) {
        $contraste = fn (string $a, string $b) => Color::deHex($v[$a])->contraste(Color::deHex($v[$b]));

        expect($contraste('foreground', 'background'))->toBeGreaterThan(7)
            ->and($contraste('muted-foreground', 'background'))->toBeGreaterThan(4.5)
            ->and($contraste('primary-foreground', 'primary'))->toBeGreaterThan(4)
            ->and($contraste('enlace', 'card'))->toBeGreaterThan(4.4)
            ->and($contraste('accent-foreground', 'accent'))->toBeGreaterThan(4.5)
            ->and($contraste('sidebar-foreground', 'sidebar'))->toBeGreaterThan(7)
            ->and($contraste('sidebar-primary', 'sidebar'))->toBeGreaterThan(2.5)
            ->and($contraste('sidebar-primary-foreground', 'sidebar-primary'))->toBeGreaterThan(4)
            ->and($contraste('chart-5-texto', 'chart-5-suave'))->toBeGreaterThan(4.4);
    }
})->with([
    ...array_map(fn (array $p) => [$p], array_values(Tema::PALETAS)),
    'amarillo' => [['#ffe100']], 'negro' => [['#000000']], 'blanco' => [['#ffffff']],
    'ocho' => [['#ff0000', '#00ff00', '#0000ff', '#ffff00', '#00ffff', '#ff00ff', '#888888', '#101010']],
]);

it('guarda logotipo y colores y los pone en la página', function () {
    $this->actingAs($this->admin)->post(route('sistema.marca.update'), [
        'colores' => ['#C2255C', '#3b1530'],
        'logo' => UploadedFile::fake()->image('logo.png', 200, 80),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $logo = config('farmadev.marca.logo');
    Storage::disk('public')->assertExists($logo);
    expect(config('farmadev.marca.colores'))->toBe(['#c2255c', '#3b1530']);

    $this->get(route('dashboard'))->assertSee('--primary:#c2255c', false)
        ->assertInertia(fn ($page) => $page->where('logo', fn ($url) => str_contains($url, $logo)));

    $this->post(route('sistema.marca.update'), ['colores' => ['#c2255c'], 'quitar_logo' => true]);
    Storage::disk('public')->assertMissing($logo);
    expect(config('farmadev.marca.logo'))->toBeNull();
});

it('rechaza colores y archivos que no sirven', function () {
    $this->actingAs($this->admin);
    $url = route('sistema.marca.update');

    $this->post($url, ['colores' => ['red;}</style>']])->assertSessionHasErrors('colores.0');
    $this->post($url, ['colores' => []])->assertSessionHasErrors('colores');
    $this->post($url, ['colores' => array_fill(0, 9, '#000000')])->assertSessionHasErrors('colores');
    $this->post($url, ['colores' => ['#000000'], 'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])
        ->assertSessionHasErrors('logo');
});

it('da la vista previa sin guardar y respeta los permisos', function () {
    $rol = Rol::create(['name' => 'Lector', 'guard_name' => 'web']);
    $rol->givePermissionTo([Acceso::PANEL, 'configuraciones.ver']);
    $this->actingAs(User::factory()->conRol($rol)->create());

    $this->getJson(route('sistema.marca.vista', ['colores' => ['#2563eb']]))->assertOk()->assertJsonPath('claro.primary', '#2563eb');
    expect(config('farmadev.marca.colores'))->toBeNull();
    $this->post(route('sistema.marca.update'), ['colores' => ['#2563eb']])->assertForbidden();
});
