# Ambiente local da central de teste

A configuração activa está agora no `.env` principal, na pasta `C:\Users\USER\Projetos\logigate`, para `http://127.0.0.1:8000`. Usa a aplicação existente `aduaneiro` (Logigate Aduaneiro) na central `http://localhost:8030`. O `APP_ENV=local` evita que o servidor carregue inadvertidamente `.env.testing`. A base principal `logigate_testing`, o `APP_KEY` e as credenciais foram preservados.

A configuração anterior `.env.central-teste` e a base `logigate_central_5afb`, com os dados das provas anteriores, também foram preservadas. Não foram fundidas com a base principal. Os callbacks e webhooks activos da aplicação na central usam agora a porta 8000:

- `http://127.0.0.1:8000/honga-auth/callback`
- `http://127.0.0.1:8000/honga-auth/webhook`
- `http://127.0.0.1:8000/webhooks/honga-yetu`

Foram guardados backups privados do `.env` principal, do `.env.central-teste` e da base SQLite da central em `%LOCALAPPDATA%\Logigate\backups\central-porta8000-*`. Não regenerar chaves ao mudar a porta.

## Arranque no Windows

A pasta de trabalho é `C:\Users\USER\Projetos\logigate`. Esta versão usa Laravel 12 e as dependências instaladas requerem PHP 8.4.1 ou superior. O script usa o PHP do PATH; neste computador está disponível PHP 8.5. As dependências e a configuração principal foram preservadas.

Depois de instalar as dependências com `composer install` e compilar a interface com `npm ci` e `npm run build`, executa na raiz do projeto:

```powershell
.\tools\arrancar-local.ps1
```

Para escolher outra instalação do PHP:

```powershell
.\tools\arrancar-local.ps1 -PhpExe 'C:\caminho\php.exe'
```

O servidor fica em `http://127.0.0.1:8000`, usando o `.env` principal. O script não cria tabelas nem altera dados. O `APP_URL` e os destinos registados na central devem acompanhar qualquer mudança de porta.

A base local foi preenchida com os catálogos e dados de demonstração do projeto. Com `HONGA_LOGIN_LOCAL=false`, abre `/login` e escolhe **Entrar com a Honga Yetu**. Na central, escolhe ou cria uma conta de exemplo. Na primeira entrada, completa os dados da empresa no Aduaneiro; o plano gratuito activo é aplicado quando existe.

O login local de demonstração (`demo.operacional@logigate.local`, palavra-passe `password`) só fica disponível com `HONGA_LOGIN_LOCAL=true`. Contas Honga usam sempre OAuth. Uma conta local com o mesmo email não é automaticamente unida à conta Honga.

A central está instalada em `C:\Users\USER\Projetos\honga-central-teste`. Os dados e as credenciais foram preservados na transferência; a cópia de segurança inicial está em `dados/central-antes-transferencia-20261222.sqlite`. Para a arrancar, se estiver parada:

```powershell
Set-Location 'C:\Users\USER\Projetos\honga-central-teste'
php bin/arrancar.php
```

O painel fica em `http://localhost:8030/`. O comando também arranca o despachador dos avisos.

## Base de dados

A base separada desta cópia é `logigate_central_5afb`. As credenciais do MySQL local ficam em `.env.central-teste`, com a base isolada; o `.env` principal mantém-se intacto. Para repetir a preparação noutro computador, preenche `DB_USERNAME` e `DB_PASSWORD` no ficheiro do ambiente de teste, cria uma base vazia e confirma a configuração antes de executar `php artisan migrate --env=central-teste` com o PHP compatível. As migrações usam funcionalidades de MySQL; SQLite não substitui esta base.

Não uses uma base com dados reais, `migrate:fresh` nem `RefreshDatabase`. Os testes com base de dados usam a `logigate_testing`, com transacções, conforme a skill.

## Estado da integração

O login OAuth está implementado em `routes/entrada.php`, com estado de utilização única, PKCE, registo da sessão na central e saída SSO. O token fica cifrado em `honga_sessions`. A revogação e a expiração são verificadas em cada pedido do navegador, incluindo com sessões em ficheiros. A sessão dura até ao prazo do token; depois é necessário entrar novamente.

O pacote `hongayetu/auth-sdk` não estava disponível no repositório nem no Composer consultados. Foi implementado um transporte local em `app/Infrastructure/Honga/HongaAuthClient.php`, seguindo os contratos OAuth/auth da central. Não se apresenta como uma instalação do SDK oficial.

Os receptores são `POST /honga-auth/webhook` e `POST /webhooks/honga-yetu`. Validam a assinatura do corpo cru, guardam o aviso cifrado e respondem HTTP 202. O processamento ocorre depois da resposta, com exclusão de duplicados e bloqueio transaccional. Os avisos de perfil respeitam `profile_version`; `user.deleted`, `user.logout` e `session.revoked` invalidam as sessões correspondentes.

