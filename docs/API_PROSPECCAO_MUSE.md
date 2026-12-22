# API de prospecção do LeadForge (para o Muse)

Base: `https://leadforge.teatende.online/api/v1/workspaces/{slug}` (o `{slug}` do workspace, ex.: `auroratech`).
Autenticação: `Authorization: Bearer <token>` + `Accept: application/json`. O token é criado por quem é dono do workspace (`POST /integrations` ou a tela de Integrações), aparece **uma única vez** e só alcança os dois endpoints abaixo. Limite: 60 requisições por minuto por token.

## POST /prospeccao/lote
Cria empresas e as coloca no funil, na etapa **Novo**, já com a oportunidade, o segmento inferido e o score automático do LeadForge. **Nunca altera nem mescla empresa existente.**

```json
{
  "origem": "muse",
  "campanha": "Clinicas odontologicas - Caraguatatuba - 2026-12-16",
  "empresas": [
    { "nome": "Art Dent Clínica Odontológica", "segmento": "Clínica odontológica", "cidade": "Caraguatatuba", "uf": "SP",
      "endereco": "Rua Benedito Zacarias Arouca, 66", "telefone": "+5512981839812", "whatsapp": "+5512981839812",
      "site": "", "instagram": "", "avaliacao": null, "qtd_avaliacoes": null,
      "diagnostico": "Sem site próprio localizado", "oportunidade": "Site + Hub TeAtende",
      "mensagem_sugerida": "Olá, equipe da Art Dent! ...", "score": 80 }
  ]
}
```
- Só `campanha` e `nome` são obrigatórios. Os demais campos podem vir vazios ou `null`.
- Máximo **50 empresas por lote**. Telefone e WhatsApp em qualquer formato (o sistema normaliza); o WhatsApp tem prioridade como telefone principal.
- `avaliacao` de 0 a 5; `score` de 0 a 100; `uf` com 2 letras.

### Identidade digital (campos estruturados, todos opcionais)
Em vez de texto livre no `diagnostico`, envie estes campos. Eles viram dado filtrável no Radar (ex.: sem site + Instagram ativo + nota acima de 4,5).

| Campo | Tipo | Observação |
|---|---|---|
| `bairro`, `cnpj`, `razao_social` | texto | CNPJ também ajuda a detectar duplicada |
| `telefone` (fixo) e `whatsapp` (celular) | texto | mande separados; o WhatsApp vira o telefone principal e o fixo é guardado à parte |
| `site` | URL | **só o site próprio**. Página de Instagram/Facebook, linktree, WhatsApp, iFood ou diretório é reconhecida como `rede_social` e **não conta como site** |
| `site_qualidade` | `atualizado` \| `defasado` \| `nao_avaliado` | só vale para site próprio |
| `instagram` | `@usuario` ou URL | normalizado para `@usuario` |
| `instagram_seguidores` | inteiro | |
| `instagram_ultimo_post` | `AAAA-MM-DD` | não pode ser data futura; "Instagram ativo" = post nos últimos 30 dias |
| `facebook`, `google_maps_url` | texto/URL | |
| `agendamento_online` | `true` / `false` / `null` | `null` = não verificado |
| `especialidades` | lista de textos (ou texto separado por vírgula) | até 10 |
| `canais` | lista de `{ "tipo": "youtube", "url": "..." }` | até 10 (YouTube, TikTok, Doctoralia, iFood...) |
| `identidade_digital` | texto | resumo livre das evidências |

**Não invente dado**: campo sem evidência fica vazio/`null`. Tudo isto é **informado pelo agente** e não verificado pelo LeadForge.

### Filtros no Radar (`GET /companies`)
`has_website=0|1`, `site_type=rede_social|proprio`, `site_quality=...`, `min_rating=4.5`, `min_reviews=50`, `min_followers=1000`, `instagram_active=1`, `has_instagram=0|1`, `online_booking=0|1|unknown` (`0` = confirmado que não tem; `unknown` = ainda não verificado), `campaign=<nome da campanha>`, além dos filtros que já existiam (`segment`, `city`, `min_score`...).

Resposta (HTTP 200; um erro em uma empresa não derruba as outras):
```json
{ "campanha": "...", "resumo": { "criadas": 4, "duplicadas": 1, "bloqueadas": 0, "erros": 0 },
  "resultados": [
    { "indice": 0, "nome": "Art Dent...", "resultado": "criada", "id": 12, "oportunidade_id": 31 },
    { "indice": 1, "nome": "Odonto Vida", "resultado": "duplicada", "id": 7, "motivo": "telefone" },
    { "indice": 2, "nome": "", "resultado": "erro", "motivo": "Campo inválido: nome (required)" } ] }
```
**Reenviar empresas já cadastradas = enriquecer.** Não há endpoint separado: reenvie a empresa pelo mesmo `POST /prospeccao/lote` (mesmo telefone ou mesmo nome+cidade) com os campos novos. O resultado continua `"duplicada"` (nenhuma empresa nova, nenhuma oportunidade nova), mas o LeadForge **preenche somente os campos que estão vazios** na empresa e devolve `campos_preenchidos` com os nomes dos campos gravados (ex.: `["instagram","instagram_seguidores","especialidades"]`). Campo já preenchido **nunca é sobrescrito**; lista vazia = nada novo para gravar.
Quando não localizar site ou Instagram, **omita** o campo: empresa sem `site` próprio entra nos filtros "Sem site próprio" e sem `instagram` entra em "Sem Instagram". Registre a conclusão em `identidade_digital` (ex.: "Sem site e sem Instagram localizados em 17/12").

**`"resultado": "bloqueada"`** (motivo `excluida_pelo_usuario`): o usuário excluiu esse lead. Nada foi gravado; **não reenvie** nem aborde essa empresa. O reconhecimento é por telefone, CNPJ, Instagram ou nome + cidade. Na consulta por telefone, o campo `bloqueada: true` avisa antes do envio.

`motivo` de duplicada: `telefone` (mesmo telefone normalizado), `nome_cidade` (mesmo nome na mesma cidade) ou `cadastro_semelhante` (mesmo site/CNPJ ou nome muito parecido com contato em comum).

## GET /prospeccao?telefone=+5512981839812  ou  ?campanha=...
```json
{ "existe": true, "empresas": [ { "id": 12, "nome": "Art Dent...", "cidade": "Caraguatatuba", "status": "new",
  "nao_contatar": false, "etapa_funil": "Novo", "oportunidade_id": 31 } ] }
```
Use antes de pesquisar para não repetir empresas. `nao_contatar: true` significa que a empresa pediu para não ser contatada: não aborde.

## O que o Muse informa e como aparece
`diagnostico`, `oportunidade`, `mensagem_sugerida` e `score` ficam na empresa como **"informado pelo agente"**. Eles não entram no cálculo do score do LeadForge (que usa só dados observados) e não são tratados como evidência. A abordagem continua sendo enviada por uma pessoa, nunca pelo sistema.

## Segurança
Token revogável a qualquer momento pelo dono. Papel técnico "Prospector": não acessa financeiro, usuários, configurações, propostas nem outras áreas. Cada lote e cada empresa criada ficam na trilha de auditoria. A senha de nenhum usuário trafega nesse fluxo.
