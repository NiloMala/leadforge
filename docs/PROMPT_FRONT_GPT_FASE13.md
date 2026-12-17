# LeadForge — Fase 13: página própria do lead (com abas) no lugar da gaveta

A API já está no ar (`/api/v1`, Sanctum). Você só altera `frontend/`; **não altere o back-end**. Mesmos padrões visuais, pt-BR com acentos, estados de carregando/vazio/erro, sem rolagem horizontal. Nenhum endpoint novo: use os que a gaveta já usa (`GET/PATCH /companies/{id}`, `GET /companies/{id}/intelligence` etc.).

## Problema
No Radar, o botão **Detalhes** abre uma gaveta lateral estreita com tudo empilhado (status, presença digital, site, edição, score, agente, recomendações, engajamento, fontes). Fica longa, difícil de navegar e não dá para compartilhar o link de um lead.

## O que fazer

### 1. Radar: remover "Detalhes" e abrir a página do lead
- **Remova** a coluna/botão "Detalhes" e a gaveta (`<aside className="drawer">`) de `RadarPage.tsx`.
- A **linha inteira** da tabela passa a ser clicável e leva a `/{slug}/radar/{companyId}`. O nome da empresa deve ser um `<Link>` de verdade (abre em nova aba com Ctrl/Cmd+clique, funciona com teclado e leitor de tela); o clique no resto da linha também navega. Cursor `pointer` e destaque no hover.
- Cliques em elementos interativos dentro da linha (se houver) não devem disparar a navegação da linha.
- **Preserve os filtros**: ao voltar para a lista, os filtros, a página e a ordenação (`useSearchParams`) devem continuar como estavam. Sugestão: guardar a query string da lista em `location.state` ao navegar e usar no link "← Voltar ao Radar" (se não houver, volta para `/{slug}/radar`).
- Outros pontos do sistema que hoje abrem/levam ao Radar com uma empresa selecionada (busca global, Pesquisas, Quem abriu, Dashboard) devem apontar para a nova rota quando houver o id da empresa.

### 2. Rota da página do lead
- `/{slug}/radar/:companyId` dentro do `RadarPage` (a rota `/:slug/*` já cai no módulo `radar`; trate o subcaminho como em `ProposalsRoute`/`OrdersRoute`). Pode ser um componente novo `CompanyPage.tsx` em `features/radar/`.
- Respeite as permissões atuais (`companies.view` para ver, `companies.manage` para editar, `crm.manage` para criar oportunidade etc.).
- ID inexistente ou de outro workspace: estado de erro com botão "Voltar ao Radar" (a API devolve 404).
- Título da aba do navegador: `{nome da empresa} · LeadForge`.

### 3. Cabeçalho fixo do lead (acima das abas)
- Link "← Voltar ao Radar".
- Nome (h1) + `DemoBadge`, selos "Não contatar" e "WhatsApp" quando valem, categoria · cidade/UF, segmento com selo "inferido".
- À direita, o score (`72/100` + faixa + "cobertura N%" + "parcial") e o select de **Status** (new / qualified / disqualified) quando o usuário pode editar.
- Ações rápidas (as que já existem hoje, só reposicionadas): **Gerar proposta rápida / abordar** e **Ver inteligência comercial**.

### 4. Abas (navegáveis por URL: `?aba=resumo|presenca|inteligencia|agente|engajamento|site|fontes`)
Use o padrão `role="tablist"`/`tab`/`tabpanel`, setas do teclado entre as abas, aba ativa destacada, aba escolhida mantida ao recarregar a página (query `aba`). No mobile as abas rolam na horizontal dentro do próprio contêiner (a página em si não rola na horizontal). Reaproveite os componentes existentes, só mudando onde são montados:

1. **Resumo** (padrão): contato (site, telefone com selo celular/fixo, e-mail, endereço) e o formulário **Editar contato** (`CompanyEdit`) lado a lado em duas colunas no desktop.
2. **Presença digital**: `CompanyDigitalPresence`.
3. **Inteligência**: bloco de Score (com o botão para a inteligência comercial) + **Recomendações** (`RecommendationCard`, incluindo a mensagem de abordagem).
4. **Agente (Muse)**: `CompanyAgentIntake` (o que o agente informou, "informado pelo agente"). Se não houver dados do agente, mostre o vazio explicativo e **esconda a aba** ou deixe-a desabilitada com dica.
5. **Engajamento**: `CompanyEngagement` (apresentações enviadas, visualizações, tempo na página, lead quente).
6. **Site**: `CompanySiteActions`.
7. **Fontes**: lista de `sources`.

Cada aba carrega os seus dados só quando é aberta (não dispare todas as queries de uma vez; a de empresa e a de inteligência continuam com cache do React Query). Mostre um selo/contador na aba quando fizer sentido (ex.: Engajamento com nº de visualizações, "quente" em destaque).

### 5. Layout
- Página inteira (sem gaveta, sem modal), largura de conteúdo como as outras páginas; em ≥1280 px o conteúdo de cada aba pode usar 2 colunas, em telas menores 1 coluna.
- Nada de texto cortado; nomes longos quebram em duas linhas.

## 6. Ajustes nos filtros do Radar (API já pronta)
- **Agendamento online**: acrescente a opção **"Não verificado"** (`online_booking=unknown`). Hoje "Sem" (`0`) só traz o que foi *confirmado* sem agendamento; empresas ainda não verificadas ficavam fora de todas as opções. Renomeie a opção `0` para "Sem agendamento (confirmado)".
- **Instagram**: troque o filtro por **Todos / Com Instagram (`has_instagram=1`) / Sem Instagram (`has_instagram=0`) / Ativo nos últimos 30 dias (`instagram_active=1`)**. Os dois parâmetros são independentes e podem ser usados juntos.
- Atualize os chips de filtro ativo e o rótulo do atalho "Oportunidade de presença digital" se necessário (o atalho continua `has_website=0&instagram_active=1&min_rating=4`).
- O campo `landline` da empresa agora vem preenchido também para empresas antigas cujo telefone principal é fixo; o bloco "Telefones" não precisa de nenhuma regra extra.

## Entrega
- Teste contra a API real (back-end local com SQLite): abra um lead pela linha do Radar e por link direto (F5 na URL), troque de aba (URL muda, F5 mantém), edite contato/status, volte ao Radar e confirme que filtros e página foram preservados. Teste empresa inexistente (`/radar/999999`).
- 375, 768, 1440 e 1920 px, sem rolagem horizontal da página e sem erros de console. Remova o CSS morto da gaveta (`.drawer`) só se nenhum outro módulo o usa (CRM usa — **não remova**).
- `npm run build` sem erros, commit e **`git push`**.
