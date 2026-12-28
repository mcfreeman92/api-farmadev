<?php

use App\Models\User;
use App\Modules\ApiLegado\Notificaciones\NuevoRegistroCliente;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

const CAMPOS_USUARIO = [
    'id', 'suc_id', 'name_apellido', 'name', 'sucursal', 'email', 'avatar', 'num_ciente', 'apellidos',
    'celular', 'telefono', 'nombre_farmacia', 'status', 'ruta', 'created_at', 'updated_at', 'deleted_at',
    'restriccion', 'roles', 'role', 'permissions',
];

it('ingresa con el formato de antes', function () {
    $cliente = clienteAprobado(usuario: ['password' => 'secreto-123']);

    $this->postJson('/api/ingresar', ['email' => $cliente->email, 'password' => 'secreto-123'])
        ->assertOk()
        ->assertJsonPath('msg', 'Usuario Autenticado Correctamente')
        ->assertJsonStructure(['msg', 'token', 'user' => CAMPOS_USUARIO])
        ->assertJsonPath('user.roles', ['Cliente'])
        ->assertJsonPath('user.role', 'Cliente')
        ->assertJsonPath('user.status', 1)
        ->assertJsonPath('user.sucursal', $cliente->sucursal->nombre)
        ->assertJsonPath('user.apellidos', $cliente->cliente->apellidos);
});

it('rechaza credenciales incorrectas y limita los intentos', function () {
    $cliente = clienteAprobado();

    foreach (range(1, 5) as $intento) {
        $this->postJson('/api/ingresar', ['email' => $cliente->email, 'password' => 'mala'])
            ->assertStatus(401)
            ->assertExactJson(['msg' => 'Credenciales Incorrectas']);
    }

    $this->postJson('/api/ingresar', ['email' => $cliente->email, 'password' => 'mala'])->assertStatus(429);
});

it('niega el acceso a un cliente sin aprobar o desactivado', function () {
    $pendiente = clienteAprobado(usuario: ['password' => 'secreto-123']);
    $pendiente->cliente->update(['estado' => EstadoCliente::Pendiente]);
    $inactivo = clienteAprobado(usuario: ['password' => 'secreto-123', 'activo' => false]);

    foreach ([$pendiente, $inactivo] as $usuario) {
        $this->postJson('/api/ingresar', ['email' => $usuario->email, 'password' => 'secreto-123'])
            ->assertStatus(403)
            ->assertExactJson(['msg' => 'El acceso ha sido denegado. Contacte al administrador.']);
    }
});

it('responde los errores de validación con msg y errors', function () {
    $this->postJson('/api/ingresar', [])
        ->assertStatus(422)
        ->assertJsonPath('msg', 'Error de validación')
        ->assertJsonStructure(['msg', 'errors' => ['email', 'password']]);
});

it('registra un cliente pendiente y avisa a quien aprueba', function () {
    Notification::fake();
    $sucursal = Sucursal::factory()->create();
    $admin = User::factory()->administrador()->create();

    $this->postJson('/api/registrar', [
        'name' => 'Ana', 'apellidos' => 'López Ruiz', 'email' => 'ana@example.com', 'password' => 'secreto-123',
        'celular' => '5512345678', 'telefono' => '5587654321', 'nombre_farmacia' => 'Farmacia Ana',
        'rfc' => 'lora800101abc', 'suc_id' => $sucursal->id,
    ])
        ->assertCreated()
        ->assertJsonPath('msg', 'Registro completado. Por favor espera la aprobación de tu cuenta.')
        ->assertJsonStructure(['msg', 'user_id']);

    $usuario = User::where('email', 'ana@example.com')->sole();
    expect($usuario->esCliente())->toBeTrue()
        ->and($usuario->cliente->estado)->toBe(EstadoCliente::Pendiente)
        ->and($usuario->cliente->rfc)->toBe('LORA800101ABC')
        ->and($usuario->sucursal_id)->toBe($sucursal->id);

    Notification::assertSentTo($admin, NuevoRegistroCliente::class);

    $this->postJson('/api/ingresar', ['email' => 'ana@example.com', 'password' => 'secreto-123'])->assertStatus(403);
});

it('manda un enlace para cambiar la contraseña sin decir si el correo existe', function () {
    Notification::fake();
    $cliente = clienteAprobado();
    config(['farmadev.api_legado.url_restablecer' => 'https://tienda.example.com/restablecer']);

    $mensaje = 'Si el correo está registrado, te enviamos un enlace para cambiar tu contraseña.';
    $this->postJson('/api/recuperar-pass', ['email' => $cliente->email])->assertOk()->assertExactJson(['msg' => $mensaje]);
    $this->postJson('/api/recuperar-pass', ['email' => 'nadie@example.com'])->assertOk()->assertExactJson(['msg' => $mensaje]);

    Notification::assertSentTo($cliente, ResetPassword::class, function (ResetPassword $aviso) use ($cliente) {
        return str_starts_with($aviso->toMail($cliente)->actionUrl, 'https://tienda.example.com/restablecer?token=');
    });
});

