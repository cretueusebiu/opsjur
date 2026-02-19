<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Server;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return response()->json(['error' => 'Missing authorization token.'], 401);
        }

        $hash = hash('sha256', $token);
        $server = Server::where('api_key', $hash)->first();

        if (! $server) {
            return response()->json(['error' => 'Invalid authorization token.'], 401);
        }

        $request->attributes->set('server', $server);

        return $next($request);
    }
}
