<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Services\Providers\WebsiteDiagnosticProvider;
use App\Support\SafeHttpFetcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WebsiteDiagnosticTest extends TestCase
{
    private const GOOD = '<!doctype html><html lang="pt-BR"><head><title>Barbearia do Ze</title><meta name="description" content="Cortes em Campinas"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><h1>Barbearia</h1><p>%s</p><a href="https://wa.me/5519999991234">WhatsApp</a></body></html>';

    private function fetcher(): SafeHttpFetcher
    {
        $map = ['site.test' => ['93.184.216.34'], 'www.site.test' => ['93.184.216.34'], 'internal.test' => ['10.0.0.5'], 'meta.test' => ['169.254.169.254'],
            'mixed.test' => ['93.184.216.34', '127.0.0.1'], 'cgnat.test' => ['100.64.0.9']];

        return new SafeHttpFetcher(fn (string $host) => $map[$host] ?? []);
    }

    private function provider(): WebsiteDiagnosticProvider
    {
        return new WebsiteDiagnosticProvider($this->fetcher());
    }

    private function company(?string $website): Company
    {
        return (new Company())->forceFill(['name' => 'Barbearia do Ze', 'website' => $website]);
    }

    private function types(array $result): array
    {
        return array_column($result['findings'], 'type');
    }

    /** @dataProvider ips */
    public function test_ip_classification(string $ip, bool $public): void
    {
        $this->assertSame($public, SafeHttpFetcher::isPublicIp($ip), $ip);
    }

    public static function ips(): array
    {
        return [['93.184.216.34', true], ['8.8.8.8', true], ['2606:2800:220:1:248:1893:25c8:1946', true],
            ['127.0.0.1', false], ['10.1.2.3', false], ['172.16.5.5', false], ['192.168.0.10', false], ['169.254.169.254', false],
            ['100.64.0.1', false], ['198.18.0.1', false], ['0.0.0.0', false], ['::1', false], ['fe80::1', false], ['fc00::1', false], ['::ffff:127.0.0.1', false], ['::ffff:10.0.0.1', false]];
    }

    public function test_fetcher_rejects_dangerous_destinations_without_sending_requests(): void
    {
        Http::fake();
        foreach (['ftp://site.test/', 'file:///etc/passwd', 'http://site.test:8080/', 'http://user:pass@site.test/', 'http://internal.test/', 'http://meta.test/latest/meta-data/',
            'http://mixed.test/', 'http://cgnat.test/', 'http://127.0.0.1/', 'http://[::1]/', 'http://naoexiste.test/'] as $url) {
            $r = $this->fetcher()->fetch($url);
            $this->assertFalse($r['ok'], $url);
        }
        Http::assertNothingSent();
    }

    public function test_redirect_to_an_internal_address_is_blocked(): void
    {
        Http::fake(['site.test/*' => Http::response('', 302, ['Location' => 'http://internal.test/admin'])]);

        $r = $this->fetcher()->fetch('http://site.test/');

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('bloqueado', $r['error']);
        Http::assertSentCount(1);
    }

    public function test_redirect_loop_stops(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'http://site.test/outra'])]);
        $r = $this->fetcher()->fetch('http://site.test/');
        $this->assertFalse($r['ok']);
        $this->assertSame('redirecionamentos demais', $r['error']);
    }

    public function test_body_is_truncated_at_the_limit(): void
    {
        Http::fake(['site.test/*' => Http::response(str_repeat('a', SafeHttpFetcher::MAX_BYTES * 2), 200, ['Content-Type' => 'text/html'])]);
        $r = $this->fetcher()->fetch('https://site.test/');
        $this->assertTrue($r['ok']);
        $this->assertLessThanOrEqual(SafeHttpFetcher::MAX_BYTES, strlen($r['body']));
    }

    public function test_company_without_website_is_reported_honestly_without_any_request(): void
    {
        Http::fake();
        $r = $this->provider()->diagnose($this->company(null));
        $this->assertSame(['website_not_found'], $this->types($r));
        $this->assertFalse($r['summary']['demo']);
        $this->assertStringNotContainsString('[DEMO]', $r['findings'][0]['evidence']);
        Http::assertNothingSent();
    }

    public function test_social_page_as_website_is_flagged_and_never_fetched(): void
    {
        Http::fake();
        $r = $this->provider()->diagnose($this->company('https://www.instagram.com/barbeariadoze'));
        $this->assertSame(['social_only_presence'], $this->types($r));
        Http::assertNothingSent();
    }

    public function test_healthy_site_has_no_findings(): void
    {
        Http::fake([
            'https://site.test/robots.txt' => Http::response("User-agent: *\nAllow: /\n", 200),
            'https://site.test/*' => Http::response(sprintf(self::GOOD, str_repeat('Texto do site. ', 30)), 200, ['Content-Type' => 'text/html']),
        ]);
        $r = $this->provider()->diagnose($this->company('site.test'));
        $this->assertSame([], $r['findings']);
        $this->assertSame(200, $r['http_status']);
        $this->assertSame('Barbearia do Ze', $r['summary']['title']);
    }

    public function test_missing_metadata_viewport_and_contact_are_detected(): void
    {
        Http::fake([
            'https://site.test/robots.txt' => Http::response('', 404),
            'https://site.test/*' => Http::response('<html><head></head><body>'.str_repeat('Somos uma empresa tradicional. ', 20).'</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);
        $types = $this->types($this->provider()->diagnose($this->company('https://site.test')));
        $this->assertEqualsCanonicalizing(['missing_seo_metadata', 'no_mobile_viewport', 'missing_cta'], $types);
    }

    public function test_js_rendered_page_lowers_confidence_instead_of_asserting_missing_contact(): void
    {
        Http::fake([
            'https://site.test/robots.txt' => Http::response('', 404),
            'https://site.test/*' => Http::response('<html><head><title>App</title><meta name="description" content="x"><meta name="viewport" content="width=device-width"></head><body><div id="root"></div></body></html>', 200, ['Content-Type' => 'text/html']),
        ]);
        $r = $this->provider()->diagnose($this->company('https://site.test'));
        $cta = collect($r['findings'])->firstWhere('type', 'missing_cta');
        $this->assertSame('low', $cta['confidence']);
        $this->assertTrue($r['summary']['js_rendered_suspected']);
    }

    public function test_http_only_site_gets_no_https_finding(): void
    {
        Http::fake(function ($request) {
            if (str_starts_with((string) $request->url(), 'https://')) {
                throw new ConnectionException('cURL error 35: SSL connect error');
            }
            if (str_ends_with((string) $request->url(), '/robots.txt')) {
                return Http::response('', 404);
            }

            return Http::response(sprintf(self::GOOD, str_repeat('Texto do site. ', 30)), 200, ['Content-Type' => 'text/html']);
        });
        $types = $this->types($this->provider()->diagnose($this->company('http://site.test')));
        $this->assertContains('no_https', $types);
    }

    public function test_unreachable_site_is_reported(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
        $this->assertSame(['site_unreachable'], $this->types($this->provider()->diagnose($this->company('https://site.test'))));

    }

    public function test_http_error_status_is_reported(): void
    {
        Http::fake(['*' => Http::response('Erro', 503)]);
        $r = $this->provider()->diagnose($this->company('https://www.site.test'));
        $this->assertSame(['site_unreachable'], $this->types($r));
        $this->assertSame(503, $r['http_status']);
    }

    public function test_company_pointing_to_internal_network_is_not_fetched(): void
    {
        Http::fake();
        try {
            $this->provider()->diagnose($this->company('http://internal.test/'));
            $this->fail('Deveria recusar');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bloqueado', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_robots_disallow_all_aborts_the_diagnosis(): void
    {
        Http::fake([
            'https://site.test/robots.txt' => Http::response("User-agent: *\nDisallow: /\n", 200),
            'https://site.test/*' => Http::response(sprintf(self::GOOD, 'x'), 200, ['Content-Type' => 'text/html']),
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('robots.txt');
        $this->provider()->diagnose($this->company('https://site.test'));
    }
}
