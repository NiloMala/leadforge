<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Busca de paginas PUBLICAS com protecao contra SSRF: so http/https nas portas 80/443, sem credenciais na URL,
 * todo IP resolvido precisa ser publico, a conexao e FIXADA no IP validado (anti DNS-rebinding), redirecionamentos
 * sao seguidos manualmente (maximo 3) revalidando cada destino, com limite de tamanho e de tempo.
 */
class SafeHttpFetcher
{
    public const MAX_BYTES = 524288;

    public const MAX_REDIRECTS = 3;

    /** @var Closure(string):list<string> */
    private Closure $resolver;

    /** @param (Closure(string):list<string>)|null $resolver devolve os IPs do host (injetavel em testes) */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static function (string $host): array {
            $ips = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }

            return $ips;
        };
    }

    /**
     * @return array{ok:bool,status:?int,final_url:string,body:string,content_type:?string,elapsed_ms:int,error:?string}
     */
    public function fetch(string $url): array
    {
        $started = microtime(true);
        $current = $url;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            try {
                [$host, $port, $ip] = $this->validate($current);
            } catch (RuntimeException $e) {
                return $this->failure($current, $started, $e->getMessage());
            }

            try {
                $response = Http::timeout(8)->connectTimeout(5)->withOptions([
                    'allow_redirects' => false,
                    'stream' => true,
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
                ])->withHeaders(['User-Agent' => 'LeadForgeBot/1.0 (diagnostico passivo; pagina inicial)', 'Accept' => 'text/html,*/*;q=0.5'])
                    ->get($current);
            } catch (ConnectionException $e) {
                return $this->failure($current, $started, $this->describe($e));
            } catch (Throwable $e) {
                return $this->failure($current, $started, 'falha de conexao');
            }

            $status = $response->status();
            if (in_array($status, [301, 302, 303, 307, 308], true) && ($location = $response->header('Location')) !== '') {
                $current = $this->absolute($current, $location);

                continue;
            }

            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            while (! $stream->eof() && strlen($body) < self::MAX_BYTES) {
                $body .= $stream->read(8192);
            }

            return [
                'ok' => true, 'status' => $status, 'final_url' => $current, 'body' => substr($body, 0, self::MAX_BYTES),
                'content_type' => $response->header('Content-Type') ?: null,
                'elapsed_ms' => (int) round((microtime(true) - $started) * 1000), 'error' => null,
            ];
        }

        return $this->failure($current, $started, 'redirecionamentos demais');
    }

    /** @return array{0:string,1:int,2:string} host, porta, IP validado */
    public function validate(string $url): array
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new RuntimeException('endereco invalido');
        }
        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('protocolo nao permitido');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('credenciais na URL nao sao permitidas');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($port, [80, 443], true)) {
            throw new RuntimeException('porta nao permitida');
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        if ($host === '' || strlen($host) > 253) {
            throw new RuntimeException('endereco invalido');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->resolver)($host);
        if ($ips === []) {
            throw new RuntimeException('o endereco nao existe (DNS)');
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new RuntimeException('destino bloqueado (rede interna)');
            }
        }

        return [$host, $port, $ips[0]];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (str_contains($ip, ':')) {
            // IPv4 mapeado em IPv6 (::ffff:a.b.c.d): valida o IPv4 embutido.
            if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
                return self::isPublicIp($m[1]);
            }
            if (preg_match('/^(64:ff9b:|2002:|fec0:|ff)/i', $ip)) {
                return false;
            }
        } elseif (($long = ip2long($ip)) !== false) {
            // CGNAT 100.64.0.0/10 e benchmarking 198.18.0.0/15 nao sao cobertos pelos filtros do PHP em todas as versoes.
            if (($long & 0xFFC00000) === ip2long('100.64.0.0') || ($long & 0xFFFE0000) === ip2long('198.18.0.0')) {
                return false;
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private function absolute(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $origin = ($p['scheme'] ?? 'http').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '');
        if (str_starts_with($location, '//')) {
            return ($p['scheme'] ?? 'http').':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        return $origin.rtrim(dirname($p['path'] ?? '/'), '/').'/'.$location;
    }

    private function describe(ConnectionException $e): string
    {
        $m = $e->getMessage();

        return match (true) {
            str_contains($m, 'SSL') || str_contains($m, 'certificate') => 'certificado HTTPS invalido ou expirado',
            str_contains($m, 'timed out') || str_contains($m, 'timeout') => 'tempo esgotado',
            str_contains($m, 'resolve') => 'o endereco nao existe (DNS)',
            default => 'nao foi possivel conectar',
        };
    }

    /** @return array{ok:bool,status:?int,final_url:string,body:string,content_type:?string,elapsed_ms:int,error:?string} */
    private function failure(string $url, float $started, string $error): array
    {
        return ['ok' => false, 'status' => null, 'final_url' => $url, 'body' => '', 'content_type' => null,
            'elapsed_ms' => (int) round((microtime(true) - $started) * 1000), 'error' => $error];
    }
}
