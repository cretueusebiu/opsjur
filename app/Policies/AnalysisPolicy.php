<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Analysis;
use App\Models\User;

class AnalysisPolicy
{
    public function view(User $user, Analysis $analysis): bool
    {
        return $user->id === $analysis->user_id;
    }
}
