# Acesso seguro do importador por WhatsApp

## Operação e comunicação

A geração e a redefinição existentes continuam a gravar a credencial. Na mesma
transacção, `CustomerPortalCredentialService` regista uma notificação; o envio só
é colocado em fila **depois do commit**. O DTO deixa de devolver a senha temporária.
O utilizador define a senha através de um link de uso único, válido por 60 minutos.

O estado persiste em `portal_access_notifications` e aparece no modal existente,
inclusive depois de fechar e voltar a abrir. Falhas na fila, no telefone ou na Meta
não desfazem uma operação já gravada. O botão WhatsApp repete apenas um envio
falhado e conserva as credenciais; actualiza o telefone a partir da ficha actual.
Se esse envio já expirou, o botão renova apenas o link. A nova senha não é gerada
nem enviada ao repetir a comunicação.

## Configuração

1. Aplicar apenas a nova migration:
   `php artisan migrate --path=database/migrations/2026_12_02_100000_create_portal_access_notifications_table.php`.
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
   `portal_access_template`. O modelo anterior de quatro parâmetros com senha
   não é utilizado neste fluxo.

Modelo de texto proposto, com três variáveis posicionais no corpo, sem cabeçalho
ou botões que exijam parâmetros adicionais:

> A empresa {{1}} disponibilizou o seu acesso ao LogiGate Aduaneiro.
> Utilizador: {{2}}. Defina a sua senha através deste link seguro: {{3}}.
> O link é temporário e só pode ser utilizado uma vez. Não partilhe esta mensagem.

Este modelo tem de estar aprovado na conta Meta e no idioma configurado.
Referência oficial: https://www.postman.com/meta/whatsapp-business-platform/request/o65u5m5/send-message-template-text

`PORTAL_ACCESS_EXPIRE_MINUTES` ajusta a validade do link. O email manual e o botão
Copiar existentes também passam a usar o link seguro, sem senha. O envio WhatsApp
é automático após a operação; não depende de clicar em Email.

## Segredos, repetição e limites

- O job contém apenas UUID da notificação e número da tentativa. Não serializa
  senha, token, link, telefone nem credenciais Meta.
- A base guarda apenas o hash do token. O worker deriva o token com HMAC da chave
  da aplicação; a rotação dessa chave invalida links antigos. O token viaja no
  fragmento do URL, que não chega aos access logs nem ao Referer. A página remove
  o fragmento do endereço e envia o token apenas no POST protegido por CSRF.
- Senha e token não são colocados em flash de sessão. As respostas do formulário
  usam `no-store` e `no-referrer`. Não registar corpos de pedidos deste formulário
  ou do cliente HTTP da Meta em ferramentas externas de observabilidade.
- A redefinição invalida links anteriores. O consumo usa locks e uma transacção;
  duas submissões concorrentes não podem consumir o mesmo token.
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

- PHPUnit, suite tests/Feature/Portal: 36 testes, 194 verificações, todos aprovados.
- Laravel Pint nos ficheiros PHP alterados: aprovado.
- node --check public/js/portal-password-setup.js: aprovado.
- npm run build: concluído.
- Navegador: formulário e link indisponível revistos com token fictício; sem token o botão fica bloqueado e o fragmento é removido do endereço.
- Nenhuma mensagem real foi enviada. As transacções dos testes foram revertidas.
- Migration aplicada localmente; backend database e tabela jobs existem.
- Pendente local: integração Meta activa, portal_access_template, worker assíncrono e APP_URL HTTPS acessível ao importador (HTTP local mantém-se permitido para desenvolvimento).
