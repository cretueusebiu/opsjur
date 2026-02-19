<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Analysis\RunDigest;
use App\Enums\AlertSeverity;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunDailyDigest implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('analysis');
    }

    public function handle(RunDigest $runDigest): void
    {
        $users = User::whereHas('servers')->get();

        foreach ($users as $user) {
            $analysis = $runDigest($user);

            if ($analysis && $analysis->severity !== AlertSeverity::Info) {
                SendNotification::dispatch($analysis);
            }
        }
    }
}
