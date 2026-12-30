<?php

namespace App\Modules\Integraciones\Sap;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente del Service Layer de SAP Business One. Inicia sesión con las
 * credenciales guardadas en el panel, lee por páginas y cierra la sesión al
 * terminar. Solo lee: nunca escribe en SAP. La verificación TLS nunca se
 * apaga; si el servidor usa una CA propia, su certificado se carga en el panel.
 *
 * Uno por petición o trabajo: quien lee y quien cierra comparten la sesión.
 */
#[Scoped]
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
     *
     * @throws ErrorDeSap
     */
    public function recorrer(string $recurso, array $consulta = []): \Generator
    {
        $siguiente = $recurso.($consulta === [] ? '' : '?'.http_build_query($consulta, '', '&', PHP_QUERY_RFC3986));
        $vistas = [];

        while ($siguiente !== null && ! isset($vistas[$siguiente])) {
            $vistas[$siguiente] = true;
            $respuesta = $this->pagina($siguiente);

            foreach ((array) ($respuesta['value'] ?? []) as $fila) {
                if (is_array($fila)) {
                    yield $fila;
                }
            }

            $enlace = $respuesta['odata.nextLink'] ?? $respuesta['@odata.nextLink'] ?? null;
            $siguiente = is_string($enlace) && $enlace !== '' ? $this->relativo($enlace) : null;
        }
    }

    /**
     * Primeras filas de una colección, sin recorrerla toda.
     *
     * @param  array<string, string>  $consulta
     * @return list<array<string, mixed>>
     *
     * @throws ErrorDeSap
     */
    public function primeros(string $recurso, int $cuantos, array $consulta = []): array
    {
        $filas = [];

        foreach ($this->recorrer($recurso, ['$top' => (string) $cuantos, ...$consulta]) as $fila) {
            $filas[] = $fila;

            if (count($filas) >= $cuantos) {
                break;
            }
        }

        return $filas;
    }

    public function cerrar(): void
    {
        if ($this->sesion === null) {
            return;
        }

        try {
            $this->base()->withCookies($this->cookies(), $this->dominio())->post('Logout');
        } catch (Throwable) {
            // La sesión vence sola en el servidor.
        }

        $this->sesion = null;
        $this->ruta = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function pagina(string $ruta): array
    {
        try {
            $pedir = fn () => $this->peticion()->withHeaders(['Prefer' => 'odata.maxpagesize=200'])->get($ruta);
            $respuesta = $pedir();

            // La sesión vence a los 30 minutos: una importación larga vuelve a entrar.
            if ($respuesta->status() === 401) {
                $this->sesion = null;
                $respuesta = $pedir();
            }
        } catch (ConnectionException) {
            throw new ErrorDeSap('No se pudo conectar con SAP. Revisa la dirección, que el servidor esté encendido y su certificado.');
        }

        return $this->leer($respuesta);
    }

    /**
     * El enlace a la página siguiente puede venir completo; nunca se sigue a
     * otro servidor.
     */
    private function relativo(string $enlace): string
    {
        if (! str_contains(strtok($enlace, '?') ?: '', '://')) {
            return ltrim((string) preg_replace('#^/?b1s/v\d+/#', '', $enlace), '/');
        }

        $base = rtrim((string) config('services.sap.url'), '/').'/';

        if (! str_starts_with($enlace, $base)) {
            throw new ErrorDeSap('SAP devolvió una página en otra dirección; se detuvo la lectura.');
        }

        return substr($enlace, strlen($base));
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
            throw new ErrorDeSap('SAP no está configurado en esta instalación.');
        }

        $respuesta = $this->base()->post('Login', [
            'CompanyDB' => config('services.sap.base_datos'),
            'UserName' => config('services.sap.usuario'),
            'Password' => config('services.sap.contrasena'),
        ]);

        $sesion = $respuesta->json('SessionId');

        if (! $respuesta->successful() || ! is_string($sesion)) {
            throw new ErrorDeSap('SAP no aceptó el inicio de sesión (HTTP '.$respuesta->status().'). Revisa la base, el usuario y la contraseña.');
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
            throw new ErrorDeSap('SAP respondió HTTP '.$respuesta->status().'.');
        }

        return $cuerpo;
    }

    private function base(): PendingRequest
    {
        $ca = config('services.sap.ca');

        return Http::baseUrl(rtrim((string) config('services.sap.url'), '/').'/')
            // Sin redirecciones: la contraseña solo se manda a la dirección guardada.
            ->withOptions(['verify' => is_string($ca) && $ca !== '' ? $this->archivoCa($ca) : true, 'allow_redirects' => false])
            ->connectTimeout(10)
            ->timeout(60)
            // Un 401 no se reintenta: SAP bloquea al usuario tras varios intentos.
            ->retry(3, 2000, fn (Throwable $e) => $e instanceof ConnectionException || ($e instanceof RequestException && $e->response->serverError()), throw: false)
            ->acceptJson();
    }

    /**
     * Guzzle pide el certificado como archivo.
     */
    private function archivoCa(string $pem): string
    {
        $ruta = storage_path('framework/cache/sap-ca-'.hash('sha256', $pem).'.pem');

        if (! File::exists($ruta)) {
            File::ensureDirectoryExists(dirname($ruta));
            File::put($ruta, $pem, true);
        }

        return $ruta;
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
