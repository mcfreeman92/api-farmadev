<?php

namespace App\Modules\Integraciones\Sap;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente del Service Layer de SAP Business One. Inicia sesión con las
 * credenciales del .env, lee por páginas y cierra la sesión al terminar.
 * La verificación TLS nunca se apaga; si el servidor usa una CA propia,
 * su certificado se indica en SAP_CA.
 */
final class ClienteSap
{
    private ?string $sesion = null;

    private ?string $ruta = null;

    public static function configurado(): bool
    {
        return filled(config('services.sap.url')) && filled(config('services.sap.base_datos'))
            && filled(config('services.sap.usuario')) && filled(config('services.sap.contrasena'));
    }

    /**
     * Recorre una colección de OData página por página.
     *
     * @param  array<string, string>  $consulta
     * @return \Generator<int, array<string, mixed>>
     */
    public function recorrer(string $recurso, array $consulta = []): \Generator
    {
        $siguiente = $recurso.($consulta === [] ? '' : '?'.http_build_query($consulta, '', '&', PHP_QUERY_RFC3986));
        $vistas = [];

        while ($siguiente !== null && ! isset($vistas[$siguiente])) {
            $vistas[$siguiente] = true;
            $respuesta = $this->leer($this->peticion()->withHeaders(['Prefer' => 'odata.maxpagesize=200'])->get($siguiente));

            foreach ((array) ($respuesta['value'] ?? []) as $fila) {
                if (is_array($fila)) {
                    yield $fila;
                }
            }

            $enlace = $respuesta['odata.nextLink'] ?? $respuesta['@odata.nextLink'] ?? null;
            $siguiente = is_string($enlace) && $enlace !== '' ? ltrim($enlace, '/') : null;
        }
    }

    public function cerrar(): void
    {
        if ($this->sesion === null) {
            return;
        }

        try {
            $this->base()->withCookies($this->cookies(), $this->dominio())->post('Logout');
        } catch (ConnectionException) {
            // La sesión vence sola en el servidor.
        }

        $this->sesion = null;
        $this->ruta = null;
    }

    private function peticion(): PendingRequest
    {
        if ($this->sesion === null) {
            $this->iniciar();
        }

        return $this->base()->withCookies($this->cookies(), $this->dominio());
    }

    private function iniciar(): void
    {
        if (! self::configurado()) {
            throw new RuntimeException('SAP no está configurado en esta instalación.');
        }

        $respuesta = $this->base()->post('Login', [
            'CompanyDB' => config('services.sap.base_datos'),
            'UserName' => config('services.sap.usuario'),
            'Password' => config('services.sap.contrasena'),
        ]);

        $sesion = $respuesta->json('SessionId');

        if (! $respuesta->successful() || ! is_string($sesion)) {
            throw new RuntimeException('SAP no aceptó el inicio de sesión (HTTP '.$respuesta->status().').');
        }

        $this->sesion = $sesion;
        $this->ruta = $respuesta->cookies()->getCookieByName('ROUTEID')?->getValue();
    }

    /**
     * @return array<string, mixed>
     */
    private function leer(Response $respuesta): array
    {
        $cuerpo = $respuesta->json();

        if (! $respuesta->successful() || ! is_array($cuerpo)) {
            throw new RuntimeException('SAP respondió HTTP '.$respuesta->status().'.');
        }

        return $cuerpo;
    }

    private function base(): PendingRequest
    {
        $ca = config('services.sap.ca');

        return Http::baseUrl(rtrim((string) config('services.sap.url'), '/').'/')
            ->withOptions(['verify' => is_string($ca) && $ca !== '' ? $ca : true])
            ->connectTimeout(10)
            ->timeout(60)
            ->retry(3, 2000, throw: false)
            ->acceptJson();
    }

    /**
     * @return array<string, string>
     */
    private function cookies(): array
    {
        return array_filter(['B1SESSION' => (string) $this->sesion, 'ROUTEID' => (string) $this->ruta]);
    }

    private function dominio(): string
    {
        return (string) parse_url((string) config('services.sap.url'), PHP_URL_HOST);
    }
}
