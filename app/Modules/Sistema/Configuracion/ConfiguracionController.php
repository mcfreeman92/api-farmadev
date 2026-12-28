<?php

namespace App\Modules\Sistema\Configuracion;

use App\Http\Controllers\Controller;
use App\Modules\Accion;
use App\Modules\Modulo;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ConfiguracionController extends Controller
{
    public function edit(Ajustes $ajustes): Response
    {
        Gate::authorize(Modulo::Configuraciones->permiso(Accion::Ver));

        $vigentes = $ajustes->vigentes();

        return Inertia::render('sistema/configuraciones', [
            'ajustes' => [
                ...$vigentes,
                'modulos' => $vigentes['modulos'] ?? array_column(Modulo::deNegocio(), 'value'),
                'pasarelas' => $vigentes['pasarelas'] ?? [],
                'precios_incluyen_iva' => (bool) $vigentes['precios_incluyen_iva'],
                'pedido_monto_minimo' => (float) $vigentes['pedido_monto_minimo'],
            ],
            'opciones' => [
                'modulos' => array_map(fn (Modulo $modulo) => [
                    'valor' => $modulo->value,
                    'etiqueta' => $modulo->etiqueta(),
                ], Modulo::deNegocio()),
                'pasarelas' => [
                    ['valor' => 'paypal', 'etiqueta' => 'PayPal'],
                    ['valor' => 'openpay', 'etiqueta' => 'OpenPay (tarjeta y transferencia)'],
                    ['valor' => 'transferencia', 'etiqueta' => 'Transferencia bancaria'],
                ],
                'zonasHorarias' => DateTimeZone::listIdentifiers(),
            ],
            'puedeEditar' => Gate::allows(Modulo::Configuraciones->permiso(Accion::Editar)),
        ]);
    }

    public function update(GuardarConfiguracionRequest $request, Ajustes $ajustes): RedirectResponse
    {
        $ajustes->guardar($request->ajustes());

        $this->aviso(__('Configuración guardada.'));

        return back();
    }
}
