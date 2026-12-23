<?php

namespace App\Sales;

use App\Models\Product;

/**
 * Conteudo da apresentacao por produto. Texto prudente: descreve o que o sistema faz e o que o cliente ganha em
 * organizacao, sem prometer numero de resultado nem inventar depoimento.
 */
final class ShowcaseContent
{
    /** @return array{headline:string,subtitle:string,benefits:array<int,array{0:string,1:string}>,steps:array<int,string>,cta:string,kind:string} */
    public static function for(Product $product): array
    {
        $map = [
            'barberflow' => [
                'headline' => 'Agenda cheia, sem a bagunça do WhatsApp',
                'subtitle' => 'Sistema de agendamento e gestão para barbearias: o cliente marca o horário sozinho e você acompanha tudo em um só lugar.',
                'benefits' => [
                    ['Agendamento online', 'O cliente escolhe barbeiro, serviço e horário pelo celular, a qualquer hora.'],
                    ['Lembretes automáticos', 'Confirmação e aviso antes do horário ajudam a reduzir faltas.'],
                    ['Agenda por profissional', 'Cada barbeiro com a sua agenda, sem choque de horário.'],
                    ['Controle do caixa', 'Serviços, comissões e fechamento do dia organizados.'],
                ],
                'steps' => ['Você cadastra serviços e equipe', 'Seus clientes agendam pelo link', 'Você acompanha agenda e caixa no painel'],
            ],
            'clinigest' => [
                'headline' => 'Sua clínica organizada, do agendamento ao prontuário',
                'subtitle' => 'Agenda, pacientes e prontuários em um só sistema, com confirmação de consultas.',
                'benefits' => [
                    ['Agenda inteligente', 'Consultas por profissional e sala, com visão do dia e da semana.'],
                    ['Prontuário digital', 'Histórico do paciente sempre à mão, sem papel.'],
                    ['Confirmação de consultas', 'Lembretes para ajudar a reduzir faltas e horários vazios.'],
                    ['Cadastro de pacientes', 'Dados organizados e acessíveis para a equipe autorizada.'],
                ],
                'steps' => ['Cadastre profissionais e serviços', 'Agende e confirme consultas', 'Registre o atendimento no prontuário'],
            ],
            'odontogest' => [
                'headline' => 'Seu consultório odontológico em um só lugar',
                'subtitle' => 'Agenda, fichas dos pacientes e orçamentos reunidos para a equipe perder menos tempo com papel e planilha.',
                'benefits' => [
                    ['Agenda do consultório', 'Horários por dentista e cadeira, com visão clara do dia.'],
                    ['Ficha do paciente', 'Histórico e procedimentos registrados e fáceis de achar.'],
                    ['Orçamentos', 'Monte e acompanhe orçamentos de tratamento.'],
                    ['Menos retrabalho', 'Informação em um só sistema, sem planilhas soltas.'],
                ],
                'steps' => ['Cadastre dentistas e procedimentos', 'Agende e registre os atendimentos', 'Acompanhe orçamentos e retornos'],
            ],
            'sistemaescola' => [
                'headline' => 'Secretaria mais leve, famílias mais bem informadas',
                'subtitle' => 'Matrículas, mensalidades e comunicação com os pais em um só sistema.',
                'benefits' => [
                    ['Matrículas organizadas', 'Cadastro de alunos e turmas em um só lugar.'],
                    ['Mensalidades', 'Acompanhe cobranças e pendências com clareza.'],
                    ['Comunicação com os pais', 'Avisos e informações chegando a quem precisa.'],
                    ['Menos retrabalho', 'A secretaria deixa de repetir o mesmo lançamento em vários lugares.'],
                ],
                'steps' => ['Cadastre turmas e alunos', 'Gere e acompanhe as mensalidades', 'Comunique-se com as famílias'],
            ],
            'hub' => [
                'headline' => 'Seu WhatsApp vende mais quando tudo trabalha junto',
                'subtitle' => 'WhatsApp, CRM e IA em um só lugar: toda conversa organizada, cada lead no funil e respostas automáticas quando ninguém pode atender.',
                'benefits' => [
                    ['Conversas em um lugar só', 'Vários atendentes no mesmo número, com transferência de conversa.'],
                    ['Funil de vendas', 'Cada lead organizado por etapa, sem se perder entre mensagens.'],
                    ['IA que ajuda a atender', 'Agentes de IA cuidam do repetitivo e a equipe assume quando importa.'],
                    ['Mensagens agendadas', 'Acompanhamento automático até o lead responder.'],
                ],
                'steps' => ['Conecte o seu WhatsApp', 'Organize os leads no funil', 'Deixe a IA e a equipe atenderem juntas'],
            ],
        ];

        $c = $map[\App\Support\ApproachMessage::baseSlug($product->slug)] ?? [
            'headline' => $product->name,
            'subtitle' => $product->description ?: "Solução {$product->name} para o seu negócio.",
            'benefits' => [
                ['Feito para o seu segmento', 'Pensado para o dia a dia de negócios como o seu.'],
                ['Implantação acompanhada', 'Você não precisa montar nada sozinho.'],
                ['Suporte próximo', 'Atendimento por WhatsApp em horário comercial.'],
            ],
            'steps' => ['Conversamos sobre o seu negócio', 'Configuramos a solução', 'Você começa a usar'],
        ];

        $c['kind'] = $product->kind;
        $c['cta'] = \App\Support\ApproachMessage::baseSlug($product->slug) === 'hub' ? 'Testar grátis por 7 dias' : ($product->kind === 'system' ? 'Quero conhecer' : 'Quero saber mais');

        return $c;
    }
}
