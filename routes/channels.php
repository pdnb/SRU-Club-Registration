<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('club.{clubId}.seats', function ($user, int $clubId) {
    return $user->hasPermission('clubs.view');
});

Broadcast::channel('user.{userId}', function ($user, int $userId) {
    return (int) $user->id === $userId;
});

Broadcast::channel('admin.metrics', function ($user) {
    return $user->hasPermission('metrics.view');
});
