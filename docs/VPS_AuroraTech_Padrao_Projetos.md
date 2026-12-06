# VPS AuroraTech — Padrão de Ambiente e Deploy Laravel

> Documento-base para colar em cada projeto no VSCode e dar contexto para a IA sobre a infraestrutura da VPS, stacks usadas, caminhos, padrões de deploy e convenções.
>
> **IMPORTANTE:** nunca colocar senhas, API keys, tokens, secrets, chaves privadas ou conteúdo real de arquivos `.env` neste documento.

---

# 1. Visão geral da VPS

## Sistema operacional
- Ubuntu 22.04 LTS
- Hostname:
  - `painel.auroratech.online`

## Painel
- CyberPanel
- OpenLiteSpeed
- Painel:
  - `https://painel.auroratech.online:8090`

## Firewall
- Gerenciador oficial: `firewalld`
- **NÃO usar UFW**
- Interface pública:
  - `eth0`
- Portas públicas mantidas:
  - `22/tcp` — SSH
  - `80/tcp` — HTTP
  - `443/tcp` — HTTPS
  - `443/udp` — HTTP/3 / QUIC
  - `8090/tcp` — CyberPanel

---

# 2. Stack principal para aplicações web

## Backend
- Laravel
- PHP 8.3
- MariaDB 10.11
- Composer 2

## Servidor web
- OpenLiteSpeed
- Gerenciado pelo CyberPanel

## Banco de dados
- MariaDB local
- Um banco por sistema
- Um usuário de banco por sistema
- Não usar usuário administrativo da VPS dentro do `.env` das aplicações

## Cache / filas
- Redis disponível em Docker
- Pode ser usado por aplicações Laravel quando necessário

## Processos em background
- Laravel Scheduler via cron
- Laravel Queue Worker via Supervisor ou systemd quando necessário

---

# 3. PHP

## PHP padrão do sistema
O PHP CLI padrão pode continuar sendo o PHP usado internamente pelo CyberPanel.

Exemplo atual:
```bash
php -v
```

Pode retornar PHP 8.0.

**Não alterar o PHP global do sistema sem necessidade.**

## PHP 8.3 do OpenLiteSpeed

Executável CLI:

```bash
/usr/local/lsws/lsphp83/bin/php
```

LSAPI:

```bash
/usr/local/lsws/lsphp83/bin/lsphp
```

Versão validada:

```text
PHP 8.3.33
```

## Extensões já validadas

- bcmath
- ctype
- curl
- fileinfo
- intl
- libxml
- mbstring
- mysqli
- mysqlnd
- openssl
- pdo_mysql
- pdo_pgsql
- pdo_sqlite
- tokenizer
- xml
- xmlreader
- xmlwriter
- zip

---

# 4. Composer

Composer instalado em:

```bash
/usr/bin/composer
```

Foi criado um atalho específico para rodar Composer com PHP 8.3:

```bash
/usr/local/bin/composer83
```

Uso:

```bash
composer83 install
composer83 update
composer83 dump-autoload
composer83 create-project laravel/laravel projeto
```

Internamente o atalho executa:

```bash
/usr/local/lsws/lsphp83/bin/php /usr/bin/composer
```

---

# 5. MariaDB

## Versão

```text
MariaDB 10.11
```

## Acesso local administrativo

O servidor permite administração local pelo terminal.

Exemplo:

```bash
mysql
```

ou:

```bash
mysql -u admin -p
```

## Padrão por projeto

Cada sistema deve ter:

```text
Banco: sistema_nome
Usuário: sistema_nome
Host: localhost
```

Exemplo:

```sql
CREATE DATABASE sistema_nome
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER 'sistema_nome'@'localhost'
IDENTIFIED BY 'SENHA_FORTE';

GRANT ALL PRIVILEGES ON sistema_nome.* TO 'sistema_nome'@'localhost';

FLUSH PRIVILEGES;
```

No `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sistema_nome
DB_USERNAME=sistema_nome
DB_PASSWORD=COLOCAR_SENHA_REAL_APENAS_NO_SERVIDOR
```

---

# 6. phpMyAdmin

Subdomínio:

```text
https://php.auroratech.online
```

Instalação usada pelo site:

```bash
/home/php.auroratech.online/public_html
```

Origem da cópia:

