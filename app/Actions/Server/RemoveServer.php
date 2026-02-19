<?php

declare(strict_types=1);

namespace App\Actions\Server;

use App\Models\Server;

final class RemoveServer
{
    public function __invoke(Server $server): void
    {
        $server->delete();
    }
}
