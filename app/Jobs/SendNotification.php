<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Analysis;
use App\Notifications\HighSeverityAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Analysis $analysis,
    ) {
        $this->onQueue('notifications');
    }

    public function handle(): void
    {
        $user = $this->analysis->user;

        $user->notify(new HighSeverityAlert($this->analysis));
    }
}
