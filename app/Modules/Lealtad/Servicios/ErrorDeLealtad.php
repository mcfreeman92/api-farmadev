<?php

namespace App\Modules\Lealtad\Servicios;

use RuntimeException;

/**
 * Algo que el cliente debe saber (por qué no puede canjear, por ejemplo).
 */
final class ErrorDeLealtad extends RuntimeException {}
