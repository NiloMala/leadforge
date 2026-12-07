# LeadForge — Fase 5: padrão PREMIUM dos sites (com fotos) e ajustes em todos os modelos

> **ADENDO (leia antes de continuar):** `docs/PROMPT_FRONT_GPT_FASE5_ADENDO.md` — o dono definiu o site do concorrente como régua de qualidade; a CSP agora permite vídeo próprio e mapa do Google; prioridade passa a ser o modelo `salao-beleza`.


Leia antes: `docs/PROMPT_FRONT_GPT_FASE3.md` (seção A: variáveis da view, honestidade, escape, acentos, `php artisan sites:sample`). Esta fase **substitui** duas regras das fases 3 e 4:

- ~~"Sem fotos"~~ → **fotos reais são obrigatórias** (hero + galeria). O dono do negócio avaliou os modelos sem foto como "nível de qualidade muito baixo".
- ~~"Nenhum recurso externo / CSP `img-src data: https:`"~~ → imagens e fontes agora são **arquivos próprios em `public/site-assets/`**, servidos no mesmo host do site. CSP atual: `default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data: https:`. **Continua proibido JavaScript e qualquer recurso de terceiros em tempo de execução** (nada de CDN, Google Fonts, iframes).

O back-end não muda. Você só mexe em `resources/views/sites/templates/*.blade.php` e em `public/site-assets/`.

## 1. Referência: o piloto da barbearia (já feito por mim e aprovado como direção)
Abra `resources/views/sites/templates/barbearia.blade.php` e o site no ar https://navalha-de-ouro.teatende.online. O que ele estabelece e **todos os modelos devem seguir**:

1. **Foto grande no hero** (full-bleed, com gradiente para o texto), galeria/mosaico, foto ao lado de "serviços" e de "sobre". Imagens sempre rotuladas: "Imagem ilustrativa, sem relação com a equipe ou o espaço de {empresa}". Nunca insinue que a foto é da empresa.
2. **Tipografia própria e auto-hospedada**: serifa de títulos (Fraunces) + Inter no corpo, arquivos `woff2` em `public/site-assets/fonts/` (já existem `inter-latin-wght-normal`, `fraunces-latin-wght-normal`, `fraunces-latin-wght-italic`). Para outros ramos, baixe de `https://cdn.jsdelivr.net/npm/@fontsource-variable/<fonte>/files/<fonte>-latin-wght-normal.woff2` (licença OFL), **só o subset `latin`**, e referencie por `@font-face` com caminho `/site-assets/fonts/...` e `font-display:swap`. Escolha famílias diferentes por ramo (ex.: academia condensada, advocacia serifa clássica, pet arredondada).
3. **Seções com função comercial**: hero, serviços (layout diferente por ramo), "como agendar/pedir/orçar" em passos genéricos e verdadeiros, sobre, contato. Textos que **não afirmem nada específico** da empresa.
4. Fotos em **webp**, hero ≤ ~80 kB (1600 px), demais ≤ ~60 kB (1200 px), `width`/`height` no `<img>`, `loading="lazy"` abaixo da dobra, `alt` descritivo e com "(imagem ilustrativa)". Pasta por modelo: `public/site-assets/{chave}/`.
5. Mantém: faixa "Proposta de site criada por…", link de descadastro `{{ $optOutUrl }}`, botão flutuante de WhatsApp só com `$c['whatsapp']`, dados ausentes não deixam bloco vazio (testar `--minimal`).

### Fotos: de onde tirar
- Use **somente** fontes de licença livre para uso comercial sem atribuição obrigatória: **Pexels** (preferencial) ou Unsplash. Baixe o arquivo (`https://images.pexels.com/photos/{id}/pexels-photo-{id}.jpeg?auto=compress&cs=tinysrgb&w=1400`), converta para webp e guarde no repositório. **Não hotlinkar.**
- Registre cada foto em `docs/site-assets-creditos.md` (modelo, arquivo, fonte, id, autor). As da barbearia: Pexels 3998397, 3998417, 7518732, 3998421, 10024234; o hero da barbearia (`hero.webp`) é material do próprio dono do LeadForge.
- Escolha fotos **sem rosto reconhecível em destaque quando possível, sem marcas/logotipos legíveis e sem texto**. Nada de foto que sugira resultado clínico (antes/depois), cura, emagrecimento, etc. Para saúde/advocacia, prefira ambientes, mãos, objetos, fachadas neutras.
- Hero deve ter **área calma para o texto** (como o interior da barbearia, que tem parede escura à esquerda).

## 2. Ajustes que o dono apontou no piloto (aplicar em TODOS os modelos, inclusive barbearia)
Ele abriu o site em um monitor **ultralargo (3420×1340)** e disse: "imagem mais para um lado, passando só com parte, não completa; banner rotativo; ícone genérico; ainda falta coisa para ficar 100%". Tradução em tarefas:

