# LeadForge — Fase 4: mais modelos de site (7 novos ramos) + subir o nível dos existentes

> **ATENÇÃO (2026-12-07):** a regra "Sem fotos" e a de "nenhum recurso externo" desta fase foram **substituídas** por `docs/PROMPT_FRONT_GPT_FASE5.md` (fotos auto-hospedadas em `public/site-assets/`, fontes próprias, ajustes de largura/ícones/faixa). Execute a fase 5; use esta apenas para a tabela de direção visual dos 7 ramos e a seção 3 (front SPA).


Continuação de `docs/PROMPT_FRONT_GPT_FASE3.md` (leia a seção A inteira: variáveis da view, regras de honestidade, CSP sem JavaScript, escape, acentos, como iterar com `php artisan sites:sample`). **Tudo isso continua valendo.** Você entregou barbearia, saúde, restaurante e negócio local com boa qualidade; esta fase amplia o catálogo. O back-end já está pronto: os 7 modelos abaixo **já estão registrados** em `app/Sites/TemplateRegistry.php` (chave, paleta inicial e segmento) e hoje caem no `default.blade.php` até você criar o arquivo da chave. **Não altere o back-end**; só crie os arquivos Blade em `resources/views/sites/templates/{chave}.blade.php` (e, no front, a lista de segmentos, ver 3).

## 1. Novos modelos a criar (um arquivo por chave)

| Chave | Ramo | Direção visual (a paleta inicial está no registro; pode refinar usando `$palette`) |
|---|---|---|
| `salao-beleza` | salão, cabeleireiro, estética, manicure | feminino/elegante sem clichê: rosé profundo + creme, serifa fina nos títulos, formas orgânicas em SVG, foco em "agendar pelo WhatsApp" |
| `pet-shop` | pet shop, banho e tosa, veterinária | alegre e acolhedor: âmbar/creme, cantos bem arredondados, patinhas/ossinhos como SVG discreto (não infantilizar), serviços em cards grandes |
| `academia` | academia, crossfit, estúdios, esportes | escuro, alto contraste, verde-limão (`accent`), tipografia condensada/pesada em caixa alta, blocos diagonais, números grandes **só se vierem de `$c`** |
| `oficina` | oficina mecânica, autopeças, estética automotiva | cinza-aço + vermelho, ar industrial, ícones de engrenagem/chave em SVG, lista de serviços em "ordem de serviço", chamada "peça um orçamento" |
| `advocacia` | advocacia, contabilidade, consultoria | sóbrio e confiável: azul-petróleo + off-white, serifa clássica, muito respiro, **sem** promessas de resultado nem jargão jurídico específico (veja a regra abaixo) |
| `escola` | escolas, cursos, creches | acolhedor e organizado: azul + toques de cor, ilustração geométrica de livro/lápis, seção "Matrículas" com chamada ao contato |
| `imobiliaria` | imobiliárias e corretores | sofisticado e claro: verde-musgo + areia, grid editorial, **sem inventar imóveis, preços ou fotos**; mostrar "Venda / Locação / Avaliação" e o contato |

`negocio-local` continua como o modelo genérico (agora só para `comercio` e `prestador_servico`).

### Regras específicas (além das da fase 3)
- **Nada de afirmações reguladas ou de resultado:** advocacia/contabilidade/saúde/academia/pet **não** podem prometer cura, resultado, emagrecimento, aprovação, prazo, "melhor da cidade", garantia, preço, desconto nem "atendimento 24h". Texto de apoio **genérico e verdadeiro para qualquer empresa do ramo**.
- **Sem fotos:** use SVG inline, gradientes, padrões e tipografia como protagonistas (o nível de acabamento deve vir do desenho, não de imagem). Evite a mesma composição dos modelos já entregues: cada ramo precisa de **estrutura de hero diferente** (ex.: texto centralizado, split assimétrico, faixa diagonal, cartão de "agendamento", tira de serviços em marquee **só com CSS**).
- Dados ausentes (`--minimal`: só nome) não podem deixar blocos vazios; teste cada modelo em 4 estados: completo, mínimo, só com fixo (sem `whatsapp`) e com 8 serviços de título longo.
- Peso < ~60 kB, 375 e 1440 px sem rolagem horizontal, contraste AA, `prefers-reduced-motion`, nenhum recurso externo.
- Mantenha: faixa "Proposta de site criada por…", link de descadastro no rodapé, botão flutuante de WhatsApp só quando `$c['whatsapp']`.

## 2. Subir o nível dos 4 modelos atuais (revisão do que vi)
Os quatro estão bons, mas ainda "mostram o mesmo conteúdo em molduras diferentes". Para o próximo patamar:
1. Dê **variação de layout por modelo** (não só cor/fonte): seção de serviços diferente em cada um (lista numerada, cards, grade assimétrica, "cardápio"/tabela).
2. Acrescente **uma seção a mais de valor, verdadeira e genérica** por ramo (ex.: barbearia "Como funciona o agendamento" em 3 passos; saúde "Antes da primeira consulta"; restaurante "Como pedir"; negócio local "Como falar com a gente"), sempre com texto que **não afirme nada específico** da empresa.
3. Corrija: em `saude` mínimo, a legenda "cuidado começa com informação" encosta numa linha do círculo do desenho.
4. Microdetalhes: `:focus-visible` evidente, `scroll-margin-top` nas âncoras com a faixa fixa, `text-wrap: balance` nos títulos.

## 3. Front (SPA)
- Adicione os novos segmentos à lista usada nos filtros/formulários (hoje `barbearia, odontologia, clinica, escola_privada, restaurante, imobiliaria, comercio, prestador_servico`): **`salao_beleza`, `pet_shop`, `academia`, `oficina_mecanica`, `advocacia_contabilidade`** (rótulos: Salão de beleza e estética, Pet shop e veterinária, Academia e esportes, Oficina mecânica, Advocacia e contabilidade). Exiba com acentos; a API devolve a chave.
- Na tela de gerar sites e no detalhe do site, o seletor de template já lê `GET /site-templates`; confira que lista os 11 modelos com o nome acentuado.
- Pendências da seção C da fase 3 que **ainda são suas**: seletor **Fonte** no modal de nova pesquisa (`provider`: `serpapi_maps` real / `demo`) e a categoria como lista de segmentos + "Outro (digitar)". **Preserve** as correções de WhatsApp/Fontes que já estão no `RadarPage.tsx` (não sobrescreva o arquivo com uma versão antiga).

## 4. Critérios de aceite
1. `php artisan sites:sample` gera os 11 HTMLs; para cada modelo novo, capturas 375/1440 nos 4 estados acima (em `docs/site-template-screenshots/`).
2. `php artisan test` passa; `npm run build` e `python tests/smoke.py` passam.
3. Abra cada modelo ao lado do anterior: **se dois parecem o mesmo site com cores trocadas, refaça**. A régua é um site que o dono do negócio olharia e diria "ficou com a minha cara", sem foto nenhuma.
