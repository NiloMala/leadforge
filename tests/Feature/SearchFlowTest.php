<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CreditReservation;
use App\Models\Search;
use App\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\Support\ThrowingSearchProvider;
use Tests\TestCase;

class SearchFlowTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private array $body = ['city' => 'Caraguatatuba', 'state' => 'SP', 'category' => 'barbearia', 'limit' => 20];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    private function available($ws): int
    {
        return $this->inWorkspace($ws, fn () => app(CreditService::class)->available());
    }

    public function test_estimate_shows_cost_balance_and_demo_provider(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 5);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'searches/estimate'), $this->body)
            ->assertOk()
            ->assertJsonPath('estimated_credits', 2)
            ->assertJsonPath('available_credits', 5)
            ->assertJsonPath('provider.key', 'demo')
            ->assertJsonPath('provider.is_demo', true);
    }

    public function test_search_creates_demo_companies_and_charges_actual_credits(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 5);
        Sanctum::actingAs($owner);

        $response = $this->postJson($this->url($ws, 'searches'), $this->body, ['Idempotency-Key' => 'k-1'])->assertStatus(202);
        $id = $response->json('id');

        $show = $this->getJson($this->url($ws, "searches/{$id}"))->assertOk();
        $show->assertJsonPath('status', 'succeeded')->assertJsonPath('results_count', 20)->assertJsonPath('charged_credits', 2);
        $this->assertSame(20, array_sum($show->json('outcomes')));
        $this->assertGreaterThanOrEqual(19, $show->json('outcomes.created'));

        $companies = $this->getJson($this->url($ws, 'companies?per_page=100'))->assertOk()->json('data');
        $this->assertNotEmpty($companies);
        foreach ($companies as $company) {
            $this->assertTrue($company['is_demo']);
            $this->assertStringContainsString('(Demo)', $company['name']);
        }
        $this->assertSame(3, $this->available($ws));
        $this->assertDatabaseHas('usage_events', ['workspace_id' => $ws->id, 'kind' => 'search', 'credits' => 2]);
    }

    public function test_repeating_a_search_does_not_duplicate_companies(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 10);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'searches'), $this->body, ['Idempotency-Key' => 'a'])->assertStatus(202);
        $count = $this->inWorkspace($ws, fn () => Company::query()->count());

        $second = $this->postJson($this->url($ws, 'searches'), $this->body, ['Idempotency-Key' => 'b'])->assertStatus(202);
        $outcomes = $this->getJson($this->url($ws, 'searches/'.$second->json('id')))->json('outcomes');

        $this->assertSame($count, $this->inWorkspace($ws, fn () => Company::query()->count()));
        $this->assertSame(0, $outcomes['created']);
    }

    public function test_same_idempotency_key_returns_the_same_search_and_reserves_once(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 10);
        Sanctum::actingAs($owner);

        $first = $this->postJson($this->url($ws, 'searches'), $this->body, ['Idempotency-Key' => 'same'])->assertStatus(202);
        $again = $this->postJson($this->url($ws, 'searches'), $this->body, ['Idempotency-Key' => 'same'])->assertOk();

        $this->assertSame($first->json('id'), $again->json('id'));
        $this->assertSame(1, $this->inWorkspace($ws, fn () => Search::query()->count()));
        $this->assertSame(8, $this->available($ws));
    }

    public function test_insufficient_credits_returns_402_and_creates_nothing(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'searches'), $this->body)
            ->assertStatus(402)
            ->assertJsonPath('code', 'insufficient_credits')
            ->assertJsonPath('required', 2)
            ->assertJsonPath('available', 0);

        $this->assertSame(0, $this->inWorkspace($ws, fn () => Search::query()->count()));
        $this->assertSame(0, $this->inWorkspace($ws, fn () => CreditReservation::query()->count()));
    }

    public function test_estimate_above_budget_is_rejected(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 10);
        Sanctum::actingAs($owner);

        $this->postJson($this->url($ws, 'searches'), $this->body + ['budget_credits' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('budget_credits');
        $this->assertSame(10, $this->available($ws));
    }

    public function test_provider_failure_marks_search_failed_and_releases_the_reservation(): void
    {
        config(['leadforge.search_providers.demo' => ThrowingSearchProvider::class]);
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 5);
        Sanctum::actingAs($owner);

        // Com fila "sync" a excecao volta ao cliente; em producao (fila real) a resposta e 202.
        $this->postJson($this->url($ws, 'searches'), $this->body);

        $search = $this->inWorkspace($ws, fn () => Search::query()->firstOrFail());
        $this->assertSame('failed', $search->status);
        $this->assertStringContainsString('Falha simulada', (string) $search->error);
        $this->assertSame(5, $this->available($ws));
        $this->assertSame(0, $this->inWorkspace($ws, fn () => Company::query()->count()));
    }

    public function test_search_results_are_listed_per_outcome(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $this->grantCredits($ws, 5);
        Sanctum::actingAs($owner);
        $id = $this->postJson($this->url($ws, 'searches'), $this->body)->json('id');

        $results = $this->getJson($this->url($ws, "searches/{$id}/results?outcome=created&per_page=5"))->assertOk();
        $results->assertJsonStructure(['data' => [['id', 'outcome', 'company' => ['id', 'name']]], 'links', 'meta']);
    }
}
