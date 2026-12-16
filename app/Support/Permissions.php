<?php

namespace App\Support;

/**
 * Catalogo de permissoes granulares (acao por recurso) e papeis do workspace.
 * Fonte unica: o AccessSeeder grava isto no banco (roles/permissions/role_permissions).
 */
final class Permissions
{
    public const DASHBOARD_VIEW = 'dashboard.view';
    public const CATALOG_VIEW = 'catalog.view';
    public const CATALOG_MANAGE = 'catalog.manage';
    public const COMPANIES_VIEW = 'companies.view';
    public const COMPANIES_MANAGE = 'companies.manage';
    public const SEARCHES_RUN = 'searches.run';
    public const INTELLIGENCE_RUN = 'intelligence.run';
    public const CRM_VIEW = 'crm.view';
    public const CRM_MANAGE = 'crm.manage';
    public const CREDITS_VIEW = 'credits.view';
    public const AUDIT_VIEW = 'audit.view';
    public const SITES_VIEW = 'sites.view';
    public const SITES_MANAGE = 'sites.manage';
    public const PARTNERS_VIEW = 'partners.view';
    public const PROPOSALS_VIEW = 'proposals.view';
    public const PROPOSALS_MANAGE = 'proposals.manage';
    public const ORDERS_VIEW = 'orders.view';
    public const ORDERS_MANAGE = 'orders.manage';
    public const REPORTS_VIEW = 'reports.view';
    public const PROSPECTING_INTAKE = 'prospecting.intake';
    public const INTEGRATIONS_MANAGE = 'integrations.manage';

    /** @return array<string,string> chave => descricao */
    public static function labels(): array
    {
        return [
            self::DASHBOARD_VIEW => 'Ver dashboard',
            self::CATALOG_VIEW => 'Ver catalogo de solucoes',
            self::CATALOG_MANAGE => 'Gerenciar catalogo de solucoes',
            self::COMPANIES_VIEW => 'Ver empresas',
            self::COMPANIES_MANAGE => 'Cadastrar, importar e editar empresas',
            self::SEARCHES_RUN => 'Executar pesquisas (consome creditos)',
            self::INTELLIGENCE_RUN => 'Executar diagnosticos e recalcular score (consome creditos)',
            self::CRM_VIEW => 'Ver oportunidades e tarefas',
            self::CRM_MANAGE => 'Gerenciar oportunidades, notas e tarefas',
            self::CREDITS_VIEW => 'Ver creditos e consumo',
            self::AUDIT_VIEW => 'Ver trilha de auditoria',
            self::SITES_VIEW => 'Ver sites e mensagens de abordagem',
            self::SITES_MANAGE => 'Gerar, publicar e despublicar sites; compor mensagens de abordagem',
            self::PARTNERS_VIEW => 'Ver catalogo de parceiros, link de indicacao e extrato de comissoes',
            self::PROPOSALS_VIEW => 'Ver propostas comerciais',
            self::PROPOSALS_MANAGE => 'Criar, editar, enviar e cancelar propostas',
            self::ORDERS_VIEW => 'Ver pedidos e onboarding',
            self::ORDERS_MANAGE => 'Confirmar pagamento, atualizar checklist e cancelar pedidos',
            self::REPORTS_VIEW => 'Ver relatorios de receita e propostas',
            self::PROSPECTING_INTAKE => 'Cadastrar e consultar prospeccoes por API (agentes externos)',
            self::INTEGRATIONS_MANAGE => 'Criar e revogar tokens de API de integracoes',
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::labels());
    }

    /** @return array<string,array{name:string,permissions:list<string>}> */
    public static function roles(): array
    {
        return [
            'owner' => [
                'name' => 'Proprietario do workspace',
                'permissions' => self::keys(),
            ],
            'sales_manager' => [
                'name' => 'Gestor comercial',
                'permissions' => [
                    self::DASHBOARD_VIEW, self::CATALOG_VIEW, self::COMPANIES_VIEW, self::COMPANIES_MANAGE,
                    self::SEARCHES_RUN, self::INTELLIGENCE_RUN, self::CRM_VIEW, self::CRM_MANAGE,
                    self::CREDITS_VIEW, self::AUDIT_VIEW, self::SITES_VIEW, self::SITES_MANAGE, self::PARTNERS_VIEW,
                    self::PROPOSALS_VIEW, self::PROPOSALS_MANAGE, self::ORDERS_VIEW, self::ORDERS_MANAGE, self::REPORTS_VIEW,
                ],
            ],
            'salesperson' => [
                'name' => 'Vendedor',
                'permissions' => [
                    self::DASHBOARD_VIEW, self::CATALOG_VIEW, self::COMPANIES_VIEW,
                    self::CRM_VIEW, self::CRM_MANAGE, self::SITES_VIEW, self::SITES_MANAGE,
                    self::PROPOSALS_VIEW, self::PROPOSALS_MANAGE, self::ORDERS_VIEW,
                ],
            ],
            'prospector' => [
                'name' => 'Prospector (integracao por API)',
                'permissions' => [self::PROSPECTING_INTAKE, self::COMPANIES_VIEW],
            ],
            'designer' => [
                'name' => 'Designer/operador',
                'permissions' => [self::DASHBOARD_VIEW, self::CATALOG_VIEW, self::SITES_VIEW, self::SITES_MANAGE],
            ],
        ];
    }
}
