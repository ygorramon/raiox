<?php

namespace App\Http\Middleware;

use App\Models\Challenge;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ClientOwnsChallenge
{
    /**
     * Garante que o desafio {id} das rotas "desafio/{id}/..." pertence ao cliente logado.
     */
    public function handle($request, Closure $next)
    {
        if (!Str::startsWith($request->route()->uri(), 'desafio/{id}')) {
            return $next($request);
        }

        $challenge = Challenge::find($request->route('id'));

        if (!$challenge || $challenge->client_id != Auth::guard('clients')->id()) {
            abort(404);
        }

        return $next($request);
    }
}
