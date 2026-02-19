<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Server\AddServer;
use App\Actions\Server\RegenerateBootstrap;
use App\Actions\Server\RemoveServer;
use App\Actions\Server\RevokeApiKey;
use App\Enums\ServerType;
use App\Http\Requests\Server\StoreServerRequest;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServerController extends Controller
{
    public function index(Request $request): Response
    {
        $servers = $request->user()
            ->servers()
            ->withCount('reports')
            ->with('latestReport')
            ->latest()
            ->get();

        return Inertia::render('Servers/Index', [
            'servers' => $servers,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Servers/Create', [
            'types' => array_map(
                fn (ServerType $type) => ['value' => $type->value, 'label' => ucfirst($type->value)],
                ServerType::cases(),
            ),
        ]);
    }

    public function store(StoreServerRequest $request, AddServer $action): RedirectResponse
    {
        $result = $action($request->user(), $request->validated());

        return redirect()
            ->route('servers.show', $result['server'])
            ->with('api_key', $result['plaintext_key'])
            ->with('success', 'Server created. Copy the API key — it will not be shown again.');
    }

    public function show(Request $request, Server $server): Response
    {
        $this->authorize('view', $server);

        $server->load('latestReport');

        $reports = $server->reports()
            ->latest('reported_at')
            ->limit(20)
            ->get();

        return Inertia::render('Servers/Show', [
            'server' => $server,
            'reports' => $reports,
            'apiKey' => session('api_key'),
        ]);
    }

    public function destroy(Request $request, Server $server, RemoveServer $action): RedirectResponse
    {
        $this->authorize('delete', $server);

        $action($server);

        return redirect()
            ->route('servers.index')
            ->with('success', 'Server removed.');
    }

    public function revokeKey(Request $request, Server $server, RevokeApiKey $action): RedirectResponse
    {
        $this->authorize('revokeKey', $server);

        $newKey = $action($server);

        return redirect()
            ->route('servers.show', $server)
            ->with('api_key', $newKey)
            ->with('success', 'API key revoked. Copy the new key — it will not be shown again.');
    }

    public function bootstrap(Request $request, Server $server, RegenerateBootstrap $action): \Illuminate\Http\Response
    {
        $this->authorize('view', $server);

        $apiKey = session('api_key', '<<YOUR_API_KEY>>');
        $script = $action($server, $apiKey);

        return response($script, 200, [
            'Content-Type' => 'text/plain',
        ]);
    }
}
