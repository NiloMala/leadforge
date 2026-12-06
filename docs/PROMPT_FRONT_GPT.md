# Prompt para o GPT — Front-end do LeadForge

Você é um engenheiro front-end sênior e designer de produto SaaS. Construa o **front-end** do LeadForge, uma plataforma multi-tenant de inteligência comercial para quem vende sites, sistemas e automações a pequenos negócios locais. O **back-end já existe** (Laravel, API JSON). Você NÃO altera o back-end: apenas consome a API descrita abaixo.

## Stack e entrega
- React + TypeScript + Vite, Tailwind CSS, TanStack Query (cache e polling), React Router, React Hook Form + Zod. Se preferir outra stack equivalente, justifique em uma linha.
- SPA estática, servida em subdomínio próprio. A URL da API vem de `VITE_API_URL` (ex.: `https://api.exemplo.com/api/v1`).
- Interface em **pt-BR**, desktop-first e responsiva, acessível (teclado, foco visível, contraste WCAG AA). Visual SaaS moderno e sóbrio: sidebar, topbar, tabelas densas e legíveis, cards de métricas, Kanban.
- Componentes reutilizáveis: DataTable (paginação server-side, filtros na URL), StatCard, Badge de status, EmptyState, Skeleton, ErrorState com `request_id`, ConfirmDialog, Toast, formulário com erros por campo.
- Entregue o projeto completo, organizado por feature (`features/dashboard`, `radar`, `catalog`, `intelligence`, `crm`, `credits`, `audit`), com um README curto de execução.

## Referência visual (anexe as duas imagens a esta conversa)
Seguem em anexo duas imagens: `LeadForge_ Prospecção Inteligente e Receita Recorrente-1.png` (landing page com o dashboard em destaque) e `Painel LeadForge_ Oportunidades em Foco-2.png` (tela do dashboard). Use-as como **direção de estilo**, não como especificação de funcionalidades:
- **Tema escuro** azul-marinho profundo, com cards em azul-escuro de borda sutil e cantos arredondados (12–16 px). Azul elétrico como cor primária (itens ativos da sidebar, botões principais, gradientes discretos) e **verde** como cor de sucesso/destaque (CTAs de crescimento, variações positivas, scores altos). Laranja/âmbar para atenção e vermelho para risco. Entregue também um tema claro, mas o escuro é o padrão.
- Layout: sidebar fixa à esquerda com logo "LeadForge" e ícones de linha, item ativo com fundo azul preenchido; topbar com busca global (atalho `Ctrl+K`), sino de notificações, ajuda e menu do usuário (nome + papel); saudação "Olá, {nome}!" e seletor de período no topo do dashboard.
- Dashboard: fileira de cards de métrica (ícone colorido, valor grande, variação com seta), seguida de blocos em grade: lista "Lead Scoring (top oportunidades)" com selo de pontuação `94/100`, bloco de recomendações, funil de vendas (funil visual com percentuais), atividades recentes e próximas ações. Tipografia sem serifa, números grandes e em destaque, bastante respiro.
- Defina tokens de design (cores, raios, sombras, espaçamento, tipografia) em um único arquivo e use-os em todo o projeto.

**Atenção — as imagens mostram mais do que a API oferece.** Elas são mockups com números inventados e módulos que ainda não existem (mapa, MRR, propostas, projetos, financeiro, campanhas, portal do cliente, representantes, relatórios, "plano de ação com IA", uso do plano, landing page de marketing). Aplique o estilo, mas **construa somente o que está no contrato da API abaixo**. Onde a imagem mostra algo sem endpoint (mapa, MRR, variação "vs. mês anterior", uso do plano), **não desenhe o bloco**. "Lead Scoring (top oportunidades)", "Próximas ações", "Atividades recentes" e o funil têm dados reais no `GET /dashboard`. Os números das imagens nunca devem aparecer como dados reais. A landing page de marketing estava fora de escopo na fase 1; ela entrou na fase 2 (ver `docs/PROMPT_FRONT_GPT_FASE2.md`).

## Arquitetura de informação: três motores de negócio
O produto se organiza em três motores. A sidebar é agrupada por eles, e cada motor tem cor e ícone próprios (use o mesmo vocabulário no dashboard):
- **Prospecção** — "Encontrar quem precisa comprar". Radar de empresas, Inteligência comercial, CRM, Tarefas. **Disponível agora.**
- **Produção** — "Criar soluções rapidamente". Hoje só existe o Catálogo de soluções. Fábrica de sites, propostas e implantação virão em fases futuras.
- **Recorrência** — "Monetizar continuamente". **Ainda sem nenhuma tela nem endpoint** (assinaturas, hospedagem, MRR, churn).
- Fora dos motores, em "Administração": Créditos e consumo, Auditoria.

