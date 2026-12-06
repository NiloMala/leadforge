# LeadForge — Fase 3: Fábrica de Sites (templates premium + telas)

Você já entregou as fases 1 e 2 (`frontend/`; ver `docs/PROMPT_FRONT_GPT.md` e `docs/PROMPT_FRONT_GPT_FASE2.md`, que continuam valendo: stack, tokens, convenções da API, snake_case, erros). **O back-end da Fábrica de Sites já está pronto e testado** (Laravel, pasta raiz). Esta fase tem **duas entregas**:

- **A. Templates de site de alta qualidade** (HTML/CSS em arquivos Blade). **Esta é a parte mais importante: o site é o produto que o cliente final vê. Precisa parecer um site profissional feito sob medida, não um modelo genérico.**
- **B. Telas da Fábrica de Sites** no SPA React (`frontend/`).

## Como a fábrica funciona (contexto)

1. O usuário escolhe empresas do radar (ou uma só) → a API gera **um site rascunho por empresa**, preenchendo o template com os **dados reais** dela (nome, cidade, telefone, nota…) e um subdomínio automático (`barbearia-do-ze.teatende.online`).
2. O usuário revisa (pré-visualização), edita textos, **publica**.
3. O sistema compõe uma **mensagem de abordagem** com o link do site e um botão **WhatsApp** (`wa.me`); o envio é manual (a pessoa clica e envia).
4. O site conta visitas (humanas) e tem um link **"Não quero receber contato"** (descadastro, LGPD).

Referência de produto (comparativo): a Valy faz "busca por ramo e cidade → site em 1 minuto no template premium do ramo → até 10 sites de uma vez → script pronto para cada negócio → CRM com cada contato e etapa". Queremos esse nível de acabamento.

---

## A. Templates de site (entrega principal)

### Onde ficam
Arquivos Blade em `resources/views/sites/templates/{chave}.blade.php`. Hoje existe só `default.blade.php` (um modelo funcional e simples, **use-o como ponto de partida e exemplo do contrato**). Chaves a entregar, uma por vertical (o nome do arquivo é a chave):

| Chave | Para quem | Direção visual |
|---|---|---|
| `barbearia` | barbearias | escuro, dourado/âmbar, tipografia forte, ar "tradicional moderno" |
| `saude` | odontologia e clínicas | claro, limpo, verde-água/azul, transmite confiança e acolhimento |
| `restaurante` | restaurantes e lanchonetes | quente, apetitoso, tons terrosos, foco em cardápio/pedido |
| `negocio-local` | comércio, serviços, escola, imobiliária | versátil, azul/neutro, profissional |

Se uma chave não tiver arquivo, o sistema usa `default.blade.php`. Você pode criar mais chaves (ex.: `escola`, `imobiliaria`); para elas aparecerem na API, adicione-as em `app/Sites/TemplateRegistry.php` (`all()`: nome, descrição, `segments`, `palette`). **Não altere mais nada do back-end.**

### Variáveis disponíveis na view
```
$site            // Site: ->subdomain, ->sender_name, ->url
$c               // array de conteúdo (abaixo)
$palette         // ['bg','ink','accent','accent_ink','soft'] (cores do template)
$preview         // bool: true na pré-visualização interna
$optOutUrl       // URL do descadastro (OBRIGATÓRIO manter o link no rodapé)
$senderWhatsapp  // string|null — WhatsApp de quem criou a proposta (somente dígitos, com 55)
$companyName     // string
```
`$c` (todas as chaves podem vir `null`/ausentes — **trate todo caso**):
```
name, segment_label, tagline, about, address, neighborhood, city, state, phone, email,
whatsapp          // dígitos com 55, ou null → sem WhatsApp, esconda os botões dele
rating            // float|null — só existe se a empresa tem nota REAL
review_count      // int|null
cta_label         // texto do botão principal
services          // lista de {title, description}, 1 a 8 itens (editável pelo usuário)
```

