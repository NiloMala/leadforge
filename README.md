# LeadForge — API (back-end)

API JSON multi-tenant em Laravel 12 / PHP 8.3 para a plataforma descrita em [LeadForge-PRD.md](docs/LeadForge-PRD.md). O front-end é um projeto separado (ver [docs/PROMPT_FRONT_GPT.md](docs/PROMPT_FRONT_GPT.md)) que consome `/api/v1`.

## O que existe (Fase 0 + início da Fase 1)

| Módulo | Estado |
|---|---|
| Fundação: usuários, workspaces, papéis/permissões, tokens (Sanctum), auditoria append-only, isolamento por tenant | pronto |
| Catálogo de soluções (produtos, preços de implantação e mensalidade, segmentos) | pronto |
| Radar de empresas: pesquisa assíncrona por provedor (adaptador), importação CSV, deduplicação, revisão de duplicidades, proveniência/licença por fonte | pronto, **só com provedor `demo`** |
| Inteligência comercial: diagnóstico digital assíncrono, achados com evidência, score 0–100 com cobertura, recomendações por regras | pronto, **diagnóstico simulado** |
| CRM: funil configurável por workspace, oportunidades, notas, tarefas, linha do tempo, anti-duplicidade | pronto |
| Créditos: ledger append-only, reserva → débito → estorno, `usage_events` | pronto |
| Dashboard (`GET /dashboard`) | pronto (sem MRR/churn: ainda não há receita) |
| Fábrica de sites, propostas, contratos, billing, domínios, portal do cliente, representantes | **não iniciado** (Fases 2–4) |

### O que é simulado (e identificado como tal)
- `DemoCompanyProvider`: gera empresas fictícias determinísticas, sempre com `(Demo)` no nome e `is_demo=true`.
- `DemoDiagnosticProvider`: não acessa nenhuma URL; achados prefixados com `[DEMO]`.
- Seeders de demonstração só rodam em `local`/`testing`.
- Não há chamada de IA ainda. O consumo/custo já tem onde ser registrado (`usage_events`, créditos), e a recomendação tem o campo `source` (`rules`/`ai`).

### Para plugar fontes reais
Implemente `App\Contracts\CompanySearchProvider` (ex.: Google Places) e registre em `config/leadforge.php`. Respeite licença/TTL do fornecedor (`license()`). Um diagnóstico real (`SiteDiagnosticProvider`) **precisa** de proteção SSRF (bloquear redes privadas/loopback/metadados cloud, revalidar cada redirecionamento, limitar download) antes de acessar URLs.

## Arquitetura
- **Tenancy:** todo modelo de tenant estende `TenantModel` (escopo global por `workspace_id`; falha fechada sem contexto; `workspace_id` nunca é mass-assignable). Tabelas filhas usam FK composta `(workspace_id, id)` para impedir referências cruzadas entre tenants no próprio banco. O workspace vem do slug da URL, **validado contra a tabela `memberships`**; não-membro recebe `404`.
- **Permissões:** `App\Support\Permissions` (fonte única) → `AccessSeeder` grava no banco → uma Gate por permissão, avaliada contra o papel do usuário no workspace atual.
- **Assíncrono:** `RunSearchJob` e `RunSiteAuditJob` (fila `database`; tentativas, backoff, `failed()` estorna a reserva). Pesquisa e diagnóstico aceitam `Idempotency-Key`.
- **Créditos:** `CreditService` reserva (com lock da linha do workspace) antes de executar, debita o consumo real após o sucesso e libera o restante.
- **Integrações desacopladas:** contratos em `app/Contracts`, escolhidos por `ProviderRegistry` + `config/leadforge.php`.

## Executar (VPS AuroraTech ou local)
Requer PHP 8.3 com `pdo_mysql`/`pdo_sqlite`, Composer 2 e MariaDB 10.11 (padrão em `docs/VPS_AuroraTech_Padrao_Projetos.md`).

```bash
composer83 install                      # na VPS; localmente: composer install
cp .env.example .env                    # preencha DB_* e FRONTEND_URLS
/usr/local/lsws/lsphp83/bin/php artisan key:generate
/usr/local/lsws/lsphp83/bin/php artisan migrate --force
/usr/local/lsws/lsphp83/bin/php artisan db:seed --class=AccessSeeder     # papéis/permissões (também em produção)
/usr/local/lsws/lsphp83/bin/php artisan queue:work --sleep=3 --tries=3 --timeout=120   # worker (Supervisor em produção)
```

Demonstração (somente `APP_ENV=local`): `php artisan db:seed` cria dois workspaces fictícios (Alfa e Beta) e usuários `dono@alfa.test`, `gestor@alfa.test`, `vendedor@alfa.test`, `dono@beta.test` (senha `password`), com catálogo e 100 créditos cada.

Produção: `php artisan leadforge:workspace:create "Minha Agência" dono@exemplo.com` e `php artisan leadforge:credits:grant minha-agencia 100`.

Testes: `php artisan test` (SQLite em memória, fila `sync`).

## Estado de verificação
Executado com PHP 8.3.37 (portátil, Windows) e Laravel 12: `php artisan test` → **73 testes, 406 asserções, todos passando** (SQLite em memória); `migrate:fresh --seed`, `migrate:rollback` e os dois comandos `leadforge:*` funcionam em SQLite; as 34 rotas carregam.

**Verificado em produção (2026-12-06, `leadforge.teatende.online`):** as 7 migrations rodam em **MariaDB 10.11** (FKs compostas incluídas); login, dashboard e pesquisa com o **worker de fila real** (Supervisor) funcionam de ponta a ponta, com reserva/débito de crédito correto e nenhum job falho; SSL válido; `.env` e `.htaccess` bloqueados. **Ainda não verificado:** a suíte `php artisan test` rodando em MariaDB (a local usa SQLite, que ignora `lockForUpdate`), testes de concorrência de créditos e o E2E do front novo contra a API real.

## Pendências conhecidas (fora desta entrega)
- Atribuição de leads por vendedor (hoje o vendedor vê todo o workspace) e visão "carteira própria".
- Convite/gestão de membros e papéis por API; criação de workspace por cadastro público.
- MFA para perfis privilegiados; revogação de sessões na UI.
- Acesso de suporte excepcional (temporário e auditado) a dados de workspaces. O superadministrador (`is_superadmin`) opera a plataforma via `/api/v1/admin/*` (workspaces, créditos, solicitações de acesso), mas **não** lê dados de negócio dos clientes.
- Base legal/consentimento/lista de supressão (Fase 1 de comunicação), campanhas e caixa de entrada.
- Calibração de pesos do score com feedback de vendas; mapa (a API não guarda coordenadas).
- Políticas de retenção e expiração (`expires_at` das fontes é gravado, mas nenhum job o aplica ainda).
