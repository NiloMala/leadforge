<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\Workspace;
use App\Services\CompanyIngestor;
use App\Services\PartnerCatalog;
use App\Support\Segments;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;

class RefreshIntelligence extends Command
{
    protected $signature = 'leadforge:intelligence:refresh {--workspace= : Slug de um workspace (padrao: todos)} {--all : Recalcula tambem quem ja tem score} {--dry-run : So mostra o que mudaria}';

    protected $description = 'Preenche o segmento inferido das empresas sem segmento, traz os SaaS parceiros ao catalogo e calcula score/recomendacoes de quem ainda nao tem.';

    public function handle(CurrentWorkspace $current, CompanyIngestor $ingestor, PartnerCatalog $catalog): int
    {
        $dry = (bool) $this->option('dry-run');
        $workspaces = Workspace::query()->when($this->option('workspace'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        if ($workspaces->isEmpty()) {
            $this->error('Nenhum workspace encontrado.');

            return self::FAILURE;
        }

        foreach ($workspaces as $workspace) {
            $current->run($workspace, function () use ($workspace, $ingestor, $catalog, $dry) {
                $partner = $dry ? ['created' => 0, 'updated' => 0] : $catalog->sync();

                $segments = 0;
                Company::query()->whereNull('segment')->orderBy('id')->each(function (Company $company) use (&$segments, $dry) {
                    $segment = Segments::infer($company->category, $company->name);
                    if ($segment === null) {
                        return;
                    }
                    $segments++;
                    if (! $dry) {
                        $company->forceFill(['segment' => $segment, 'segment_inferred' => true])->save();
                    }
                });

                $scored = 0;
                $scoredIds = OpportunityScore::query()->select('company_id');
                Company::query()
                    ->when(! $this->option('all'), fn ($q) => $q->whereNotIn('id', $scoredIds)->orWhereIn('id', Company::query()->where('segment_inferred', true)->select('id')))
                    ->orderBy('id')->each(function (Company $company) use ($ingestor, &$scored, $dry) {
                        $scored++;
                        if (! $dry) {
                            $ingestor->autoScore($company);
                        }
                    });

                $this->line(sprintf(
                    '%s%s: catalogo +%d/~%d | segmentos inferidos: %d | scores calculados: %d',
                    $dry ? '[simulacao] ' : '', $workspace->slug, $partner['created'], $partner['updated'], $segments, $scored
                ));
            });
        }

        return self::SUCCESS;
    }
}
