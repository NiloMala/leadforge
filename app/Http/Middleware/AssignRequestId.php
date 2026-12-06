<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Atribui request_id (header X-Request-Id) a cada requisicao, para logs e auditoria. */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->header('X-Request-Id');
        $id = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) ? $incoming : (string) Str::uuid();

        // Somos uma API: toda resposta e JSON, mesmo que o cliente nao envie "Accept: application/json".
        // Sem isso, um GET sem o header cairia no redirecionamento de login e viraria 500.
        $request->headers->set('Accept', 'application/json');

        $request->attributes->set('request_id', $id);
        Log::withContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
