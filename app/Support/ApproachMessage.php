<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Product;
use App\Support\DigitalDiagnosis;

/**
 * Mensagens de abordagem por WhatsApp. Duas peças:
 *  - opening(): primeiro contato, SEM link e terminando em pergunta curta (pede licença antes de mandar material;
 *    responde mais e respeita quem nao quer receber). Sempre inclui a saida "e so avisar".
 *  - proposal(): mensagem com o link da proposta, para quando ja ha interesse (ou o usuario quer ir direto).
 * Textos prudentes: descrevem o que o sistema faz, sem prometer resultado.
 */
final class ApproachMessage
{
    public static function opening(Company $company, Product $product, ?string $sender): string
    {
        $who = $sender ?: 'nossa equipe';
        $city = $company->city ? " em {$company->city}" : '';
        $site = $company->website ? null : "Reparei que não achei um site de vocês no Google";

        // Gancho com fatos reais da empresa (nota no Google, site, agendamento, Instagram); sem dado, cai no texto geral.
        $facts = DigitalDiagnosis::hook($company);
        $hook = $facts
            ? "Falo da {$who}. Vi a {$company->name}{$city}: {$facts}. Preparei um diagnóstico rápido da presença digital de vocês."
            : ($site && ! self::isSaas($product)
                ? "Falo da {$who}. {$site}, e isso faz o cliente ir para o concorrente."
                : "Falo da {$who}. Vi a {$company->name}{$city} e acho que o {$product->name} pode ajudar vocês.");

        return "Olá, tudo bem? Falo com o responsável pela {$company->name}?\n\n"
            .$hook."\n\n"
            .self::benefit($company, $product)."\n\n"
            .'Posso te enviar um resumo de 1 minuto? Se não for o momento ou preferir não receber mensagens, é só me avisar.';
    }

    public static function proposal(Company $company, Product $product, string $url, ?string $sender, ?string $referral, ?int $monthlyCents = null, ?int $setupCents = null): string
    {
        $who = $sender ?: 'nossa equipe';
        $text = "Olá! Aqui é da {$who}. Preparei uma proposta do {$product->name} para a {$company->name}, com valores e condições:\n{$url}";

        $prices = [];
        if ($setupCents) {
            $prices[] = 'implantação '.self::brl($setupCents);
        }
        if ($monthlyCents) {
            $prices[] = 'mensalidade '.self::brl($monthlyCents);
        }
        if ($prices) {
            $text .= "\n\nResumo: ".implode(' + ', $prices).'. Dá para aceitar online, sem burocracia.';
        }
        if ($referral) {
            $text .= $product->slug === 'hub'
                ? "\n\nSe preferir ver na prática, o teste é grátis por 7 dias, sem cartão: {$referral}"
                : "\n\nSe preferir testar antes: {$referral}";
        }

        return $text."\n\nQualquer dúvida, é só responder por aqui.";
    }

    /** Segundo toque: leva a apresentacao (link rastreavel) para quem aceitou receber o resumo. */
    public static function showcase(Company $company, Product $product, string $url, ?string $sender): string
    {
        $who = $sender ?: 'nossa equipe';

        return "Combinado! Aqui é da {$who}. Montei uma apresentação rápida do {$product->name} pensando na {$company->name}, leva 1 minuto:\n{$url}\n\nSe fizer sentido, me diga e eu preparo uma proposta com os valores.";
    }

    /** Envio do video de demonstracao (somente depois que o cliente autorizou receber). */
    public static function video(Company $company, Product $product, string $url, ?string $sender): string
    {
        $who = $sender ?: 'nossa equipe';

        return "Combinado! Aqui é da {$who}. Gravei um vídeo curtinho mostrando o {$product->name} funcionando, pensando na {$company->name}. Leva 1 minuto:\n{$url}\n\nDepois me conta o que achou e, se fizer sentido, preparo uma proposta com os valores.";
    }