Regra: renderize somente o que a API já oferece. **Não crie itens de menu, cards ou botões desabilitados para módulos futuros**, nem placeholders de "Em breve" clicáveis. Um grupo sem nenhum item disponível não aparece na sidebar. No dashboard, mostre a seção de Prospecção completa; os blocos de Produção e Recorrência só entram quando a API passar a devolver os dados correspondentes (hoje, não devolve). Estruture rotas e pastas para que um novo motor seja adicionado sem mexer nos existentes (ex.: um registro de módulos com `id`, `engine`, `permission`, `route`, `icon`).

## Regras de produto (obrigatórias)
1. **Nada de botão ilustrativo.** Toda ação visível chama a API. Se a API não oferece a função, não desenhe o botão.
2. **Dados de demonstração devem ser identificados.** Registros com `is_demo: true` ganham selo "DEMO". Se `workspace.is_demo` for true, mostre uma faixa fixa: "Dados fictícios de demonstração".
3. **Permissões:** o login devolve `permissions[]` por workspace. Esconda ou desabilite o que o usuário não pode fazer, mas trate 403 do servidor mesmo assim. O menu mostra só os módulos permitidos.
4. **Custo antes de executar.** Pesquisas e diagnósticos consomem créditos. Sempre mostre a estimativa e o saldo antes de confirmar. Trate o erro 402 (`insufficient_credits`) com mensagem clara.
5. **Operações assíncronas.** Pesquisa e diagnóstico retornam `202` com o registro em `queued`. Faça polling a cada 2 s em `GET` do recurso até `status` ser `succeeded` ou `failed`, mostrando progresso e o erro em caso de falha.
6. **Honestidade dos dados:** mostre separadamente **score** e **cobertura**. Se `incomplete` for true, exiba "Análise incompleta". Em achados, mostre evidência, confiança e severidade. Não invente números que a API não fornece (ex.: MRR ainda não existe).
7. Valores monetários vêm em **centavos inteiros** (BRL): formate com `Intl.NumberFormat`. Datas vêm em ISO 8601 UTC: exiba no fuso do navegador.
8. Nunca guarde o token em `localStorage` sem necessidade: use memória + `sessionStorage`. Em 401, limpe a sessão e vá para o login.
9. Envie o header `Idempotency-Key` (UUID gerado por tentativa de submissão) em `POST /searches` e `POST /companies/{id}/audits`.

## Contrato da API
Base: `{VITE_API_URL}` (prefixo `/api/v1`). JSON em tudo (`Accept: application/json`). Autenticação: `Authorization: Bearer <token>`. Todo response traz o header `X-Request-Id` (mostre-o nos erros).

**Erros:** `401` sem sessão · `403` sem permissão · `404` não encontrado (inclui workspace do qual não é membro) · `402` `{message, code:"insufficient_credits", required, available}` · `409` conflito/duplicidade `{message, ...}` · `422` `{message, errors:{campo:[msgs]}}` · `429` limite de requisições.
**Formato:** recursos únicos vêm **sem envelope** (o objeto direto); listas paginadas vêm como `{data, links, meta}`. Campos em `snake_case`.
**Paginação:** padrão Laravel `{data:[...], links:{...}, meta:{current_page,last_page,per_page,total}}`; use `?page=` e `?per_page=` (máx. 100).

### Autenticação
- `POST /auth/login` `{email, password}` → `{token, user:{id,name,email}, workspaces:[{slug,name,is_demo,role,permissions:string[]}]}`
- `POST /auth/logout`
- `GET /me` → `{user, workspaces}`

Tudo abaixo fica sob **`/workspaces/{slug}`** (o slug vem do login; o seletor de workspace fica na topbar e a URL do front deve conter o slug).

Permissões existentes: `dashboard.view`, `catalog.view`, `catalog.manage`, `companies.view`, `companies.manage`, `searches.run`, `intelligence.run`, `crm.view`, `crm.manage`, `credits.view`, `audit.view`.

