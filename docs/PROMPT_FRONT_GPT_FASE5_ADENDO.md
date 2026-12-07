# Fase 5 — ADENDO: régua de qualidade = padrão do concorrente (Valyos) e o que mudou no back-end

Leia junto com `docs/PROMPT_FRONT_GPT_FASE5.md`. O dono do LeadForge mostrou o site que o concorrente entrega para um salão (`valyos.com.br/s/realce-...`) e disse: **"esse é o padrão"**. Abaixo, o que ele faz, o que nós podemos fazer **igual ou melhor** e o que **não** devemos copiar. **Não copie textos, fotos, nome, marca nem código dele**; copie apenas o nível de acabamento e de estrutura.

## 1. O que mudou na CSP (já está no ar)
`default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data: https:; media-src 'self'; frame-src https://www.google.com; form-action 'self'; base-uri 'none'`
- **Vídeo próprio permitido** (`media-src 'self'`): hero em loop `<video autoplay muted loop playsinline preload="metadata" poster="...">` com `<source type="video/mp4">`, arquivos em `public/site-assets/{chave}/`. **Sem JavaScript continua valendo.**
- **Mapa permitido** só do Google: `<iframe loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Mapa" src="https://www.google.com/maps?q={endereço urlencoded}&output=embed">` (sem chave de API), **somente** quando houver endereço; sem endereço, não mostrar bloco de mapa.
- Continuam proibidos: scripts, fontes/CDN externos, imagens de terceiros em tempo de execução.

## 2. Padrão observado no concorrente (régua)
1. **Hero em vídeo** de ambiente (mp4 ~1280 px, em loop, mudo) com camada de gradiente; **título gigante em serifa editorial** (Cormorant Garamond) com **uma palavra em itálico na cor de destaque**; microtexto em **caixa alta com espaçamento largo** (Manrope); barra superior com linha fina (`EDIÇÃO 2026 ———— SALÃO DE BELEZA`); dois botões (primário preenchido + secundário contornado); linha de 3 "selos" textuais embaixo.
2. **Faixa em marquee em serifa itálica grande** com os serviços + segunda linha de microtexto separada por ✦.
3. **Ritmo de seções alternando fundo escuro / claro** (off-white quente), cada seção com **índice romano** ("I ——— COMO AGENDAR"), título grande com palavra em itálico colorido e texto de apoio curto à direita.
4. **Foto de ambiente full-bleed** entre seções, **passos numerados em romano** com fio fino no topo, **lista editorial numerada** ("Detalhes que fazem a diferença"), **um bloco grande por serviço** (foto vertical + número romano + texto + link "AGENDAR ESTE →").
5. **Lookbook**: faixa horizontal de fotos verticais com rolagem lateral (dá para fazer só com CSS: `overflow-x:auto; scroll-snap-type:x mandatory`), contador "01 / 04".
6. FAQ ("Perguntas que aparecem antes de marcar"), CTA final ("Seu horário está esperando"), seção "Onde estamos e como chegar" com mapa.
7. Tipografia: **duas famílias só** (serifa display fina + sans de microtexto), contraste forte de escala (título 80–140 px no desktop), muito espaço em branco, bordas de 1 px translúcidas, cor de destaque única e discreta (rosé/terracota) + um botão de ação em cor viva.

## 3. O que NÃO copiar (erros dele e riscos nossos)
- **Afirmações falsas sobre o negócio** ("Material separado por cliente", "Ninguém é atendida às pressas", "Ficha do seu cabelo", "Franqueza sobre o fio", "Tempo reservado na agenda"): ele atribui práticas que ele **não sabe** se a empresa tem. **Nós não podemos.** Para o mesmo bloco ("Detalhes que fazem a diferença"), escreva **orientações ao visitante e perguntas a fazer** ("O que perguntar antes de marcar", "Leve uma referência", "Combine o tempo do serviço"), nunca promessas sobre a empresa.
- **Nome da empresa truncado com reticências** na navegação ("Realce Cabeleireiros e Comércio de Cos…"): permita quebra em até 2 linhas ou reduza a fonte; **nunca** corte nome com `…` sem alternativa. Teste nomes longos (60+ caracteres).
- **Foto de pessoa em destaque sem relação com a empresa** sem rótulo: mantenha a legenda "Imagem ilustrativa, sem relação com a equipe ou o espaço de {empresa}".
- **Mapa e script do Google com chave de API na página**: use só o iframe sem chave, descrito acima.
- Texto "EDIÇÃO 2026": pode usar o ano corrente via `{{ date('Y') }}`; não invente números.

## 4. Como ficar melhor que ele (nosso diferencial)
- Honestidade: nada inventado, tudo vindo de `$c`; faixa "Proposta de site criada por…" e descadastro presentes.
- Desempenho: poster `webp` + vídeo ≤ ~2 MB, `preload="metadata"`; **não** carregar vídeo no mobile se pesar: use `<source media="(min-width:768px)">` para o mp4 e deixe só o poster no celular. Com `prefers-reduced-motion: reduce`, esconda o `<video>` via CSS e mostre o poster.
- Acessibilidade: contraste AA sobre vídeo (gradiente), foco visível, `alt` nas imagens, `<video>` com `aria-hidden="true"` e `tabindex="-1"` (decorativo).
- Mobile: título legível sem estourar (`clamp()`), botões de 48 px, lookbook com rolagem lateral nativa.

## 5. Vídeos: de onde tirar
- **Pexels Videos** (licença livre para uso comercial): `https://www.pexels.com/videos/` → escolha clipes curtos (5–15 s), sem pessoas em primeiro plano reconhecível e sem texto/logos; baixe a versão SD/HD pequena e **recomprima** para ~1280×720, H.264, sem áudio, 1–2 MB (`ffmpeg -i in.mp4 -an -vf scale=1280:-2 -c:v libx264 -crf 28 -preset slow -movflags +faststart out.mp4`; se não houver ffmpeg, use o arquivo "sd" que a própria Pexels oferece, ≤ ~2 MB). Crie um `poster` webp do primeiro quadro.
- Registre cada vídeo em `docs/site-assets-creditos.md` (id Pexels, autor, URL).
- Peso total da página com vídeo ≤ ~3 MB; sem o vídeo (mobile) ≤ ~700 kB.

## 6. Escopo e prioridade revisados
1. **Salão de beleza** é o modelo-régua desta rodada (o concorrente mostrou esse ramo): faça-o primeiro, no nível descrito acima, e use-o como padrão para os demais.
2. Depois: barbearia (já é o piloto; trazer vídeo, marquee em itálico, índices romanos, lookbook e mapa), pet-shop, academia, oficina, advocacia, escola, imobiliária, saúde, restaurante, negócio local e `default`.
3. Cada ramo com **fontes display diferentes** (ex.: Cormorant/Fraunces para salão e advocacia; condensada para academia; arredondada para pet) e **estrutura de hero diferente**. Nada de "mesmo site com cores trocadas".
4. Critério final: colocar o resultado **lado a lado com a captura do concorrente** (peça ao dono se precisar da imagem) e, se o nosso parecer inferior em acabamento, refaça.
