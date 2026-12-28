<table class="encabezado">
    <tr>
        <td style="width: 60%">
            @if ($logo)
                <img src="{{ $logo }}" style="max-height: 48px; max-width: 180px; margin-bottom: 6px"><br>
            @endif
            <h1>{{ $marca['nombre'] }}</h1>
            @if (! empty($marca['direccion']))<div class="tenue">{{ $marca['direccion'] }}</div>@endif
            @if (! empty($marca['telefono']))<div class="tenue">Tel. {{ $marca['telefono'] }}</div>@endif
            @if (! empty($marca['correo_contacto']))<div class="tenue">{{ $marca['correo_contacto'] }}</div>@endif
        </td>
        <td class="derecha">
            {{ $slot ?? '' }}
        </td>
    </tr>
</table>
