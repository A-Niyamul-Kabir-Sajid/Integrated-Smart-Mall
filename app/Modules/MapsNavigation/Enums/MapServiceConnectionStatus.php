<?php

namespace App\Modules\MapsNavigation\Enums;

enum MapServiceConnectionStatus: string
{
    case Connected = 'connected';
    case Disconnected = 'disconnected';
}
