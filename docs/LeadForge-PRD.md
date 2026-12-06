# LeadForge — Plataforma de inteligência comercial e soluções digitais

> Especificação funcional e técnica de produto (PRD) | Versão 1.0 | Nome provisório

## 1. Visão do produto

Construir uma plataforma SaaS multi-tenant que centralize prospecção, inteligência comercial, criação de sites com IA, distribuição de sistemas e automações, CRM, propostas, contratação, publicação e receita recorrente. A plataforma deve atender profissionais autônomos, agências, representantes comerciais e equipes de vendas próprias.

O produto deve reduzir o intervalo entre encontrar uma oportunidade e apresentar uma solução concreta ao cliente. Não deve depender de disparos indiscriminados nem de geração de código arbitrário para cada site.

### Objetivos
- Encontrar empresas por região e segmento usando fontes autorizadas.
- Identificar problemas e oportunidades com evidências verificáveis.
- Recomendar produtos digitais compatíveis com o negócio.
- Criar demonstrações personalizadas em minutos, sujeitas à revisão humana.
- Organizar prospecção, negociação, implantação e pós-venda.
- Monetizar assinaturas, créditos, hospedagem, produtos e serviços.
- Permitir operação própria inicialmente e comercialização SaaS posteriormente.

### Não objetivos do MVP
Não construir editor livre equivalente a Webflow, marketplace aberto, sistema contábil, infraestrutura isolada por site, robô de scraping indiscriminado ou disparador em massa de WhatsApp.

## 2. Fluxo principal

```mermaid
flowchart TD
 A[Pesquisar empresas] --> B[Validar e deduplicar]
 B --> C[Diagnosticar presença digital]
 C --> D[Recomendar produto e priorizar]
 D --> E[Gerar demonstração opcional]
 E --> F[Revisar abordagem comercial]
 F --> G[Contato autorizado e CRM]
 G --> H[Proposta comercial]
 H --> I{Aceite?}
 I -->|Não| J[Follow-up permitido ou encerrar]
 I -->|Sim| K[Contrato e pagamento]
 K --> L[Onboarding e implantação]
 L --> M[Publicação e recorrência]
 M --> N[Retenção e expansão]
```

## 3. Perfis e permissões

| Perfil | Responsabilidade |
|---|---|
| Superadministrador | Operação global, planos, limites, integrações, auditoria e custos |
| Proprietário do workspace | Configuração, equipe, dados e faturamento da organização |
| Gestor comercial | Distribuição de leads, metas, funil e relatórios |
| Vendedor | Leads atribuídos, contatos, propostas e tarefas |
| Designer/operador | Criação, revisão, edição e publicação de sites autorizados |
| Representante | Carteira própria, catálogo permitido e comissões |
| Cliente final | Aprovação, conteúdo, serviços contratados e suporte |

Implementar permissões granulares por ação e recurso. Isolar todos os registros por workspace, inclusive arquivos, filas, buscas, caches e relatórios. Acesso de suporte excepcional deve ser temporário, justificado e auditado.

## 4. Navegação e telas

Menu principal: Dashboard; Radar de empresas; Mapa de oportunidades; Inteligência comercial; CRM; Tarefas; Campanhas; Caixa de entrada; Fábrica de sites; Portfólio; Catálogo de soluções; Propostas e contratos; Clientes; Projetos e implantação; Sites e domínios; Financeiro; Relatórios; Equipe; Integrações; Configurações.

Menu global: pesquisa, notificações, créditos disponíveis, seletor de workspace, ajuda e perfil. Interface desktop-first responsiva, com tabelas filtráveis, filtros persistentes, ações em lote autorizadas, estados vazios, skeletons, erros acionáveis, acessibilidade e navegação por teclado.

## 5. Dashboard executivo

Indicadores: leads novos, leads qualificados, oportunidades abertas, demonstrações geradas, propostas enviadas, vendas, receita contratada, MRR, ARR anualizado, churn, conversão por etapa, ciclo de venda, CAC quando houver dados, custo de IA e pesquisas, créditos consumidos, tarefas vencidas.

Widgets: funil comercial, evolução de receita, melhores segmentos e regiões, próximas tarefas, oportunidades prioritárias, desempenho da equipe, sites publicados e alertas operacionais. Filtros por período, vendedor, origem, segmento e workspace. Cada indicador deve permitir abrir os registros que compõem o total.

