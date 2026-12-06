<?php

namespace App\Sites;

use App\Models\Company;
use App\Support\Normalize;

/**
 * Monta o conteudo do site a partir de DADOS REAIS da empresa. Nao inventa avaliacoes, depoimentos,
 * horarios, precos nem numeros: o que nao existe fica de fora. Servicos/texto de apoio sao sugestoes
 * genericas por segmento e podem ser editados antes de publicar.
 */
final class ContentBuilder
{
    private const SERVICES = [
        'barbearia' => [['Corte', 'Corte na tesoura ou máquina, do clássico ao moderno.'], ['Barba', 'Modelagem e acabamento com toalha quente.'], ['Corte + Barba', 'O combo completo para sair renovado.'], ['Sobrancelha', 'Design discreto e alinhado.']],
        'odontologia' => [['Limpeza e prevenção', 'Cuidado de rotina para manter o sorriso saudável.'], ['Clareamento', 'Sorriso mais claro com acompanhamento profissional.'], ['Ortodontia', 'Alinhamento dos dentes com avaliação individual.'], ['Implantes', 'Reabilitação oral planejada para cada caso.']],
        'clinica' => [['Consultas', 'Atendimento com hora marcada e atenção ao paciente.'], ['Exames', 'Solicite informações sobre os exames disponíveis.'], ['Acompanhamento', 'Cuidado contínuo para a sua saúde.']],
        'escola_privada' => [['Ensino', 'Proposta pedagógica acolhedora e acompanhamento próximo.'], ['Atividades', 'Atividades complementares para o desenvolvimento dos alunos.'], ['Matrículas', 'Fale com a secretaria e conheça a escola.']],
        'restaurante' => [['Pratos do dia', 'Cardápio preparado com ingredientes frescos.'], ['Almoço e jantar', 'Consulte os horários de funcionamento.'], ['Delivery e encomendas', 'Peça pelo WhatsApp e receba onde estiver.']],
        'imobiliaria' => [['Venda', 'Imóveis selecionados e atendimento personalizado.'], ['Locação', 'Encontre o imóvel certo para você.'], ['Avaliação', 'Saiba quanto vale o seu imóvel.']],
        'comercio' => [['Produtos', 'Conheça nossa linha de produtos.'], ['Atendimento', 'Atendimento próximo e rápido.'], ['Encomendas', 'Fale com a gente pelo WhatsApp.']],
        'prestador_servico' => [['Serviços', 'Soluções sob medida para a sua necessidade.'], ['Orçamento', 'Peça um orçamento sem compromisso.'], ['Atendimento', 'Atendimento ágil e transparente.']],
    ];

    /** Rotulos de exibicao publica (com acentos); Segments::LABELS e de uso interno da API. */
    private const DISPLAY = [
        'barbearia' => 'Barbearia', 'odontologia' => 'Odontologia', 'clinica' => 'Clínica', 'escola_privada' => 'Escola',
        'restaurante' => 'Restaurante', 'imobiliaria' => 'Imobiliária', 'comercio' => 'Comércio', 'prestador_servico' => 'Serviços',
    ];

    private const TAGLINES = [
        'barbearia' => 'Estilo e tradição em cada corte',
        'odontologia' => 'Cuidado com o seu sorriso',
        'clinica' => 'Atenção e cuidado com a sua saúde',
        'escola_privada' => 'Educação com proximidade e carinho',
        'restaurante' => 'Sabor que faz você voltar',
        'imobiliaria' => 'O imóvel certo, do jeito certo',
        'comercio' => 'Qualidade e bom atendimento na sua região',
        'prestador_servico' => 'Serviço bem feito, do orçamento à entrega',
    ];

    /** @return array<string,mixed> */
    public static function build(Company $company): array
    {
        $segment = $company->segment ?: 'comercio';
        $label = self::DISPLAY[$segment] ?? 'Negócio local';
        $place = trim(implode(' - ', array_filter([$company->neighborhood, $company->city])));

        $services = [];
        foreach (self::SERVICES[$segment] ?? self::SERVICES['comercio'] as [$title, $description]) {
            $services[] = ['title' => $title, 'description' => $description];
        }

        // WhatsApp so para celular: telefone fixo quase nunca tem WhatsApp e o botao ficaria quebrado.
        $whatsapp = Normalize::phoneKind($company->phone) === 'mobile' ? Normalize::phone($company->phone) : null;

        return [
            'name' => $company->name,
            'segment_label' => $label,
            'tagline' => self::TAGLINES[$segment] ?? self::TAGLINES['comercio'],
            'about' => trim(sprintf(
                '%s%s. Entre em contato para conhecer nossos serviços e tirar suas dúvidas.',
                $company->name,
                $place !== '' ? ' atende em '.$place : ''
            )),
            'services' => $services,
            'address' => $company->address,
            'neighborhood' => $company->neighborhood,
            'city' => $company->city,
            'state' => $company->state,
            'phone' => $company->phone,
            'phone_kind' => Normalize::phoneKind($company->phone),
            'whatsapp' => $whatsapp !== null && strlen($whatsapp) >= 10 ? '55'.$whatsapp : null,
            'email' => $company->email,
            // Somente se existirem dados reais na empresa.
            'rating' => $company->rating !== null && $company->review_count ? (float) $company->rating : null,
            'review_count' => $company->review_count ?: null,
            'cta_label' => 'Falar pelo WhatsApp',
        ];
    }
}
