# LeadForge — Fase 9: proposta em um clique (máquina de captação)

A API já está no ar (`/api/v1`, Sanctum). Você só altera `frontend/`; **não altere o back-end**. Mesmos padrões visuais das telas existentes, pt-BR com acentos, estados de carregando/vazio/erro. Objetivo: do Radar até a proposta enviada no menor número de cliques possível, sem sair da tela.

## Endpoints novos

**`POST /companies/{id}/quick-proposal`** — body opcional `{ product_id?: number, send?: boolean }` (padrão: `send: true`, produto = melhor recomendação da empresa). Em uma chamada o servidor reaproveita ou cria a oportunidade, cria (ou reaproveita) a proposta com os itens do produto (implantação + mensalidade), envia e devolve:

```json
{
  "company_id": 12, "product": {"id": 5, "name": "BarberFlow"},
  "opportunity_id": 40, "proposal_id": 7, "proposal_number": "P-0007", "status": "sent",
  "one_time_cents": 0, "recurring_cents": 5900,
  "public_url": "https://leadforge.teatende.online/proposta/…",
  "referral_url": "https://barberflow.teatende.online/?ref=…",   // só para sistema parceiro
  "message": "Olá! Aqui é da … Preparei uma proposta …",          // mensagem COM o link da proposta (para quando já há interesse)
  "opening_message": "Olá, tudo bem? Falo com o responsável pela …", // PRIMEIRO CONTATO: sem link, termina em pergunta e oferece saída
  "opening_whatsapp_url": "https://wa.me/…?text=…",
  "whatsapp_url": "https://wa.me/5512999991111?text=…",          // null se a empresa não tem telefone válido
  "mailto_url": "mailto:…"                                       // null se não tem e-mail
}
```

Erros 422 com mensagem em português (`errors.company_id`, `errors.product_id`): empresa pediu para não ser contatada; sem produto disponível para o segmento; produto sem preço. **Mostre a mensagem do servidor** e, no caso de produto sem preço, um link para o catálogo. Clicar duas vezes **não duplica** nada (mesma oportunidade, mesma proposta). Exige as permissões `proposals.manage` e `crm.manage`; sem elas, esconda os botões.

**`POST /proposals/quick-batch`** — body `{ company_ids: number[] (1–25), product_id?: number }`. Resposta `{ created: [mesmo objeto acima…], skipped: [{company_id, name, reason}] }`.

## 1. Gaveta da empresa e cartões de recomendação
- Em **cada cartão de recomendação** (incluindo "Sistema pronto para oferecer"), o botão principal passa a ser **"Enviar proposta"** (envia para o produto daquele cartão). "Criar oportunidade" vira ação secundária.
- Cada recomendação já traz `approach.opening` e `approach.whatsapp_url` (primeiro contato, sem link). A gaveta já mostra essa mensagem editável com "Abrir WhatsApp da empresa" — **não remova**. O painel abaixo é o passo seguinte: ofereça no topo um seletor "Primeiro contato (sem link)" / "Com a proposta" que alterna entre `opening_message` e `message`.
- Ao concluir, abra um painel **"Proposta enviada"** com: número, valores (implantação e mensalidade, formatados em R$), o texto de `message` **editável** (textarea), e os botões **"Abrir WhatsApp"** (`whatsapp_url`, nova aba; se a mensagem foi editada, recompor o link com `https://wa.me/<mesmo número>?text=<texto editado>`), **"Copiar link da proposta"** (`public_url`), **"Copiar mensagem"** e **"Enviar por e-mail"** (`mailto_url`, só se existir). Se `whatsapp_url` for `null`, explique "Empresa sem WhatsApp válido. Copie a mensagem e envie por outro canal."
- Aviso fixo e discreto: "O envio é feito por você: o LeadForge não dispara mensagem sozinho."
- Ao reabrir uma recomendação cuja proposta já foi enviada, o botão mostra **"Reenviar / ver proposta"** (o servidor devolve a mesma proposta) com link para `/propostas/{proposal_id}`.

## 2. Radar: ação em lote
- Adicione checkbox por linha e "selecionar todas desta página" (máx. 25). Barra de ações flutuante com **"Enviar propostas (N)"**.
- Confirmação: "Serão criadas N oportunidades e N propostas com o melhor produto de cada empresa. As mensagens só saem quando você abrir cada WhatsApp." Ao confirmar, chame `quick-batch`.
- Resultado em modal: tabela com empresa, produto, valor, botão **"Abrir WhatsApp"** por linha (marque a linha como "enviada" depois do clique) e a lista `skipped` com o motivo ("Sem segmento", "Sem preço"… use o texto do servidor). Botão **"Copiar todas as mensagens"**.
- O atalho **"Prontas para abordar · 60+"** já existe: com ele ativo, "selecionar todas" + "Enviar propostas" é o fluxo principal da captação. Destaque isso com um texto de ajuda de uma linha.

## 3. Modal "Nova pesquisa"
- Depois que a pesquisa termina e os scores completam, mostre um banner no Radar: "Pesquisa concluída: N empresas prontas para abordar" com botão **"Ver prontas"** (aplica `min_score=60&complete=1&sort=score`) — isso é o "funil de captação" em um clique.

## 4. Hub TeAtende
O **Hub TeAtende** (WhatsApp + CRM + IA, R$ 99,90/mês, 7 dias grátis) é um sistema parceiro **universal**: aparece nas recomendações de qualquer segmento, depois do sistema específico do ramo (ex.: BarberFlow para barbearia). Nada especial no front além de: no cartão, mostrar "Teste grátis por 7 dias" quando `product.partner.landing_url` contiver `hub.teatende.online` (use `product.description`/`tagline` se vierem) e manter o selo "Sistema parceiro · comissão X%".

## Entrega
- Teste contra a API real (back-end local com SQLite) em 375, 768, 1440 e 1920 px: fluxo completo gaveta → "Enviar proposta" → painel → abrir `public_url` sem login → aceite; e o fluxo em lote com ao menos uma empresa pulada. Sem rolagem horizontal, sem erros de console. `npm run build` sem erros, commit e **`git push`** ao final. Não inclua alterações locais alheias a esta fase.
