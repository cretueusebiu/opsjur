<?php

declare(strict_types=1);

namespace App\Enums;

enum ServerType: string
{
    case Web = 'web';
    case Db = 'db';
    case Worker = 'worker';
    case Custom = 'custom';
}
