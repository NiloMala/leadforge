<?php

namespace App\Services\Providers;

use App\Contracts\SiteDiagnosticProvider;
use App\Models\Company;
use App\Support\SafeHttpFetcher;
use DOMDocument;
use DOMXPath;
use RuntimeException;

/**
 * Diagnostico REAL e passivo: le somente a pagina inicial publica e o robots.txt (como um visitante),
 * sem explorar nada. Cada achado descreve o que foi OBSERVADO; o que nao da para medir (site que depende
 * de JavaScript, por exemplo) recebe confianca baixa em vez de virar afirmacao.
 */
class WebsiteDiagnosticProvider implements SiteDiagnosticProvider
{
    private const SOCIAL_HOSTS = ['instagram.com', 'facebook.com', 'fb.com', 'linktr.ee', 'linktree.com', 'wa.me', 'whatsapp.com', 'tiktok.com', 'youtube.com', 'bio.link', 'beacons.ai', 'x.com', 'twitter.com'];

    public function __construct(private readonly SafeHttpFetcher $http)
    {
    }

    public function key(): string
    {
        return 'web';
    }

    public function diagnose(Company $company): array
    {
        $website = trim((string) $company->website);
        if ($website === '') {
            return $this->result(null, null, [$this->finding(
                'website_not_found', 'high', 'medium',
                'A fonte de dados nao informa site para esta empresa. Isso nao comprova que o site nao exista: indica ausencia de evidencia.',
                null, 'Sem site visivel, a empresa pode perder clientes que pesquisam online.',
                'Confirmar com a empresa e, se nao houver site, propor um site institucional.'
            )], ['checked' => []]);
        }

        $url = preg_match('#^[a-z][a-z0-9+.-]*://#i', $website) ? $website : 'https://'.$website;
        // Sem caminho ("https://site.com") a pagina inicial e "/".
        if (parse_url($url, PHP_URL_PATH) === null) {
            $url = preg_replace('/^([^?#]*)/', '$1/', $url, 1);
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);

        if ($host !== '' && $this->isSocial($host)) {
            return $this->result($url, null, [$this->finding(
                'social_only_presence', 'high', 'high',
                "O endereco informado como site ({$host}) e uma rede social ou pagina de links, nao um site proprio da empresa.",
                $url, 'Sem site proprio, a empresa depende de uma plataforma de terceiros para ser encontrada e contratada.',
                'Propor um site institucional com dominio proprio e botao de contato/agendamento.'
            )], ['checked' => ['social_only'], 'social_host' => $host]);
        }

        $firstHttps = str_starts_with(strtolower($url), 'https://');
        $page = $this->http->fetch($url);
        $findings = [];
        $checked = ['homepage'];

        // Informado com http:// e nao redirecionou para https: confirma pelo https direto.
        if (! $firstHttps && $page['ok'] && str_starts_with(strtolower($page['final_url']), 'http://')) {
            $secure = $this->http->fetch('https://'.substr($url, 7));
            $checked[] = 'https';
            if (! $secure['ok']) {
                $findings[] = $this->finding('no_https', 'medium', 'high',
                    'O site responde apenas por HTTP; a tentativa por HTTPS falhou ('.$secure['error'].').', $page['final_url'],
                    'Navegadores sinalizam o site como nao seguro.', 'Habilitar HTTPS/TLS.');
            }
        } elseif (! $page['ok'] && str_contains((string) $page['error'], 'certificado')) {
            $findings[] = $this->finding('no_https', 'high', 'high',
                'O certificado HTTPS do site e invalido ou expirou.', $url,
                'Navegadores exibem alerta de seguranca e afastam visitantes.', 'Renovar/instalar um certificado valido.');
        }

        if (! $page['ok'] && preg_match('/bloqueado|protocolo|porta nao|credenciais|endereco invalido/', (string) $page['error'])) {
            // Endereco que nao pode ser acessado por seguranca (rede interna etc.): nao e "site fora do ar".
            throw new RuntimeException('O endereco do site nao e permitido para analise automatica ('.$page['error'].').');
        }

        if (! $page['ok']) {
            if ($findings === [] || ! str_contains((string) $page['error'], 'certificado')) {
                $findings[] = $this->finding('site_unreachable', 'high', 'medium',
                    'Nao foi possivel abrir o site a partir do nosso servidor: '.$page['error'].'. Pode ser uma falha momentanea; confirme antes de abordar.',
                    $url, 'Um site fora do ar nao gera contatos.', 'Verificar com a empresa e propor um site novo ou a recuperacao do atual.');
            }

            return $this->result($url, null, $findings, ['checked' => $checked, 'error' => $page['error']]);
        }

        $status = $page['status'];
        if ($status >= 400) {
            $findings[] = $this->finding('site_unreachable', 'high', $status >= 500 ? 'medium' : 'high',
                "O site respondeu com erro HTTP {$status} na pagina inicial.", $page['final_url'],
                'Um site com erro nao gera contatos.', 'Verificar com a empresa e propor um site novo ou a recuperacao do atual.');

            return $this->result($page['final_url'], $status, $findings, ['checked' => $checked]);
        }

        $this->assertAllowedByRobots($page['final_url']);
        $checked[] = 'robots';

        if ($page['elapsed_ms'] > 3000) {
            $findings[] = $this->finding('slow_response', 'low', 'medium',
                sprintf('A pagina inicial levou %.1f s para responder a partir do nosso servidor.', $page['elapsed_ms'] / 1000),
                $page['final_url'], 'Sites lentos perdem visitantes, principalmente no celular.', 'Otimizar hospedagem e peso da pagina.');
        }

        $isHtml = stripos((string) $page['content_type'], 'html') !== false || stripos($page['body'], '<html') !== false;
        $meta = ['response_ms' => $page['elapsed_ms'], 'final_url' => $page['final_url']];
        if ($isHtml) {
            $checked = array_merge($checked, ['html']);
            $findings = array_merge($findings, $this->analyse($page['body'], $page['final_url'], $meta));
        }

        return $this->result($page['final_url'], $status, $findings, ['checked' => $checked] + $meta);
    }

