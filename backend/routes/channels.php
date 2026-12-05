<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('pos-channel', fn () => true);
Broadcast::channel('kitchen-channel', fn () => true);
Broadcast::channel('order.{orderNumber}', fn () => true);
