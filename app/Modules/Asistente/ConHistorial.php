<?php

namespace App\Modules\Asistente;

use Laravel\Ai\Messages\Message;

interface ConHistorial
{
    /**
     * @param  list<Message>  $mensajes
     */
    public function conHistorial(array $mensajes): void;
}
