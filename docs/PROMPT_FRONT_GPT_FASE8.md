# LeadForge — Fase 8: máquina de prospecção (segmento, score automático, diagnóstico automático e SaaS parceiros)

A API já está no ar (`/api/v1`, Sanctum). Você só altera `frontend/`; **não altere o back-end**. Mesmos padrões visuais das telas existentes, pt-BR com acentos, estados de carregando/vazio/erro. Contexto: a plataforma passou a pontuar sozinha cada empresa que entra (pesquisa, CSV, cadastro) e a oferecer os SaaS do dono (BarberFlow, CliniGest, OdontoGest, Sistema Escola…) como produtos do catálogo. As telas precisam **mostrar** isso.

## 1. Radar de empresas (lista)
- **Segmento** deixa de aparecer como "—": use `company.segment` com o rótulo acentuado. Se `company.segment_inferred === true`, mostre um selo discreto "inferido" com dica "Deduzido da categoria do Google. Edite para confirmar." Se `segment` for `null`, mostre "Sem segmento" (não "—") e permita definir pela gaveta da empresa.
- **Rótulos dos 13 segmentos** (use esta lista no filtro de segmento, na criação/edição e em qualquer select; a lista atual do front está desatualizada): `barbearia` Barbearia · `odontologia` Odontologia · `clinica` Clínica · `escola_privada` Escola privada · `restaurante` Restaurante · `imobiliaria` Imobiliária · `comercio` Comércio · `prestador_servico` Prestador de serviço · `salao_beleza` Salão de beleza e estética · `pet_shop` Pet shop e veterinária · `academia` Academia e esportes · `oficina_mecanica` Oficina mecânica · `advocacia_contabilidade` Advocacia e contabilidade.
- **Score** agora existe para (quase) toda empresa: a coluna Score mostra `latest_score.score`/100 com a faixa (`band`: alta/média/baixa) e, ao lado, "cobertura N%" (`coverage`). Se `incomplete`, selo "parcial" com dica: "Só dados observados; faça o diagnóstico para completar." Ordenação/filtro por score mínimo continuam (`min_score`). Não esconda scores baixos nem parciais.
- Ação em massa/atalho no cabeçalho da tabela: filtro rápido "Prontas para abordar" = `GET /companies?min_score=60&complete=1&sort=score`. O parâmetro `complete=1` só traz empresas cujo score não é parcial, e `sort=score` ordena com os scores completos primeiro e depois por nota decrescente. Sem `complete=1`, um score alto com cobertura baixa (por exemplo 70/100 com 15% de cobertura) apareceria como "pronta para abordar", o que engana. Ofereça também a ordenação "Maior score" usando `sort=score`.

## 2. Modal "Nova pesquisa"
- Novo interruptor **"Diagnosticar automaticamente as empresas com site"** → envia `auto_audit: true` em `POST /searches` e em `POST /searches/estimate`.
- A resposta do estimate traz `estimated_credits` (pesquisa) e `auto_audit_max_credits` (teto do diagnóstico automático, 1 crédito por empresa com site, máx. 25). Mostre as duas linhas e o total máximo; avise "o diagnóstico só roda enquanto houver saldo" e bloqueie o envio se o saldo não cobrir `estimated_credits`.
- Depois da pesquisa, a lista mostra o score subindo/completando conforme os diagnósticos terminam: refaça o fetch da lista (ou polling leve, 5 s, até 2 min) enquanto `GET /searches/{id}` estiver `running` ou houver `audits` pendentes.

## 3. Gaveta/detalhe da empresa
- `GET /companies/{id}/intelligence` já devolve `score`, `findings` e `recommendations[]`. Cada recomendação tem `product { id, name, kind, partner_product_id, partner }`. Quando `product.partner` não for nulo, mostre o cartão **"Sistema pronto para oferecer"**: nome, `rationale`, "Comissão de X%" (`partner.commission_percent`), botões **Copiar link de indicação** (`partner.referral_url`), **Ver demonstração** (`partner.demo_url`, se houver) e **Enviar por WhatsApp** (`https://wa.me/?text=` com o link, texto editável). Para produtos próprios (`partner === null`) mantenha o cartão atual.
- Botão **Recalcular** (já existe) continua; ao editar o segmento, o score é recalculado no servidor — recarregue `intelligence` depois do `PATCH`.
- Botão **Criar oportunidade** na recomendação (usa `POST /opportunities` com `company_id` e `product_id`), como no CRM.

## 4. Catálogo de soluções
- Botão **"Trazer sistemas parceiros"** → `POST /catalog/partner-products/sync` (resposta `{ created, updated }`; mostre "N adicionados, M atualizados"). Só com permissão `catalog.manage`.
- Produtos com `partner !== null` ganham o selo **"Sistema parceiro · comissão X%"**, preço mensal em `prices` (recurring) ou "Preço sob consulta" quando não houver, e o link de indicação para copiar. Eles podem ser desativados (`available=false`) como qualquer produto; a sincronização nunca os reativa.
- No editor de proposta, o select "Produto do catálogo" já lista esses produtos; ao escolher um parceiro, preencha nome e preço mensal e mantenha o item como mensalidade.

## Entrega
- Teste em 375, 768, 1440 e 1920 px (sem rolagem horizontal, sem erros de console) **contra a API real** (backend local com SQLite), `npm run build` sem erros, commit e **`git push`** ao final. Não inclua no commit as alterações locais alheias a esta fase.
