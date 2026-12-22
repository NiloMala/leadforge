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
        'salao_beleza' => [['Cabelo', 'Corte, escova e coloração com atendimento personalizado.'], ['Unhas', 'Manicure e pedicure com cuidado e higiene.'], ['Estética', 'Tratamentos para o seu bem-estar.'], ['Agendamento', 'Reserve o seu horário pelo WhatsApp.']],
        'pet_shop' => [['Banho e tosa', 'Cuidado e carinho para o seu pet.'], ['Produtos', 'Rações, acessórios e petiscos.'], ['Consultas', 'Atendimento veterinário com hora marcada.'], ['Delivery', 'Peça pelo WhatsApp e receba em casa.']],
        'academia' => [['Musculação', 'Equipamentos e acompanhamento para o seu objetivo.'], ['Aulas coletivas', 'Atividades para todos os níveis.'], ['Avaliação', 'Conheça o seu ponto de partida.'], ['Planos', 'Consulte as opções de matrícula.']],
        'oficina_mecanica' => [['Revisão', 'Manutenção preventiva para o seu veículo.'], ['Mecânica geral', 'Diagnóstico e reparo com transparência.'], ['Freios e suspensão', 'Segurança para o seu dia a dia.'], ['Orçamento', 'Peça um orçamento sem compromisso.']],
        'advocacia_contabilidade' => [['Atendimento', 'Orientação clara para a sua situação.'], ['Consulta inicial', 'Converse sobre o seu caso ou o da sua empresa.'], ['Acompanhamento', 'Suporte contínuo e comunicação direta.'], ['Contato', 'Fale com o escritório pelo WhatsApp.']],
    ];

    /** Rotulos de exibicao publica (com acentos); Segments::LABELS e de uso interno da API. */
    private const DISPLAY = [
        'barbearia' => 'Barbearia', 'odontologia' => 'Odontologia', 'clinica' => 'Clínica', 'escola_privada' => 'Escola',
        'restaurante' => 'Restaurante', 'imobiliaria' => 'Imobiliária', 'comercio' => 'Comércio', 'prestador_servico' => 'Serviços',
        'salao_beleza' => 'Salão de beleza', 'pet_shop' => 'Pet shop', 'academia' => 'Academia',
        'oficina_mecanica' => 'Oficina mecânica', 'advocacia_contabilidade' => 'Escritório',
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
        'salao_beleza' => 'Realce a sua beleza com quem entende',
        'pet_shop' => 'Cuidado de verdade para o seu melhor amigo',
        'academia' => 'Treine com orientação e constância',
        'oficina_mecanica' => 'Seu veículo em boas mãos',
        'advocacia_contabilidade' => 'Orientação clara e atendimento próximo',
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
            'steps' => self::steps($whatsapp !== null),
            'faq' => self::faq($whatsapp !== null, $place, (bool) $company->address),
        ];
    }

    /** Passos genericos e verdadeiros para qualquer negocio; a IA os substitui por versoes do segmento. */
    private static function steps(bool $whatsapp): array
    {
        return [
            ['title' => 'Fale com a gente', 'text' => $whatsapp ? 'Envie uma mensagem pelo WhatsApp e conte o que você procura.' : 'Ligue e conte o que você procura.'],
            ['title' => 'Combine os detalhes', 'text' => 'Confirme horários, valores e condições direto com a empresa.'],
            ['title' => 'Seja atendido', 'text' => 'Receba o atendimento com a atenção que você merece.'],
        ];
    }

    private static function faq(bool $whatsapp, string $place, bool $hasAddress): array
    {
        $contact = $whatsapp ? 'pelo WhatsApp' : 'por telefone';
        $faq = [
            ['q' => 'Como entro em contato?', 'a' => "É só chamar {$contact} usando os dados desta página."],
            ['q' => 'Quais são os horários de funcionamento?', 'a' => "Os horários podem variar. Confirme {$contact} antes de ir."],
        ];
        if ($hasAddress) {
            $faq[] = ['q' => 'Onde vocês ficam?', 'a' => ($place !== '' ? "Atendemos em {$place}. " : '').'Use o mapa no fim da página para traçar a rota.'];
        }

        return $faq;
    }
}
