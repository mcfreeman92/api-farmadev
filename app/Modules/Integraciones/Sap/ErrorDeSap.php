<?php

namespace App\Modules\Integraciones\Sap;

use RuntimeException;

/**
 * SAP no respondió o rechazó la petición. El mensaje se puede mostrar en el
 * panel: nunca lleva credenciales.
 */
final class ErrorDeSap extends RuntimeException {}
