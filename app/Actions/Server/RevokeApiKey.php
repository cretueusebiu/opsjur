<?php

declare(strict_types=1);

namespace App\Actions\Server;

use App\Enums\ServerStatus;
use App\Models\Server;

final class RevokeApiKey
{
    public function __invoke(Server $server): string
    {
        $plaintextKey = bin2hex(random_bytes(32));

        $server->update([
            'api_key' => hash('sha256', $plaintextKey),
            'status' => ServerStatus::Offline,
        ]);

        return $plaintextKey;
    }
}