### Regras obrigatórias
- **Honestidade:** nunca invente avaliações, depoimentos, fotos de clientes, preços, horários, prêmios, números ("+500 clientes"), nem selos. Só mostre nota/avaliações se `rating` existir. O que não existe em `$c` simplesmente não aparece (sem caixas vazias — verifique com `--minimal`).
- **Faixa superior** "Proposta de site criada por {sender_name} para {empresa}. Não é o site oficial da empresa." e o **link "Não quero receber contato"** no rodapé: **mantenha ambos**, discretos mas visíveis. Na pré-visualização (`$preview`), a faixa diz que é pré-visualização.
- **Zero JavaScript.** O site é servido com CSP `default-src 'none'; style-src 'unsafe-inline'; img-src data: https:; font-src https: data:`. Portanto: CSS **inline** num `<style>` (sem `<link>` externo, sem `@import`), **sem `<script>`**, sem iframes, sem formulários (exceto o do descadastro, que já tem página própria). Menu mobile, FAQ e sanfonas só com CSS (`:target`, `<details>`, checkbox hack).
- **Imagens:** não há fotos da empresa. Use **SVG inline**, gradientes, padrões geométricos, ícones inline e ilustrações vetoriais temáticas para dar vida (ex.: tesoura/navalha na barbearia, dente/coração na saúde). **Não** use imagens de bancos externos nem hotlink. Fontes: pilha de sistema, ou `@font-face` com `data:` apenas se pequeno; nada de Google Fonts (CSP).
- **Escape sempre** (`{{ }}`, nunca `{!! !!}` com dados de `$c`). Links externos só `https://wa.me/...` (montar com `$c['whatsapp']`) e mapa (`https://www.google.com/maps/search/?api=1&query=`, veja o `default`).
- **Português do Brasil com acentuação correta.**
- **Qualidade visual exigida:** hierarquia tipográfica forte, hero com impacto, seções bem ritmadas (serviços, sobre, diferenciais genéricos e verdadeiros, contato/localização, CTA final), botão flutuante de WhatsApp, responsivo (**teste 375 px e 1440 px**), contraste WCAG AA, `prefers-reduced-motion`, `<title>`/`meta description` (o site é `noindex`, não mexa), HTML semântico. Texto de apoio genérico por vertical deve ser verdadeiro para qualquer empresa do ramo, sem promessas específicas (ex.: "agende pelo WhatsApp" é ok; "aberto 24h" não).
- Peso: página única, abaixo de ~60 kB.

### Como iterar (sem banco, sem servidor)
```
php artisan sites:sample barbearia            # gera storage/app/site-samples/barbearia.html (dados fictícios completos)
php artisan sites:sample barbearia --minimal  # empresa só com nome (sem telefone, nota, endereço): nada pode quebrar nem ficar vazio
php artisan sites:sample                      # todos os templates
```
Abra o HTML no navegador, tire screenshots (375 e 1440) e compare com a referência de qualidade. Rode `php artisan test` (o teste `SiteFactoryTest` renderiza o template real; não pode quebrar). Entregue também screenshots de cada template (completo e `--minimal`, desktop e mobile).

---

## B. Telas da Fábrica de Sites (React)

Novo item de menu **Sites** (ícone e cor coerentes com `src/lib/modules.ts`; motor "Produção") em `/:slug/sites`, visível com a permissão `sites.view` (as ações de criar/publicar exigem `sites.manage`; esconda/desabilite o que o usuário não pode). Mantenha o mesmo padrão visual do dashboard (tokens, cards, badges, estados de carregamento/vazio/erro, toasts, foco visível, mobile 375 px).

