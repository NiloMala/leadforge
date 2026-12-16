# LeadForge — Fase 11: integrações (Muse) e "informado pelo agente"

A API já está no ar (`/api/v1`, Sanctum). Você só altera `frontend/`; **não altere o back-end**. Mesmos padrões visuais, pt-BR com acentos, estados de carregando/vazio/erro. Contrato completo em `docs/API_PROSPECCAO_MUSE.md`.

## 1. Tela "Integrações" (Configurações do workspace, só para quem tem `integrations.manage`)
- `GET /integrations` → `{ data: [{ id, name, status: "active"|"revoked", created_at, last_used_at, revoked_at }] }`. Tabela com nome, situação, criada em, último uso ("nunca usado" quando `null`) e ação **Revogar** (confirmação: "O agente perde o acesso imediatamente. Esta ação não pode ser desfeita.") → `DELETE /integrations/{id}`.
- Botão **"Novo token"** → modal com campo "Nome" (padrão "Muse") → `POST /integrations` devolve `{ id, name, token, warning }`. Mostre o `token` **uma única vez** em um campo somente leitura com botão "Copiar" e o aviso do servidor; ao fechar o modal, o token some e não pode ser recuperado. Texto de ajuda: "Este token só permite cadastrar e consultar prospecções. Ele não acessa financeiro, usuários nem configurações."
- Mostre, abaixo da tabela, o endereço base e um exemplo `curl` (sem token real, use `SEU_TOKEN`) para o `POST /prospeccao/lote`.

## 2. Gaveta da empresa: bloco "Informado pelo agente"
`GET /companies/{id}` agora traz `intakes: [{ id, origin, campaign, diagnosis, opportunity, suggested_message, external_score, whatsapp, created_at }]` (e `instagram` na empresa). Quando houver, mostre um bloco **"Informado pelo agente (Muse)"** com a campanha, a data, o diagnóstico, a oportunidade e o score do agente (rótulo "Score do Muse", separado do score do LeadForge), e a **mensagem sugerida** em uma caixa editável com "Copiar" e "Abrir WhatsApp da empresa", ao lado da mensagem de abordagem do sistema. Selo fixo: "Texto do agente, não verificado pelo LeadForge". Mostre o Instagram como link se existir.

## 3. Radar
- Filtro "Origem" e "Campanha" (`origin`/`campaign` ainda **não** existem como filtro na API: se precisar, use apenas a busca por nome por enquanto e não invente parâmetros). Mostre na coluna Fonte o valor `source` ("muse").

## Entrega
- Teste contra a API real (back-end local com SQLite) em 375, 768, 1440 e 1920 px: criar token → copiar → usar em `curl` para enviar um lote → ver as empresas no Radar e o bloco "Informado pelo agente"; revogar e confirmar que o token deixa de funcionar. Sem rolagem horizontal, sem erros de console. `npm run build` sem erros, commit e **`git push`**.
