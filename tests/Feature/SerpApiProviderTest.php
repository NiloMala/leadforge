<?php

namespace Tests\Feature;

use App\Services\Providers\SerpApiMapsProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SerpApiProviderTest extends TestCase
{
    private function place(int $i, bool $site): array
    {
        return ['title' => "Barbearia $i", 'place_id' => "pid$i", 'phone' => '(19) 99999-000'.$i, 'address' => "Rua $i, 10",
            'rating' => 4.5, 'reviews' => 10 + $i, 'type' => 'Barbearia'] + ($site ? ['website' => "https://b$i.example.test"] : []);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.serpapi.key' => 'chave-de-teste']);
    }

    public function test_maps_places_to_company_rows_and_sends_expected_query(): void
    {
        Http::fake(['serpapi.com/*' => Http::response(['local_results' => [$this->place(1, true), $this->place(2, false)]])]);

        $rows = (new SerpApiMapsProvider())->search(['city' => 'Campinas', 'state' => 'sp', 'category' => 'barbearia'], 10);

        $this->assertCount(2, $rows);
        $this->assertSame('pid1', $rows[0]['external_id']);
        $this->assertSame('barbearia', $rows[0]['segment']);
        $this->assertSame('Campinas', $rows[0]['city']);
        $this->assertSame('SP', $rows[0]['state']);
        $this->assertSame(11, $rows[0]['review_count']);
        $this->assertNull($rows[1]['website']);
        Http::assertSent(fn ($r) => $r['engine'] === 'google_maps' && $r['q'] === 'barbearia em Campinas, SP' && $r['gl'] === 'br' && $r['start'] === 0);
    }

    public function test_has_website_filter_paginates_until_limit(): void
    {
        $page1 = array_map(fn ($i) => $this->place($i, $i % 2 === 0), range(1, 20));
        $page2 = array_map(fn ($i) => $this->place($i, $i % 2 === 0), range(21, 40));
        Http::fake(['serpapi.com/*' => Http::sequence()->push(['local_results' => $page1])->push(['local_results' => $page2])]);

        $rows = (new SerpApiMapsProvider())->search(['city' => 'Campinas', 'has_website' => false], 12);

        $this->assertCount(12, $rows);
        $this->assertSame([null], array_values(array_unique(array_column($rows, 'website'))));
        Http::assertSentCount(2);
    }

    public function test_no_results_is_empty_not_a_failure(): void
    {
        Http::fake(['serpapi.com/*' => Http::response(['error' => "Google Maps hasn't returned any results for this query."])]);
        $this->assertSame([], (new SerpApiMapsProvider())->search(['city' => 'Lugar Nenhum'], 5));
    }

    public function test_duplicate_places_are_dropped(): void
    {
        Http::fake(['serpapi.com/*' => Http::response(['local_results' => [$this->place(1, true), $this->place(1, true)]])]);
        $this->assertCount(1, (new SerpApiMapsProvider())->search(['city' => 'Campinas'], 5));
    }

    public function test_errors_raise_safe_messages_without_leaking_the_key(): void
    {
        Http::fake(['serpapi.com/*' => Http::response(['error' => 'Invalid API key. Your API key should be here: chave-de-teste'], 401)]);

        try {
            (new SerpApiMapsProvider())->search(['city' => 'Campinas'], 5);
            $this->fail('Deveria falhar');
        } catch (RuntimeException $e) {
            $this->assertSame('Chave da SerpApi invalida ou sem permissao.', $e->getMessage());
            $this->assertStringNotContainsString('chave-de-teste', $e->getMessage());
        }

    }

    public function test_rate_limit_raises_a_clear_message(): void
    {
        Http::fake(['serpapi.com/*' => Http::response(['error' => 'Your account has run out of searches.'], 429)]);
        $this->expectExceptionMessage('Limite de consultas da SerpApi atingido');
        (new SerpApiMapsProvider())->search(['city' => 'Campinas'], 5);
    }

    public function test_missing_key_refuses_to_run(): void
    {
        config(['services.serpapi.key' => null]);
        $this->expectException(RuntimeException::class);
        (new SerpApiMapsProvider())->search(['city' => 'Campinas'], 5);
    }

    public function test_category_is_case_insensitive_and_free_text_is_not_labeled_as_segment(): void
    {
        Http::fake(['serpapi.com/*' => Http::response(['local_results' => [$this->place(1, true)]])]);
        $rows = (new SerpApiMapsProvider())->search(['city' => 'Caraguatatuba', 'state' => 'SP', 'category' => 'BARBEARIA'], 5);
        $this->assertSame('barbearia', $rows[0]['segment']);
        Http::assertSent(fn ($r) => $r['q'] === 'barbearia em Caraguatatuba, SP');
    }

    public function test_free_text_category_is_searched_as_is_without_a_segment(): void
    {
        Http::fake(['serpapi.com/*' => Http::response(['local_results' => [$this->place(1, true)]])]);
        $rows = (new SerpApiMapsProvider())->search(['city' => 'Campinas', 'category' => 'Papelaria'], 5);
        $this->assertNull($rows[0]['segment']);
        Http::assertSent(fn ($r) => $r['q'] === 'Papelaria em Campinas');
    }

    public function test_has_whatsapp_keeps_only_mobile_phones(): void
    {
        $landline = ['title' => 'Fixo', 'place_id' => 'f1', 'phone' => '(12) 3883-4340'];
        $mobile = ['title' => 'Celular', 'place_id' => 'm1', 'phone' => '(12) 99105-5079'];
        $none = ['title' => 'Sem tel', 'place_id' => 'n1'];
        Http::fake(['serpapi.com/*' => Http::response(['local_results' => [$landline, $mobile, $none]])]);

        $rows = (new SerpApiMapsProvider())->search(['city' => 'Campinas', 'has_whatsapp' => true], 10);

        $this->assertSame(['Celular'], array_column($rows, 'name'));
    }
}
