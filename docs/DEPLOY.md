# Implantação do LeadForge na VPS AuroraTech

Padrão da VPS: [VPS_AuroraTech_Padrao_Projetos.md](VPS_AuroraTech_Padrao_Projetos.md) (CyberPanel + OpenLiteSpeed + PHP 8.3 + MariaDB 10.11). **Um único domínio**, como no NetShark: `leadforge.teatende.online`. O Laravel atende `/api/*` e `/up`; o front (React) compilado fica na mesma pasta `public/` e responde a todo o resto. Mesma origem, então **não há CORS**.

Estado verificado da VPS em 2026-12-06 (somente leitura): Ubuntu 22.04, PHP 8.3.33 (`lsphp83`), `composer83` 2.10, MariaDB 10.11, Supervisor instalado, 71 GB livres, 18 sites/serviços já em produção. Nada do LeadForge foi criado lá ainda.

## 0. Antes de tudo
- Repositório Git privado com o projeto inteiro (backend na raiz, `frontend/` junto) e *deploy key* somente leitura (alias `github-leadforge` em `/root/.ssh/config`, como o NetShark faz).
- DNS no Cloudflare: registro **A** `leadforge` (em `teatende.online`) → `173.212.253.113`, **DNS only** até emitir o SSL; depois Full (strict).

