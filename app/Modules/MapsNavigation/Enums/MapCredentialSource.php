<?php

namespace App\Modules\MapsNavigation\Enums;

enum MapCredentialSource: string
{
    case Database = 'database';
    case EnvironmentMall = 'environment_mall';
    case EnvironmentShared = 'environment_shared';
    case Disconnected = 'disconnected';
    case None = 'none';
}
