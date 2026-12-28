<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id) {
    return $user->id === $id;
});

// Canal del panel para lo que se ve en vivo (clientes conectados, pedidos nuevos).
Broadcast::channel('panel', function (User $user) {
    return $user->puedeEntrarAlPanel();
});
