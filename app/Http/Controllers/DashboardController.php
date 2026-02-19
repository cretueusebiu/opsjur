<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $servers = $user->servers()
            ->withCount('reports')
            ->with('latestReport')
            ->get();

        $latestAnalysis = $user->analyses()
            ->latest()
            ->first();

        return Inertia::render('Dashboard', [
            'servers' => $servers,
            'latestAnalysis' => $latestAnalysis,
        ]);
    }
}
