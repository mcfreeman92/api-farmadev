<?php

use Symfony\Component\Yaml\Yaml;

it('tiene un diseño de la API v2 válido que empieza por el checkout', function () {
    $diseno = Yaml::parseFile(dirname(__DIR__, 2).'/docs/api-v2.yaml');

    expect($diseno['openapi'])->toBe('3.1.0')
        ->and($diseno['paths'])->toHaveKeys(['/checkout/cotizacion', '/checkout/pedidos', '/carrito', '/productos'])
        ->and($diseno['paths']['/checkout/pedidos']['post']['parameters'][0]['$ref'])->toBe('#/components/parameters/Idempotencia');

    // Toda referencia interna apunta a algo que existe.
    preg_match_all("/\\\$ref: '#\\/components\\/(\\w+)\\/(\\w+)'/", (string) file_get_contents(dirname(__DIR__, 2).'/docs/api-v2.yaml'), $refs, PREG_SET_ORDER);

    foreach ($refs as [, $tipo, $nombre]) {
        expect($diseno['components'][$tipo])->toHaveKey($nombre);
    }
});
