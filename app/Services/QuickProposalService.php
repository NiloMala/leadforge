<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Product;
use App\Models\Proposal;
use App\Models\Recommendation;
use App\Models\Workspace;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atalho de prospeccao: de uma empresa + um produto do catalogo ate a proposta enviada, com a mensagem de
 * WhatsApp pronta, em UMA chamada. Reaproveita oportunidade aberta e proposta ainda em rascunho/enviada do
 * mesmo produto, entao clicar duas vezes nao duplica nada. O envio da mensagem em si continua humano
 * (link wa.me): o sistema nao dispara mensagem sozinho.
 */
final class QuickProposalService
{
    public function __construct(
        private readonly ProposalService $proposals,
        private readonly OpportunityService $opportunities,
        private readonly CurrentWorkspace $current,
    ) {
    }

    /**
     * @return array<string,mixed>
     * @throws ValidationException
     */
    public function run(Company $company, ?int $productId, bool $send, string $publicBase): array
    {
        if ($company->do_not_contact) {
            throw ValidationException::withMessages(['company_id' => 'Esta empresa pediu para nao ser contatada.']);
        }

        $product = $productId ? Product::query()->with('prices')->where('available', true)->find($productId) : $this->topProduct($company);
        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => 'Nenhum produto disponivel para esta empresa. Defina o segmento ou escolha um produto do catalogo.']);
        }

        $setup = (int) $product->priceCents('setup');
        $monthly = (int) $product->priceCents('recurring');
        if ($setup === 0 && $monthly === 0) {
            throw ValidationException::withMessages(['product_id' => "O produto \"{$product->name}\" nao tem preco. Defina o preco no catalogo."]);
        }

        return DB::transaction(function () use ($company, $product, $setup, $monthly, $send, $publicBase) {
            $opportunity = Opportunity::query()->where('company_id', $company->id)->where('product_id', $product->id)->where('status', 'open')->first()
                ?? $this->opportunities->create([
                    'company_id' => $company->id,
                    'product_id' => $product->id,
                    'title' => "{$product->name} — {$company->name}",
                    'estimated_value_cents' => $setup + 12 * $monthly,
                    'source' => 'proposta_rapida',
                    'next_action' => 'Acompanhar resposta da proposta',
                ], true);

            $proposal = Proposal::query()->where('opportunity_id', $opportunity->id)->whereIn('status', ['draft', 'sent'])->latest('id')->first();
            if ($proposal === null) {
                $items = [];
                if ($setup > 0) {
                    $items[] = ['name' => "Implantação — {$product->name}", 'kind' => 'one_time', 'quantity' => 1, 'unit_price_cents' => $setup, 'product_id' => $product->id];
                }
                if ($monthly > 0) {
                    $items[] = ['name' => "Mensalidade — {$product->name}", 'description' => $product->description, 'kind' => 'recurring', 'quantity' => 1, 'unit_price_cents' => $monthly, 'product_id' => $product->id];
                }
                $proposal = $this->proposals->create([
                    'company_id' => $company->id,
                    'opportunity_id' => $opportunity->id,
                    'title' => "Proposta — {$product->name} para {$company->name}",
                    'content' => [
                        'items' => $items,
                        'scope' => $product->description ?: "Fornecimento e configuração de {$product->name}.",
                        'payment_terms' => 'Implantação no aceite; mensalidade a cada 30 dias.',
                        'support' => 'Suporte por WhatsApp em horário comercial.',
                    ],
                ]);
            }

            $url = null;
            if ($send) {
                [$proposal, $token] = $this->proposals->send($proposal);
                $url = rtrim($publicBase, '/').'/'.$token;
            }

            $partner = $product->partner;
            $workspace = Workspace::query()->find($this->current->requireId());
            $message = $url ? $this->message($company, $product, $url, $workspace?->name, $partner['referral_url'] ?? null) : null;

            return [
                'company_id' => $company->id,
                'product' => ['id' => $product->id, 'name' => $product->name],
                'opportunity_id' => $opportunity->id,
                'proposal_id' => $proposal->id,
                'proposal_number' => $proposal->number,
                'status' => $proposal->status,
                'one_time_cents' => $setup,
                'recurring_cents' => $monthly,
                'public_url' => $url,
                'referral_url' => $partner['referral_url'] ?? null,
                'message' => $message,
                'whatsapp_url' => $message ? $this->whatsappUrl($company->phone, $message) : null,
                'mailto_url' => $message && $company->email
                    ? 'mailto:'.$company->email.'?subject='.rawurlencode("Proposta — {$product->name}").'&body='.rawurlencode($message)
                    : null,
            ];
        });
    }

    /** Produto da melhor recomendacao ja calculada; sem recomendacao, o primeiro produto com preco para o segmento. */
    private function topProduct(Company $company): ?Product
    {
        $rec = Recommendation::query()->where('company_id', $company->id)->orderBy('id')->with('product.prices')->get()
            ->first(fn ($r) => $r->product && $r->product->available && ($r->product->priceCents('setup') || $r->product->priceCents('recurring')));

        return $rec?->product;
    }

    private function message(Company $company, Product $product, string $url, ?string $sender, ?string $referral): string
    {
        $text = "Olá! Aqui é da ".($sender ?: 'nossa equipe').". Preparei uma proposta do {$product->name} para a {$company->name}: {$url}";
        $text .= "\n\nÉ só abrir o link para ver valores e aceitar online.";
        if ($referral) {
            $text .= "\nSe preferir testar antes, comece por aqui: {$referral}";
        }

        return $text;
    }

    private function whatsappUrl(?string $phone, string $message): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || strlen($digits) < 10) {
            return null;
        }
        if (strlen($digits) <= 11) {
            $digits = '55'.$digits;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