Os avisos de ligação só actuam sobre integrações Hongayetu com `config.ligacao_pedido` igual ao pedido remoto. A aceitação recolhe o token da central e guarda-o cifrado. Os de pagamento só actuam sobre cobranças locais com `pagamento_onlines.honga_factura_id` previamente associado à factura remota; confirmam a factura na API, o total, a moeda e a empresa da subscrição antes de activar. Um aviso desconhecido não cria essa associação a partir de metadata.

Com `HONGAYETU_FACTURACAO_SERVICOS_URL` configurado, completar o registo cria a empresa local e liga-a automaticamente ao Logigate. O formulário recolhe telefone, sector, categoria e província a partir do catálogo da central. Se o NIF já existir, cria um pedido de ligação e aguarda a aceitação do administrador na central. A página `/integracoes/ligacao-logigate`, também acessível na integração de facturação, permite verificar o estado e renovar explicitamente um pedido recusado ou expirado. O token recolhido após a aceitação fica cifrado e configura o estabelecimento padrão usado pelo SDK.

Com `HONGA_COBRANCA_URL` configurado, o checkout dos planos usa a central: emite uma proforma com o preço final do contrato comercial (IVA incluído), cria a cobrança por Referência ou Multicaixa Express e mostra os dados no checkout existente. Tentativas e mudanças de método reutilizam a mesma proforma e pagamento local. A associação remota é guardada antes de iniciar a cobrança; avisos AppyPay não podem confirmar estes pagamentos. Sem esse endereço, mantém-se o gateway AppyPay existente.

Os pedidos HTTP usam chaves de idempotência persistidas e payloads cifrados em `honga_operations`. Uma falha na central não desfaz a empresa local. O plano só é activado depois de consultar a factura na central, conferir o total e confirmar o recibo.

Para recuperar avisos que falharam, executa `php artisan honga:processar-avisos` com o PHP compatível. O comando também está agendado de minuto a minuto; mantém `php artisan schedule:work` ou o agendador do Laravel activo para a recuperação automática. A caixa de entrada guarda os avisos falhados e limita as tentativas automáticas a dez.

A ligação automática obtém o token da empresa para a integração de facturação. O segredo OAuth da aplicação não substitui esse token.

Consulta o `CONTRATOS.md` da central antes de alterar a integração. O repositório da central é apenas de leitura.

## Verificação

A validação final passou 29 testes Honga (162 asserções) e 46 testes unitários de SDK/cobrança (127 asserções). Os testes em `tests/Feature/Honga` usam `DatabaseTransactions`, `Http::fake` e a base `logigate_testing`. O `.env.testing` local está ignorado pelo Git. Executa `php -f tools/testar-honga.php` com o PHP compatível com as dependências instaladas; o script carrega as credenciais desse ficheiro, que podem diferir dos valores antigos de `phpunit.xml`. Não executes a suite antiga com `RefreshDatabase` numa base com dados.

Foi provada a entrada real pela central de teste, a criação da empresa local, o acesso ao dashboard e a entrega e reentrega de `user.updated` com HTTP 202. Em 22/12/2026 foi também provada a criação automática de empresa, o pedido para NIF existente, a aceitação com escolha do estabelecimento, a proforma e cobrança de 17 100 AOA e a activação do plano pelos três avisos reais. A repetição da operação reutilizou a empresa e a cobrança. A cobrança GPO e a troca para Referência foram também confirmadas na mesma proforma. Reenviar os três avisos manteve os mesmos registos e a mesma data de activação.

## SDK de facturação Logigate

O pacote oficial `hongayetu/logigate-sdk` v1.0.0 está instalado pelo Composer. O adaptador `HttpHongayetuFacturacaoClient` usa os recursos do SDK para autenticação do token, clientes, produtos, serviços, facturas e estabelecimentos. A anulação e os bancos usam os métodos HTTP genéricos do SDK. O PDF base64 usa `formato=base64`; o PDF binário mantém o pedido autenticado, sem expor o token num URL.

`LaravelLogigateClient` integra o transporte do SDK com o cliente HTTP do Laravel, permitindo `Http::fake` e preservando a política de tentativas. A emissão mantém `Idempotency-Key`; a criação de produtos e serviços continua sem repetição automática. A verificação TLS fica activa. O cabeçalho opcional `HONGAYETU_FACTURACAO_HOST_HEADER` é respeitado. Os erros mantêm as excepções da aplicação e as respostas são limpas de segredos.

Testes do adaptador sem recriar bases de dados:

```powershell
php vendor/bin/phpunit tests/Unit/FacturacaoIntegracao/HongayetuFacturacaoClientTest.php tests/Unit/FacturacaoIntegracao/ProdutoFacturacaoTest.php tests/Unit/FacturacaoIntegracao/LogigateSdkAdapterTest.php --no-progress
```

A central foi recuperada na pasta permanente em 22/12/2026. A prova real do SDK confirmou autenticação do token, criação de cliente e serviço, emissão idempotente, consulta, PDF base64 e binário e anulação de uma factura fictícia.


