<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Services\CreditService;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;

class GrantCredits extends Command
{
    protected $signature = 'leadforge:credits:grant {workspace : Slug do workspace} {amount : Creditos (inteiro positivo)} {--note=Concessao manual}';

    protected $description = 'Concede creditos a um workspace (lancamento no ledger).';

    public function handle(CurrentWorkspace $current, CreditService $credits): int
    {
        $workspace = Workspace::query()->where('slug', $this->argument('workspace'))->first();
        $amount = (int) $this->argument('amount');
        if (! $workspace || $amount <= 0) {
            $this->error('Workspace inexistente ou quantidade invalida.');

            return self::FAILURE;
        }

        $balance = $current->run($workspace, function () use ($credits, $amount) {
            $credits->grant($amount, (string) $this->option('note'));

            return $credits->available();
        });
        $this->info("Creditos concedidos. Disponivel agora: {$balance}");

        return self::SUCCESS;
    }
}
