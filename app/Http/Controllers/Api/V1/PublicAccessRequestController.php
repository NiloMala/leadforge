<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Formulario "Solicitar acesso" da landing page (publico, sem login).
 * Defesas: limite por IP (throttle:access-request), campo-isca "website" e deduplicacao por e-mail.
 * A resposta e sempre a mesma, para nao revelar se um e-mail ja pediu acesso.
 */
class PublicAccessRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'company' => ['required', 'string', 'min:2', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:255'], // isca: humanos nao preenchem
        ]);

        $email = strtolower($data['email']);
        $isBot = filled($data['website'] ?? null);
        $duplicate = AccessRequest::query()
            ->where('email', $email)
            ->where('created_at', '>=', now()->subDay())
            ->exists();

        if (! $isBot && ! $duplicate) {
            AccessRequest::create([
                'name' => strip_tags($data['name']),
                'email' => $email,
                'company' => strip_tags($data['company']),
                'phone' => isset($data['phone']) ? strip_tags($data['phone']) : null,
                'message' => isset($data['message']) ? strip_tags($data['message']) : null,
                'ip_address' => $request->ip(),
            ]);
        }

        return response()->json([
            'message' => 'Recebemos sua solicitacao. Entraremos em contato pelo e-mail informado.',
        ], 202);
    }
}