## Utilizar a ligação e o pagamento

1. Arranca a central em `C:\Users\USER\Projetos\honga-central-teste` com `php bin/arrancar.php`.
2. No Aduaneiro, usa o `.env` principal configurado para a central e arranca `.\tools\arrancar-local.ps1` (ou `php artisan serve --host=127.0.0.1 --port=8000`). As migrações da integração já estão aplicadas na base principal.
3. Entra em `http://127.0.0.1:8000/login` pela Honga Yetu e completa os dados da empresa. Para empresas existentes, abre `/integracoes/ligacao-logigate`.
4. Se existir um pedido, aceita-o em «Empresas e ligações» na central, escolhendo o estabelecimento.
5. No Aduaneiro, abre «Planos», escolhe um plano pago e paga por Referência ou Multicaixa Express. Em «Cobrança» na central, usa «Simular pagamento». O checkout actualiza o estado e a subscrição fica activa.

A reconciliação `php artisan subscricoes:reconciliar` verifica facturas e pedidos pendentes; está agendada de dez em dez minutos. Mantém o agendador Laravel activo (`php artisan schedule:work`) além do despachador da central. O checkout também consulta a confirmação durante o polling. Os avisos falhados continuam recuperáveis por `honga:processar-avisos`.

As migrações novas foram aplicadas em `logigate_central_5afb` e `logigate_testing`. O `.env` principal foi preservado. A validação contra a central real pela Honga Yetu continua necessária antes de produção.


## Prova da factura pela interface

Na empresa «Empresa Interface 22 Dez» (NIF fictício 9221226001), ligada à Filial Interface, foi criado o cliente fictício «Cliente Fictício Interface SDK» e o serviço «Serviço Fictício Interface SDK». O serviço foi sincronizado pelo SDK (ID externo 5); o cliente ficou associado ao ID externo 9.

A emissão pela interface produziu `FT EID22026/2`, no total de 1 140 AOA (1 000 AOA de base e 140 AOA de IVA). A anulação por rectificação foi submetida no Aduaneiro, confirmada novamente pela API e apresentada como «Cancelada». A central registou a nota de crédito `NC EID12026/1`. O PDF original foi descarregado pela interface para `C:\Users\USER\Downloads\factura-6.pdf`: uma página A4, renderizada e inspeccionada. O visualizador PDF integrado no navegador ficou em branco; a opção «Descarregar PDF» permite abrir o ficheiro num leitor local.

A prova corrigiu o reset do modal de cliente (preservando o bloqueio da empresa), a actualização da lista de clientes e a escolha do ID externo do artigo a partir do mapeamento da integração. O preço apresentado na linha é sem IVA e a taxa do artigo entra no total. Foram adicionados «Abrir PDF», «Descarregar PDF» e o formulário de anulação aos detalhes, com permissões `invoices.view`/`invoices.update` e consultas restritas à empresa activa. A migração já existente `2026_11_30_000001_create_external_product_mappings_table` foi aplicada na base isolada.

As provas anteriores foram feitas na porta 8011 com `.env.central-teste`; após a mudança, o arranque padrão usa a porta 8000 e o `.env` principal. Ambos os ambientes usam os mesmos ficheiros do projecto.


A mudança para a porta 8000 foi verificada com o OAuth (novo callback aceite), os dois receptores de avisos (202 para assinatura válida; 401 sem assinatura), as migrações da integração e a comparação dos dados da central com o backup. Não foram alteradas empresas, contas, clientes, estabelecimentos, ligações, documentos ou cobranças da central. O servidor anterior da porta 8011 foi parado.

## Prova na main e porta 8000 — 23/12/2026

O [relatório dos testes na main de 23/12/2026](resultados-testes-main-2026-12-23.md) regista a entrada pela Honga Yetu, a ligação da Filial Main, o pagamento simulado de 17.100 AOA para o próximo período e a emissão, descarga do PDF e anulação da FT EPMD12026/1 pelo SDK. Inclui os resultados observados nos dois sistemas, os avisos entregues e os limites desta execução, sem credenciais.


## Bateria ampla e testes de volume — 23/12/2026

O [relatório dos testes em massa](resultados-testes-massa-2026-12-23.md) reúne os cenários de importação de 1.000 clientes, conversão de 100 licenciamentos com 300 mercadorias, concorrência e a bateria automatizada dos módulos, incluindo utilizadores e permissões. Apresenta os resultados aprovados, as falhas de preparação, os comportamentos por investigar e os casos ignorados. O executor `tools/testar-modulos.php` usa bases privadas isoladas; não executar a suite antiga directamente sobre a base usada pelo servidor local.

Após as correcções, a bateria ficou com **643 testes, 639 aprovados, zero falhas, zero erros, quatro ignorados e 4.776 asserções**, além das 15 verificações JavaScript aprovadas. O relatório distingue este resultado do histórico inicial e regista a comparação dos conteúdos das 120 tabelas de origem e dos hashes da configuração, sem diferenças.
