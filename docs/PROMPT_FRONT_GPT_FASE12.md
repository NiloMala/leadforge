# LeadForge — Fase 12: presença digital e filtros de prospecção

A API já está no ar (`/api/v1`, Sanctum). Você só altera `frontend/`; **não altere o back-end**. Mesmos padrões visuais, pt-BR com acentos, estados de carregando/vazio/erro. Contrato do que o agente envia: `docs/API_PROSPECCAO_MUSE.md` (seção "Identidade digital").

## Dados novos na empresa (`GET /companies` e `GET /companies/{id}`)
`landline`, `instagram` ("@usuario"), `instagram_followers`, `instagram_last_post_on` ("AAAA-MM-DD"), `facebook`, `google_maps_url`, `online_booking` (true/false/null), `site_type` ("proprio"|"rede_social"|null), `site_quality` ("atualizado"|"defasado"|"nao_avaliado"|null), `specialties` (lista), `channels` (lista de `{tipo, url}`), `digital_identity` (texto), além de `neighborhood`, `legal_name`, `cnpj`, `rating`, `review_count`. Tudo isto é **informado pelo agente**, não verificado.

## 1. Gaveta da empresa: bloco "Presença digital"
Mostre como uma lista de linhas com ícone/selo, sem inventar nada quando o dado é `null` ("Não informado"):
- **Site**: URL clicável se `website`; se `site_type === "rede_social"`, "Sem site próprio (só rede social)" em destaque; selo da qualidade (`atualizado` verde, `defasado` âmbar).
- **Instagram**: @ como link (`https://instagram.com/<sem @>`), seguidores formatados (1,2 mil), "último post há N dias" com selo **Ativo** (≤ 30 dias) ou **Parado**.
- **Facebook** e **Google Maps** como links; nota e nº de avaliações.
- **Agendamento online**: Sim / Não / Não verificado.
- **Telefones**: WhatsApp (principal) e fixo separados; **Especialidades** como chips; **Canais** (YouTube, TikTok, Doctoralia...) como links com o `tipo`.
- Resumo `digital_identity` em um parágrafo recolhível. Rodapé fixo: "Informado pelo agente. O LeadForge não verificou estes dados."

## 2. Radar: chips e filtros
Adicione ao painel de filtros (aplicados via query string em `GET /companies`, combináveis): **Sem site próprio** (`has_website=0`), **Instagram ativo** (`instagram_active=1`), **Sem agendamento online** (`online_booking=0`), **Nota mínima** (`min_rating`, passos 3,5 / 4 / 4,5), **Avaliações mínimas** (`min_reviews`), **Seguidores mínimos** (`min_followers`), **Qualidade do site** (`site_quality`) e **Campanha** (`campaign`, texto exato). Crie o atalho **"Oportunidade de presença digital"** que liga `has_website=0` + `instagram_active=1` + `min_rating=4`. Mostre os filtros ativos como chips removíveis e um contador de resultados.
- Na tabela, uma coluna compacta "Digital" com ícones: site (próprio/rede social/nenhum), Instagram (ativo/parado), agendamento (sim/não).

## Entrega
- Teste contra a API real (back-end local com SQLite): envie um lote pelo `curl` com os campos novos (veja o doc), confira o bloco na gaveta e aplique cada filtro. 375, 768, 1440 e 1920 px, sem rolagem horizontal e sem erros de console. `npm run build` sem erros, commit e **`git push`**.
