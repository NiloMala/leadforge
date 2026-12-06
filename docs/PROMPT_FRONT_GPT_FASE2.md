# LeadForge — Front-end, fase 2: landing page pública e painel de administração

Você já entregou o front da fase 1 (`frontend/`, ver `docs/PROMPT_FRONT_GPT.md`, que continua valendo: stack, tokens de design, convenções da API, snake_case, erros). **Não altere o back-end** (Laravel, pasta raiz). Esta fase acrescenta duas coisas ao mesmo SPA. O deploy é em domínio único (`https://leadforge.teatende.online`), com `VITE_API_URL=/api/v1` (mesma origem, sem CORS).

> A fase 1 dizia que a landing de marketing estava fora de escopo. **Agora ela está dentro**, e esta é a fonte da verdade para ela.

## 1. Landing page pública (rota `/`)

- `/` para quem **não** tem sessão mostra a landing (hoje redireciona para `/login`). Quem já tem sessão continua sendo redirecionado ao dashboard do primeiro workspace (como hoje no componente `Home`). `/login` não muda.
- Referência visual: `docs/LeadForge_ Prospecção Inteligente e Receita Recorrente-1.png` (mesmo tema escuro azul-marinho, azul elétrico, verde de destaque, cards com borda sutil). Use os **mesmos tokens** de `src/tokens.css`.
- Carregue a landing com `React.lazy` e `Suspense`, para o bundle do app logado não crescer (hoje o JS tem ~520 kB).

**Seções (nesta ordem):**
1. **Topo fixo:** logo "LeadForge", links âncora (Como funciona, Motores, Controle de custos, Segurança), botões **Entrar** (→ `/login`) e **Solicitar acesso** (rola até o formulário).
2. **Hero:** título e subtítulo sobre prospectar empresas, diagnosticar a presença digital delas e transformar isso em oportunidades de venda para agências e prestadores de serviço digital. CTA principal **Solicitar acesso**, secundário **Entrar**.
3. **Prévia do produto:** uma composição do dashboard feita com os seus componentes, **rotulada claramente "Exemplo ilustrativo com dados fictícios"**.
4. **Como funciona** (4 passos, só o que existe hoje): Encontrar empresas (radar, importação por CSV, deduplicação) → Diagnosticar (pontuação e evidências) → Recomendar soluções do seu catálogo → Acompanhar no funil comercial (CRM com tarefas e histórico).
5. **Três motores:** Prospecção (disponível), Produção (em breve) e Recorrência (em breve). Use os mesmos ícones e cores de `src/lib/modules.ts`. Marque "Em breve" de forma visível.
6. **Controle de custos:** consultas pagas consomem créditos; o custo é estimado antes, o saldo é reservado e só o consumo real é cobrado; histórico de movimentações.
7. **Segurança e governança:** cada agência trabalha isolada no seu espaço (workspace), papéis e permissões por perfil, trilha de auditoria.
8. **Solicitar acesso** (formulário, ver 1.1) e rodapé simples (© LeadForge, link Entrar).

**Regras de conteúdo (obrigatórias):**
- **Nenhum número, cliente, logo, depoimento, preço, prazo ou métrica inventados.** Os valores das imagens de referência (leads, MRR, percentuais, "+127%") **não** podem aparecer como fatos. Nada de "sem cartão", "grátis", "teste de 14 dias", "IA que faz X" ou integrações que não existem.
- Os dados de empresas hoje são **fictícios (demonstração)** enquanto não houver fonte real: não prometa "milhões de empresas", mapa, WhatsApp, propostas, cobrança, nem a produção automática de sites como se já existissem.
- Português do Brasil, tom direto, sem exagero. Contraste e foco visível conforme WCAG AA, navegação por teclado, `prefers-reduced-motion` respeitado, mobile-first (testar 375 px).
- `index.html`: `<title>`, `meta description`, Open Graph básico e favicon (hoje há um 404 de favicon). O `lang` é `pt-BR`.

