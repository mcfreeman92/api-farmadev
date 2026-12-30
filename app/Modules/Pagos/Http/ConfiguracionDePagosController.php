<?php

namespace App\Modules\Pagos\Http;

use App\Http\Controllers\Controller;
use App\Modules\Pagos\Configuracion\CampoPasarela;
use App\Modules\Pagos\Configuracion\CredencialesDePasarelas;
use App\Modules\Pagos\ErrorDePasarela;
use App\Modules\Pagos\OpenPay\ClienteOpenPay;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\PayPal\ClientePayPal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pantalla de Pagos: qué formas de pago se ofrecen y sus credenciales.
 */
final class ConfiguracionDePagosController extends Controller
{
    public function __construct(private readonly CredencialesDePasarelas $credenciales) {}

    public function index(): Response
    {
        Gate::authorize('pagos.ver');

        return Inertia::render('pagos/index', [
            'pasarelas' => array_map($this->pasarela(...), Pasarela::cases()),
            'puedeEditar' => Gate::allows('pagos.editar'),
        ]);
    }

    public function update(Request $request, Pasarela $pasarela): RedirectResponse
    {
        Gate::authorize('pagos.editar');

        $reglas = ['activa' => ['required', 'boolean'], 'campos' => ['present', 'array']];
        $nombres = [];

        foreach ($pasarela->campos() as $campo) {
            $reglas["campos.{$campo->clave}"] = [
                'nullable', 'string', 'max:500', ...$campo->reglas,
                ...($campo->opciones === [] ? [] : [Rule::in(array_keys($campo->opciones))]),
            ];
            $nombres["campos.{$campo->clave}"] = mb_strtolower($campo->etiqueta);
        }

        $datos = $request->validate($reglas, [], $nombres);
        $antes = $this->credenciales->de($pasarela);
        $nuevas = [];

        foreach ($pasarela->campos() as $campo) {
            $valor = trim((string) ($datos['campos'][$campo->clave] ?? ''));

            // Un secreto vacío conserva el guardado: el panel nunca lo recibe.
            if ($valor === '' && $campo->secreto) {
                $valor = $antes[$campo->clave] ?? '';
            }

            if ($valor !== '') {
                $nuevas[$campo->clave] = $valor;
            }
        }

        $this->exigirCompleta($pasarela, (bool) $datos['activa'], $nuevas);
        $this->credenciales->guardar($pasarela, (bool) $datos['activa'], $nuevas);

        activity('pagos')
            ->causedBy($this->usuario($request))
            ->withProperties([
                'pasarela' => $pasarela->value,
                'activa' => (bool) $datos['activa'],
                // Solo qué cambió, nunca los valores.
                'campos_cambiados' => array_keys(array_diff_assoc($nuevas, $antes) + array_diff_key($antes, $nuevas)),
            ])
            ->log('Configuración de pago actualizada');

        $this->aviso($pasarela->etiqueta().' guardado.');

        return back();
    }

    /**
     * Borra las credenciales guardadas y deja de ofrecer la forma de pago.
     */
    public function destroy(Request $request, Pasarela $pasarela): RedirectResponse
    {
        Gate::authorize('pagos.editar');
        $this->credenciales->guardar($pasarela, false, []);

        activity('pagos')
            ->causedBy($this->usuario($request))
            ->withProperties(['pasarela' => $pasarela->value])
            ->log('Credenciales de pago borradas');

        $this->aviso('Credenciales de '.$pasarela->etiqueta().' borradas.');

        return back();
    }

    /**
     * Pregunta a la pasarela si acepta las credenciales guardadas. No cobra.
     */
    public function probar(Pasarela $pasarela, ClientePayPal $paypal, ClienteOpenPay $openpay): RedirectResponse
    {
        Gate::authorize('pagos.editar');
        abort_unless($pasarela->sePuedeProbar(), 404);

        try {
            $pasarela === Pasarela::PayPal ? $paypal->probar() : $openpay->probar();
            $this->aviso($pasarela->etiqueta().' aceptó las credenciales.');
        } catch (ErrorDePasarela $error) {
            $this->aviso($error->getMessage(), 'error');
        }

        return back();
    }

    /**
     * @param  array<string, string>  $valores
     */
    private function exigirCompleta(Pasarela $pasarela, bool $activa, array $valores): void
    {
        if (! $activa) {
            return;
        }

        $errores = [];

        foreach ($pasarela->campos() as $campo) {
            if ($campo->obligatorio && ! isset($valores[$campo->clave])) {
                $errores["campos.{$campo->clave}"] = 'Hace falta para ofrecer '.$pasarela->etiqueta().'.';
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function pasarela(Pasarela $pasarela): array
    {
        $guardadas = $this->credenciales->de($pasarela);
        $avisos = $pasarela->rutaDeAvisos();

        return [
            'valor' => $pasarela->value,
            'etiqueta' => $pasarela->etiqueta(),
            'descripcion' => $pasarela->descripcion(),
            'activa' => $this->credenciales->encendida($pasarela),
            'ilegible' => $this->credenciales->ilegible($pasarela),
            'configurada' => $guardadas !== [],
            'url_avisos' => $avisos === null ? null : url($avisos),
            'se_puede_probar' => $pasarela->sePuedeProbar(),
            'campos' => array_map(fn (CampoPasarela $campo) => [
                'clave' => $campo->clave,
                'etiqueta' => $campo->etiqueta,
                'ayuda' => $campo->ayuda,
                'secreto' => $campo->secreto,
                'obligatorio' => $campo->obligatorio,
                'opciones' => array_map(
                    fn (string $valor, string $nombre) => ['valor' => $valor, 'nombre' => $nombre],
                    array_keys($campo->opciones),
                    $campo->opciones,
                ),
                'guardado' => isset($guardadas[$campo->clave]),
                'valor' => $campo->secreto ? '' : ($guardadas[$campo->clave] ?? array_key_first($campo->opciones) ?? ''),
            ], $pasarela->campos()),
        ];
    }
}