it('pide sesión para el perfil con la respuesta de Laravel', function () {
    $this->getJson('/api/perfil')->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
});

it('muestra y edita el perfil', function () {
    $cliente = clienteAprobado();
    Sanctum::actingAs($cliente);

    $this->getJson('/api/perfil')->assertOk()->assertJsonStructure(['data' => CAMPOS_USUARIO]);

    $this->postJson('/api/editarperfil', ['name' => 'Nuevo', 'apellidos' => 'Otro Apellido', 'celular' => '5500000000'])
        ->assertOk()
        ->assertJsonPath('msg', 'Usuario Editado')
        ->assertJsonPath('user.name', 'Nuevo');

    expect($cliente->fresh()->cliente->apellidos)->toBe('Otro Apellido');

    $otro = clienteAprobado();
    $this->postJson('/api/editarperfil', ['email' => $otro->email])
        ->assertStatus(422)
        ->assertJsonPath('msg', 'Este correo se encuentra actualmante en uso');

    $this->postJson('/api/editarperfil', [])->assertOk()->assertJsonPath('msg', 'No se han enviados parametros para editar');
});

it('cambia la contraseña y cierra sesión con el mismo cuerpo de antes', function () {
    $cliente = clienteAprobado();
    $cliente->createToken('otro');
    Sanctum::actingAs($cliente);

    $this->postJson('/api/apicambiar-pass', ['password' => 'nueva-clave-1'])
        ->assertOk()
        ->assertExactJson(['msg' => 'Contraseña Modificada', '0' => 200]);

    $this->postJson('/api/cambiar-pass', ['password' => 'corta'])->assertStatus(422);

    $this->postJson('/api/desconectar')->assertOk()->assertExactJson(['msg' => 'Tokens Revoked']);
    expect($cliente->tokens()->count())->toBe(0);
});

it('entrega la sucursal completa al front de Dimefa', function () {
    config(['farmadev.api_legado.variante' => 'dimefa']);
    $cliente = clienteAprobado();
    Sanctum::actingAs($cliente);

    $this->getJson('/api/perfil')
        ->assertOk()
        ->assertJsonPath('data.sucursal.id', $cliente->sucursal_id)
        ->assertJsonPath('data.sucursal.name', $cliente->sucursal->nombre);
});

it('valida el token de Google antes de dar acceso', function () {
    $cliente = clienteAprobado();

    $this->postJson('/api/auth-google', ['idToken' => 'x'])->assertStatus(503);

    config(['services.google.client_id' => 'mi-app.apps.googleusercontent.com']);
    Http::fake([
        'oauth2.googleapis.com/*' => Http::sequence()
            ->push(['aud' => 'otra-app', 'email' => $cliente->email, 'email_verified' => 'true', 'sub' => '123'])
            ->push(['aud' => 'mi-app.apps.googleusercontent.com', 'email' => $cliente->email, 'email_verified' => 'true', 'sub' => '123']),
    ]);

    $this->postJson('/api/auth-google', ['id' => '123', 'email' => $cliente->email])->assertStatus(422);
    $this->postJson('/api/auth-google', ['idToken' => 'token'])->assertStatus(401);
    $this->postJson('/api/auth-google', ['idToken' => 'token'])
        ->assertOk()
        ->assertJsonPath('msg', 'Usuario Autenticado Correctamente');

    expect($cliente->fresh()->google_id)->toBe('123');
});

it('no deja comprar a quien no es cliente ni vendedor', function () {
    $interno = User::factory()->create();
    Sanctum::actingAs($interno);

    $this->getJson('/api/cart-user')
        ->assertStatus(403)
        ->assertExactJson(['msg' => 'El acceso ha sido denegado. Contacte al administrador.']);
});

it('no guarda clientes sin sucursal válida', function () {
    $inactiva = Sucursal::factory()->create(['activa' => false]);

    $this->postJson('/api/registrar', [
        'name' => 'Ana', 'apellidos' => 'López', 'email' => 'ana2@example.com', 'password' => 'secreto-123',
        'celular' => '1', 'telefono' => '1', 'nombre_farmacia' => 'F', 'rfc' => 'X', 'suc_id' => $inactiva->id,
    ])->assertStatus(422)->assertJsonValidationErrors('suc_id');

    expect(Cliente::count())->toBe(0);
});