### Telas
1. **Lista de sites** (`/:slug/sites`): cards ou tabela com empresa, endereço (`subdomain`), template, status (`draft` Rascunho / `published` No ar / `unpublished` Fora do ar), visitas (`views_count`) e última visita (`last_viewed_at`). Filtros por status e busca. Estado vazio com chamada para "Gerar sites".
2. **Gerar sites**: escolher empresas (do radar, com busca/filtro; **seleção múltipla de até 10**) → escolher template (ou "automático por segmento", que é o padrão do back-end) → informar "seu nome" e "seu WhatsApp" (viram `sender_name`/`sender_phone`, pré-preenchidos com o último usado) → `POST /sites/bulk`. Mostre o resultado: criados (com link para abrir) e **ignorados com o motivo** em português (`already_has_site` "já tem site", `do_not_contact` "pediu para não ser contatada", `not_found`). Também deve haver "Gerar site" direto na página da empresa (`POST /sites`).
3. **Detalhe do site** (`/:slug/sites/:id`):
   - **Pré-visualização** num `<iframe src={preview_url}>` com alternância desktop/celular (largura 1280 / 390), e botão "Abrir em nova aba". O iframe é permitido pelo CSP do site (`frame-ancestors` inclui o painel).
   - **Editar**: slogan (`tagline`), sobre (`about`), texto do botão (`cta_label`), endereço, lista de serviços (adicionar/remover/reordenar, máx. 8), template, seu nome/WhatsApp, endereço do site (só editável quando não está no ar). Botão "Restaurar textos originais" (`/regenerate`, com confirmação, pois sobrescreve edições).
   - **Publicar / Despublicar / Remover** com confirmação; mostre a URL pública (`url`) com botão copiar. Remover mantém o endereço reservado (diga isso).
   - **Mensagem de abordagem**: escolher variante (`direct` "Direta", `curious` "Curiosa", `short` "Curta") → `POST /sites/{id}/messages` → mostrar o texto (editável só localmente, o botão usa o texto composto) com **botão "Abrir no WhatsApp"** (`wa_url`, nova aba) e "Copiar texto". Após o usuário abrir, ofereça **"Marcar como enviada"** (`POST .../messages/{id}/sent`). Histórico das mensagens (variante, status, data). Se a API recusar (422), mostre a mensagem do campo (`site` = publique antes; `company` = empresa sem WhatsApp válido; `company_id` = pediu para não ser contatada).
   - **Visitas**: `views_count`, primeira e última visita, com texto claro de que bots/prévias de WhatsApp não contam.
4. **Empresa**: na página/detalhe da empresa, ação **"Marcar como não contatar"** (`POST /companies/{id}/opt-out`, confirmação; efeito: tira os sites do ar e bloqueia novas mensagens) e badge "Não contatar" quando `do_not_contact`.

### Endpoints (`/api/v1/workspaces/{slug}/...`, Bearer, snake_case, listas `{data,links,meta}`)
| Método | Caminho | Notas |
|---|---|---|
| GET | `site-templates` | `{data:[{key,name,description,segments,palette:{bg,ink,accent,accent_ink,soft}}]}` |
| GET | `sites?status=&company_id=&q=&per_page=&page=` | por padrão não lista `removed`; cada item tem `company:{id,name,segment,city,phone}` |
| POST | `sites` | `{company_id, template_key?, subdomain?, sender_name?, sender_phone?}` → 201 |
| POST | `sites/bulk` | `{company_ids:[≤10], template_key?, sender_name?, sender_phone?}` → `{created:[Site], skipped:[{company_id,reason}]}` (201 se criou algum, senão 200) |
| GET | `sites/{id}` | inclui `company` e `messages` |
| PATCH | `sites/{id}` | `{template_key?, subdomain?, sender_name?, sender_phone?, content?:{tagline,about,cta_label,address,services:[{title,description}]}}`; `409` ao trocar `subdomain` com o site no ar; HTML é removido |
| POST | `sites/{id}/regenerate`, `/publish`, `/unpublish` | devolvem o site |
| DELETE | `sites/{id}` | 204 |
| GET | `sites/{id}/messages` | `{data:[...]}` |
| POST | `sites/{id}/messages` | `{variant: direct\|curious\|short}` → 201 `{id,variant,body,wa_url,status,...}` |
| POST | `sites/{id}/messages/{messageId}/sent` | marca como enviada |
| POST | `companies/{id}/opt-out` | devolve a empresa com `do_not_contact:true` |

