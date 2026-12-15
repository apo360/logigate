# Acesso seguro do importador por WhatsApp

## Operação e comunicação

A geração e a redefinição existentes continuam a gravar a credencial. Na mesma
transacção, `CustomerPortalCredentialService` regista uma notificação; o envio só
é colocado em fila **depois do commit**. O DTO deixa de devolver a senha temporária.
As novas operações usam OTP: um código WhatsApp de oito dígitos, válido por 10
minutos e bloqueado após cinco tentativas erradas. O importador abre
`/portal-cliente/Validar-Codigo`, indica o utilizador e o código e, depois da
validação, tem 10 minutos na mesma sessão para definir a senha. O código é
consumido na validação; a autorização para definir a senha também só pode ser
consumida uma vez. Links emitidos antes da migração conservam o comportamento
anterior até expirarem; o endpoint antigo recusa notificações OTP.

O estado persiste em `portal_access_notifications` e aparece no modal existente,
inclusive depois de fechar e voltar a abrir. Falhas na fila, no telefone ou na Meta
não desfazem uma operação já gravada. O botão WhatsApp repete apenas um envio
falhado e conserva as credenciais; actualiza o telefone a partir da ficha actual.
Se um código aceite expirou ou ficou bloqueado, o botão permite emitir outro,
invalidando o anterior sem alterar a senha. Uma falha definitiva pode repetir o
mesmo código enquanto válido. Jobs antigos ou duplicados não repetem o envio.
Resultados incertos continuam bloqueados para repetição.

## Configuração

1. Numa instalação que já tem o fluxo de links e webhook, aplicar a migração aditiva:
   `php artisan migrate --path=database/migrations/2026_12_12_100000_add_otp_to_portal_access_notifications.php`.
   As migrações anteriores de notificações e estados WhatsApp são pré-requisitos.
2. Garantir uma fila assíncrona e as suas tabelas/backend. Por omissão usa a conexão
   `database` e a fila `portal-notifications`, independentemente de `QUEUE_CONNECTION`.
   `PORTAL_ACCESS_QUEUE_CONNECTION` e `PORTAL_ACCESS_QUEUE` permitem ajustar estes
   valores. `sync` e `null` são recusados para esta comunicação.
3. Executar um worker supervisionado, por exemplo:
   `php artisan queue:work database --queue=portal-notifications --tries=1 --timeout=30`.
   Após deploy de código, reiniciar os workers com `php artisan queue:restart`.
4. Configurar `APP_URL` com HTTPS acessível pelo importador. HTTP só é aceite para
   localhost/loopback durante testes locais. O telefone usa o contacto registado
   na ficha do importador; números angolanos de 9 dígitos recebem o prefixo 244.
5. Na integração Meta WhatsApp **da empresa do despachante**, activar e configurar
   access token, Phone number ID, versão Graph API, idioma exacto e o campo
   `portal_access_template`. Seleccionar o modelo OTP aprovado (por exemplo
   `portal_verification_code_v2`, depois de criado e aprovado) e clicar em
   **Validar modelo do portal**. Não seleccionar modelos antigos de link.

Modelo: categoria `AUTHENTICATION`, BODY predefinido com recomendação de segurança
e botão `OTP / COPY_CODE`. No envio, o mesmo código é passado em BODY e no botão
`url` de índice `0`. Não enviar empresa, utilizador, links ou senhas neste modelo.
Referência oficial: https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/authentication-templates/copy-code-button-authentication-templates

`PORTAL_ACCESS_OTP_EXPIRE_MINUTES` ajusta a validade do código (1–90 minutos,
omissão 10). O modelo criado não anuncia uma duração fixa. Email e Copiar fornecem
o utilizador, a página de validação e instruções, sem código nem senha. O endereço
da página não é uma credencial e não contém token. O envio WhatsApp continua
automático após a operação; não depende de clicar em Email. O formulário de login
também tem uma ligação **Validar código e definir senha**.

## Segredos, repetição e limites

- O job contém apenas UUID da notificação e número da tentativa. Não serializa
  senha, token, link, telefone nem credenciais Meta.
- O worker deriva o código com HMAC da chave da aplicação, UUID, empresa,
  versão da credencial, geração e expiração. A base guarda um HMAC de verificação;
  não guarda o código em claro. Rodar APP_KEY invalida códigos e links antigos.
- A validação consome o OTP sob lock e cria uma autorização aleatória de 256 bits:
  apenas o hash fica na notificação; a autorização fica na sessão protegida do
  navegador e expira em 10 minutos. Não é emitida em URL, HTML, email ou fila.
- Senha, token e código não são colocados em flash de sessão. As respostas do formulário
  usam `no-store` e `no-referrer`. Não registar corpos de pedidos deste formulário
  ou do cliente HTTP da Meta em ferramentas externas de observabilidade.
- A redefinição invalida códigos, links e autorizações anteriores. A validação
  e o consumo usam locks na mesma ordem das operações de credenciais. Cinco
  falhas bloqueiam o código mesmo que o atacante mude de IP; há também throttle
  HTTP e CSRF. As mensagens de erro não confirmam a existência do utilizador.
- A reclamação do envio usa lock e contador de tentativa. Jobs duplicados ou
  antigos não enviam novamente. O POST Meta não tem retry automático.
- Uma resposta com ID é **aceitação**, não confirmação de entrega ao telemóvel.
  Sem webhook de estados não se apresenta “entregue”.
- Timeout, resposta 5xx, resposta sem ID ou interrupção do worker podem ter
  resultado desconhecido. O estado fica `unknown` e não permite reenvio automático
  nem pelo botão de falha. O operador deve verificar a mensagem na Meta. Não é
  possível garantir exactamente uma entrega através de uma API sem idempotência
  ou confirmação transaccional do destinatário.

