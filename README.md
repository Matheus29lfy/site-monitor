# Site Monitor Laravel

Projeto Laravel para monitorar periodicamente se domínios estão online e configurados corretamente, enviando alertas via webhook para Discord.

---

## Requisitos

- Docker e Docker Compose instalados
- Webhook do Discord configurado

---

## Instalação e execução

1. Clone o repositório:

```bash
git clone https://github.com/seu-usuario/site-monitor.git
cd site-monitor
```
2. Configure as variáveis de ambiente copiando o arquivo .env.example para .env:

```bash
    cp .env.example .env
```
3. Configure o webhook do Discord no .env:
```bash
DISCORD_WEBHOOK=https://discord.com/api/webhooks/SEU_WEBHOOK_AQUI
```

4. (Opcional) Ajuste a lista de IPs esperados no arquivo de configuração config/sites.php

5. Execute a aplicação usando Docker Compose:
```bash
  docker compose up --build -d
```
Após subir os containers pela primeira vez, será necessário instalar as dependências do Laravel e gerar a chave da aplicação.

6.Instale as dependências do PHP via Composer:

```bash
 composer install
```
7. Gere a chave da aplicação Laravel:

```bash
 php artisan key:generate
```
8.Acesse no navegador :

```bash
     http://localhost:8000
```

8. Para rodar a checagem manualmente, execute:
```bash
docker compose exec site-monitor php artisan sites:check
```
## Funcionamento
O comando sites:check realiza as seguintes verificações para cada domínio configurado:

Verifica se o DNS resolve e aponta para os IPs esperados

Verifica se o site responde HTTP com código válido

Detecta se o site está usando proxy Cloudflare e alerta se não estiver apontando direto

Verifica possíveis erros de carregamento ou congelamento de domínio

Se algum problema for detectado, uma mensagem formatada é enviada para o webhook do Discord configurado.

## Configuração de domínios
A lista de domínios monitorados está configurada em config/sites.php. Edite esse arquivo para incluir ou remover domínios.

## Exemplo de payload enviado para o Discord

```bash
{
  "content": "**Alerta de domínio:** site.com.br\n**Status:** critical\n🔍 Verificando site.com.br...\n→ DNS aponta para IPs não esperados: 108.181.214.212 (Proxy Cloudflare detectado / apontamento indireto)",
  "embeds": [
    {
      "title": "Detalhes do problema em site.com.br",
      "description": "DNS aponta para IPs não esperados",
      "color": 16711680,
      "fields": [
        {
          "name": "IPs Esperados",
          "value": "54.243.82.193, 3.89.13.179, 44.199.57.56",
          "inline": true
        },
        {
          "name": "IPs Atuais",
          "value": "108.181.214.212",
          "inline": true
        }
      ],
      "timestamp": "2025-08-10T15:00:00Z"
    }
  ]
}

```
## Licença
Este projeto é fornecido para fins de avaliação técnica