Objeto **Site**: `id, company_id, template_key, subdomain, status, content{...}, sender_name, sender_phone, published_at, unpublished_at, views_count, first_viewed_at, last_viewed_at, url, preview_url, created_at, updated_at`. Erros como na fase 1 (422 com `errors` por campo, 404, 403).

> A **empresa** (`GET companies/{id}`) passa a ter `do_not_contact` (bool) e `do_not_contact_at`.

### Regras de conteúdo (como nas fases anteriores)
Nada de números, preços, comissões ou funcionalidades inventadas. Não existe ainda: envio automático, domínio próprio do cliente, IA para gerar texto, cobrança. Se mostrar algo futuro, rotule **"em breve"**. Texto em pt-BR, com acentos.

## Critérios de aceite
1. `php artisan test` passa; `npm run build` e `python tests/smoke.py` passam (inclua o smoke da nova rota, com axe).
2. Cada template: screenshots 375/1440, completo e `--minimal`, sem texto vazio, sem JS, sem recurso externo, link de descadastro presente.
3. Fluxo ponta a ponta no navegador: gerar 3 sites em lote → abrir pré-visualização → editar → publicar → compor mensagem → abrir `wa_url` → marcar enviada → ver visita contada.
4. Compare os templates com referências de sites profissionais do ramo; **se parecer genérico, refaça**.

---

## C. Ajustes após testes em produção (PRIORIDADE — não perder)

Publiquei em produção, a partir do último commit, correções pequenas em `RadarPage.tsx`, `lib/types.ts` e `style.css`. **Seu working copy ainda não as tem: ao entregar, incorpore-as (não sobrescreva).** Resumo do que mudou, para você reaplicar sobre a sua versão:

1. **Fontes não pode estourar o card** (`style.css`: `.drawer{overflow-x:hidden}.drawer p,.drawer div,.drawer small,.drawer span{overflow-wrap:anywhere}`) e não mostrar JSON cru: exibir `Google Maps (SerpApi)` / `Demonstração` + `license.name`.
2. **Editar contato:** rótulos em português (Categoria, Site, Telefone, E-mail), nunca as chaves `category/website/...`.
3. **WhatsApp** (a API agora devolve em toda empresa `phone_kind: 'mobile'|'landline'|'unknown'` e `whatsapp_likely: boolean`; só `mobile` é "provável WhatsApp", **não é confirmação**):
   - tabela do radar: badge **WhatsApp** quando `whatsapp_likely`;
   - detalhe da empresa: ao lado do telefone, badge "Celular · provável WhatsApp" ou "Fixo · sem WhatsApp provável";
   - filtro do radar **WhatsApp → Só celulares** (`GET /companies?whatsapp=1`);
   - modal de nova pesquisa: campo **WhatsApp** (padrão "Só celulares") enviando `has_whatsapp: true|false|omitido` em `/searches` e `/searches/estimate`; e padrão "Sem site informado".
4. **Gerar mensagem:** se a empresa não tem celular, `POST /sites/{id}/messages` devolve 422 com `errors.company` explicando (fixo ou sem telefone). Mostre essa mensagem e sugira ligar/e-mail. O site de empresas com fixo não mostra botão de WhatsApp.
5. **Ainda a fazer (seu):** seletor **Fonte** no modal de nova pesquisa. A API aceita `provider` (`serpapi_maps` = Google Maps real, consome a cota da conta; `demo` = fictício). Padrão do servidor hoje: `serpapi_maps`. Avise na tela que a fonte real consome cota/créditos.
6. **Categoria:** o campo aceita o segmento (qualquer caixa) **ou texto livre** ("pet shop"); texto livre não vira segmento. Troque o input por uma lista com os segmentos conhecidos + opção "Outro (digitar)".
