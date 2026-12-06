# LeadForge — Fase 6: telas do Programa de Parceiros (comissões)

A API já está no ar (`/api/v1`, autenticação Sanctum como no resto do app). Você só cria as telas em `frontend/`; **não altere o back-end**. Siga os padrões visuais e de componentes das telas existentes (Radar, Sites, Créditos), com acentos pt-BR.

## 1. Tela do assinante: "Parceiros" (item de menu, só quem tem a permissão `partners.view`: papéis owner e sales_manager; use `me`/permissões que o app já expõe; senão trate 403 com estado "sem acesso")

### `GET /workspaces/{ws}/partners/products`
```json
{ "referral_code": "K7M2QW9P",
  "data": [ { "id": 1, "name": "BarberFlow", "slug": "barberflow", "tagline": "…", "description": "…",
              "segments": ["barbearia"], "demo_url": "https://…|null", "price_cents": 5900,
              "commission_percent": 20, "referral_url": "https://barberflow.teatende.online/?ref=K7M2QW9P" } ] }
```
- Cabeçalho com o **código de indicação** do workspace e botão "Copiar".
- Cartões dos produtos: nome, tagline, segmentos (rótulos acentuados), "a partir de R$ x/mês" (se `price_cents`), "Comissão de X%", botões **Copiar link de indicação**, **Ver demonstração** (se `demo_url`) e **Enviar por WhatsApp** (abre `https://wa.me/?text=` com o link, texto editável simples). Estado vazio: "Nenhum produto parceiro disponível ainda."
- Aviso fixo e honesto: "A comissão é calculada sobre o pagamento liquidado do cliente indicado e confirmada manualmente pela LeadForge. Estornos e reembolsos reduzem a comissão."

### `GET /workspaces/{ws}/partners/statement?status=&page=`
```json
{ "summary": { "pending": {"count":1,"commission_cents":1198}, "approved": {…}, "paid": {…}, "reversed": {…} },
  "to_receive_cents": 1198,
  "conversions": { "data": [ { "id": 1, "customer_name": "…", "payment_cents": 5990, "commission_percent": 20,
      "commission_cents": 1198, "status": "pending|approved|paid|reversed", "paid_on": "2026-12-07",
      "approved_at": null, "payout_at": null, "reversed_at": null, "reversal_reason": null,
      "product": {"id":1,"name":"BarberFlow","slug":"barberflow"} } ], "links": {…}, "meta": {…} } }
```
- Cartões de resumo: A receber (`to_receive_cents` = pendente + aprovada), Pagas, Estornadas; filtro por status; tabela paginada com selo de status (Pendente, Aprovada, Paga, Estornada), mostrando o motivo do estorno. Valores em reais (`cents/100`, `Intl.NumberFormat('pt-BR')`).

## 2. Telas de superadmin (somente quando `me.user.is_superadmin`; o app já tem a área admin para referência)
- **Produtos parceiros** — `GET/POST /admin/partner-products`, `PATCH /admin/partner-products/{id}`. Campos: `name`, `slug` (opcional; só na criação), `tagline`, `description`, `segments[]` (lista de segmentos do app), `landing_url` (https obrigatório), `demo_url` (https), `price_cents`, `commission_percent` (0–100), `active`. Erros 422 por campo.
- **Comissões** — `GET /admin/referral-conversions?status=&workspace_id=&page=` (cada item traz `workspace_name`, `workspace_id`) e **registrar conversão** `POST /admin/referral-conversions` com `referral_code`, `partner_product_id`, `customer_name`, `payment_cents` (digitar em reais e converter), `paid_on` (data, não futura), `external_ref` (opcional; evita duplicidade: resposta 200 com o registro existente em vez de 201). Ações por linha com confirmação: `POST /admin/referral-conversions/{id}/transition` com `{"action":"approve"|"pay"|"reverse","reason":"…"}` (`reason` obrigatório no estorno). Mostre só as ações válidas: pendente→Aprovar; aprovada→Marcar como paga; qualquer não estornada→Estornar.

## 3. Critérios de aceite
`npm run build` e `python tests/smoke.py` passam; 375 e 1440 px sem rolagem horizontal; foco visível; sem dados inventados (tudo vem da API; estados vazios honestos); não toque em arquivos fora de `frontend/`.
