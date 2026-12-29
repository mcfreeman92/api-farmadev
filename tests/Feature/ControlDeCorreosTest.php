<?php

use App\Models\User;
use App\Modules\ApiLegado\Notificaciones\NuevoRegistroCliente;
use App\Modules\Sistema\Correos\ControlDeCorreos;
use App\Modules\Sistema\Correos\CorreoEnvio;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

it('registra cada correo enviado', function () {
    $admin = User::factory()->administrador()->create();

    Notification::sendNow($admin, new NuevoRegistroCliente(clienteAprobado()));

    expect(CorreoEnvio::sole())
        ->estado->toBe('enviado')
        ->destinatario->toBe($admin->email)
        ->tipo->toBe('NuevoRegistroCliente')
        ->and($admin->notifications()->count())->toBe(1);
});

it('deja de mandar correos a una dirección que falló tres veces, pero la campana sigue', function () {
    $admin = User::factory()->administrador()->create();
    $control = app(ControlDeCorreos::class);
    $aviso = new NuevoRegistroCliente(clienteAprobado());

    foreach (range(1, 3) as $intento) {
        $control->alFallar($admin, $aviso, new RuntimeException('Buzón lleno'));
    }

    expect($control->suprimido($admin->email))->toBeTrue();

    Mail::fake();
    Notification::sendNow($admin, $aviso);

    expect(CorreoEnvio::where('estado', 'suprimido')->count())->toBe(1)
        ->and(CorreoEnvio::where('estado', 'fallido')->count())->toBe(3)
        ->and($admin->notifications()->count())->toBe(1);
    Mail::assertNothingSent();
});