### Dashboard (`dashboard.view`)
`GET /dashboard?from=YYYY-MM-DD&to=YYYY-MM-DD` (padrão: últimos 30 dias)
```
{ period:{from,to}, contains_demo_data:bool,
  companies:{total, new_in_period, by_status:{new,qualified,disqualified}},
  searches:{count_in_period}, audits:{count_in_period},
  opportunities:{open_count, open_value_cents, won_count, won_value_cents, lost_count,
                 win_rate /*0..1 ou null*/, by_stage:[{stage_id,name,kind,count,value_cents}]},
  tasks:{overdue},
  credits:{available, consumed_in_period},
  usage:[{kind,units,credits,cost_cents}],
  top_scores:[{company_id,name,city,state,segment,is_demo,score,coverage,band,incomplete}],  /* até 5, maior score primeiro */
  upcoming_tasks:[{id,title,due_at,opportunity:{id,title}|null,assignee:{id,name}|null}],     /* até 5, não concluídas */
  recent_activity:[{type,opportunity:{id,title}|null,user:{id,name}|null,data,created_at}] }  /* até 8 eventos do CRM */
```
Cada card deve levar à lista filtrada correspondente (ex.: oportunidades abertas → `/crm?status=open`; tarefas vencidas → `/tasks?overdue=1`).

### Catálogo (`catalog.view` / `catalog.manage`)
- `GET /catalog/products?available=1&segment=barbearia&kind=site&q=`
- `POST /catalog/products`, `GET /catalog/products/{id}`, `PATCH /catalog/products/{id}` (não há exclusão: arquive com `available:false`)
- Produto: `{id,name,slug,kind:"site|system|automation|service",description,segments:string[],supplier,sla,direct_cost_cents,available,is_demo,prices:[{kind:"setup|recurring",amount_cents,currency}]}`
- Escrita: `{name,slug?,kind,description?,segments?,supplier?,sla?,available?,direct_cost_cents?,setup_price_cents?,monthly_price_cents?}`. Mostre margem estimada recorrente = mensalidade − custo direto, apenas quando ambos existirem.
- Segmentos: `barbearia, odontologia, clinica, escola_privada, restaurante, imobiliaria, comercio, prestador_servico`.

### Radar de empresas
- `GET /companies?q=&city=&state=&segment=&status=&has_website=0|1&source=&is_demo=0|1&min_score=` (`companies.view`)
- `POST /companies` (manual; `companies.manage`) `{name,category?,segment?,website?,phone?,email?,address?,neighborhood?,city?,state?,cnpj?}` → `201` ou `409 {company_id}` se já existir
- `GET /companies/{id}` → empresa + `sources[]` (proveniência/licença) + `latest_score`
- `PATCH /companies/{id}` `{status?:"new|qualified|disqualified", segment?, category?, website?, phone?, email?}`
- `POST /companies/import` (multipart `file` CSV, colunas: `name,category,segment,city,state,phone,email,website,address,cnpj`) → `{search_id, created, merged, review, invalid, errors:[{line,message}]}`
- Pesquisa (`searches.run`):
  - `POST /searches/estimate` `{provider?,city,state?,category?,keyword?,has_website?,limit?}` → `{estimated_credits, available_credits, provider:{key,label,is_demo}}`
  - `POST /searches` (mesmo corpo + `budget_credits?`; header `Idempotency-Key`) → `202` Search
  - `GET /searches`, `GET /searches/{id}` → `{id,kind,provider,filters,status:"queued|running|succeeded|failed|canceled",estimated_credits,charged_credits,results_count,error,started_at,finished_at}`
  - `GET /searches/{id}/results?outcome=created|merged|review` → itens `{id,outcome,company?,match_company?}`
  - `POST /searches/{id}/results/{resultId}/resolve` `{action:"merge|create"}` — resolve duplicidade incerta (outcome `review`): mostre os dois cadastros lado a lado.
- Tela: lista + filtros persistentes na URL, seleção, painel lateral de detalhe. (O mapa fica para depois: a API não fornece coordenadas.)

