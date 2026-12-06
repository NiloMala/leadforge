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

- Login e workspaces vêm de `/auth/login` e `/me`. O token permanece em memória e `sessionStorage`.
- Custos de pesquisa vêm de `/searches/estimate`. O diagnóstico custa 1 crédito conforme `config/leadforge.php`; o contrato atual não possui endpoint de estimativa para diagnóstico. Se o custo no servidor mudar, atualize `auditCost` em `src/features/intelligence/IntelligencePage.tsx`.
- A tela de créditos é somente leitura. Não existem notificações, ajuda, mapa ou compra de créditos na API atual.
- O CRM carrega até 100 oportunidades por página no Kanban. Use a próxima página para acessar as demais.
- A API serializa relações em `snake_case`: o front usa `latest_score` e `match_company`. O filtro `min_score` foi verificado por teste automatizado no back-end (considera o score mais recente de cada empresa).
- Não há endpoint de estimativa para diagnóstico; o custo (1 crédito) fica em `auditCost`. `GET /members` existe na API para os seletores de responsável (hoje o front ainda pede o ID numérico).

## Verificação

`npm run build` valida TypeScript e gera a SPA. `python tests/smoke.py` roda um teste de navegação com um mock local do contrato. Para esse teste, instale `playwright` para Python (`pip install playwright`) e tenha o Chrome no caminho indicado no script.
