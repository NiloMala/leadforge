# LeadForge — Fase 7: Propostas, Pedidos e Relatórios (telas)

A API já está no ar (`/api/v1`, Sanctum como no resto do app). Você só cria as telas em `frontend/`; **não altere o back-end**. Siga os padrões de componentes e visual das telas existentes (CRM, Sites, Créditos), com acentos pt-BR, estados de carregando/vazio/erro e valores em reais (`cents/100`, `Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'})`). Todos os valores e totais vêm do servidor: **nunca calcule o total no navegador** (mostre uma prévia no editor, mas exiba o que a API devolve depois de salvar).

Permissões (já expostas por `me`): `proposals.view/manage`, `orders.view/manage`, `reports.view`. Sem a permissão, esconda o item de menu e trate 403 com "sem acesso".

## 1. Propostas (menu "Propostas")

Rotas: `GET/POST /workspaces/{ws}/proposals`, `GET/PATCH /proposals/{id}`, `POST /proposals/{id}/send`, `/revoke-link`, `/cancel`.

- **Lista** (`GET proposals?status=&q=&company_id=&page=`): número (`P-0001`), título, empresa, status (Rascunho, Enviada, Aceita, Recusada, Cancelada), implantação e mensalidade (`one_time_cents`, `recurring_cents`), validade. Filtro por status e busca.
- **Editor** (criar/editar): empresa (select de empresas), oportunidade opcional (do CRM, da mesma empresa), título, validade (`YYYY-MM-DD`, hoje ou depois), e `content`:
  - `items[]`: `name`, `description`, `kind` (`one_time` = implantação | `recurring` = mensalidade), `quantity` (1–999), `unit_price_cents`, `product_id` opcional (preencha nome/preço a partir do catálogo, editável);
  - `discount_cents` (não pode passar do total de itens únicos; 422 em `content.discount_cents`);
  - `scope`, `exclusions`, `delivery_days`, `revisions`, `support`, `payment_terms`, `terms`.
  - Prévia lateral com subtotal único, desconto, **implantação líquida** e **mensalidade**. Erros 422 por campo.
- **Detalhe**: dados + `versions[]` (a mais nova primeiro; versão com `locked_at` é imutável: mostre cadeado e abra só leitura) + `acceptance` (nome, e-mail, data, IP) + `order` (link para o pedido).
- **Ações**:
  - **Enviar** → `POST send` devolve `token` e `public_url` **uma única vez**: mostre modal com o link, botão Copiar e "Enviar por WhatsApp" (`https://wa.me/?text=`), avisando que o link não será exibido de novo (para outro link, é preciso revogar e reenviar). Depois de enviada, a oportunidade vai para "Proposta enviada" sozinha.
  - **Editar após enviar** cria a versão seguinte e revoga o link anterior: avise antes de confirmar ("o link atual deixará de funcionar").
  - **Revogar link**, **Cancelar proposta** (com confirmação). Aceita e cancelada não editam (a API responde 422: mostre a mensagem).

## 2. Página pública da proposta (rota `/proposta/:token`, **sem login**, fora do layout do painel)

`GET /api/v1/public/proposals/{token}` (404 = "Link inválido ou expirado", sem mais detalhes).
```json
{ "number":"P-0001","title":"…","status":"sent|accepted|declined|expired|canceled","company_name":"…","seller_name":"…",
  "valid_until":"2026-12-24","version":1,"content":{ "items":[{"name":"","description":"","kind":"one_time","quantity":1,"unit_price_cents":0,"line_total_cents":0}],
  "discount_cents":0,"scope":"","exclusions":"","delivery_days":15,"revisions":3,"support":"","payment_terms":"","terms":"" },
  "one_time_cents":140000,"recurring_cents":10000,"discount_cents":10000,"can_respond":true,"notice":"…" }
```
- Página limpa, responsiva (375 a 1920 px), `noindex`, sem menus do painel. Mostre vendedor (`seller_name`), validade, itens agrupados em "Implantação" e "Mensalidade", desconto, totais, escopo, o que não está incluso, prazo, revisões, suporte, condições de pagamento e termos.
- Se `can_respond`: botões **Aceitar proposta** e **Recusar**. Aceitar → `POST …/accept` com `{ name (≥3), email, agree: true }` e um checkbox obrigatório "Li e concordo com a proposta". Exiba sempre o `notice` (aceite simples, não é assinatura qualificada). Recusar → `POST …/decline` `{ reason? }`.
- Estados: `accepted` ("Proposta aceita em {data}. {seller_name} entrará em contato"), `declined`, `expired`/`canceled` ("esta proposta não está mais disponível"; sem botões). 422 → mostre a mensagem da API. Limite de 30 requisições/min (429): peça para tentar de novo.
- Não guarde nem registre o token em logs, analytics ou `localStorage`.

## 3. Pedidos e onboarding (menu "Pedidos")

Rotas: `GET /orders?status=&payment_status=&company_id=`, `GET /orders/{id}`, `POST /orders/{id}/payment` `{reference?}`, `POST /orders/{id}/checklist/{key}` `{done}`, `POST /orders/{id}/cancel` `{reason}`, `POST /orders/{id}/refund`.

- **Lista**: número (`O-0001`), empresa, status (Aguardando pagamento, Em onboarding, Concluído, Cancelado), pagamento (Pendente, Pago, Reembolso pendente, Reembolsado), valores.
- **Detalhe**: resumo, link para a proposta, **checklist** de 10 itens (`checklist[]` com `key`, `label`, `done`, `done_at`) com barra de progresso. O item `pagamento` não é editável à mão: ele fecha em **Confirmar pagamento** (campo opcional "referência", ex.: PIX). O pedido vira Concluído sozinho quando tudo está feito e pago; desmarcar um item reabre.
- **Cancelar** (motivo obrigatório, ≥3 caracteres). Se estava pago, vira "Reembolso pendente" e aparece o botão **Registrar reembolso** (fluxo próprio; 422 se não houver reembolso pendente).
- Botões de escrita só com `orders.manage`; com `orders.view` a tela é só leitura.

## 4. Relatórios (menu "Relatórios", `reports.view`)

- `GET /reports/revenue?from=&to=` → `mrr_cents`, `active_recurring_orders`, `one_time_paid_in_period_cents`, `awaiting_payment_cents`, `orders_in_period`, `orders_by_status{}`, `refund_due_count`, `source:"customer_contracts"`. Rotule "Receita de contratos com clientes" e **não** misture com a assinatura da plataforma. MRR = só pedidos pagos e ativos.
- `GET /reports/proposals?from=&to=` → `sent`, `accepted`, `declined`, `pending`, `acceptance_rate` (pode ser `null` = mostre "—", nunca 0%), `avg_days_to_accept` (pode ser `null`), `by_status{}`.
- Seletor de período (padrão: últimos 30 dias, `YYYY-MM-DD`), cartões e um gráfico simples. Explique o denominador: "taxa sobre as propostas enviadas no período".

## 5. Integração com telas existentes
- Na oportunidade do CRM: botão **Criar proposta** (já com empresa e oportunidade) e lista das propostas dela (`GET proposals?opportunity_id=`).

## Entrega
- Teste em 375, 768, 1440 e 1920 px (sem rolagem horizontal, sem erros de console), `npm run build` sem erros, commit e **`git push`** ao final (a entrega da fase 5 ficou só local da primeira vez). Não inclua no commit as alterações locais alheias a esta fase.