### 1.1 Formulário "Solicitar acesso"
`POST /api/v1/public/access-requests` — **público, sem token**.

Corpo: `name` (obrigatório, 2–120), `email` (obrigatório), `company` (obrigatório, 2–160), `phone` (opcional, até 40), `message` (opcional, até 2000) e **`website`: campo-isca**. Renderize um `<input name="website">` invisível (fora da tela, `tabindex=-1`, `autocomplete="off"`, `aria-hidden`) e envie o valor, que deve ir sempre vazio para humanos.

Resposta de sucesso: **202** `{ "message": "..." }` — **sempre igual**, mesmo se o e-mail já tiver pedido nas últimas 24 h (não revele isso). Mostre estado de sucesso na própria seção, com o texto devolvido.
Erros: **422** com `errors` por campo (mostre junto ao campo); **429** = muitos envios (limite de 5 por hora por IP) → mensagem amigável pedindo para tentar mais tarde. Não deixe o botão duplicar envios.

## 2. Painel de administração (rota `/admin`)

Só para o superadministrador da plataforma. Detecte por **`user.is_superadmin === true`** em `POST /auth/login` e `GET /me` (campo novo; atualize `types.ts`/`Session`). Quem não for superadmin e abrir `/admin` é redirecionado para `/`. No menu do usuário (`UserMenu`) mostre o item **Administração** apenas para superadmin. O painel tem layout próprio (sidebar com: Visão geral, Workspaces, Solicitações de acesso, e um link "Voltar ao app"). Carregue com `React.lazy`.

> O superadmin **não** vê dados de negócio dos clientes (empresas, oportunidades). Só metadados e contagens, exatamente o que a API devolve. Não tente abrir `/{slug}/...` de um workspace de que ele não é membro: dá 404.

Autenticação e erros como na fase 1 (`Authorization: Bearer`; 401 → login; 404 em `/admin/*` significa "não é superadmin"). Listas vêm no envelope `{data, links, meta}`; recursos únicos vêm sem envelope.

### Endpoints (`/api/v1/admin/...`)

**`GET /admin/overview`** →
```json
{ "workspaces": {"total":3,"active":2,"suspended":1},
  "users": {"total":5},
  "access_requests": {"new":2,"total":4},
  "credits": {"granted_total":300,"consumed_total":42,"consumed_30d":42,"reserved_now":0},
  "usage_30d": {"searches":9,"diagnostics":4},
  "failed_jobs": 0 }
```
Tela "Visão geral": cards para cada grupo. `failed_jobs > 0` deve aparecer como alerta (problema operacional).

**`GET /admin/workspaces?q=&status=active|suspended&per_page=&page=`** → lista paginada de:
```json
{ "id":1,"name":"AuroraTech","slug":"auroratech","status":"active","is_demo":false,
  "members_count":1,"companies_count":0,"opportunities_count":0,"credits_available":50,
  "created_at":"2026-12-06T16:52:00.000000Z" }
```
Tabela com busca (debounce), filtro de status, selo "Suspenso" e "Demo", saldo de créditos, paginação.

**`POST /admin/workspaces`** — criar cliente. Corpo: `name` (obrigatório), `owner_email` (obrigatório), `owner_name` (opcional), `initial_credits` (opcional, 0–100000). **201** devolve o workspace (mesmo formato acima) mais `owner: {id,name,email}` e **`temporary_password`**.
- `temporary_password` só vem preenchida quando o usuário **foi criado agora**; é `null` se o e-mail já existia (a senha dele não muda).
- **A senha aparece uma única vez.** Mostre-a num diálogo com botão **Copiar**, aviso "Anote agora: não será exibida de novo" e **não guarde** em estado global, storage, URL ou log; ao fechar o diálogo, descarte.
- Erros 422 por campo.

**`GET /admin/workspaces/{id}`** → o resumo acima mais `members: [{id,name,email,role:{key,name}}]`.
Tela de detalhe: dados, membros, saldo, e as ações abaixo.

