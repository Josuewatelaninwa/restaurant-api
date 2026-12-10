<?php

use App\Broadcasting\OrdersChannel;
use App\Broadcasting\ReservationsChannel;
use App\Broadcasting\ServiceCallsChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('commandes', OrdersChannel::class);
Broadcast::channel('appels', ServiceCallsChannel::class);
Broadcast::channel('reservations', ReservationsChannel::class);