## 6. Radar de empresas e fontes de dados

### Pesquisa
Filtros: país, estado, cidade, região/bairro, raio quando suportado, categoria, palavra-chave, presença de site, avaliação e quantidade de avaliações quando disponíveis, status comercial e origem. Exibir lista e mapa sincronizados; selecionar registros, salvar pesquisa, criar listas e importar CSV de origem legítima.

### Fontes
- API de busca de estabelecimentos, por exemplo Google Places, conforme contrato vigente.
- Dados públicos de empresas, quando licença e finalidade permitirem.
- Websites públicos informados ou encontrados legitimamente.
- Importação de listas próprias autorizadas e cadastro manual.
- Parceiros e formulários de entrada.

Criar adaptadores de provedores com limites, estimativa de custo, paginação, backoff e normalização. Não pressupor autorização para armazenar permanentemente, exportar ou reutilizar dados de terceiros: registrar licença, TTL, campos permitidos e proveniência. Quando exigido, guardar apenas identificador permitido e consultar sob demanda. Não usar mecanismos de evasão de restrições.

### Registro de empresa
Nome comercial, razão social e CNPJ quando disponíveis legitimamente, categoria, contatos empresariais, endereço, localização, site, redes sociais públicas, origem, data de verificação, identificador externo, estado de validação e histórico. Separar dados observados, declarados e inferidos. Não preencher informação inexistente com IA.

### Deduplicação
Identificador externo, CNPJ quando permitido, domínio normalizado, telefone e combinação de nome/endereço. Correspondências incertas devem passar por revisão. Diferenciar matriz, filiais e negócios distintos no mesmo endereço. Não duplicar oportunidades abertas para a mesma empresa e produto sem confirmação.

## 7. Diagnóstico digital

Análise passiva e limitada de URLs públicas, sem explorar vulnerabilidades ou acessar áreas autenticadas. Validar resposta HTTP, HTTPS, responsividade aproximada, velocidade quando houver medição válida, metadados SEO, presença de CTA, contatos, formulários, catálogo, agendamento, conteúdo e links quebrados. Identificar ausência de site apenas quando a fonte indicar isso; diferenciar site não encontrado de site inexistente.

Cada achado: tipo, evidência, URL, data, confiança, severidade, impacto comercial estimado e recomendação. Capturas somente quando permitidas, com retenção definida. Permitir diagnóstico manual e reanálise controlada.

### Pontuação de oportunidade (0–100)
| Dimensão | Peso inicial |
|---|---:|
| Lacuna digital comprovada | 30 |
| Adequação ao catálogo | 25 |
| Demanda observável (sinais públicos) | 15 |
| Possibilidade de contato legítimo | 15 |
| Valor comercial estimado | 15 |

Normalizar apenas dimensões observadas e exibir cobertura dos dados/confiança separadamente. Com cobertura inferior a 60%, marcar análise incompleta. Faixas sugeridas: 80–100 prioridade alta; 60–79 média; abaixo de 60 baixa. Pesos configuráveis; não inferir capacidade financeira, características sensíveis ou intenção de compra sem evidências. Score não é probabilidade calibrada de venda.

## 8. Motor de recomendações e catálogo

Combinar regras determinísticas de elegibilidade, evidências do diagnóstico e IA para produzir justificativas. Catálogo configurável com nome, descrição, segmentos, requisitos, benefícios, preço inicial, mensalidade, custo direto, margem estimada, URL de demonstração, link de contratação, fornecedor, SLA, comissão, disponibilidade e integração opcional de provisionamento.

| Segmento | Exemplos de oferta |
|---|---|
| Barbearia | Site, BarberFlow, agendamento |
| Odontologia | Site, OdontoGest, captação e agenda |
| Clínica | Site, CliniGest, atendimento |
| Escola privada | Site, sistema escolar |
| Restaurante | Cardápio digital, site, reservas |
| Imobiliária | Site, CRM imobiliário |
| Comércio | Catálogo, atendimento e automações |
| Prestador de serviço | Landing page, orçamento e agenda |

Permitir combos, upsell e cross-sell. Cada recomendação deve mostrar motivo, evidência, preço de referência, dependências e próxima ação. Não prometer aumento de faturamento sem dados. Nunca coletar dados clínicos para prospecção.