```bash
/usr/local/CyberCP/public/phpmyadmin
```

A cópia externa usa:

```php
$cfg['Servers'][$i]['auth_type'] = 'cookie';
```

O phpMyAdmin interno do CyberPanel deve permanecer intacto.

---

# 7. Estrutura padrão dos sites CyberPanel

Ao criar um novo site no CyberPanel:

```text
/home/DOMINIO/
```

Exemplo:

```bash
/home/app.auroratech.online
```

Estrutura padrão:

```text
/home/DOMINIO/
├── logs/
├── public_html/
└── ...
```

Para Laravel, o projeto deve ficar fora do `public_html`.

Padrão recomendado:

```text
/home/DOMINIO/
├── laravel/
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── public/
│   ├── resources/
│   ├── routes/
│   ├── storage/
│   ├── vendor/
│   ├── .env
│   ├── artisan
│   └── composer.json
├── logs/
└── public_html/
```

O OpenLiteSpeed deve apontar diretamente para:

```bash
/home/DOMINIO/laravel/public
```

---

# 8. Vhost OpenLiteSpeed

Arquivos de vhost ficam em:

```bash
/usr/local/lsws/conf/vhosts/DOMINIO/vhost.conf
```

Exemplo:

```bash
/usr/local/lsws/conf/vhosts/app.auroratech.online/vhost.conf
```

## Document root Laravel

Linha esperada:

```text
docRoot                   /home/DOMINIO/laravel/public
```

## PHP 8.3

No `extprocessor`, o caminho deve ser:

```text
path                    /usr/local/lsws/lsphp83/bin/lsphp
```

## Exemplo de scripthandler

```text
scripthandler  {
  add                     lsapi:USUARIO_DO_SITE php
}
```

## Validação da configuração

Sempre validar antes de reiniciar:

```bash
/usr/local/lsws/bin/openlitespeed -t
```

Depois:

```bash
systemctl restart lsws
```

---

# 9. Criação padrão de site Laravel

## 1. Criar site no CyberPanel

Configuração:

```text
Domain: app.exemplo.com
PHP: 8.3
Mail Domain: desmarcado
OpenLiteSpeed + Apache Premium: não usar
```

## 2. Criar projeto

```bash
cd /home/DOMINIO
composer83 create-project laravel/laravel laravel
```

Ou, em projeto existente:

```bash
cd /home/DOMINIO
git clone REPOSITORIO laravel
cd laravel
composer83 install
```

---

# 10. Permissões Laravel

Descobrir o usuário Linux criado pelo CyberPanel:

```bash
ls -lah /home
```

Exemplo:

```text
appau9101
```

Aplicar ownership:

```bash
chown -R USUARIO:USUARIO /home/DOMINIO/laravel
```

Permissões necessárias:

```bash
chmod -R 775 /home/DOMINIO/laravel/storage
chmod -R 775 /home/DOMINIO/laravel/bootstrap/cache
```

Evitar:

```bash
chmod -R 777
```

---

# 11. Configuração do `.env`

Padrão recomendado:

```env
APP_NAME="Nome do Sistema"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://DOMINIO

LOG_CHANNEL=stack
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=BANCO
DB_USERNAME=USUARIO
DB_PASSWORD=SENHA

SESSION_DRIVER=database
SESSION_LIFETIME=120

CACHE_STORE=database

QUEUE_CONNECTION=database
```

Depois:

```bash
/usr/local/lsws/lsphp83/bin/php artisan key:generate
/usr/local/lsws/lsphp83/bin/php artisan config:clear
```

---

# 12. Migrações

Rodar:

```bash
/usr/local/lsws/lsphp83/bin/php artisan migrate --force
```

Em projeto novo, validar:

```bash
mysql -u USUARIO -p -D BANCO -e "SHOW TABLES;"
```

---

# 13. Storage público

Quando o projeto usar uploads públicos:

```bash
/usr/local/lsws/lsphp83/bin/php artisan storage:link
```

Depois confirmar:

```bash
ls -lah public/storage
```

---

# 14. Otimizações Laravel em produção

Após deploy:

```bash
/usr/local/lsws/lsphp83/bin/php artisan optimize:clear
/usr/local/lsws/lsphp83/bin/php artisan config:cache
/usr/local/lsws/lsphp83/bin/php artisan route:cache
/usr/local/lsws/lsphp83/bin/php artisan view:cache
```