    /** @param array<string,mixed> $meta @return list<array<string,mixed>> */
    private function analyse(string $html, string $url, array &$meta): array
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xp = new DOMXPath($dom);

        $title = trim((string) $xp->evaluate('string(//title)'));
        $description = trim((string) $xp->evaluate('string(//meta[translate(@name,"DESCRIPTION","description")="description"]/@content)'));
        $viewport = $xp->query('//meta[translate(@name,"VIEWPORT","viewport")="viewport"]')->length > 0;
        $text = trim(preg_replace('/\s+/', ' ', (string) $xp->evaluate('string(//body)')));
        // Pouco texto no HTML inicial sugere pagina montada por JavaScript: nao da para afirmar o que ela contem.
        $likelyJs = mb_strlen($text) < 200;
        $meta['title'] = mb_substr($title, 0, 120);
        $meta['js_rendered_suspected'] = $likelyJs;

        $findings = [];
        if ($title === '' || $description === '') {
            $missing = array_filter([$title === '' ? 'titulo' : null, $description === '' ? 'descricao (meta description)' : null]);
            $findings[] = $this->finding('missing_seo_metadata', 'low', 'high',
                'A pagina inicial nao tem '.implode(' nem ', $missing).'.', $url,
                'Menor visibilidade e apresentacao fraca nos resultados de busca.', 'Definir titulo e meta description.');
        }
        if (! $viewport) {
            $findings[] = $this->finding('no_mobile_viewport', 'medium', 'medium',
                'A pagina nao declara a configuracao de celular (meta viewport); ela provavelmente nao se adapta a telas pequenas.', $url,
                'A maioria dos clientes locais acessa pelo celular.', 'Refazer o site com layout responsivo.');
        }

        $hasContactLink = false;
        foreach ($xp->query('//a[@href]') as $a) {
            $href = strtolower(trim($a->getAttribute('href')));
            if (str_starts_with($href, 'tel:') || str_starts_with($href, 'mailto:') || str_contains($href, 'wa.me/') || str_contains($href, 'api.whatsapp.com') || str_contains($href, 'whatsapp.com/send')) {
                $hasContactLink = true;
                break;
            }
        }
        $hasForm = $xp->query('//form')->length > 0;
        if (! $hasContactLink && ! $hasForm) {
            $findings[] = $this->finding('missing_cta', 'medium', $likelyJs ? 'low' : 'medium',
                'Nao foi encontrado link de telefone, WhatsApp ou e-mail, nem formulario, no HTML da pagina inicial.'
                .($likelyJs ? ' A pagina parece montada por JavaScript, entao o contato pode existir e nao ter sido lido.' : ''),
                $url, 'Visitantes nao sabem como contratar ou agendar.', 'Incluir botao de contato/WhatsApp em destaque.');
        }

        return $findings;
    }

    private function assertAllowedByRobots(string $finalUrl): void
    {
        $p = parse_url($finalUrl);
        $robots = $this->http->fetch(($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').'/robots.txt');
        if (! $robots['ok'] || ($robots['status'] ?? 0) !== 200) {
            return;
        }
        $applies = false;
        $disallowAll = false;
        foreach (preg_split('/\R/', $robots['body']) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (stripos($line, 'user-agent:') === 0) {
                $agent = strtolower(trim(substr($line, 11)));
                $applies = $agent === '*' || str_contains($agent, 'leadforge');
            } elseif ($applies && preg_match('#^disallow:\s*/\s*$#i', $line)) {
                $disallowAll = true;
            }
        }
        if ($disallowAll) {
            throw new RuntimeException('O site pede, via robots.txt, para nao ser acessado por robos. Diagnostico nao executado.');
        }
    }

    private function isSocial(string $host): bool
    {
        foreach (self::SOCIAL_HOSTS as $social) {
            if ($host === $social || str_ends_with($host, '.'.$social)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed> */
    private function finding(string $type, string $severity, string $confidence, string $evidence, ?string $url, string $impact, string $recommendation): array
    {
        return ['type' => $type, 'severity' => $severity, 'confidence' => $confidence, 'evidence' => $evidence,
            'url' => $url, 'commercial_impact' => $impact, 'recommendation' => $recommendation];
    }

    /** @param list<array<string,mixed>> $findings @param array<string,mixed> $extra */
    private function result(?string $url, ?int $status, array $findings, array $extra): array
    {
        return [
            'checked_url' => $url, 'http_status' => $status,
            'summary' => ['demo' => false, 'note' => 'Diagnostico passivo: pagina inicial e robots.txt, lidos como um visitante.'] + $extra,
            'findings' => $findings,
        ];
    }
}