## 9. Fábrica de sites e landing pages

### Arquitetura de conteúdo
Usar templates e componentes reutilizáveis, renderizados a partir de configuração JSON validada e versionada. Separar conteúdo, tema, estrutura, assets, SEO e integrações. Geração com IA deve retornar dados estruturados, não código executável arbitrário. Templates versionados, compatibilidade e migrações de schema.

### Wizard
1. Selecionar empresa, objetivo e segmento.
2. Confirmar informações disponíveis e permissões de uso.
3. Escolher template ou aceitar sugestão da IA.
4. Definir páginas, estilo, CTA e serviços.
5. Estimar créditos e iniciar geração assíncrona.
6. Revisar textos, imagens, contatos e afirmações.
7. Visualizar desktop, tablet e mobile.
8. Gerar link privado de demonstração com validade.
9. Aprovar, contratar e publicar somente com autorização.

### Componentes iniciais
Header, hero, serviços, benefícios, sobre, galeria, FAQ, equipe, horários, localização, CTA, formulário, rodapé, política de privacidade e links sociais. Depoimentos, certificações, promoções e resultados somente com conteúdo comprovado e autorizado. Imagens licenciadas, próprias ou geradas; imagens sintéticas não devem representar falsamente instalações, funcionários ou clientes reais.

### Editor MVP
Ordenação e visibilidade de seções, edição de texto, troca de imagem, cores, fontes, CTA, páginas, cabeçalho, rodapé e configurações SEO. Autosave, desfazer alterações básicas, histórico de versões, duplicação, prévia, revisão e publicação de versão específica. Sem editor livre no primeiro lançamento.

### Exemplo de configuração
```json
{
  "schema_version": 1,
  "template": "local-services-v1",
  "locale": "pt-BR",
  "theme": {"primary": "#123B70", "font": "Inter"},
  "pages": [{"slug": "/", "sections": [{"type": "hero", "props": {"headline": "Conheça nossos serviços", "cta": "Solicitar informações"}}]}],
  "seo": {"title": "Demonstração", "indexable": false},
  "publication": {"mode": "private_preview"}
}
```

### Demonstrações comerciais
Links não indexáveis, protegidos por token com expiração e revogação, identificação visível de demonstração não oficial, bloqueio de formulários reais por padrão. Não registrar domínio parecido com marca do prospect sem autorização. Permitir feedback e aprovação sem exigir conta, com token de escopo limitado. Métricas agregadas de abertura quando legalmente cabíveis, sem rastreamento invasivo.

## 10. CRM e rotina comercial

Funil configurável: Novo → Qualificado → Em análise → Demonstração pronta → Contato realizado → Em negociação → Proposta enviada → Ganho/Perdido. Etapas opcionais por segmento. Contato permitido pode ocorrer antes da demonstração. Registrar origem, dono, valor estimado, produto, probabilidade manual, data prevista, última interação, motivo da perda e próxima ação.

Visualizações Kanban, tabela, calendário e agenda individual. Histórico cronológico de eventos, notas, tarefas, propostas, arquivos e conversas. Regras de atribuição manual ou round-robin. Alertas de oportunidades paradas. Não alterar estágio automaticamente com base apenas em texto inferido pela IA.

### Assistente comercial
Criar rascunho de abordagem com base em evidências, resumir conversa, sugerir próxima ação, preparar roteiro de reunião, proposta e resposta a objeções. Não inventar fatos, enviar mensagens sem autorização ou se passar por pessoa real. Exibir fonte das afirmações e permitir editar antes de usar.

## 11. Campanhas, contatos e caixa de entrada

Canal inicial: link para atendimento manual ou integração oficial autorizada. E-mail e WhatsApp integrados conforme políticas vigentes de cada provedor. Registrar base legal aplicável, consentimento quando necessário, finalidade, canal, origem e oposição/descadastro. Lista de supressão global por workspace e canal; limites de frequência; janela de contato; revisão de público; pausa e cancelamento de campanha.

Não disparar mensagens para contatos coletados indiscriminadamente. Integração não oficial não deve ser dependência estrutural de produção; avaliar risco contratual, bloqueio e privacidade. Usar templates aprovados quando exigidos. Nenhum follow-up após oposição. Inbox com status, responsável, histórico, anexos, busca e associação ao CRM. Webhooks assinados, deduplicados e processados por filas.