Se alguma aplicação usar closures nas rotas e o `route:cache` falhar, não insistir; revisar as rotas antes.

---

# 15. Scheduler Laravel

Adicionar ao cron:

```cron
* * * * * cd /home/DOMINIO/laravel && /usr/local/lsws/lsphp83/bin/php artisan schedule:run >> /dev/null 2>&1
```

Ver crontab:

```bash
crontab -l
```

Editar:

```bash
crontab -e
```

---

# 16. Queue Worker

Quando o sistema usar filas Laravel, preferir processo permanente via Supervisor ou systemd.

Exemplo de execução manual:

```bash
cd /home/DOMINIO/laravel
/usr/local/lsws/lsphp83/bin/php artisan queue:work
```

Produção:

```bash
/usr/local/lsws/lsphp83/bin/php artisan queue:work \
  --sleep=3 \
  --tries=3 \
  --timeout=120
```

Após deploy de código:

```bash
/usr/local/lsws/lsphp83/bin/php artisan queue:restart
```

---

# 17. SSL

Certificados ficam em:

```bash
/etc/letsencrypt/live/DOMINIO/
```

Arquivos usados pelo vhost:

```text
privkey.pem
fullchain.pem
```

No vhost:

```text
vhssl  {
  keyFile                 /etc/letsencrypt/live/DOMINIO/privkey.pem
  certFile                /etc/letsencrypt/live/DOMINIO/fullchain.pem
  certChain               1
}
```

## Emissão manual com acme.sh

Quando necessário, usar Let's Encrypt Production explicitamente:

```bash
/root/.acme.sh/acme.sh \
  --issue \
  --force \
  --server letsencrypt \
  -d DOMINIO \
  -w /usr/local/lsws/Example/html
```

Depois:

```bash
mkdir -p /etc/letsencrypt/live/DOMINIO

/root/.acme.sh/acme.sh \
  --install-cert \
  -d DOMINIO \
  --ecc \
  --key-file /etc/letsencrypt/live/DOMINIO/privkey.pem \
  --fullchain-file /etc/letsencrypt/live/DOMINIO/fullchain.pem \
  --reloadcmd "systemctl restart lsws"
```

Validar:

```bash
openssl s_client -connect DOMINIO:443 \
  -servername DOMINIO </dev/null 2>/dev/null | \
  openssl x509 -noout -subject -issuer -dates
```

Certificado válido deve mostrar Let's Encrypt sem `(STAGING)`.

---

# 18. Cloudflare

DNS dos subdomínios aponta para:

```text
173.212.253.113
```

Durante configuração e emissão de SSL, pode ser útil manter:

```text
Proxy status: DNS only
```

Depois de validar a aplicação, pode-se ativar o proxy conforme necessidade.

SSL/TLS recomendado:

```text
Full (strict)
```

---

# 19. Docker

Docker instalado e ativo.

Checar:

```bash
systemctl status docker
```

Rede principal:

```text
auroranet
```

## Docker Compose principal

Diretório:

```bash
/opt/automation
```

Arquivo:

```bash
/opt/automation/docker-compose.yml
```

Arquivos de ambiente:

```bash
/opt/automation/n8n.env
/opt/automation/evolution.env
```

Permissões dos `.env`:

```bash
chmod 600 /opt/automation/*.env
```

---

# 20. Serviços Docker existentes

## PostgreSQL
Container:

```text
postgres
```

Porta local:

```text
127.0.0.1:5432
```

Volume:

```text
postgres_data
```

## Redis
Container:

```text
redis
```

Volume:

```text
redis_data
```

## n8n Editor
Container:

```text
n8n-editor
```

URL:

```text
https://n8n.auroratech.online
```

Porta local:

```text
127.0.0.1:5678
```

## n8n Webhook
Container:

```text
n8n-webhook
```

URL:

```text
https://webhook.auroratech.online
```

Porta local:

```text
127.0.0.1:5679
```

## n8n Worker
Container:

```text
n8n-worker
```

Modo:

```text
queue
```

Concurrency:

```text
10
```

## Evolution API
Container:

```text
evolution
```

URL:

```text
https://evo.auroratech.online
```

Porta local:

```text
127.0.0.1:8080
```

