<?php

declare(strict_types=1);

namespace App\Enums;

enum ServerStatus: string
{
    case Online = 'online';
    case Warning = 'warning';
    case Critical = 'critical';
    case Offline = 'offline';
}
