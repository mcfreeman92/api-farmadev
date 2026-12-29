<?php

namespace App\Modules\Pedidos;

use App\Models\User;
use App\Modules\Accion;
use App\Modules\Modulo;
use App\Modules\Pedidos\Notificaciones\FacturaAtendida;
use App\Modules\Pedidos\Notificaciones\NuevaSolicitudFactura;
use App\Modules\Sistema\Acceso\Destinatarios;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Bandeja de facturación: qué pedidos hay que facturar y la respuesta al
 * cliente. Los archivos de la factura van al disco privado.
 */
final class Facturacion
{
    public const DISCO = 'local';

    /**
     * Abre la solicitud de un pedido (si ya existe, la regresa igual).
     */
    public function solicitar(Pedido $pedido, ?string $notas = null): SolicitudFactura
    {
        $solicitud = SolicitudFactura::query()->firstOrCreate(
            ['pedido_id' => $pedido->id],
            [
                'user_id' => $pedido->user_id,
                'sucursal_id' => $pedido->sucursal_id,
                'datos_facturacion' => $pedido->datos_facturacion,
                'notas_cliente' => $notas,
            ],
        );

        if ($solicitud->wasRecentlyCreated) {
            try {
                Notification::send(
                    Destinatarios::conPermiso(Modulo::Facturacion->permiso(Accion::Editar), $pedido->sucursal_id),
                    new NuevaSolicitudFactura($pedido),
                );
            } catch (Throwable $error) {
                report($error);
            }
        }

        return $solicitud;
    }

    /**
     * Marca la solicitud como emitida (con sus archivos) o rechazada, y
     * avisa al cliente.
     */
    public function atender(SolicitudFactura $solicitud, string $estado, User $quien, ?string $respuesta = null, ?string $folio = null, ?UploadedFile $pdf = null, ?UploadedFile $xml = null): SolicitudFactura
    {
        if (! in_array($estado, ['emitida', 'rechazada'], true)) {
            throw new InvalidArgumentException('Estado no válido.');
        }

        $carpeta = 'facturas/'.$solicitud->pedido_id;

        DB::transaction(function () use ($solicitud, $estado, $quien, $respuesta, $folio, $pdf, $xml, $carpeta) {
            $datos = [
                'estado' => $estado,
                'respuesta' => $respuesta,
                'folio_fiscal' => $folio,
                'atendida_por' => $quien->id,
                'atendida_en' => now(),
            ];

            foreach (['archivo_pdf' => $pdf, 'archivo_xml' => $xml] as $campo => $archivo) {
                if ($archivo !== null) {
                    $anterior = $solicitud->{$campo};
                    $datos[$campo] = $archivo->storeAs($carpeta, $campo === 'archivo_pdf' ? 'factura.pdf' : 'factura.xml', self::DISCO) ?: null;

                    if (is_string($anterior) && $anterior !== $datos[$campo]) {
                        Storage::disk(self::DISCO)->delete($anterior);
                    }
                }
            }

            $solicitud->update($datos);
        });

        try {
            $solicitud->loadMissing(['user', 'pedido']);
            $solicitud->user->notify(new FacturaAtendida($solicitud));
        } catch (Throwable $error) {
            report($error);
        }

        return $solicitud;
    }
}