    /**
     * Cadencia de follow-up para quem NAO respondeu ao primeiro contato. Cada passo e curto, traz uma saida gentil
     * e so leva link quando o passo e de entrega (raiox). O video nunca vai sem autorizacao: o passo "video" apenas pergunta.
     *
     * @param  'raiox'|'video'|'ajuda'|'encerramento'  $step
     */
    public static function cadence(string $step, Company $company, Product $product, ?string $url, ?string $sender, bool $hasVideo): string
    {
        $who = $sender ?: 'nossa equipe';

        return match ($step) {
            'raiox' => $url
                ? "Olá! Aqui é da {$who}. Deixei pronto um diagnóstico rápido da presença digital da {$company->name} (e como o {$product->name} entra nisso), leva 1 minuto:\n{$url}\n\nSe não for o momento, é só me avisar."
                : "Olá! Aqui é da {$who}. Posso te mandar um diagnóstico rápido da presença digital da {$company->name}? Se não for o momento, é só me avisar.",
            'video' => $hasVideo
                ? "Oi! Gravei um vídeo de 1 minuto mostrando o {$product->name} funcionando, pensando na {$company->name}. Quer que eu te envie por aqui?"
                : "Oi! Posso te mostrar em 10 minutos como o {$product->name} funcionaria na {$company->name}? Me diga um horário que fique bom para você.",
            'ajuda' => "Olá! Aqui é da {$who}. Ficou alguma dúvida sobre o {$product->name}? Posso fazer uma demonstração rápida ou deixar um teste pronto para vocês. O que prefere?",
            default => "Olá! Vou encerrar o contato por aqui para não incomodar. Se o {$product->name} fizer sentido para a {$company->name} mais para frente, é só me chamar. Boa semana!",
        };
    }

    /** Roteiro curto para audio de WhatsApp (20 a 30 segundos), para quem prefere falar. */
    public static function audioScript(Company $company, Product $product, ?string $sender): string
    {
        $who = $sender ?: 'nossa equipe';
        $facts = DigitalDiagnosis::hook($company);

        return "Oi, tudo bem? Aqui é da {$who}. ".($facts ? ucfirst($facts).'. ' : "Estava olhando a {$company->name}. ")
            ."Eu trabalho com o {$product->name}, que ajuda negócios como o de vocês a se organizarem e a serem encontrados. "
            .'Posso te mandar um resumo de um minuto por aqui? Se não for o momento, sem problema, é só me avisar.';
    }

    /** Link para abrir a conversa no Instagram (DM) de um @usuario, quando o agente informou o perfil. */
    public static function instagramDmUrl(?string $handle): ?string
    {
        $handle = ltrim(trim((string) $handle), '@');

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $handle) ? "https://ig.me/m/{$handle}" : null;
    }

    /** Follow-up para quem ja abriu a apresentacao (nao afirma que viu; oferece ajuda). */
    public static function afterViewed(Company $company, Product $product, ?string $sender): string
    {
        $who = $sender ?: 'nossa equipe';

        return "Olá! Aqui é da {$who}. Passando para saber se ficou alguma dúvida sobre o {$product->name} para a {$company->name}. Posso te explicar rapidinho por aqui ou preparar uma proposta com os valores. O que prefere?";
    }

    public static function whatsappUrl(?string $phone, string $message): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || strlen($digits) < 10) {
            return null;
        }
        if (strlen($digits) <= 11) {
            $digits = '55'.$digits;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }

    public static function benefit(Company $company, Product $product): string
    {
        return match (self::baseSlug($product->slug)) {
            'barberflow' => 'O BarberFlow é um sistema de agendamento e gestão para barbearias: o cliente marca o horário sozinho, recebe lembrete automático e você tem menos faltas e menos recado perdido no WhatsApp.',
            'clinigest' => 'O CliniGest organiza agenda, pacientes e prontuários da clínica em um só lugar, com confirmação de consultas para ajudar a reduzir faltas.',
            'odontogest' => 'O OdontoGest reúne agenda, fichas dos pacientes e orçamentos do consultório em um só lugar, para a equipe gastar menos tempo com papel e planilha.',
            'sistemaescola' => 'O Sistema Escola cuida de matrículas, mensalidades e comunicação com os pais em um só sistema, para a secretaria trabalhar com menos retrabalho.',
            'hub' => 'O Hub TeAtende junta WhatsApp, CRM e IA: toda conversa em um lugar, funil de vendas e respostas automáticas quando ninguém pode atender. Dá para testar 7 dias grátis, sem cartão.',
            default => self::isSaas($product)
                ? ($product->description ?: "O {$product->name} foi pensado para o dia a dia de negócios como o de vocês.")
                : ($company->website
                    ? "Trabalho com {$product->name} para negócios como o de vocês, e posso mostrar um exemplo pronto."
                    : 'Posso montar uma página profissional, com WhatsApp e mapa, para o cliente encontrar e chamar vocês em um clique.'),
        };
    }

    /** Slug do parceiro sem o sufixo que o catalogo acrescenta quando ja havia um produto com o mesmo slug. */
    public static function baseSlug(string $slug): string
    {
        return (string) preg_replace('/-saas(-\d+)?$/', '', $slug);
    }

    private static function isSaas(Product $product): bool
    {
        return $product->kind === 'system' || $product->partner_product_id !== null;
    }

    private static function brl(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }
}