## 1. Site no CyberPanel
Domínio `leadforge.teatende.online`, **PHP 8.3**, sem "Create Mail Domain", sem "OpenLiteSpeed + Apache". Emitir SSL: `cyberpanel issueSSL --domainName leadforge.teatende.online` (o CyberPanel cria antes um certificado autoassinado; com o Cloudflare em laranja o modo Full funciona, mas prefira Full strict depois do Let's Encrypt). Depois de emitir, confira se o `docRoot` do vhost continuou em `$VH_ROOT/leadforge/public`. Código em `/home/leadforge.teatende.online/leadforge` e, no vHost Conf:
```
docRoot  $VH_ROOT/leadforge/public
```
e o handler PHP em `lsphp83`. Descubra o usuário Linux do site com `ls -lah /home` (ex.: `leadXXXX`).

## 2. Banco (um banco e um usuário por sistema)
```sql
CREATE DATABASE leadforge CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'leadforge'@'localhost' IDENTIFIED BY 'SENHA_FORTE_GERADA';
GRANT ALL PRIVILEGES ON leadforge.* TO 'leadforge'@'localhost';
FLUSH PRIVILEGES;
```
A senha vai só para o `.env` do servidor (`chmod 600`), nunca para o Git, chat ou documentos.

## 3. Código e API
```bash
cd /home/leadforge.teatende.online
git clone git@github-leadforge:NiloMala/leadforge.git leadforge && cd leadforge   # cuidado: nao deixe um 'umask 077' ativo, senao os arquivos ficam 700/600 e o site responde 403
git config --global --add safe.directory $PWD
composer83 install --no-dev --optimize-autoloader
cp .env.example .env          # editar (abaixo)
/usr/local/lsws/lsphp83/bin/php artisan key:generate
/usr/local/lsws/lsphp83/bin/php artisan migrate --force
/usr/local/lsws/lsphp83/bin/php artisan db:seed --class=AccessSeeder --force   # papeis/permissoes. NUNCA o db:seed completo em producao
chown -R USUARIO_SITE:USUARIO_SITE .
find . -path ./.git -prune -o -type d -exec chmod 755 {} + ; find . -path ./.git -prune -o -type f -exec chmod 644 {} +
find storage bootstrap/cache -type d -exec chmod 775 {} + ; find storage bootstrap/cache -type f -exec chmod 664 {} + ; chmod 600 .env ; chmod +x artisan
git config core.fileMode false
# rode os comandos artisan seguintes como o usuario do site (sudo -u USUARIO_SITE ...), para nao criar logs de root em storage/
/usr/local/lsws/lsphp83/bin/php artisan config:cache && /usr/local/lsws/lsphp83/bin/php artisan route:cache
```
`.env` de produção:
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://leadforge.teatende.online
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=leadforge
DB_USERNAME=leadforge
DB_PASSWORD=...
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
LEADFORGE_SEARCH_PROVIDER=demo
```
O `public/.htaccess` do repositório já faz o roteamento API/SPA e repassa o cabeçalho `Authorization`.

## 4. Front-end (compilado na sua máquina; não há Node na VPS)
```bash
cd frontend && npm ci && VITE_API_URL=/api/v1 npm run build
tar czf - -C dist . | ssh servidor "set -e; cd /home/leadforge.teatende.online/leadforge/public; tar xzf -; chown -R USUARIO_SITE:USUARIO_SITE index.html assets; find assets -type d -exec chmod 755 {} +; find assets -type f -exec chmod 644 {} +; chmod 644 index.html"
```
(`VITE_API_URL=/api/v1` é relativo de propósito: mesma origem. No Git Bash do Windows use `MSYS_NO_PATHCONV=1` antes do comando, senão `/api/v1` vira `C:/Program Files/Git/api/v1` dentro do bundle; confira com `grep -c "Program Files" dist/assets/*.js`, que deve dar 0.)

**DNS do domínio `teatende.online`:** hoje existe um curinga `*.teatende.online` apontando para a Vercel, herança de um fluxo antigo. **Decisão: os sites de demonstração das empresas NÃO sairão pela Vercel; serão servidos pela própria VPS.** O registro A específico `leadforge` → IP da VPS tem precedência sobre qualquer curinga, então o LeadForge não depende dessa limpeza. Quando o módulo de produção de sites for construído, o curinga passa a apontar para a VPS (A `*` → IP, com proxy do Cloudflare) e um vHost curinga serve `/home/.../sites/{slug}/` por subdomínio, com certificado de origem do Cloudflare. Antes de apontar o curinga para a VPS, confirme qual é o vHost padrão do OpenLiteSpeed, para que um subdomínio inexistente nunca caia na aplicação de outro sistema. Na fábrica de sites, reserve nomes de subdomínio que nunca podem ser gerados: `leadforge`, `hub`, `app`, `api`, `www` e os dos demais sistemas.

## 5. Fila (obrigatório)
Pesquisas e diagnósticos são assíncronos: **sem worker ficam eternamente em `queued`**.
```ini
; /etc/supervisor/conf.d/leadforge-worker.conf
[program:leadforge-worker]
command=/usr/local/lsws/lsphp83/bin/php /home/leadforge.teatende.online/leadforge/artisan queue:work --sleep=3 --tries=3 --timeout=120
user=USUARIO_SITE
autostart=true
autorestart=true
stopasgroup=true
stdout_logfile=/var/log/leadforge-worker.log
```
`supervisorctl reread && supervisorctl update`. Após cada deploy: `php artisan queue:restart`.

## 6. Primeiro workspace
```bash
/usr/local/lsws/lsphp83/bin/php artisan leadforge:workspace:create "Minha Agencia" dono@exemplo.com
/usr/local/lsws/lsphp83/bin/php artisan leadforge:credits:grant minha-agencia 100
```
A senha temporária do dono é impressa uma única vez: guarde e troque.

## 7. Atualizações
```bash
cd /home/leadforge.teatende.online/leadforge && git pull
composer83 install --no-dev --optimize-autoloader
/usr/local/lsws/lsphp83/bin/php artisan migrate --force
/usr/local/lsws/lsphp83/bin/php artisan config:cache && /usr/local/lsws/lsphp83/bin/php artisan route:cache
/usr/local/lsws/lsphp83/bin/php artisan queue:restart
curl -s -o /dev/null -w '%{http_code}\n' https://leadforge.teatende.online/up
```
Se o front mudou, repita a seção 4.

## 8. Checklist
- [ ] `APP_DEBUG=false`; `.env` com `chmod 600`; `https://leadforge.teatende.online/.env` retorna 404
- [ ] SSL válido; Cloudflare em Full (strict)
- [ ] `/up` = 200; `/` abre o login; `/api/v1/me` sem token = 401 (JSON)
- [ ] Worker ativo (`supervisorctl status`); teste: uma pesquisa pela tela chega a `succeeded`
- [ ] `php artisan test` rodado em **MariaDB** de homologação (a suíte local usa SQLite)
- [x] Backup do banco `leadforge`: `/opt/backups/backup-leadforge.sh` (cron 03:40; dump gzip + `.env`, retenção 7 dias, em `/opt/backups/leadforge/`, log em `/var/log/backup-leadforge.log`). Restaurar: `gunzip -c db_*.sql.gz | mysql -u leadforge -p leadforge`. Falta copiar para fora da VPS (rclone/rsync) — um backup só no mesmo disco não cobre perda do servidor.
- [ ] Regra de WAF no Cloudflare limitando tentativas em `POST /api/v1/auth/login` (a API já limita a 5/min por e-mail+IP)
- [ ] Provedores reais só depois de contrato/licença e de implementar proteção SSRF no diagnóstico real (`demo` é fictício)

## Sites de proposta (`*.teatende.online`) — fábrica de sites

Os sites gerados pela plataforma são servidos **pelo próprio Laravel**, por Host (`{subdominio}.teatende.online`), sem Vercel.

1. **DNS (Cloudflare):** o registro curinga `*` de `teatende.online` deve ser `A → 173.212.253.113` (proxied), **não** o CNAME antigo da Vercel. Subdomínios já existentes (barbeiros, n8n, etc.) continuam como estão: registros específicos têm prioridade sobre o curinga.
2. **OpenLiteSpeed (feito em 06/12/2026):** nos 3 listeners de `/usr/local/lsws/conf/httpd_config.conf` (Default, SSL, SSL IPv6) a linha `map leadforge.teatende.online ...` recebeu `, *.teatende.online` (backup: `httpd_config.conf.bak-pre-wildcard-*`). Hosts com mapa próprio têm prioridade. **Atenção:** o CyberPanel pode regravar esse arquivo ao criar/remover sites pela interface; se os sites de proposta passarem a dar 404 do servidor, reaplique. Antes: adicionar `*.teatende.online` como alias do vhost `leadforge.teatende.online` e reiniciar (`lswsctrl restart`). PHP do CLI para o artisan: `/usr/local/lsws/lsphp83/bin/php` (o `php` padrão é 8.1). Após `git pull`, rode `route:clear && route:cache` (o cache de rotas fica velho). Hosts que já têm vhost próprio não são afetados.
3. **SSL:** o certificado Let's Encrypt atual cobre só `leadforge.teatende.online`. Para o curinga, usar **Cloudflare SSL "Full"** (origem com certificado autoassinado/Origin CA aceito) ou um certificado curinga por DNS-01 / Cloudflare Origin CA (`*.teatende.online`) instalado no vhost.
4. **`.env` (opcional):** `LEADFORGE_SITES_DOMAIN=teatende.online`, `LEADFORGE_APP_HOST=leadforge.teatende.online`.
5. **Após o deploy:** `php artisan migrate --force` e `php artisan db:seed --class=AccessSeeder --force` (concede `sites.view/manage` aos papéis; idempotente) e `php artisan config:clear`.
6. **Subdomínios reservados** (nunca viram site): lista em `config/leadforge.php` → `sites.reserved_subdomains` (inclui os sistemas existentes). Mantenha-a atualizada ao criar novos subdomínios fora desta aplicação.
7. **Regra de Host no `public/.htaccess`:** qualquer host diferente de `leadforge.teatende.online`/localhost vai ao Laravel (404 se não houver site).
8. **Imagens e fontes dos modelos** ficam em `public/site-assets/` e são servidas como arquivos estáticos em qualquer host (a regra de Host do `.htaccess` exclui `/site-assets/`). **O OpenLiteSpeed guarda o `.htaccess` em cache** (o cron de auto-reload do CyberPanel só olha `public_html`): depois de alterar o `.htaccess` neste projeto, rode `/usr/local/lsws/bin/lswsctrl restart` (reinício gracioso). O Cloudflare também guarda respostas 404 desses arquivos por alguns minutos.

## Programa de parceiros (comissões)

- Migração `2026_12_07_000009` (tabelas `partner_products`, `referral_codes`, `referral_conversions`) e nova permissão `partners.view` (papéis `owner` e `sales_manager`): após o deploy rode `migrate --force` e `db:seed --class=AccessSeeder --force`.
- Catálogo e extrato são geridos pelo superadmin via API (`/api/v1/admin/partner-products`, `/admin/referral-conversions`). **Nenhum produto parceiro vem cadastrado** e a comissão (%) é definida por produto: cadastre BarberFlow, CliniGest etc. com os percentuais acordados.
- Fluxo manual v1: cliente indicado paga no sistema parceiro → superadmin registra a conversão com o código `ref` do assinante e o valor LIQUIDADO (idempotente por `external_ref`) → `approve` → `pay`; `reverse` em reembolso. Não há pagamento automático nem rastreamento automático do `?ref=` nos sistemas parceiros (eles precisam gravar o `ref` do cadastro e informá-lo ao superadmin).

## Propostas, pedidos e relatórios (PRD §12, §13, §22)

- Migração `2026_12_09_000010` (`proposals`, `proposal_versions`, `proposal_acceptances`, `orders`) e permissões novas `proposals.view/manage`, `orders.view/manage`, `reports.view`: após o deploy rode `migrate --force`, `db:seed --class=AccessSeeder --force` e `route:clear && route:cache`.
- Papéis: `owner` e `sales_manager` têm tudo; `salesperson` cria/edita/envia propostas e só vê pedidos; `designer` não vê nada disso. Confirmar pagamento, mexer no checklist, cancelar e reembolsar exigem `orders.manage`.
- Fluxo: rascunho → **enviar** (trava a versão, gera o link; o token só aparece na resposta do envio, o banco guarda só o hash) → cliente aceita/recusa em `/api/v1/public/proposals/{token}` (30 req/min por IP+token) → aceite cria **1 pedido** (idempotente) e move a oportunidade para "Ganho". Editar após o envio cria a versão seguinte e **revoga o link anterior**. O link público fica em `https://{LEADFORGE_APP_HOST}/proposta/{token}`: esse caminho é uma rota do **front** (React), que consome a API pública.
- O aceite é simples (nome, e-mail, data, IP e hash do conteúdo): **não equivale a assinatura qualificada** e a página pública diz isso.
- Pagamento: v1 é **manual** (`POST orders/{id}/payment`, auditado). Quando houver provedor de pagamento, a confirmação deve vir de webhook autenticado, nunca do retorno visual do checkout (PRD §12).
- Relatórios: `GET reports/revenue` (MRR só de pedidos pagos e ativos, separado da receita pontual; é receita de contratos vendidos a clientes finais, não da assinatura da plataforma) e `GET reports/proposals` (taxa de aceite sobre as enviadas no período; `null` quando não houve envio).

## Máquina de prospecção: segmento, score automático e SaaS parceiros no catálogo

- Migração `2026_12_12_000011` (`companies.segment_inferred`, `products.partner_product_id`): rode `migrate --force`. Sem permissões novas.
- **Segmento inferido:** empresas sem segmento declarado recebem um segmento deduzido da categoria do Google e do nome (`Segments::infer`, regras por palavra, sem acento; nunca chuta: sem indício fica vazio). Fica marcado `segment_inferred = true` e deixa de ser inferido quando alguém edita o segmento.
- **Score e recomendações automáticos:** toda empresa criada/atualizada por pesquisa, CSV, cadastro manual ou revisão de duplicata é pontuada na hora, só com dados já observados (sem custo de crédito nem rede). O score continua honesto: mostra a cobertura e não inventa a dimensão "lacuna digital" sem diagnóstico.
- **Diagnóstico automático (opcional):** `auto_audit: true` na pesquisa diagnostica as empresas **com site**, 1 crédito cada, até `leadforge.search.auto_audit_max` (25) por pesquisa; sem saldo, para sem derrubar a pesquisa. `searches/estimate` devolve `auto_audit_max_credits`.
- **SaaS parceiros no catálogo:** cada SaaS parceiro ativo vira produto `system` no catálogo do workspace (preço mensal do parceiro, segmentos, `partner` com comissão e link de indicação). Entra sozinho ao criar o workspace e quando o superadmin cria/altera o parceiro; `POST catalog/partner-products/sync` faz sob demanda. Produto desligado pelo usuário nunca é reativado pela sincronização.
- **Preencher o que já existe em produção** (empresas antigas sem segmento/score e catálogo dos workspaces atuais):
  ```bash
  sudo -u USUARIO_SITE /usr/local/lsws/lsphp83/bin/php artisan leadforge:intelligence:refresh --dry-run   # mostra o que mudaria
  sudo -u USUARIO_SITE /usr/local/lsws/lsphp83/bin/php artisan leadforge:intelligence:refresh             # aplica (--workspace=slug, --all para recalcular todos)
  ```