Volume:

```text
evolution_instances
```

---

# 21. Reverse Proxy OpenLiteSpeed para Docker

Os serviços Docker públicos não expõem suas portas diretamente para a internet.

Eles escutam apenas em:

```text
127.0.0.1
```

E o OpenLiteSpeed faz reverse proxy.

Exemplo conceitual:

```text
Internet
   ↓
Cloudflare
   ↓
OpenLiteSpeed :443
   ↓
127.0.0.1:PORTA
   ↓
Container Docker
```

Não colocar Traefik nesta VPS enquanto o OpenLiteSpeed/CyberPanel for o gateway principal.

---

# 22. Backups

Diretório:

```bash
/opt/backups
```

Estrutura:

```text
/opt/backups/
├── backup.sh
├── postgres/
├── evolution/
└── config/
```

Script:

```bash
/opt/backups/backup.sh
```

Cron:

```cron
0 3 * * * /opt/backups/backup.sh >> /var/log/backup-automation.log 2>&1
```

Log:

```bash
/var/log/backup-automation.log
```

Backup atual inclui:

- PostgreSQL
- volume Evolution
- `docker-compose.yml`
- `n8n.env`
- `evolution.env`

Retenção local:

```text
7 dias
```

Ainda é recomendado adicionar backup externo S3/R2 posteriormente.

---

# 23. Comandos úteis

## Status geral

```bash
systemctl is-active docker
systemctl is-active lsws
systemctl is-active firewalld
```

## Containers

```bash
docker ps
```

## Compose

```bash
cd /opt/automation
docker compose ps
docker compose logs --tail 100
```

## Reiniciar n8n

```bash
cd /opt/automation
docker compose restart n8n-editor n8n-worker n8n-webhook
```

## Reiniciar Evolution

```bash
cd /opt/automation
docker compose restart evolution
```

## Reiniciar OpenLiteSpeed

```bash
systemctl restart lsws
```

## Validar OpenLiteSpeed

```bash
/usr/local/lsws/bin/openlitespeed -t
```

## Firewall

```bash
firewall-cmd --zone=public --list-all
```

---

# 24. Padrão de deploy para projeto existente

Quando subir um projeto Laravel já desenvolvido:

```bash
cd /home/DOMINIO
git clone REPOSITORIO laravel
cd laravel
```

Depois:

```bash
composer83 install --no-dev --optimize-autoloader
```

Criar `.env`:

```bash
cp .env.example .env
```

Configurar:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://DOMINIO

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=BANCO
DB_USERNAME=USUARIO
DB_PASSWORD=SENHA
```

Depois:

```bash
/usr/local/lsws/lsphp83/bin/php artisan key:generate
/usr/local/lsws/lsphp83/bin/php artisan migrate --force
/usr/local/lsws/lsphp83/bin/php artisan storage:link
/usr/local/lsws/lsphp83/bin/php artisan optimize:clear
/usr/local/lsws/lsphp83/bin/php artisan config:cache
/usr/local/lsws/lsphp83/bin/php artisan route:cache
/usr/local/lsws/lsphp83/bin/php artisan view:cache
```

Corrigir ownership:

```bash
chown -R USUARIO_SITE:USUARIO_SITE /home/DOMINIO/laravel
chmod -R 775 storage bootstrap/cache
```

---

# 25. Deploy de atualização

Fluxo recomendado:

```bash
cd /home/DOMINIO/laravel

git pull

composer83 install --no-dev --optimize-autoloader

/usr/local/lsws/lsphp83/bin/php artisan migrate --force

/usr/local/lsws/lsphp83/bin/php artisan optimize:clear
/usr/local/lsws/lsphp83/bin/php artisan config:cache
/usr/local/lsws/lsphp83/bin/php artisan route:cache
/usr/local/lsws/lsphp83/bin/php artisan view:cache

/usr/local/lsws/lsphp83/bin/php artisan queue:restart
```

Depois validar:

```bash
curl -I https://DOMINIO
```

---

# 26. Convenções para novos projetos

Ao criar um novo sistema, considerar esta VPS como padrão:

```text
SO: Ubuntu 22.04
Painel: CyberPanel
Web Server: OpenLiteSpeed
PHP: 8.3
Framework: Laravel
Composer: composer83
Banco PHP: MariaDB 10.11
Cache opcional: Redis
Automação: n8n
WhatsApp: Evolution API
Containers: Docker + Docker Compose
DNS/CDN: Cloudflare
SSL: Let's Encrypt
Firewall: firewalld
```

---

# 27. Instrução para IA no VSCode

Use este bloco no início do contexto do projeto:

```text
Este projeto será implantado na VPS AuroraTech.