### Inteligência comercial (`intelligence.run` para executar)
- `POST /companies/{id}/audits` (header `Idempotency-Key`) → `202` `{id,status,...}`; faça polling em `GET /companies/{id}/intelligence` até `audit.status` ser `succeeded` ou `failed`. Se já houver um diagnóstico em andamento para a empresa, a resposta é `409 {code:"audit_in_progress", audit_id}`: não crie outro, apenas continue o polling. Repetir a mesma `Idempotency-Key` devolve `200` com o mesmo registro.
- `GET /companies/{id}/intelligence` →
```
{ audit:{id,status,checked_url,http_status,finished_at,summary:{demo?,note?}}|null,
  findings:[{id,type,severity:"low|medium|high",confidence:"low|medium|high",evidence,url,observed_at,commercial_impact,recommendation}],
  score:{score:0-100,coverage:0-100,band:"high|medium|low",incomplete:bool,score_version,created_at,
         dimensions:{digital_gap|catalog_fit|demand|contactability|commercial_value:{value|null,weight,observed:bool}}}|null,
  recommendations:[{id,product:{id,name,kind},rationale,evidence_ids:number[],confidence,missing_information:string[],next_action}] }
```
- `POST /companies/{id}/intelligence/recalculate` (gratuito; recalcula score e recomendações sem novo diagnóstico).
- Faixas: `high` ≥ 80, `medium` 60–79, `low` < 60. Score não é probabilidade de venda: diga isso num tooltip. Um achado `website_not_found` significa "não encontrado na fonte", não "não existe": preserve esse texto da evidência.
- Cada recomendação tem botão "Criar oportunidade" que abre o formulário do CRM já preenchido (empresa e produto).

### CRM (`crm.view` / `crm.manage`)
- `GET /members` (`crm.view`) → `{data:[{id,name,email,role:{key,name}}]}` — equipe do workspace, sem paginação. Use para preencher os seletores de responsável (`owner_id` das oportunidades, `assigned_to` das tarefas) e os filtros por responsável.
- `GET /pipelines` → `[{id,name,is_default,stages:[{id,key,name,position,kind:"open|won|lost"}]}]`
- `GET /opportunities?status=open|won|lost&stage_id=&owner_id=&company_id=&q=` — itens com `company{id,name}`, `stage`, `product{id,name}|null`, `owner{id,name}|null`
- `POST /opportunities` `{company_id,product_id?,owner_id?,title,estimated_value_cents?,probability?(0-100),expected_close_date?,next_action?,source?,confirm_duplicate?}` → `201`; `409 {code:"duplicate_open_opportunity",opportunity_id}` se já existe oportunidade aberta da mesma empresa+produto: pergunte ao usuário e reenvie com `confirm_duplicate:true`.
- `GET /opportunities/{id}` → oportunidade + `events[]` (linha do tempo) + `notes[]` + `tasks[]`
- `PATCH /opportunities/{id}` campos editáveis acima (exceto empresa)
- `PATCH /opportunities/{id}/stage` `{stage_id, lost_reason?}` (`lost_reason` obrigatório ao mover para etapa `lost`) → Kanban com arrastar-e-soltar **e** alternativa por teclado/menu; atualização otimista com rollback em erro.
- `POST /opportunities/{id}/notes` `{body}`
- `GET /tasks?assigned_to=&overdue=1&completed=0|1&opportunity_id=`, `POST /tasks` `{title,due_at?,assigned_to?,opportunity_id?,company_id?}`, `PATCH /tasks/{id}` `{title?,due_at?,completed?:bool}`
- Visões: Kanban, tabela e agenda de tarefas. A IA nunca muda etapa sozinha; não há ação de IA no CRM por enquanto.

### Créditos e consumo (`credits.view`)
- `GET /credits` → `{available, reserved, balance, ledger:{data,meta}, usage:[{kind,units,credits,cost_cents}]}`. Mostre o saldo sempre na topbar.
- Não há tela de compra de créditos nesta fase.

### Auditoria (`audit.view`)
- `GET /audit-logs?action=&user_id=` → `{id,action,subject_type,subject_id,metadata,user:{id,name}|null,ip_address,request_id,created_at}`. Somente leitura.

## Ordem de construção sugerida
1. Esqueleto: login, layout, seletor de workspace, guarda de rotas por permissão, cliente HTTP (token, 401, request_id), componentes base.
2. Catálogo (CRUD completo).
3. Radar: estimativa → pesquisa assíncrona → lista, detalhe, importação CSV e resolução de duplicidades.
4. Inteligência: diagnóstico, score com cobertura, achados e recomendações.
5. CRM: pipeline Kanban, detalhe da oportunidade, notas, tarefas.
6. Dashboard, créditos e auditoria.

Em cada etapa, entregue o código, liste o que testou (use MSW ou um mock local seguindo este contrato) e aponte qualquer divergência entre o contrato e o que a API real retornar, sem inventar campos.
