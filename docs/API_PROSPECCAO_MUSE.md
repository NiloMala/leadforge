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

Resposta (HTTP 200; um erro em uma empresa não derruba as outras):
```json
{ "campanha": "...", "resumo": { "criadas": 4, "duplicadas": 1, "erros": 0 },
  "resultados": [
    { "indice": 0, "nome": "Art Dent...", "resultado": "criada", "id": 12, "oportunidade_id": 31 },
    { "indice": 1, "nome": "Odonto Vida", "resultado": "duplicada", "id": 7, "motivo": "telefone" },
    { "indice": 2, "nome": "", "resultado": "erro", "motivo": "O campo nome é obrigatório." } ] }
```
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