## Validação

`tests/Feature/Portal/CustomerPortalDeliveryTest.php` usa destinatários fictícios,
`Queue::fake`, `Http::fake` e `Mail::fake`, em transacções revertidas. Cobre geração,
redefinição, consumo único, expiração, empresa, rollback, falhas e duplicados.
Não executar `migrate:fresh` nem a suite global com `RefreshDatabase` na base local
com dados do utilizador.


## Ficheiros desta alteração

Adaptação OTP de 12/12/2026: `PortalAccessOtpService`, `ClientePortalOtpController`,
`otp_setup.blade.php`, migração `2026_12_12_100000_add_otp_to_portal_access_notifications.php`,
além dos serviços de comunicação, job, modelos, rotas, configuração e vistas abaixo.

- [app/Application/Customer/DTOs/CredenciaisClientePortalDTO.php](../app/Application/Customer/DTOs/CredenciaisClientePortalDTO.php)
- [app/Application/Customer/Exceptions/PortalWhatsAppException.php](../app/Application/Customer/Exceptions/PortalWhatsAppException.php)
- [app/Application/Customer/Services/CustomerPortalCredentialService.php](../app/Application/Customer/Services/CustomerPortalCredentialService.php)
- [app/Application/Customer/Services/CustomerPortalDeliveryService.php](../app/Application/Customer/Services/CustomerPortalDeliveryService.php)
- [app/Application/Customer/Services/PortalAccessLinkService.php](../app/Application/Customer/Services/PortalAccessLinkService.php)
- [app/Application/Customer/Services/PortalAccessNotificationService.php](../app/Application/Customer/Services/PortalAccessNotificationService.php)
- [app/Application/Customer/Services/PortalWhatsAppService.php](../app/Application/Customer/Services/PortalWhatsAppService.php)
- [app/Domains/ClientePortal/Repositories/EloquentClientePortalRepository.php](../app/Domains/ClientePortal/Repositories/EloquentClientePortalRepository.php)
- [app/Http/Controllers/ClientePortal/Auth/ClientePortalSetPasswordController.php](../app/Http/Controllers/ClientePortal/Auth/ClientePortalSetPasswordController.php)
- [app/Jobs/SendPortalAccessWhatsApp.php](../app/Jobs/SendPortalAccessWhatsApp.php)
- [app/Livewire/Customers/PortalCredenciaModal.php](../app/Livewire/Customers/PortalCredenciaModal.php)
- [app/Livewire/Empresa/EmpresaIntegracoes.php](../app/Livewire/Empresa/EmpresaIntegracoes.php)
- [app/Mail/ClientePortalCredentialsMail.php](../app/Mail/ClientePortalCredentialsMail.php)
- [app/Models/PortalAccessNotification.php](../app/Models/PortalAccessNotification.php)
- [config/portal-access.php](../config/portal-access.php)
- [database/migrations/2026_12_02_100000_create_portal_access_notifications_table.php](../database/migrations/2026_12_02_100000_create_portal_access_notifications_table.php)
- [docs/portal-credentials-delivery.md](../docs/portal-credentials-delivery.md)
- [public/css/website/cliente-portal.css](../public/css/website/cliente-portal.css)
- [public/js/portal-password-setup.js](../public/js/portal-password-setup.js)
- [resources/views/emails/cliente-portal-credentials.blade.php](../resources/views/emails/cliente-portal-credentials.blade.php)
- [resources/views/livewire/customers/portal-credencia-modal.blade.php](../resources/views/livewire/customers/portal-credencia-modal.blade.php)
- [resources/views/livewire/empresa/empresa-integracoes.blade.php](../resources/views/livewire/empresa/empresa-integracoes.blade.php)
- [resources/views/WebSite/ClienteAppPage/password_setup.blade.php](../resources/views/WebSite/ClienteAppPage/password_setup.blade.php)
- [routes/portal.php](../routes/portal.php)
- [tests/Feature/Portal/CustomerPortalDeliveryTest.php](../tests/Feature/Portal/CustomerPortalDeliveryTest.php)


## Resultado da validação local

Actualização OTP de 12/12/2026: 80 testes, 450 verificações aprovadas nas suites
Portal, WhatsAppWebhookTest e WhatsAppReviewTest. API, email e fila simulados,
destinatários fictícios e transacções revertidas. A migração aditiva foi aplicada
apenas na base local `logigate_testing`. Pint aprovado. A página local de OTP
devolveu HTTP 200, `Cache-Control: no-store, private` e `Referrer-Policy: no-referrer`.
Nenhuma mensagem ou modelo real criado
nesta adaptação. Pendente: aprovação e selecção do modelo AUTHENTICATION da empresa,
worker com o novo código e URL HTTPS pública para utilização no telemóvel.

O registo abaixo descreve a validação anterior do fluxo de links:

- PHPUnit, suite tests/Feature/Portal: 36 testes, 194 verificações, todos aprovados.
- Laravel Pint nos ficheiros PHP alterados: aprovado.
- node --check public/js/portal-password-setup.js: aprovado.
- npm run build: concluído.
- Navegador: formulário e link indisponível revistos com token fictício; sem token o botão fica bloqueado e o fragmento é removido do endereço.
- Nenhuma mensagem real foi enviada. As transacções dos testes foram revertidas.
- Migration aplicada localmente; backend database e tabela jobs existem.
- Pendente local: integração Meta activa, portal_access_template, worker assíncrono e APP_URL HTTPS acessível ao importador (HTTP local mantém-se permitido para desenvolvimento).