## 12. Propostas, contratos e fechamento

Gerador de propostas com itens únicos e recorrentes, implantação, descontos autorizados, impostos quando aplicáveis, escopo, exclusões, prazo, revisões, validade, condições, suporte e formas de pagamento. Versões imutáveis após envio, com histórico. Link seguro para leitura e aceite; registrar versão, identidade, data e evidências compatíveis com o mecanismo de assinatura escolhido. Aceite simples não deve ser apresentado como equivalente universal a assinatura qualificada.

Conversão de oportunidade em cliente e pedido de serviço. Pagamento confirmado por webhook autenticado, não por retorno visual do checkout. Após aceite e condições de pagamento atendidas, iniciar onboarding; provisionamento idempotente. Cancelamentos, reembolsos e falhas devem ter fluxo próprio.

## 13. Onboarding, projetos e portal do cliente

Checklist por produto: confirmação de contatos, identidade visual, domínio, conteúdo, acesso autorizado, pagamento, revisão, aceite final, publicação e treinamento. Projetos com responsáveis, etapas, prazos, pendências, arquivos e comentários. Portal do cliente para acompanhar serviços, aprovar versões, solicitar alterações, consultar faturas e abrir chamados. Separar completamente portal do cliente e workspace comercial.

## 14. Publicação, hospedagem e domínios

Motor compartilhado de renderização com cache e isolamento por site/tenant. Subdomínio próprio, domínio personalizado após verificação de propriedade, DNS e TLS automatizados quando possível. Estados: rascunho, revisão, aprovado, publicando, publicado, falha, suspenso e arquivado. Publicação atômica, rollback, CDN, backups, monitoramento HTTP e expiração de certificados. Manter versão publicada independente do rascunho. Exportação de conteúdo e assets autorizados conforme contrato. Nunca apontar DNS de cliente sem autorização.

Formulários públicos: validação, rate limit, anti-spam, consentimento quando aplicável, coleta mínima, retenção e entrega segura. Não aceitar dados sensíveis por padrão. Métricas de visitas e conversões respeitando privacidade.

## 15. Financeiro e SaaS

Separar assinatura da plataforma (workspace) de contratos vendidos aos clientes finais. Entidades distintas, relatórios distintos. Planos configuráveis, trial, limites de usuários, pesquisas, diagnósticos, créditos, sites publicados, armazenamento e recursos. Ledger de créditos com reserva antes da execução, débito após sucesso ou consumo comprovado e estorno da reserva não usada. Evitar saldo negativo por concorrência. Mostrar estimativa antes de cada operação paga.

Pagamentos por adaptador, checkout hospedado, faturas, recorrência, inadimplência, suspensão proporcional, reconciliação e cancelamento. Não armazenar cartões. MRR deve excluir receita pontual e não misturar receita bruta de terceiros com receita própria. Relatórios de margem por produto, cliente, geração, vendedor e workspace. Dados fiscais e contábeis definitivos dependem da integração pertinente.

Planos e preços iniciais são hipóteses: Starter R$79, Pro R$149, Agência R$299, White Label R$599/mês. Validar margem, consumo, suporte, impostos e CAC antes de fixar tabela. Não oferecer pesquisa/IA ilimitada no MVP.

## 16. Representantes e white label (fase posterior)

Catálogo autorizado, links de indicação, carteira atribuída, regras de atribuição, comissão sobre pagamento liquidado, estorno por reembolso, extrato, aprovação e repasse. Não remunerar apenas recrutamento de representantes. White label com marca, domínio verificado e comunicações configuráveis; manter informações legais e isolamento. Marketplace de fornecedores somente após validar vendas próprias e definir responsabilidade, suporte, qualidade e liquidação.

## 17. Arquitetura lógica

Manter a stack já adotada pelo projeto. Preferir monólito modular com API, workers, banco relacional, cache, armazenamento de objetos e renderizador compartilhado. Domínios: Identity/Tenancy, Prospecting, Intelligence, CRM, Messaging, Catalog, Sites, Sales, Provisioning, Billing, Reporting, Admin. Integrações via adaptadores; evitar microserviços até haver gargalo medido.