1. **Largura: testar 375, 768, 1280, 1440, 1920, 2560 e 3440 px.** Hoje o conteúdo tem `max-width` 1200 mas a foto do hero é `object-fit:cover` na tela inteira: em tela larga a foto é cortada pelas laterais, o assunto vai para a direita e sobra um bloco preto vazio à esquerda. Corrija assim: o hero tem um **contêiner com `max-width` (~1680 px) centralizado**, com a foto dentro dele (cantos arredondados ou borda sutil) e o fundo da página combinando com a borda da foto (sem corte seco). O **assunto principal da foto precisa aparecer inteiro** (cadeiras, produto, fachada) em qualquer largura; ajuste `object-position` por imagem e use `aspect-ratio`/`min-height` coerentes, não só `vh`.
2. **Imagens inteiras e bem enquadradas** nas demais seções: nada cortado de forma estranha (rosto/objeto principal pela metade). Use `object-position` conforme a foto e proporções fixas (`4/5`, `3/2`, `16/10`).
3. **Faixa rotativa (marquee)**: ela corta palavras nas bordas e dá aparência de "banner de promoção". Troque por uma destas: (a) faixa **estática** com os serviços em chips, centralizada, ou (b) marquee **lento** com máscara de fade nas pontas (`mask-image`), pausa em `:hover`/`:focus-within`, sem palavra cortada no carregamento e desligado com `prefers-reduced-motion`. Prefira (a) em ramos sérios (saúde, advocacia, escola) e use (b) só onde fizer sentido visual (academia, barbearia).
4. **Ícones genéricos**: o "logo" de uma letra num quadrado e os ícones de linha padrão (pin, telefone, e-mail) estão com cara de template. Crie **uma marca simples em SVG própria do ramo** (ex.: navalha/tesoura, dente, patinha, haltere, chave inglesa, balança, livro, casa) ao lado do nome, e um **conjunto de ícones consistente** (mesma espessura e cantos) desenhado para o ramo, incluindo o ícone do WhatsApp oficial em SVG. Nada de emoji.
5. **Falta de acabamento ("100%")**: passe uma revisão de polimento em cada modelo: (a) hierarquia: um título de seção forte, subtítulo curto, sem parágrafos longos; (b) respiro vertical consistente; (c) cartões com profundidade sutil (sombra/borda/gradiente) e `:hover`/`:focus-visible` evidentes; (d) botões com estados, `min-height:48px` no mobile; (e) animação **só CSS** discreta (ex.: `@keyframes` de fade/slide na entrada do hero, hover nos cartões), sempre com `prefers-reduced-motion`; (f) telefone formatado `(DD) 9XXXX-XXXX` quando só houver dígitos (função `Normalize`/helper no Blade, sem mexer no back-end); (g) rodapé completo (nome, endereço/cidade quando houver, link "Voltar ao topo", descadastro); (h) `<title>`/meta description corretos e `lang="pt-BR"`.
6. **Seções a mais** (verdadeiras e genéricas) conforme o ramo, p.ex.: perguntas frequentes (FAQ com `<details>`, sem promessa nem preço), "Como chegar" (link do mapa), "Por que escolher" com 3–4 itens **que não afirmem fatos da empresa** (ex.: "Atendimento com hora marcada" só se for instrução ao visitante, não promessa), faixa de CTA final.

## 3. Escopo por modelo (nesta ordem)
1. Refinar `barbearia` conforme a seção 2 (referência viva).
2. Reescrever no mesmo padrão: `saude`, `restaurante`, `negocio-local`.
3. Criar os 7 novos: `salao-beleza`, `pet-shop`, `academia`, `oficina`, `advocacia`, `escola`, `imobiliaria` (tabela de direção visual em `docs/PROMPT_FRONT_GPT_FASE4.md`, **ignorando** "sem fotos"). Cada um com **estrutura de hero e seção de serviços diferentes** dos outros: se dois parecerem o mesmo site com cores trocadas, refaça.
4. `default.blade.php` precisa ficar no mesmo nível (é o fallback).
Regras de conteúdo regulado da fase 4 continuam valendo (nada de cura, resultado, prazo, "melhor da cidade", garantia, preço, desconto, "24h").

## 4. Como testar
- `php artisan sites:sample {chave} --out=public/_s` e `--minimal --out=public/_m` (apague as pastas depois); abra via `php artisan serve` em `http://127.0.0.1:8000/_s/{chave}.html`. Dá para ver as imagens porque `public/` é servido.
- Capturas em **375, 1440, 1920 e 3440** nos estados: completo, mínimo, só fixo (sem `whatsapp`), 8 serviços de título longo. Salve em `docs/site-template-screenshots/`.
- Rolar a página inteira antes de capturar (imagens `lazy`).
- Critérios de aceite: sem rolagem horizontal em nenhuma largura; assunto da foto do hero inteiro em 1440, 1920 e 3440; peso total da página ≤ ~700 kB com imagens; contraste AA; nenhum erro de console (exceto scripts injetados pelo Cloudflare em produção); `php artisan test` passa.

## 5. Entrega
Faça commit **somente** em `resources/views/sites/templates/`, `public/site-assets/`, `docs/site-assets-creditos.md` e `docs/site-template-screenshots/`. Não altere `.htaccess`, controllers, `TemplateRegistry`, `ContentBuilder` nem testes. Se precisar de uma variável nova na view (ex.: texto de apoio por ramo), **peça no relatório** em vez de alterar o back-end. No relatório, liste por modelo: fotos usadas (id/fonte), fontes usadas, peso da página e prints.
