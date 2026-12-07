# LeadForge — Fase 5: CORREÇÕES após revisão (commit 8338576)

Revisei sua entrega (já publicada em https://navalha-de-ouro.teatende.online). Ficou **muito melhor**: o `salao-beleza` está no nível pedido, o hero em contêiner resolveu a tela ultralarga, pesos e testes OK. Mas há defeitos que impedem aprovar os demais. **Corrija tudo abaixo**, regenere as capturas e mantenha as regras de `PROMPT_FRONT_GPT_FASE5.md` e do `ADENDO`. Escopo de arquivos igual: só `resources/views/sites/templates/`, `public/site-assets/`, `docs/site-assets-creditos.md`, `docs/site-template-screenshots/` e testes de renderização em `frontend/tests/`. **Faça `git push` ao final** (o commit anterior ficou só local).

## 1. Vídeo/foto com o assunto errado (prioridade máxima)
O hero é a primeira coisa que o dono vê; se o assunto não combina com o ramo, o site perde a venda. Casos reais encontrados:
| Modelo | O que aparece hoje | Exigência |
|---|---|---|
| `barbearia` | planta pendurada e prateleira de madeira (sem barbeiro, sem cadeira) | cadeiras de barbeiro / barbeiro trabalhando / navalha e espelho. **Fallback aprovado:** hero estático com `public/site-assets/barbearia/hero.webp` (interior com 3 cadeiras, já existente no repositório) |
| `pet-shop` | cabelo de uma mulher | **um animal visível** (cão/gato em banho e tosa, consulta, petisco) |
| `saude` | objeto metálico borrado e indecifrável | ambiente de consultório/clínica nítido, mãos com luvas, sala de espera; nada borrado |
| `oficina` | carro com texto legível ("pipl.ua") e aparência de viatura | mecânico/ferramentas/elevador/motor em close, sem placas, logotipos ou texto legível |
| `advocacia` | biblioteca pública enorme | escritório, mesa, documentos, apertos de mão ou fachada sóbria |
| `restaurante` | salão azul-esverdeado vazio com lustres | **comida** (prato sendo montado, cozinha, mesa posta) |
| `negocio-local` / `default` | planta e poltrona | balcão, vitrine, atendimento, caixa; coerente com "comércio/serviço" |
**Regra geral:** o assunto do hero precisa ser **reconhecível em 1 segundo** como o ramo. Um **bom still `webp` é melhor que um vídeo que não combina**: se não achar vídeo adequado na Pexels, use foto no hero e deixe vídeo só onde ficar claramente bom. Critérios do vídeo: nítido (sem desfoque de movimento), 5–15 s, loop sem corte brusco, sem texto/marca/placa legível, sem rosto em close extremo.
Revise **todas** as fotos das seções também (cada `alt` deve descrever o que realmente aparece) e remova imagens com texto legível em outro idioma (ex.: placa "ВИХІД" na foto do salão usada em `Sobre` e na faixa).

## 2. Estrutura repetida: "mesmo site com cores trocadas"
Hoje 10 dos 11 arquivos são `@include('...partials.premium')` com um `$key`, ou seja, **um único esqueleto** (45 kB) com CSS por ramo. Isso é exatamente o que o prompt original proibia. **Cada modelo deve ter seu próprio esqueleto de página** (seu próprio arquivo Blade com HTML de seções diferente). Só podem ser compartilhados partials pequenos e neutros (faixa da proposta, rodapé/descadastro, mapa, botão WhatsApp, helpers de telefone). Mínimo de diferenciação exigido:
| Modelo | Hero | Seção de serviços | Seção extra obrigatória |
|---|---|---|---|
| `salao-beleza` (referência, manter) | tela cheia, título editorial | blocos alternados foto + numeral romano | "Como combinar um horário" + lookbook |
| `barbearia` | foto/vídeo à direita, texto à esquerda, faixa dourada | lista numerada com foto fixa (sticky) ao lado | "Como agendar" em 3 passos |
| `pet-shop` | claro, foto circular/arredondada grande, formas orgânicas | 4 cartões grandes coloridos com ícone próprio | "Cuidados antes do banho" (orientações genéricas) |
| `academia` | escuro, tipografia condensada gigante, blocos diagonais | faixas horizontais gigantes numeradas | "Primeira visita" (o que levar/perguntar) |
| `oficina` | split: texto + cartão "Peça um orçamento" | lista em formato de **ordem de serviço** (tabela com linhas) | "Antes de levar o veículo" |
| `advocacia` | centralizado, sóbrio, pouca imagem | duas colunas de texto com fios finos | "Como funciona o primeiro contato" |
| `escola` | claro, formas geométricas, foto à esquerda | azulejos coloridos | faixa "Matrículas" com chamada ao contato |
| `imobiliaria` | grade editorial com mosaico de fotos | 3 cartões altos: Venda / Locação / Avaliação | "Como funciona a avaliação" (genérico) |
| `saude` | claro, foto à direita, selo de cuidado | cartões com ícones de linha | "Antes da primeira consulta" |
| `restaurante` | escuro quente, título na base, foto de prato | **cardápio** com linhas pontilhadas | "Como pedir" |
| `negocio-local` / `default` | simples e limpo | lista/cartões | "Como falar com a gente" |
**Teste de aceitação objetivo:** gere o contorno das seções (`<section id>` e classes de seção) de cada modelo; **no máximo 40%** das seções podem ter o mesmo nome/ordem entre dois modelos quaisquer. E o teste visual: se, com a logo oculta, dois modelos (exceto `negocio-local`/`default`) puderem ser confundidos, refaça.

## 3. Bugs de layout no `salao-beleza` (e verificar nos demais)
1. **Fundo em duas tonalidades** nas seções "Sobre" e "Perguntas frequentes" (1440 px): o fundo rosado está só na coluna central e as laterais ficam off-white. O fundo da seção deve ocupar a largura inteira (aplique o fundo na `<section>`, não no `.wrap`).
2. **Faixa em marquee** corta a primeira palavra na borda esquerda ("belo · Unhas…") e a máscara de fade fica com um bloco branco/claro estranho à direita. Use `mask-image` com gradiente transparente→preto (sem cor sólida), comece o conteúdo com item inteiro e pause em `:hover`/`:focus-within`.
3. **Mesma foto duplicada** (faixa full-bleed e "Sobre" usam a mesma imagem). Cada imagem aparece **uma vez** por página; adicione fotos novas (pode usar Pexels) em vez de repetir.
4. Seção **"Como chegar"** ficou com área vazia à direita (o mapa não aparece nas capturas). Garanta que o iframe tenha altura mínima definida (`min-height:360px`) e um placeholder de fundo; confira `src` `https://www.google.com/maps?q=…&output=embed`.
5. Seção de serviços com muito espaço vazio entre título e descrição nos blocos grandes: reduza para um ritmo mais compacto (o concorrente alinha título, texto e link em bloco).
6. O cabeçalho mostra "Edição 2026 · Beleza e cuidado" duplicado com o rótulo de cima ("Beleza e cuidado · Nome"). Mostre uma única linha de rótulo.
7. A frase do hero do salão ("Um convite para se cuidar.") ficou boa; **mantenha**.

## 4. Verificações obrigatórias (automatize em `frontend/tests/render_site_templates.py`)
Para cada modelo, nos estados completo/mínimo/só-fixo/8 serviços longos e nas larguras 375, 768, 1440, 1920 e 3440 px:
- `scrollWidth == innerWidth` (sem rolagem horizontal);
- nenhum erro de console e nenhuma requisição falha (ignore o iframe do Google);
- **nenhuma `src` de imagem repetida** na mesma página;
- cada `<img>` com `alt` não vazio (exceto decorativas com `alt=""` explícito) e `width`/`height`;
- peso transferido sem vídeo ≤ ~700 kB e vídeo ≤ ~2 MB;
- o hero mostra o assunto (inspecione as capturas: **abra as imagens e olhe**, não só confira medidas).
Imprima um resumo por modelo no relatório (assunto do hero, foto/vídeo usado com id Pexels, peso, nº de seções, seções exclusivas).

## 5. Entrega
Commit + **push**. No relatório: tabela por modelo (assunto do hero, id Pexels, esqueleto próprio sim/não, % de seções iguais ao modelo mais parecido), lista dos bugs da seção 3 corrigidos e prints (375/1440/3440) em `docs/site-template-screenshots/`. Não altere `.htaccess`, controllers, `TemplateRegistry`, `ContentBuilder` nem testes PHP.