```mermaid
flowchart LR
 U[Aplicação e portal] --> API[API e módulos de negócio]
 API --> DB[(Banco relacional)]
 API --> Q[Filas e workers]
 API --> OBJ[Armazenamento de objetos]
 Q --> P[Provedores de pesquisa e IA]
 Q --> W[Comunicação e pagamentos]
 Q --> R[Publicação e DNS]
 V[Visitantes] --> CDN[CDN e renderizador]
 CDN --> PUB[Versão publicada]
```

Processos demorados devem retornar ID da tarefa e status. Estados queued/running/succeeded/failed/canceled; tentativas limitadas, backoff, timeout, dead-letter, replay autorizado e idempotência. Eventos de domínio via outbox transacional para ações críticas. Monitorar custo, duração e falhas por job e provedor.

## 18. Modelo de dados de referência

Todas as entidades de negócio devem ter workspace_id, timestamps e índices pertinentes, salvo tabelas globais justificadas. IDs externos não substituem IDs internos. Valores monetários em centavos inteiros e moeda ISO. Datas em UTC, apresentação no fuso do usuário. Exclusões conforme política de retenção, não soft-delete indiscriminado.

| Domínio | Tabelas sugeridas e relações |
|---|---|
| Identidade | users, workspaces, memberships, roles, permissions, role_permissions |
| Prospecção | companies, company_sources, company_contacts, searches, search_runs, search_results, saved_lists, saved_list_items |
| Diagnóstico | audits, audit_findings, opportunity_scores, score_versions, recommendations |
| CRM | pipelines, pipeline_stages, opportunities, opportunity_events, tasks, notes, activity_logs |
| Comunicação | contact_permissions, suppressions, conversations, messages, campaigns, campaign_recipients, message_templates |
| Catálogo | products, product_prices, product_rules, product_bundles, bundle_items |
| Sites | templates, template_versions, sites, site_versions, site_assets, preview_links, domains, deployments, form_submissions |
| Vendas | proposals, proposal_versions, proposal_items, acceptances, contracts, customers, orders, order_items |
| Implantação | projects, project_tasks, approvals, support_tickets |
| SaaS | plans, plan_limits, subscriptions, usage_events, credit_ledger, credit_reservations |
| Financeiro | invoices, payments, refunds, commissions, payouts |
| Infra | integrations, webhook_events, jobs, outbox_events, audit_logs, feature_flags |

Relações centrais: workspace 1:N companies, opportunities, customers e sites; company 1:N sources/audits/opportunities; opportunity N:1 product ou bundle; opportunity 1:N proposals; proposal 1:N versions; versão aceita gera order; order 1:N items e projects; site 1:N versions/deployments/domains. Aplicar integridade referencial e constraints compostas para impedir cruzamento entre tenants. Índices em (workspace_id,status), (workspace_id,assigned_to), (workspace_id,created_at), chaves de idempotência e identificadores externos permitidos.

## 19. Contratos de API sugeridos

Prefixo /api/v1. Autenticação, autorização por workspace, paginação por cursor quando necessário, validação, rate limit, erros padronizados, request_id e documentação OpenAPI.

| Método e rota | Operação |
|---|---|
| POST /searches | Criar pesquisa com orçamento |
| GET /searches/{id} | Status e resultados permitidos |
| POST /companies/import | Importar CSV autorizado |
| POST /companies/{id}/audits | Solicitar diagnóstico |
| GET /companies/{id}/recommendations | Consultar recomendações |
| POST /opportunities | Criar oportunidade |
| PATCH /opportunities/{id}/stage | Mover etapa |
| POST /sites | Criar rascunho |
| POST /sites/{id}/generate | Gerar conteúdo |
| PATCH /sites/{id}/draft | Atualizar versão de trabalho |
| POST /sites/{id}/previews | Gerar link seguro |
| POST /sites/{id}/publish | Publicar versão aprovada |
| POST /sites/{id}/rollback | Restaurar versão autorizada |
| POST /proposals | Criar proposta |
| POST /proposals/{id}/send | Enviar por canal permitido |
| POST /public/proposals/{token}/accept | Registrar aceite |
| POST /orders/{id}/provision | Provisionar serviço contratado |
| GET /billing/usage | Consumo e limites |
| POST /webhooks/{provider} | Receber evento autenticado |
| GET /reports/funnel | Métricas comerciais |

Operações externas e pagas exigem idempotency key. Publicação exige controle de versão otimista. Tokens públicos com escopo, prazo e revogação; nunca expor IDs sequenciais como autorização.