Infraestrutura:
- Ubuntu 22.04
- CyberPanel
- OpenLiteSpeed
- PHP 8.3
- Laravel
- Composer 2 via comando composer83
- MariaDB 10.11
- Docker + Docker Compose
- Redis disponível
- Cloudflare para DNS
- Let's Encrypt para SSL
- firewalld como firewall

Padrão do Laravel:
- Projeto em /home/DOMINIO/laravel
- Document root em /home/DOMINIO/laravel/public
- PHP CLI em /usr/local/lsws/lsphp83/bin/php
- Composer em /usr/local/bin/composer83
- Vhost em /usr/local/lsws/conf/vhosts/DOMINIO/vhost.conf
- Certificados em /etc/letsencrypt/live/DOMINIO/
- Banco MariaDB local em 127.0.0.1:3306
- Um banco e um usuário de banco por sistema
- Nunca usar credenciais administrativas da VPS no .env da aplicação
- APP_ENV=production
- APP_DEBUG=false em produção

Serviços disponíveis:
- n8n: https://n8n.auroratech.online
- webhooks n8n: https://webhook.auroratech.online
- Evolution API: https://evo.auroratech.online
- phpMyAdmin: https://php.auroratech.online

Ao gerar instruções de deploy, sempre usar PHP 8.3 explicitamente:
  /usr/local/lsws/lsphp83/bin/php artisan ...

Ao gerar comandos Composer:
  composer83 ...

Não assumir Apache.
Não assumir Nginx.
Não usar UFW.
Não substituir OpenLiteSpeed por Traefik.
Não colocar segredos reais em documentação ou commits.
```

---

# 28. Checklist antes de considerar um projeto publicado

```text
[ ] DNS criado
[ ] Site criado no CyberPanel
[ ] PHP 8.3 selecionado
[ ] Projeto em /home/DOMINIO/laravel
[ ] Vhost apontando para /laravel/public
[ ] Banco MariaDB criado
[ ] Usuário próprio do banco criado
[ ] .env configurado
[ ] APP_DEBUG=false
[ ] APP_URL correto
[ ] APP_KEY gerada
[ ] composer83 install concluído
[ ] migrations executadas
[ ] storage:link executado se necessário
[ ] storage e bootstrap/cache com permissões corretas
[ ] SSL Let's Encrypt válido
[ ] config:cache executado
[ ] route:cache executado quando compatível
[ ] view:cache executado
[ ] scheduler configurado
[ ] queue worker configurado se necessário
[ ] curl -I https://DOMINIO retorna 200/redirect esperado
[ ] aplicação testada no navegador
[ ] backup incluído no plano da VPS
```

---

# 29. Regra principal

A VPS usa duas estruturas em paralelo:

```text
APLICAÇÕES PHP/LARAVEL
        ↓
CyberPanel
        ↓
OpenLiteSpeed
        ↓
PHP 8.3 + MariaDB

SERVIÇOS DE AUTOMAÇÃO
        ↓
Docker Compose
        ↓
n8n + Evolution + PostgreSQL + Redis
```

Não misturar desnecessariamente as duas arquiteturas.

Laravel deve continuar nativo no CyberPanel/OpenLiteSpeed.

n8n, Evolution, PostgreSQL dedicado deles e Redis continuam em Docker Compose.

---

# 30. Segurança

Nunca colocar em repositórios:

```text
.env
senhas
API keys
tokens
N8N_ENCRYPTION_KEY
AUTHENTICATION_API_KEY
credenciais SMTP
chaves privadas SSL
credenciais MariaDB
credenciais PostgreSQL
```

Arquivos `.env` devem ficar fora do Git:

```gitignore
.env
.env.*
```

Permissões recomendadas:

```bash
chmod 600 .env
```

Para arquivos sensíveis da infraestrutura:

```bash
chmod 600 /opt/automation/*.env
```

---

**Fim do documento-base da VPS AuroraTech.**
