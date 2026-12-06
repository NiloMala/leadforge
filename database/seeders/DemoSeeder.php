<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CreditService;
use App\Services\WorkspaceProvisioner;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Database\Seeder;

/**
 * Dados FICTICIOS de demonstracao (workspaces com is_demo=true, produtos com is_demo=true).
 * Logins (senha "password"): dono@alfa.test, gestor@alfa.test, vendedor@alfa.test, dono@beta.test.
 * Nenhuma empresa e criada aqui: use o Radar (provedor "demo") para gerar empresas ficticias.
 */
class DemoSeeder extends Seeder
{
    public function run(WorkspaceProvisioner $provisioner, CurrentWorkspace $current, CreditService $credits): void
    {
        $alfaOwner = $this->user('Dono Alfa (demo)', 'dono@alfa.test');
        $alfa = Workspace::query()->where('slug', 'agencia-demo-alfa')->first()
            ?? $provisioner->create('Agencia Demo Alfa', $alfaOwner, true);
        $provisioner->addMember($alfa, $this->user('Gestor Alfa (demo)', 'gestor@alfa.test'), 'sales_manager');
        $provisioner->addMember($alfa, $this->user('Vendedor Alfa (demo)', 'vendedor@alfa.test'), 'salesperson');

        $betaOwner = $this->user('Dono Beta (demo)', 'dono@beta.test');
        $beta = Workspace::query()->where('slug', 'agencia-demo-beta')->first()
            ?? $provisioner->create('Agencia Demo Beta', $betaOwner, true);

        foreach ([$alfa, $beta] as $workspace) {
            $current->run($workspace, function () use ($workspace, $alfa, $credits) {
                $credits->grant(100, 'Creditos de demonstracao', 'demo-seed');
                if (Product::query()->exists()) {
                    return;
                }
                foreach ($this->products() as $i => $p) {
                    if ($workspace->id !== $alfa->id && $i > 2) {
                        break; // Beta tem um catalogo menor, para testar isolamento.
                    }
                    $product = Product::create([
                        'name' => $p[0], 'slug' => $p[1], 'kind' => $p[2], 'segments' => $p[3],
                        'description' => '[DEMO] Produto e precos ficticios para demonstracao.',
                        'direct_cost_cents' => $p[6], 'available' => true, 'is_demo' => true,
                    ]);
                    if ($p[4] !== null) {
                        $product->prices()->create(['kind' => 'setup', 'amount_cents' => $p[4], 'currency' => 'BRL']);
                    }
                    if ($p[5] !== null) {
                        $product->prices()->create(['kind' => 'recurring', 'amount_cents' => $p[5], 'currency' => 'BRL']);
                    }
                }
            });
        }
    }

    private function user(string $name, string $email): User
    {
        return User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
    }

    /** @return list<array{0:string,1:string,2:string,3:list<string>,4:?int,5:?int,6:?int}> */
    private function products(): array
    {
        return [
            ['Site para Barbearia', 'site-barbearia', 'site', ['barbearia'], 149000, 7900, 2500],
            ['BarberFlow (agendamento)', 'barberflow', 'system', ['barbearia'], 49000, 14900, 4000],
            ['Site para Consultorio Odontologico', 'site-odontologia', 'site', ['odontologia', 'clinica'], 249000, 9900, 3000],
            ['OdontoGest', 'odontogest', 'system', ['odontologia'], 99000, 24900, 7000],
            ['CliniGest', 'clinigest', 'system', ['clinica'], 99000, 29900, 8000],
            ['Cardapio Digital', 'cardapio-digital', 'system', ['restaurante'], 29000, 6900, 1500],
            ['Landing Page de Orcamento', 'landing-orcamento', 'site', ['prestador_servico', 'comercio'], 119000, 5900, 2000],
            ['Atendimento e Automacoes (WhatsApp)', 'automacao-whatsapp', 'automation', ['comercio', 'barbearia', 'restaurante', 'clinica', 'odontologia'], 79000, 19900, 6000],
        ];
    }
}
