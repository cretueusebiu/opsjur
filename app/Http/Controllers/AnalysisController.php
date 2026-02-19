<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Analysis;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalysisController extends Controller
{
    public function index(Request $request): Response
    {
        $query = $request->user()->analyses()->latest();

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('severity')) {
            $query->where('severity', $request->input('severity'));
        }

        return Inertia::render('Analyses/Index', [
            'analyses' => $query->paginate(15),
            'filters' => $request->only(['type', 'severity']),
        ]);
    }

    public function show(Analysis $analysis): Response
    {
        $this->authorize('view', $analysis);

        return Inertia::render('Analyses/Show', [
            'analysis' => $analysis,
        ]);
    }
}
