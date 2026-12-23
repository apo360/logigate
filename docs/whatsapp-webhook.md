# Webhook Meta WhatsApp

Rota pública: **GET e POST /api/webhooks/whatsapp**, na mesma convenção do webhook
AppyPay existente. Em produção, configure o callback com o domínio público HTTPS.

## Configuração

- `WHATSAPP_WEBHOOK_VERIFY_TOKEN`: valor de verificação escolhido para o callback
  no painel Meta. É usado apenas pelo GET, com `hub.mode=subscribe`.
- `WHATSAPP_APP_SECRET`: App Secret da aplicação Meta, usado pelo POST para
  HMAC-SHA256 do corpo bruto. Não é o access token do remetente.

O `.env.example` contém apenas os nomes com valores vazios. Configure os valores
reais no ambiente e actualize a cache de configuração do Laravel. Não foram
adicionados segredos ao repositório nem alteradas as credenciais locais.

Subscreva o campo `messages` da conta WhatsApp no painel Meta. Cada ligação Meta
da empresa deve ter o seu `phone_number_id` nas credenciais cifradas existentes.
Um sender ID configurado em empresas diferentes é considerado ambíguo e não
actualiza nenhuma delas. Ligações não apagadas, mesmo desactivadas, continuam a
correlacionar recibos de envios anteriores.

Aplicar a migration aditiva:

`php artisan migrate --path=database/migrations/2026_12_03_090000_add_whatsapp_delivery_status_to_portal_access_notifications.php`

## Comportamento

- GET válido: devolve o challenge exacto em texto simples e HTTP 200. Token ou
  modo inválido: 403. Sem challenge: 400. São suportados os nomes de parâmetros
  com pontos e a normalização PHP para underscores.
- POST: verifica `X-Hub-Signature-256` antes de descodificar JSON; assinatura
  ausente/inválida ou App Secret não configurado: 403. JSON inválido: 400.
- Lê apenas `entry[].changes[]` do campo `messages`, usando
  `value.metadata.phone_number_id` para resolver a empresa e `statuses[].id`
  para encontrar o `provider_message_id` nessa empresa. IDs no corpo ou na
  sessão não escolhem a empresa.
- Actualiza o registo existente `PortalAccessNotification`, com lock por registo.
  Guarda `whatsapp_delivery_status`, timestamp Unix e apenas o código numérico
  de falha. Não guarda corpos, textos, contactos, tokens ou mensagens de erro.
- Estados: `sent`, `delivered`, `read`, `failed`. Duplicados não alteram sequer
  `updated_at`. A leitura/entrega não regride para envio ou falha. Uma confirmação
  positiva de entrega/leitura pode superar uma falha recebida fora de ordem.
- O estado da operação, senha, token de acesso e fila permanecem inalterados.
  O modal existente apresenta a confirmação ao voltar a consultar o registo.
  Uma falha de entrega não dispara um reenvio automático.
- Eventos sem correlação conhecida são confirmados com 200 e ignorados. Se o
  `wamid` ainda não estiver gravado e houver um envio em curso nessa empresa,
  responde 503 com `Retry-After: 10`, permitindo repetir o evento sem o perder.
  Falhas transitórias de processamento também devolvem 503.

O App Secret deste endpoint corresponde a uma aplicação Meta. Empresas podem
ter vários números dentro dessa aplicação; aplicações Meta com App Secrets
diferentes não são resolvidas automaticamente por este endpoint.

Referências oficiais: [verificação e assinatura](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/),
[payloads de mensagens e estados](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/messages).

## Ficheiros

- `routes/api.php`, `config/services.php`, `.env.example`
- `app/Http/Controllers/WhatsAppWebhookController.php`
- `app/Application/Integracoes/Actions/HandleWhatsAppWebhookAction.php`
- `app/Models/PortalAccessNotification.php`
- `database/migrations/2026_12_03_090000_add_whatsapp_delivery_status_to_portal_access_notifications.php`
- `tests/Feature/WhatsAppWebhookTest.php`

Os testes usam ligações, destinatários e segredos fictícios, com transacções
revertidas e sem chamadas à Meta.


## Validação local

- PHPUnit tests/Feature/WhatsAppWebhookTest.php: 14 testes, 70 verificações, aprovados.
- Regressão PHPUnit tests/Feature/Portal: 36 testes, 194 verificações, aprovados.
- Laravel Pint e lint PHP dos ficheiros alterados: aprovados.
- Rota confirmada com php artisan route:list --path=api/webhooks/whatsapp.
- Migration aditiva aplicada na base local. Nenhuma mensagem real enviada.
- Configuração pendente: definir as duas variáveis no ambiente e registar o callback HTTPS e a subscrição messages no painel Meta.