**`PATCH /admin/workspaces/{id}`** — corpo `{ "status": "active"|"suspended" }` e/ou `{ "name": "..." }`. Suspender bloqueia o acesso de todos os membros àquele workspace. Peça **confirmação** antes de suspender (explique o efeito) e reflita o estado imediatamente.

**`POST /admin/workspaces/{id}/credits`** — corpo `{ "amount": 1..100000, "reason": "3–200 caracteres" }`. Envie sempre o cabeçalho **`Idempotency-Key`** (gere um UUID por tentativa de envio, e reutilize-o se o usuário clicar duas vezes). **201** = concedido (`granted`, `balance_after`, `workspace`); **200** = a mesma chave já tinha sido processada (não concede de novo; trate como sucesso). O motivo é obrigatório e fica na auditoria.

**`GET /admin/access-requests?status=new|contacted|converted|discarded&per_page=&page=`** → lista paginada de:
```json
{ "id":1,"name":"Ana","email":"ana@x.com","company":"Loja da Ana","phone":null,"message":"...",
  "status":"new","notes":null,"handled_by":null,"handled_at":null,"created_at":"..." }
```
Abas por status (com contagem das novas vindo de `overview`), cartão/linha com os dados, link `mailto:` no e-mail, e ação para mudar o status e salvar notas.
Um atalho útil: botão **"Criar workspace"** numa solicitação que abre o formulário de criação já preenchido com `owner_email`, `owner_name` e `name` (empresa), e, ao concluir, oferece marcar a solicitação como `converted`.

**`PATCH /admin/access-requests/{id}`** — corpo `{ "status": "...", "notes": "texto opcional (até 2000)" }` → devolve a solicitação atualizada. Status inválido = 422.

### Estados e qualidade (valem para as duas partes)
Carregando (skeleton), vazio, erro com **tentar de novo**, e sucesso. Botões desabilitam durante a requisição. Mensagens de erro em português vindas de `message`/`errors`. Tudo operável pelo teclado, rótulos e `aria` corretos.

## 3. Entregáveis e verificação
- `npm run build` sem erros de TypeScript. Confirme que landing e admin saíram em chunks separados.
- Estenda `tests/smoke.py` (mock local) cobrindo: landing renderiza sem sessão; envio do formulário (sucesso, 422 e 429); `/admin` redireciona para `/` quando não é superadmin; criação de workspace exibe a senha uma vez; concessão de créditos envia `Idempotency-Key`; suspensão pede confirmação. Rode também a verificação de acessibilidade (axe) que você já usa.
- Atualize `frontend/README.md` e liste o que ficou de fora.
- **Não** use dados inventados como se fossem reais, nem em testes visuais que gerem screenshots publicados.
- Ao terminar, informe: arquivos criados/alterados, como testar e qualquer divergência entre este contrato e o que você encontrou.

## 4. Acréscimo: trocar a própria senha (todos os usuários)
Novo endpoint, já no ar: **`POST /api/v1/auth/password`** (autenticado). Corpo: `current_password`, `password` (mínimo **10** caracteres, diferente da atual), `password_confirmation`. **204** sem corpo = sucesso; **422** com `errors` por campo (`current_password` incorreta, `password` curta/igual à atual/confirmação diferente); **429** = muitas tentativas (5 por minuto).
- Crie a página **Alterar senha** acessível pelo menu do usuário (`UserMenu`), para qualquer papel, fora do `/admin` e fora dos workspaces (por exemplo `/conta/senha`).
- Ao trocar, as **outras** sessões do usuário são encerradas; a atual continua válida. Mostre confirmação de sucesso e limpe os campos.
- Importante para o primeiro acesso: contas criadas pelo admin nascem com **senha temporária**. Sugira (sem bloquear) a troca no primeiro login, com um aviso discreto no topo do dashboard enquanto o usuário não a trocar na sessão atual.