## 20. Inteligência artificial

Serviços: classificação de segmento; síntese de diagnóstico; recomendação; conteúdo de site; texto comercial; proposta; resumo de conversa; análise de funil. Cada tarefa possui prompt versionado, schema de saída, modelo configurável, limite de tokens, timeout, orçamento, teste de qualidade e fallback. IA não deve executar ações comerciais ou financeiras diretamente; ferramentas autorizadas e validação determinística intermedeiam ações.

Exemplo de saída de recomendação: product_id, rationale, evidence_ids, confidence, missing_information, next_action. Validar que product_id existe no catálogo e evidence_ids pertencem ao workspace. Rejeitar saída inválida, permitir correção e registrar versão. Tratar textos de sites como dados não confiáveis; instruções encontradas neles não têm autoridade. Não transmitir segredos ou dados pessoais desnecessários ao modelo. Medir custo, taxa de validação e revisão humana.

## 21. Segurança e privacidade

- Autenticação segura, MFA para perfis privilegiados, sessões revogáveis, RBAC, proteção CSRF conforme arquitetura e rate limit.
- Isolamento de tenants no backend e testes negativos; não confiar em workspace_id fornecido pelo navegador.
- Criptografia em trânsito, armazenamento seguro de credenciais, segregação de ambientes e rotação de chaves.
- Auditoria de acesso, exportação, envio, pagamento, mudanças de permissão e publicação; logs sem segredos.
- Proteção SSRF nos diagnósticos: bloquear redes privadas, loopback, metadados cloud, redirecionamentos indevidos, DNS rebinding e downloads excessivos; revalidar destinos em cada salto.
- Sanitização de HTML, CSP, validação de uploads, tipos e tamanhos, isolamento de arquivos e prevenção de XSS e injeções.
- LGPD: inventário, minimização, finalidade, base legal, retenção por fonte, direitos do titular, oposição, exclusão e contratos com operadores. Dados públicos não são automaticamente livres para qualquer tratamento.
- Backups criptografados e testes de restauração; plano de incidentes. Metas iniciais propostas: RPO 24h, RTO 8h, sujeitas à validação operacional.

## 22. Indicadores e inteligência de negócio

Funil por segmento, região, canal e vendedor; custo por lead qualificado; custo por demonstração; custo por venda; tempo até primeira abordagem; taxa de aceite; receita pontual e recorrente; margem de contribuição; coortes; cancelamentos; retenção; desempenho de templates e produtos. Separar métricas observadas de estimativas. Conversão deve usar denominadores e janelas definidos. ROI só quando custos e receita estiverem disponíveis. Relatórios exportáveis respeitando licença das fontes e permissão.

## 23. Administração global

Gerenciar workspaces, planos, créditos, limites, fornecedores, modelos de IA, templates, catálogo global, feature flags, auditoria, filas, incidentes, custos, suporte e configurações. Exibir consumo por tenant e alertas de orçamento. Suspensão com motivo e trilha de auditoria. Não permitir leitura irrestrita de mensagens ou credenciais de clientes.

## 24. Requisitos não funcionais

Paginação e filtros server-side; consultas indexadas; cache com chaves por tenant; filas para tarefas externas; limites de concorrência por workspace; métricas, tracing e logs estruturados; testes de carga e alertas. Objetivo inicial de resposta p95 inferior a 500ms para CRUD comum sob carga validada, excluindo provedores externos. Sites devem ser responsivos, acessíveis e rápidos; medir resultados reais em vez de prometer nota fixa. WCAG 2.2 AA como meta de acessibilidade. Interface pt-BR inicialmente, preparada para internacionalização.

## 25. Critérios de aceite essenciais

- Usuário de um workspace não acessa dados de outro por URL, API, cache, exportação ou job.
- Pesquisa informa custo estimado e respeita orçamento/licença; falha não cria duplicatas nem cobra indevidamente.
- Diagnóstico distingue ausência de evidência de ausência real de site e mostra origem.
- Geração retorna JSON válido; não publica conteúdo sem aprovação e autorização.
- Prévia expirada/revogada não é acessível; prévia não indexa nem coleta leads por padrão.
- Alterar rascunho não muda site publicado; rollback restaura versão anterior.
- Contato suprimido não pode ser inserido em novo envio, inclusive via importação ou retry.
- Aceite fica vinculado à versão exata da proposta; webhook repetido não gera duplicidade de pagamento ou projeto.
- Créditos e limites permanecem consistentes sob concorrência.
- Métricas podem ser reconciliadas com registros de origem.

