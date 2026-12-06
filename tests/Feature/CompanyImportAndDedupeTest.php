<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class CompanyImportAndDedupeTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('lista.csv', $content);
    }

    public function test_csv_import_creates_merges_flags_review_and_reports_invalid_rows(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $content = "name;city;phone;segment\n"
            ."Barbearia Alfa;Sao Paulo;(11) 99999-0000;Barbearia\n"   // cria
            ."Barbearia Alfa;Sao Paulo;11999990000;\n"                 // mesmo telefone e nome => merge
            ."Padaria Central;Sao Paulo;11988887777;\n"                // cria
            ."Mecanica Beta;Sao Paulo;11988887777;\n"                  // mesmo telefone, nome diferente => revisao
            .";Sao Paulo;1100000000;\n";                               // sem nome => invalida

        $response = $this->post($this->url($ws, 'companies/import'), ['file' => $this->csv($content)], ['Accept' => 'application/json'])
            ->assertCreated();

        $response->assertJsonPath('created', 2)->assertJsonPath('merged', 1)->assertJsonPath('review', 1)->assertJsonPath('invalid', 1);
        $response->assertJsonPath('errors.0.line', 6);
        $this->assertSame(2, $this->inWorkspace($ws, fn () => Company::query()->count()));

        $barbearia = $this->inWorkspace($ws, fn () => Company::query()->where('name', 'Barbearia Alfa')->firstOrFail());
        $this->assertSame('barbearia', $barbearia->segment);
        $this->assertSame('11999990000', $barbearia->phone);
    }

    public function test_review_result_can_be_resolved_by_creating_a_new_company(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $content = "name;phone\nPadaria Central;11988887777\nMecanica Beta;11988887777\n";
        $searchId = $this->post($this->url($ws, 'companies/import'), ['file' => $this->csv($content)], ['Accept' => 'application/json'])
            ->assertCreated()->json('search_id');

        $review = $this->getJson($this->url($ws, "searches/{$searchId}/results?outcome=review"))->assertOk()->json('data.0');
        $this->assertNotNull($review['match_company']);

        $this->postJson($this->url($ws, "searches/{$searchId}/results/{$review['id']}/resolve"), ['action' => 'create'])
            ->assertOk()->assertJsonPath('outcome', 'created');

        $this->assertSame(2, $this->inWorkspace($ws, fn () => Company::query()->count()));
        $this->postJson($this->url($ws, "searches/{$searchId}/results/{$review['id']}/resolve"), ['action' => 'create'])
            ->assertStatus(422);
    }

    public function test_csv_without_name_column_is_rejected(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $this->post($this->url($ws, 'companies/import'), ['file' => $this->csv("cidade;telefone\nSP;1199\n")], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_manual_creation_blocks_duplicates_without_side_effects(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $first = $this->postJson($this->url($ws, 'companies'), ['name' => 'Clinica Vida', 'website' => 'https://www.clinicavida.com.br/', 'city' => 'Santos'])
            ->assertCreated();
        $this->assertSame('clinicavida.com.br', $first->json('domain'));

        $this->postJson($this->url($ws, 'companies'), ['name' => 'Clinica Vida 2', 'website' => 'clinicavida.com.br', 'phone' => '1133334444'])
            ->assertStatus(409)->assertJsonPath('code', 'duplicate_company')->assertJsonPath('company_id', $first->json('id'));

        $this->assertNull($this->inWorkspace($ws, fn () => Company::query()->first()->phone), 'Duplicata manual nao deve alterar o cadastro existente.');
        $this->assertSame(1, $this->inWorkspace($ws, fn () => Company::query()->count()));
    }

    public function test_cnpj_match_merges_without_overwriting_existing_data(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        $existing = $this->makeCompany($ws, ['name' => 'Original', 'cnpj' => '11222333000181', 'city' => 'Santos']);
        Sanctum::actingAs($owner);

        $content = "name;cnpj;city;email\nNome Diferente;11.222.333/0001-81;Outra Cidade;contato@original.com.br\n";
        $this->post($this->url($ws, 'companies/import'), ['file' => $this->csv($content)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('merged', 1);

        $fresh = $this->inWorkspace($ws, fn () => Company::query()->findOrFail($existing->id));
        $this->assertSame('Original', $fresh->name);
        $this->assertSame('Santos', $fresh->city);
        $this->assertSame('contato@original.com.br', $fresh->email);
    }

    public function test_sources_keep_provenance_and_declared_origin(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $this->post($this->url($ws, 'companies/import'), ['file' => $this->csv("name\nEmpresa Declarada\n")], ['Accept' => 'application/json'])->assertCreated();
        $id = $this->inWorkspace($ws, fn () => Company::query()->firstOrFail()->id);

        $this->getJson($this->url($ws, "companies/{$id}"))->assertOk()
            ->assertJsonPath('sources.0.provider', 'csv_import')
            ->assertJsonPath('sources.0.data_origin', 'declared');
    }
}
