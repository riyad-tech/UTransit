<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('utransit.live', fn () => true);

Broadcast::channel('utransit.bus.{busId}', fn () => true);

Broadcast::channel('utransit.conversation.{conversationId}', function ($user) {
    return $user !== null;
});
