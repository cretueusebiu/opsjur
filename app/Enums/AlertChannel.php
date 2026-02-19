<?php

declare(strict_types=1);

namespace App\Enums;

enum AlertChannel: string
{
    case Email = 'email';
    case Slack = 'slack';
}