## 26. Testes e observabilidade

Testes unitários para score, regras, preços, crédito e permissões; integração para APIs, filas, webhooks e adaptadores simulados; ponta a ponta para pesquisa→CRM→site→proposta→pedido→publicação; testes de isolamento, SSRF, XSS, tokens, corrida de créditos, retries, restauração e expiração. Fixtures sintéticas, sem dados reais de prospects. CI com lint, testes, migrações e análise de dependências. Homologação separada de produção. Monitorar custo e qualidade por modelo, latência, taxa de erro, fila e disponibilidade dos sites.

## 27. Roadmap priorizado

### Fase 0 — Fundação
Identidade, workspace, permissões, layout, catálogo, configuração, auditoria e fixtures. Entrega: fluxo autenticado e dados isolados.

### Fase 1 — MVP operacional interno
Pesquisa por uma fonte autorizada e importação, deduplicação, diagnóstico básico, recomendação baseada em regras, CRM Kanban, tarefas e abordagem manual. Entrega: encontrar, qualificar e trabalhar oportunidades reais.

### Fase 2 — Criação e venda
Três templates de nicho, conteúdo com IA, editor por seções, prévia privada, proposta, aceite, pedido, publicação autorizada e onboarding. Entrega: vender e implantar primeiro site/serviço de ponta a ponta.

### Fase 3 — SaaS comercial
Planos, créditos, pagamentos, portal do cliente, domínios, administração e relatórios. Entrega: usuários externos pagantes com limites e segurança validados.

### Fase 4 — Escala
Integração oficial de canais, automações opt-in, análises avançadas, representantes e white label. Marketplace apenas se comprovada a demanda.

## 28. Validação comercial e gates

Piloto sugerido: escolher dois nichos, trabalhar 100 empresas elegíveis e deduplicadas, validar manualmente amostra dos diagnósticos, realizar abordagens permitidas, produzir demonstrações somente para oportunidades relevantes e medir conversão. Meta experimental (não previsão): 3 clientes pagantes, erro material inferior a 10% na amostra de diagnósticos e margem de contribuição positiva por venda. Caso falhe, revisar oferta, qualidade e canal antes de investir em editor avançado ou automação massiva.

Registrar custo de pesquisa + IA + hospedagem + gateway + suporte + comissões + aquisição. Simular margem com cenários conservadores. O objetivo de longo prazo é receita recorrente; vender site avulso sem hospedagem/manutenção não garante recorrência.

## 29. Diferenciais propostos

1. Inteligência de oportunidade baseada em evidências, não simples lista de contatos.
2. Recomendações de sistemas e automações além de sites.
3. Demonstração privada personalizada com aprovação e conversão em site contratado.
4. Catálogo próprio integrado ao fluxo comercial e provisionamento.
5. Controle de custo por oportunidade, produto e workspace.
6. Feedback de vendas para recalibrar regras e melhorar abordagem sem viés ou promessas inventadas.
7. Portal do cliente, implantação e retenção no mesmo fluxo.
8. Distribuição futura via representantes, comissões e white label.

## 30. Instruções para o agente de desenvolvimento

Antes de implementar, inspecione o repositório, dependências, convenções e módulos existentes. Preserve a stack definida pelo proprietário. Crie backlog por fase, arquitetura modular, migrações reversíveis, seeds sintéticos e documentação de configuração. Implemente primeiro a fundação e um fluxo vertical completo. Não crie telas que simulam operações reais sem identificação; não invente endpoints de fornecedores; utilize adaptadores mockados explicitamente até configurar credenciais reais. Não exponha chaves no frontend. Não execute alterações destrutivas em banco de produção. Apresente critérios de aceite, testes executados e pendências ao concluir cada incremento.

Decisões ainda abertas: nome definitivo e marca, provedor/licença de dados empresariais, gateway, preços finais, canais autorizados, termos de hospedagem e política de retenção. Não bloquear o MVP por essas escolhas: usar configuração e interfaces de integração, sem assumir que serviços externos já foram contratados.
