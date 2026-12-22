<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Site;
use App\Sites\ContentBuilder;
use App\Sites\TemplateRegistry;
use Illuminate\Console\Command;

/** Renderiza um template com dados ficticios, sem banco, para iterar no visual: php artisan sites:sample barbearia */
class RenderSiteSample extends Command
{
    protected $signature = 'sites:sample {template? : chave do template (todos se omitido)} {--minimal : empresa sem telefone, endereco, nota e e-mail} {--ai : escreve os textos com a IA de verdade (usa ANTHROPIC_API_KEY, sem creditos)} {--out=storage/app/site-samples : pasta de saida}';

    protected $description = 'Gera HTML de exemplo dos templates de site com dados ficticios';

    public function handle(): int
    {
        $keys = $this->argument('template') ? [(string) $this->argument('template')] : TemplateRegistry::keys();
        $out = (string) $this->option('out');
        if (! preg_match('#^([a-zA-Z]:)?[\\/]#', $out)) {
            $out = base_path($out);
        }
        @mkdir($out, 0775, true);

        foreach ($keys as $key) {
            if (! in_array($key, TemplateRegistry::keys(), true)) {
                $this->error("Template desconhecido: {$key}");

                return self::FAILURE;
            }
            $segment = TemplateRegistry::get($key)['segments'][0];
            $company = (new Company())->forceFill($this->option('minimal')
                ? ['name' => 'Empresa Minima', 'segment' => $segment]
                : [
                    'name' => 'Studio Exemplo Ficticio', 'segment' => $segment, 'city' => 'Campinas', 'state' => 'SP',
                    'neighborhood' => 'Centro', 'address' => 'Rua das Flores, 123', 'phone' => '(19) 99999-1234',
                    'email' => 'contato@exemplo.test', 'rating' => 4.7, 'review_count' => 86,
                ]);
            $site = (new Site())->forceFill(['template_key' => $key, 'subdomain' => 'exemplo-'.$key, 'sender_name' => 'Ana Souza', 'sender_phone' => '11988887777', 'status' => 'published', 'preview_token' => 'x']);
            $site->content = ContentBuilder::build($company);
            if ($this->option('ai')) {
                $service = app(\App\Sites\SiteCopyService::class);
                $raw = $service->rawCopy($company, $site->content);
                $copy = $service->sanitize($raw, $company, $site->content);
                $this->line($copy === null ? 'IA reprovada na validacao; usando textos-base.' : 'IA aprovada: '.implode(', ', array_keys($copy)));
                $site->content = array_merge($site->content, $copy ?? []);
            }

            $html = view(TemplateRegistry::view($key), [
                'site' => $site, 'c' => $site->content, 'palette' => TemplateRegistry::get($key)['palette'],
                'preview' => false, 'optOutUrl' => '#descadastrar', 'senderWhatsapp' => '5511988887777',
                'companyName' => $company->name,
            ])->render();

            file_put_contents($out.DIRECTORY_SEPARATOR.$key.'.html', $html);
            $this->info("{$out}".DIRECTORY_SEPARATOR."{$key}.html");
        }

        return self::SUCCESS;
    }
}
