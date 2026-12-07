<?php

/** Renderização de cenários dos templates, sem banco e sem alterar o back-end. */
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Company;
use App\Models\Site;
use App\Sites\ContentBuilder;
use App\Sites\TemplateRegistry;

$keys = [...TemplateRegistry::keys(), 'default'];
$out = __DIR__.'/../../public/_site-test';
foreach ($keys as $key) {
    $segment = TemplateRegistry::get($key)['segments'][0];
    foreach (['full', 'minimal', 'landline', 'long-services'] as $variant) {
        $company = (new Company())->forceFill([
            'name' => $variant === 'minimal' ? 'Empresa Mínima' : 'Studio Exemplo Fictício',
            'segment' => $segment,
            'city' => $variant === 'minimal' ? null : 'Campinas',
            'state' => $variant === 'minimal' ? null : 'SP',
            'address' => $variant === 'minimal' ? null : 'Rua das Flores, 123',
            'neighborhood' => $variant === 'minimal' ? null : 'Centro',
            'phone' => $variant === 'minimal' ? null : ($variant === 'landline' ? '(19) 3333-4444' : '(19) 99999-1234'),
            'email' => $variant === 'minimal' ? null : 'contato@exemplo.test',
            'rating' => $variant === 'minimal' ? null : 4.7,
            'review_count' => $variant === 'minimal' ? null : 86,
        ]);
        $site = (new Site())->forceFill([
            'template_key' => $key, 'subdomain' => 'exemplo-'.$key,
            'sender_name' => 'Ana Souza', 'sender_phone' => '11988887777',
            'status' => 'published', 'preview_token' => 'x',
        ]);
        $content = $variant === 'minimal' ? ['name' => $company->name] : ContentBuilder::build($company);
        if ($variant === 'long-services') {
            $content['services'] = [];
            for ($i = 1; $i <= 8; $i++) {
                $content['services'][] = [
                    'title' => 'Atendimento especializado e informações completas sobre a opção '.$i,
                    'description' => 'Converse com a empresa para entender os detalhes desta opção de atendimento.',
                ];
            }
        }
        $html = view(TemplateRegistry::view($key), [
            'site' => $site, 'c' => $content,
            'palette' => TemplateRegistry::get($key)['palette'],
            'preview' => false, 'optOutUrl' => '#descadastrar',
            'senderWhatsapp' => '5511988887777', 'companyName' => $company->name,
        ])->render();
        $dir = $out.'/'.$variant;
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir.'/'.$key.'.html', $html);
    }
}
