# LeadForge front-end

SPA React + TypeScript + Vite, Tailwind CSS, TanStack Query, React Router, React Hook Form e Zod. O back-end Laravel fica na raiz do repositório e não é alterado pela SPA.

## Rodar localmente

```powershell
cd frontend
Copy-Item .env.example .env
npm install
npm run dev
```

Configure `VITE_API_URL` com a base completa da API, incluindo `/api/v1`. Em produção, rode `npm run build` e sirva `dist/` com fallback de todas as rotas para `index.html`. Se a SPA for servida em outro domínio, ele precisa estar liberado no CORS da API (`FRONTEND_URLS`). No deploy de domínio único (`docs/DEPLOY.md`) use `VITE_API_URL=/api/v1` e o `dist/` é copiado para `public/` do Laravel, sem CORS.

## Contrato e limites

### Fase 3: Fábrica de Sites

- O módulo **Sites** fica em `/:slug/sites` para quem tem `sites.view`. Criar, editar, publicar, despublicar, remover e compor mensagens exigem `sites.manage`.
- A geração em lote aceita até 10 empresas; nome e WhatsApp do remetente são lembrados localmente por workspace após o envio. O template automático segue o segmento da empresa. A lista busca pelo subdomínio, conforme a implementação atual de `GET /sites?q=`.
- A pré-visualização usa `preview_url` em iframe e não entra na contagem de visitas. O botão **Atualizar visitas** consulta a API novamente após uma visita pública. O envio por WhatsApp é manual; o texto pode ser ajustado localmente antes de abrir o link.
- Na empresa do Radar, **Gerar site** usa `POST /sites` quando há `sites.manage`. **Marcar como não contatar** usa `POST /companies/{id}/opt-out` quando há `companies.manage` e confirma a retirada dos sites do ar.
- Os templates Blade ficam em `resources/views/sites/templates/`. Os serviços e textos iniciais são sugestões do `ContentBuilder` com base no segmento; revise com a empresa antes de publicar. Não há fotos, avaliações ou horários inventados pelo template. Produção automática de texto, envio automático e domínio próprio não fazem parte desta fase.
- Gere as 16 capturas e rode a verificação de HTML, largura e WCAG A/AA com `python frontend/tests/render_site_templates.py` na raiz do projeto. As imagens ficam em `docs/site-template-screenshots/`.

### Fase 2: acesso público, administração e conta

- Sem sessão, `/` exibe a landing e o formulário de solicitação de acesso (`POST /public/access-requests`). Com sessão e workspace, `/` leva ao primeiro dashboard. O envio público não usa token; erros 422 aparecem junto aos campos e 429 pede nova tentativa mais tarde.
- `/admin` consulta `/me` e só abre quando `user.is_superadmin === true`. O painel mostra contagens da plataforma, workspaces, créditos e solicitações, conforme os endpoints `/admin/*`. O superadministrador sem workspace pode voltar ao app pela tela de conta sem workspace em `/`.
- A senha temporária retornada na criação do workspace aparece somente no diálogo de conclusão, com opção de copiar. Ao fechar, o componente descarta a senha. Créditos usam `Idempotency-Key`; a suspensão de workspace exige confirmação.
- Qualquer usuário autenticado pode abrir `/conta/senha` pelo menu. O sucesso de `POST /auth/password` limpa os campos e indica que as outras sessões foram encerradas.
- O dashboard sugere a troca de senha após o login até que ela seja alterada na sessão atual. A API não informa se a senha é temporária; por isso o aviso é uma sugestão para todos, sem bloqueio.
- A prévia da landing é identificada como exemplo ilustrativo com dados fictícios. Produção e Recorrência permanecem marcadas como “Em breve”; fontes reais de empresas e esses fluxos ainda não fazem parte do produto atual.
- No domínio único, configure `VITE_API_URL=/api/v1` no build. O servidor deve entregar `index.html` também em `/admin`, `/conta/senha` e nas rotas dos workspaces. O favicon SVG está em `public/favicon.svg`.

- Login e workspaces vêm de `/auth/login` e `/me`. O token permanece em memória e `sessionStorage`.
- Custos de pesquisa vêm de `/searches/estimate`. O diagnóstico custa 1 crédito conforme `config/leadforge.php`; o contrato atual não possui endpoint de estimativa para diagnóstico. Se o custo no servidor mudar, atualize `auditCost` em `src/features/intelligence/IntelligencePage.tsx`.
- A tela de créditos é somente leitura. Não existem notificações, ajuda, mapa ou compra de créditos na API atual.
- O CRM carrega até 100 oportunidades por página no Kanban. Use a próxima página para acessar as demais.
- A API serializa relações em `snake_case`: o front usa `latest_score` e `match_company`. O filtro `min_score` foi verificado por teste automatizado no back-end (considera o score mais recente de cada empresa).
- Não há endpoint de estimativa para diagnóstico; o custo (1 crédito) fica em `auditCost`. Os seletores de responsável usam `GET /members`.

## Verificação

`npm run build` valida TypeScript e gera a SPA. `python tests/smoke.py` testa os fluxos com mock local e verifica regras WCAG A/AA com axe-core. Instale `playwright` para Python (`pip install playwright`) e tenha o Chrome no caminho indicado no script.

`python tests/real_api_smoke.py` testa login, catálogo, CSV paginado, oportunidade e tarefa contra o Laravel. Antes de executá-lo, inicie a API em `127.0.0.1:8001` com `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE` apontando para uma base temporária migrada e semeada, `QUEUE_CONNECTION=sync` e `FRONTEND_URLS=http://127.0.0.1:5173`. Inicie o Vite em `127.0.0.1:5173` com `VITE_API_URL=http://127.0.0.1:8001/api/v1`. O teste cria registros nessa base temporária.
