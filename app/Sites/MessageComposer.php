<?php

namespace App\Sites;

use App\Models\Site;

/** Compoe o texto de abordagem; o envio e sempre feito pela pessoa (link wa.me). */
final class MessageComposer
{
    public const VARIANTS = ['direct', 'curious', 'short'];

    public static function body(Site $site, string $variant): string
    {
        $name = $site->content['name'] ?? 'sua empresa';
        $city = $site->content['city'] ?? null;
        $sender = $site->sender_name ?: 'um profissional de sites';
        $url = $site->url;
        $hasWebsite = (bool) ($site->company?->website);

        return match ($variant) {
            'curious' => "Oi, tudo bem? Aqui é {$sender}. Procurei a {$name}".($city ? " ({$city})" : '')
                .($hasWebsite ? ' e preparei uma proposta de novo site' : ' e vi que vocês ainda não têm um site próprio; preparei um exemplo')
                ." de como poderia ficar: {$url}\n\nPosso te explicar como funciona? Se não quiser receber mais contato, responda SAIR.",
            'short' => "Oi! Fiz um site de exemplo para a {$name}: {$url}\nQuer que eu explique? Responda SAIR para não receber mais mensagens.",
            default => "Olá! Aqui é {$sender}. Montei uma proposta de site para a {$name}, dá uma olhada: {$url}\n\nÉ uma demonstração, sem compromisso. Se preferir não receber mensagens, responda SAIR.",
        };
    }

    /** @return string|null URL do WhatsApp ou null se a empresa nao tem telefone valido */
    public static function waUrl(?string $whatsapp, string $body): ?string
    {
        if ($whatsapp === null || ! preg_match('/^55\d{10,11}$/', $whatsapp)) {
            return null;
        }

        return 'https://wa.me/'.$whatsapp.'?text='.rawurlencode($body);
    }
}
