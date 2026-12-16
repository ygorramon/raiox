<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Log;

class VerifyWebhookToken
{
    /**
     * Aceita a chamada da plataforma de pagamento somente com o token
     * configurado em WEBHOOK_TOKEN (campo "hottok"/"token" ou header X-Webhook-Token).
     */
    public function handle($request, Closure $next)
    {
        $expected = config('services.webhook.token');

        // Enquanto o token não for configurado, as compras continuam entrando (com aviso no log)
        if (empty($expected)) {
            Log::warning('WEBHOOK_TOKEN não configurado: webhook aceito sem verificação', ['rota' => $request->path()]);

            return $next($request);
        }

        $given = $request->header('X-Webhook-Token')
            ?? $request->input('hottok')
            ?? $request->input('token');

        if (!is_string($given) || !hash_equals($expected, $given)) {
            Log::warning('Webhook recusado: token inválido', ['rota' => $request->path(), 'ip' => $request->ip()]);
            abort(403);
        }

        return $next($request);
    }
}
