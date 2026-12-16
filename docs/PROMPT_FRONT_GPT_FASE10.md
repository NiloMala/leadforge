# LeadForge — Fase 10: apresentação rastreável, "quem abriu" e mensagem com IA

A API já está no ar (`/api/v1`, Sanctum). Você só altera `frontend/`; **não altere o back-end**. Mesmos padrões visuais, pt-BR com acentos, estados de carregando/vazio/erro. Permissões: criar exige `crm.manage`; ver engajamento exige `companies.view`. Sem a permissão, esconda o botão.

## O que o servidor faz

**Apresentação (mini-landing personalizada, link rastreável).** Uma página pública `https://leadforge.teatende.online/apresentacao/{token}` com os benefícios do produto, "como funciona", preço de referência e botões (testar grátis, WhatsApp, demonstração). Ela mede, **sem cookies**, quantas vezes foi aberta, por quanto tempo ficou aberta, até onde o visitante rolou e cliques nos botões. Robôs de pré-visualização do WhatsApp não contam como visita. O próprio visitante pode salvar a página em PDF pelo botão da página. **Prefira enviar o link ao PDF**: o link mede o interesse, o PDF anexado não.

### Endpoints
- `POST /companies/{id}/showcases` — body `{ product_id?, sender_phone?, ai?: boolean }` (produto padrão = melhor recomendação; `sender_phone` = WhatsApp do vendedor, aparece no botão da página; `ai: true` pede um parágrafo de abertura personalizado, custa 1 crédito). Resposta 201:
  `{ id, url, title, intro, intro_source: "template"|"ai", product:{id,name}, message, whatsapp_url, note }` — `message` é o texto de segundo toque já com o link; `whatsapp_url` é `null` se a empresa não tem WhatsApp válido; `note` explica por que a IA não foi usada (ex.: sem créditos). Chamar de novo devolve o **mesmo** link.
- `POST /companies/{id}/ai-message` — body `{ goal: "opening"|"showcase"|"afterViewed"|"intro", product_id?, link? }` (`link` só pode ser uma URL do próprio LeadForge, ex.: a da apresentação). Resposta: `{ message, source: "ai"|"template", credits, note, ai_available, whatsapp_url }`. **Nunca falha por causa da IA**: sem chave, sem saldo ou resposta ruim, devolve o texto-padrão com `source: "template"` e `credits: 0`. Custa 1 crédito só quando `source === "ai"`.
- `GET /companies/{id}/engagement` — `{ data: [{ showcase_id, product, url, views_count, total_seconds, max_scroll, cta_clicks, first_viewed_at, last_viewed_at, hot, views:[{started_at,seconds,max_scroll,cta_clicked}] }] }`.
- `GET /engagement/hot?only_hot=1` — "quem abriu": `{ data: [{ …mesmos campos, company:{id,name,city}, followup_message, followup_whatsapp_url }] }`, mais recentes primeiro. `hot` = abriu 2 vezes ou mais, **ou** ficou 60 s ou mais, **ou** clicou em um botão.

## 1. Gaveta da empresa e cartões de recomendação
- No cartão de recomendação, ao lado de "Abrir WhatsApp da empresa", adicione **"Enviar apresentação"** → chama `POST …/showcases` e troca o texto da caixa de mensagem pelo `message` retornado (editável), com "Abrir WhatsApp", "Copiar link" e "Copiar mensagem". Fluxo sugerido, em uma linha de ajuda: *1) primeiro contato sem link → 2) apresentação (link) → 3) proposta*.
- Botão **"Melhorar com IA"** sobre a caixa de mensagem: chama `ai-message` com o `goal` correspondente à etapa e substitui o texto, mostrando um selo "Escrita com IA" quando `source === "ai"` ou "Modelo padrão" quando `template` (com a `note`, se houver). Mostre "1 crédito" ao lado do botão. Se `ai_available` for `false`, mostre o botão desabilitado com dica "IA ainda não ativada neste servidor".
- Campo (lembrado em `localStorage`) **"Seu WhatsApp para o botão da apresentação"** usado como `sender_phone`.
- Bloco **"Atividade do cliente"** na gaveta (`GET …/engagement`): para cada apresentação, "Abriu N vez(es) · M min SS s no total · rolou até P% · clicou em X botão(ões) · última visita há …", com selo **"Quente"** quando `hot`. Se nunca foi aberta, "Ainda não abriu". Formate segundos como "1 min 35 s".

## 2. Nova tela/painel "Quem abriu" (Prospecção)
- Item de menu **"Quem abriu"** (ou aba no Radar) listando `GET /engagement/hot` com filtro "Só quentes". Colunas: empresa, produto, aberturas, tempo total, rolagem, cliques, última visita. Ação principal por linha: **"Chamar no WhatsApp"** (`followup_whatsapp_url`, nova aba) com a mensagem `followup_message` editável antes de abrir. Atualização a cada 30 s enquanto a aba estiver visível.
- No dashboard, um cartão "Quentes agora: N" com link para essa tela.

## 3. Regras de UX
- Aviso discreto sob os botões: "O envio é feito por você. A apresentação mede tempo e cliques sem cookies; quem pedir para não receber mais contatos deve ser marcado como 'não contatar'."
- Não exiba o token cru em nenhum lugar além do link.

## Entrega
- Teste contra a API real (back-end local com SQLite) em 375, 768, 1440 e 1920 px: criar apresentação → abrir o link em outra aba por mais de 15 s → ver o tempo aparecer na gaveta e em "Quem abriu". Sem rolagem horizontal, sem erros de console. `npm run build` sem erros, commit e **`git push`**. Não inclua alterações locais alheias a esta fase.
