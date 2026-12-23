# Testes em massa dos módulos — 23/12/2026

## Resultado após as correcções

A bateria terminou com **643 testes, 639 aprovados, zero falhas, zero erros e 4 ignorados**, num total de **4776 asserções**. As **15 verificações JavaScript** da pauta também passaram. Os totais contam a última execução de cada ficheiro, incluindo as repetições dirigidas após as correcções; não contam o mesmo caso duas vezes.

O trabalho foi feito na branch `main`, sobre `2c72244`, em `C:\Users\USER\Projetos\logigate`. As alterações estão locais, sem commit. Os resultados iniciais com falhas são preservados no histórico mais abaixo.

| Resultado final PHPUnit | Quantidade |
| --- | ---: |
| Testes | 643 |
| Aprovados | 639 |
| Falhas | 0 |
| Erros | 0 |
| Ignorados | 4 |
| Asserções | 4776 |

Os quatro casos ignorados são os três testes de tokens API, porque essa funcionalidade está desactivada, e o ramo que pressupõe o registo desactivado, enquanto esta configuração o mantém activo. Nenhuma falha foi transformada em teste ignorado para obter este resultado.

## O que foi corrigido

| Área | Correcção |
| --- | --- |
| Módulos contratados | Registado `EnsureModuleEntitlement` no bootstrap Laravel, aplicando o mapa de módulos aos pedidos HTTP; o middleware persistente do Livewire continua a verificar a revogação |
| Registo local | Corrigido o acesso à request e a propriedades de plano ausente; o formulário apresenta o estado sem plano e renderiza um plano seleccionado; o teste envia os dados completos da empresa e do plano |
| Pauta pública | Recuperados na nova vista os resultados, a selecção validada, os erros, a paginação e o guia preparados pelo controlador, incluindo consulta sem JavaScript |
| Pauta e marketplace | Alinhados os parâmetros dos URLs com o contrato actual; preservados a identidade pautal e o contexto de pesquisa; mantida a leitura de bookmarks antigos |
| RBAC e clientes | Fixtures com memberships, papéis e permissões por empresa; contratos fictícios separados das permissões para os cenários HTTP |
| Schema e relações | Completados campos obrigatórios, referências a facturas, regimes e transportes; catálogos com IDs fixos usam schemas sem dados, sem colidir com a instalação |
| Produtos e SDK | Fixtures usam o mapeamento externo próprio; os testes abrem o selector actual e mantêm a exigência do ID externo antes da emissão |
| Bases de teste | Guard comum valida ambiente testing, MySQL local, nome autorizado e base realmente ligada; a consolidação RBAC passou a aceitar o clone explicitamente seleccionado |
| Testes de conta | Expectativa de login actualizada para a selecção de empresa; sem credenciais de demonstração, o teste de login cria uma conta fictícia apenas no clone |
| Mocks e contagens | Mocks de autenticação respeitam os contratos tipados; asserções globais foram restringidas ao cenário; fixtures respeitam exclusão lógica e campos de contexto dos documentos |

O acesso aos logs globais continua negado, incluindo para administradores de empresa. O teste anterior que esperava ler esses logs foi actualizado para provar essa restrição e já não escreve sobre `laravel.log`.

Os dois testes antigos de PIN master verificam agora o contrato do controlador através de rotas criadas apenas pelo teste. Não foi reactivado o painel master legado nem criada uma nova superfície administrativa pública. Este resultado não certifica um painel master funcional.

## Cobertura final por área

| Área | Testes | Aprovados | Ignorados | Falhas/erros |
| --- | ---: | ---: | ---: | ---: |
| Empresa, utilizadores e permissões | 68 | 68 | 0 | 0 |
| Cobrança e subscrições | 46 | 46 | 0 | 0 |
| Mercadorias e contentores | 28 | 28 | 0 | 0 |
| Outras verificações | 16 | 16 | 0 | 0 |
| Honga Yetu | 35 | 35 | 0 | 0 |
| Facturação e SDK | 74 | 74 | 0 | 0 |
| Pauta e páginas públicas | 36 | 36 | 0 | 0 |
| Navegação, layout e dashboards | 39 | 39 | 0 | 0 |
| Licenciamentos | 18 | 18 | 0 | 0 |
| Portal do cliente | 48 | 48 | 0 | 0 |
| Processos e ASYCUDA | 102 | 102 | 0 | 0 |
| Arquivos e armazenamento | 30 | 30 | 0 | 0 |
| Volume, concorrência e importações | 12 | 12 | 0 | 0 |
| WhatsApp | 32 | 32 | 0 | 0 |
| Relatórios | 20 | 20 | 0 | 0 |
| Conta de acesso | 30 | 26 | 4 | 0 |
| Produtos e serviços | 9 | 9 | 0 | 0 |

Os cenários de volume voltaram a passar: 1.000 clientes em cinco empresas, rejeição de 50 linhas inválidas e quatro tentativas de associação indevida, 100 licenciamentos, 300 mercadorias e 100 processos noutras cinco empresas. A repetição da conversão não duplicou processos. Dois workers reservaram 12 números distintos e converteram a mesma licença num único processo permanente.

Os testes de relatórios verificam serviços, contratos, exportações e renderização cobertos pela suite. Não representam uma inspecção visual de todos os relatórios ou uma carga HTTP de centenas de utilizadores.

## Preservação verificada

A execução usou o clone privado `logigate_testing_v1_9301a9fcc9`, schemas privados sem dados para os cenários que os exigem e SQLite em memória para os formulários de produtos. Os nomes dos schemas complementares ficam nos logs locais. Não foi executada uma recriação da base usada pelo servidor da porta 8000.

A verificação final comparou as **120 tabelas da origem**, tanto por contagem como por `CHECKSUM TABLE ... EXTENDED`: **zero diferenças**. Os hashes SHA-256 dos ficheiros `.env*` existentes no início também ficaram iguais: **zero diferenças de configuração**. Os valores das credenciais não constam deste relatório ou do código acrescentado. A alteração preexistente de `.env.example` ficou preservada.

Os ficheiros de resultados e os manifestos continuam em `storage/logs`, ignorados pelo Git. Os clones contêm dados locais e não devem ser publicados com a documentação.

## Repetir e consolidar

Na raiz do projecto:

```powershell
php -d error_reporting=22527 -f tools/testar-modulos.php preparar
php -d memory_limit=512M -d error_reporting=22527 -f tools/testar-modulos.php executar
php -d error_reporting=22527 -f tools/testar-modulos.php vazios
```

Os formulários de produtos usam exclusivamente SQLite em memória:

```powershell
$env:APP_ENV = 'testing'
php -d error_reporting=22527 vendor/bin/phpunit tests/Unit/Produtos/ProdutoFrontendTest.php --no-progress --log-junit storage/logs/testes-produtos-memoria-junit.xml
node tests/Frontend/pauta-consulta.cjs
php -d error_reporting=22527 -f tools/testar-modulos.php resumir
php -d error_reporting=22527 -f tools/testar-modulos.php verificar
```

`resumir` consolida os últimos JUnit, escreve `storage/logs/testes-modulos-resumo.json` e devolve erro se faltarem resultados ou existirem falhas/erros. O resumo final incluiu **91 ficheiros**, sem resultados em falta. `verificar` compara os dados da origem e os hashes da configuração com o manifesto da preparação. Estes comandos não fazem commit nem push.

A execução principal completa terminou com código zero. Os 18 ficheiros complementares foram executados em schemas próprios; após as últimas correcções, foram repetidos os dois ficheiros afectados (simulador e registo), ambos aprovados. Os nove testes de produtos e as 15 verificações JavaScript também foram repetidos com sucesso.

Evidências locais desta correcção:

- `storage/logs/testes-modulos-final-output.txt`: execução principal final.
- `storage/logs/testes-modulos-resumo.json`: totais e matriz final por ficheiro.
- `storage/logs/testes-modulos-preservacao.json`: comparações da origem e da configuração.
- `storage/logs/testes-modulos-vazios-correccoes.txt` e `correccao-*.txt`: complemento e repetições dirigidas.
- `storage/logs/testes-pauta-js-correccoes.txt`: verificações JavaScript.
- `storage/logs/testes-modulos-resumo-inicial-20261223.json`: resultados iniciais preservados.

## Execução inicial — histórico

O conteúdo seguinte descreve a primeira execução, antes das correcções acima. As falhas e as pendências ali indicadas não são o estado final da bateria.

### Conclusão

A bateria ampla foi executada, mas **não ficou totalmente aprovada**. Os testes em lote passaram; existem falhas e erros na bateria antiga que exigem correcção das fixtures ou investigação da aplicação. Um teste que falha na preparação não valida o comportamento funcional pretendido.

A origem foi a branch `main`, commit `2c72244`, na pasta `C:\Users\USER\Projetos\logigate`. Foram acrescentados um executor isolado e cenários de volume, sem alterar código funcional da aplicação ou ficheiros `.env`. Não foi feito commit destas alterações.

### Totais finais

Os totais contam a última execução de cada ficheiro, sem duplicar as repetições de diagnóstico.

| Bateria | Testes | Aprovados | Falhas | Erros | Ignorados | Asserções |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Clone MySQL: 71 ficheiros | 570 | 464 | 11 | 94 | 1 | 3823 |
| Produtos/serviços: SQLite em memória | 9 | 9 | 0 | 0 | 0 | 65 |
| Complemento: 18 ficheiros em bases próprias | 62 | 43 | 3 | 2 | 14 | 94 |
| Total PHPUnit | 641 | 516 | 14 | 96 | 15 | 3982 |

A bateria JavaScript da pauta teve **12 verificações aprovadas** e parou na seguinte por ausência de `pautaMarketplaceContext`. As verificações posteriores não foram executadas. Estes resultados não estão incluídos nos totais PHPUnit.

### Volume e concorrência

| Cenário | Volume e verificações | Resultado |
| --- | --- | --- |
| Importação de clientes | 5 empresas; 200 clientes por empresa, total 1.000; 50 linhas inválidas rejeitadas; 4 tentativas de importar um NIF de outra empresa rejeitadas | Aprovado |
| Licenciamento e mercadorias | Outras 5 empresas; 100 licenciamentos; 300 mercadorias criadas pelas actions; conversão em 100 processos | Aprovado |
| Repetição da conversão | Segunda conversão de cada licenciamento mantém o mesmo processo; conferidos empresa, 3 vínculos, FOB de 300 e peso de 6 por processo | Aprovado |
| Concorrência da numeração | 2 processos PHP reservam 12 números distintos | Aprovado |
| Concorrência da conversão | 2 processos PHP convertem o mesmo licenciamento num único processo e vínculo permanente | Aprovado |

`MassOperationsTest`: **2 testes, 550 asserções**, cerca de 34,6 segundos nesta execução. `ConcurrentOperationsTest`: **2 testes, 19 asserções**, cerca de 3,1 segundos. Estes tempos são durações locais dos testes, não metas de desempenho ou medições de latência do servidor.

Os registos de volume são fictícios e as respectivas transacções foram revertidas. As empresas e os processos criados pelo ensaio concorrente permanecem apenas no clone privado. Este clone não é usado pelo servidor da porta 8000.

### Cobertura obtida

- **Empresa e utilizadores:** perfil da empresa, logótipo, contas bancárias, criação/edição de utilizadores, bloqueio/desbloqueio, recuperação de acesso, remoção da associação e sincronização de papéis/permissões passaram nos 9 testes de `EmpresaLivewireFormsTest`.
- **Clientes:** políticas, criação pelo modal, importação em lote, rejeição de dados inválidos e restrições entre empresas passaram. A importação não substitui um ensaio de todos os formulários e operações da gestão de clientes.
- **Licenciamento:** formulários, políticas, acções do detalhe, isolamento por empresa e conversão em lote passaram.
- **Processos:** criação/edição, listagem, ciclo/auditoria, políticas, isolamento, custos, despesas, exportação de crude e importação ASYCUDA passaram nos ficheiros indicados na matriz.
- **Mercadorias e contentores:** associação, sincronização, formulários e contratos foram exercitados. Há um erro no cenário antigo de conversão por falta de correspondência do regime; os novos cenários em lote usam um catálogo fictício coerente.
- **Produtos/serviços:** 9 testes de interface Livewire com SQLite em memória passaram. Os contratos, validações e transporte do SDK também passaram; não foi criada uma carga de milhares de artigos nesta execução.
- **Honga Yetu e SDK:** autenticação, assinatura/processamento dos avisos, ligação e checkout passaram nos 35 testes Honga. Os 39 testes unitários do adaptador/cliente/produtos passaram. Os 21 testes antigos de integração Livewire falharam antes do comportamento pretendido por preparação RBAC incompatível.
- **Relatórios:** 20 testes unitários de serviços, acções, templates e valores por extenso passaram. Isto não certifica a renderização visual de todos os relatórios com grandes volumes.
- **Outros módulos:** portal do cliente, arquivos/S3 simulado, WhatsApp e páginas públicas foram abrangidos. Navegação, pauta pública, dashboards, marketplace, administração master e algumas verificações do contexto de empresa continuam com resultados pendentes.

### Problemas encontrados e próximos passos

| Área | Evidência observada | Tratamento necessário |
| --- | --- | --- |
| Facturação/planos antigos | 33 erros `RoleAlreadyExists` no setup de `BillingMaturityAuditTest` | Actualizar as fixtures para os papéis por empresa e repetir antes de avaliar a lógica de cobrança |
| Integração Livewire antiga | 21 erros: «Membership e empresa RBAC obrigatórias» | Preparar membership/contexto RBAC nos testes; não retirar as protecções da aplicação |
| Administração master | 2 respostas 404 onde os testes esperavam 200 | Conferir rotas e expectativas actuais |
| Layout/Menu Builder | Inserção de módulo sem o campo obrigatório `price`; também há uma asserção de renderização a falhar | Completar fixtures e investigar a asserção restante |
| Marketplace | 8 erros ao inserir empresas sem o campo obrigatório `Empresa` | Compatibilizar fixtures com o schema actual |
| Pauta pública | 10 colisões no ID 1, já existente no clone preenchido | Tornar os testes independentes dos IDs e dados pré-existentes |
| Navegação | 6 problemas; inclui expectativa de contagem global 1 quando o clone contém outros registos | Restringir asserções aos dados do cenário e investigar os restantes |
| Dashboards operacionais | 4 problemas; inclui uma factura inexistente referenciada pela fixture | Corrigir as relações das fixtures e repetir os cálculos |
| Mercadorias | 1 conversão antiga sem regime correspondente ao tipo de declaração | Completar o catálogo do cenário antes da conversão |
| RBAC legado | 10 erros e 1 falha; a action só permite a base chamada `logigate_testing` | Ensaio bloqueado pela protecção da action no clone; não foi contornada nem executada na base da instalação |
| Contexto de empresa unitário | 5 problemas; inclui mock incompatível com o tipo retornado por `auth()` | Actualizar os mocks para os contratos actuais e repetir |
| Runtime S11 | 1 resposta 200 onde o teste esperava redireccionamento; 1 teste ignorado | Investigar o acesso e preparar o ambiente específico do caso ignorado |
| JavaScript da pauta | Falta `pautaMarketplaceContext`; o ficheiro antigo `pauta-marketplace.js` também não existe nesta versão | Rever o contrato actual entre pauta e marketplace antes de actualizar a bateria |

Os números desta tabela são resultados de testes, não uma contagem de defeitos independentes. O clone contém dados anteriores, pelo que asserções globais, IDs fixos e catálogos incompletos podem produzir falhas de preparação. Não foram alteradas permissões ou regras funcionais para fazer os testes passar.

### Isolamento e preservação

- PHP 8.5.10, PHPUnit 11.5.57 e MySQL local.
- Clone privado `logigate_testing_v1_6f68d93d4d`, criado a partir das 120 tabelas InnoDB da instalação local. O clone contém dados locais e deve permanecer privado; não é uma base de demonstração para partilha.
- O executor valida origem/destino, recusa configuração Laravel em cache e mantém as credenciais apenas no processo. Cada ficheiro corre num processo PHP separado, com limite de memória de 512 MB.
- `Tests\TestCase` verifica a base indicada por `V1_TEST_DATABASE`, bloqueia pedidos HTTP não simulados e usa armazenamento local/S3 fictício. Email, cache e sessão usam drivers em memória. A central real e os serviços externos não são alvo de carga.
- Não foram executados `migrate:fresh`, `RefreshDatabase` ou migrações no clone preenchido nem na base da instalação. Os ficheiros que recriam schema foram separados.
- A comparação final encontrou **as mesmas contagens nas 120 tabelas da origem**. Esta comparação não é um checksum do conteúdo de cada linha. O executor só faz leituras na origem e dirige as escritas dos testes para o clone.
- Nenhum `.env` foi editado. A alteração local preexistente de `.env.example` continua fora deste trabalho.
- A primeira execução conjunta esgotou os 128 MB do PHP. Foi repetida por ficheiro, em processos separados; os resultados finais acima vêm dessa execução e das repetições dirigidas.
- Foram ajustados os testes Honga e de integração para reconhecerem o clone validado, os dados do novo teste em lote e o teste/worker de concorrência para manterem o ambiente `testing` e o resultado JSON. A protecção da action de RBAC legado foi preservada.

### Repetir a bateria

Na pasta do projecto, com os serviços MySQL locais activos:

```powershell
php -d error_reporting=22527 -f tools/testar-modulos.php preparar
php -d memory_limit=512M -d error_reporting=22527 -f tools/testar-modulos.php executar
php -d error_reporting=22527 -f tools/testar-modulos.php vazios
php -d error_reporting=22527 -f tools/testar-modulos.php verificar
```

`preparar` cria um novo clone e regista o seu nome num manifesto local. Não apaga os clones anteriores. `executar` recusa ficheiros com traits de recriação da base e continua pelos restantes ficheiros mesmo quando um deles falha. O seu código de saída final é diferente de zero se houver falhas.

`vazios` cria bases privadas sem dados da aplicação para os 18 ficheiros que ficaram separados do clone preenchido. O modo actual copia apenas a estrutura e evita repetir migrações históricas. Os schemas e os resultados de cada execução ficam locais.

Para repetir apenas o cenário de volume no clone actual:

```powershell
php -d memory_limit=512M -d error_reporting=22527 -f tools/testar-modulos.php executar tests/Feature/V1/MassOperationsTest.php
```

O teste de produtos em memória foi executado separadamente:

```powershell
$env:APP_ENV = 'testing'
php -d error_reporting=22527 vendor/bin/phpunit tests/Unit/Produtos/ProdutoFrontendTest.php --no-progress
```

A pauta foi verificada com `node tests/Frontend/pauta-consulta.cjs`.

### Evidências locais

Os ficheiros seguintes ficam em `storage/logs`, ignorados pelo Git. Podem conter detalhes internos dos testes e devem permanecer locais:

- `testes-modulos-manifest.json`: clone e contagens iniciais da origem.
- `testes-modulos-seleccao.json`: ficheiros incluídos/excluídos.
- `testes-modulos-execucoes.json`: primeira passagem por ficheiro; pode diferir das repetições posteriores.
- `testes-modulos-resumo.json`: consolidação final desta prova, calculada a partir dos últimos JUnit.
- `modulos-*.xml` e `modulos-*.txt`: resultados individuais; repetições substituem o resultado do mesmo ficheiro.
- `testes-produtos-memoria-junit.xml`: bateria SQLite em memória.
- `testes-modulos-preservacao.json`: comparação final das contagens da origem.
- `testes-modulos-vazios.json` e `vazios-*.txt`: execução complementar em bases sem dados de origem.

O executor não actualiza automaticamente o resumo Markdown nem `testes-modulos-resumo.json` em futuras execuções. Os totais deste relatório pertencem à execução de 23/12/2026.

### Matriz final por ficheiro

| Ficheiro | Testes | Aprovados | Falhas | Erros | Ignorados |
| --- | ---: | ---: | ---: | ---: | ---: |
| `tests/Feature/ActiveTenantContextTest.php` | 5 | 5 | 0 | 0 | 0 |
| `tests/Feature/AdminMasterAuthenticationTest.php` | 2 | 0 | 2 | 0 | 0 |
| `tests/Feature/AppyPayWebhookSecurityTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/Billing/AppyPayWebhookUseCaseTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/Billing/BillingMaturityAuditTest.php` | 34 | 1 | 0 | 33 | 0 |
| `tests/Feature/CompanyScopedRbacTest.php` | 15 | 15 | 0 | 0 | 0 |
| `tests/Feature/Contentor/ContentorDomainTest.php` | 7 | 7 | 0 | 0 | 0 |
| `tests/Feature/Customer/CustomerPolicyTest.php` | 6 | 6 | 0 | 0 | 0 |
| `tests/Feature/Empresa/EmpresaLivewireFormsTest.php` | 9 | 9 | 0 | 0 | 0 |
| `tests/Feature/Honga/CentralCompanyAndCheckoutTest.php` | 14 | 14 | 0 | 0 | 0 |
| `tests/Feature/Honga/ExternalInvoiceDocumentTest.php` | 4 | 4 | 0 | 0 | 0 |
| `tests/Feature/Honga/HongaAuthTest.php` | 7 | 7 | 0 | 0 | 0 |
| `tests/Feature/Honga/HongaWebhookTest.php` | 8 | 8 | 0 | 0 | 0 |
| `tests/Feature/Honga/QuickCustomerModalTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/Integracoes/FacturacaoHongayetuTest.php` | 21 | 0 | 0 | 21 | 0 |
| `tests/Feature/LandingPageTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/LayoutCompatibilityTest.php` | 8 | 5 | 1 | 2 | 0 |
| `tests/Feature/LegacyRbacConsolidationTest.php` | 13 | 2 | 1 | 10 | 0 |
| `tests/Feature/Licenciamento/LicenciamentoLivewireTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/Licenciamento/LicenciamentoPolicyTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Feature/Licenciamento/LicenciamentoShowActionsTest.php` | 10 | 10 | 0 | 0 | 0 |
| `tests/Feature/Licenciamento/LicenciamentoTenantIsolationTest.php` | 4 | 4 | 0 | 0 | 0 |
| `tests/Feature/MarketplaceExperienceTest.php` | 8 | 0 | 0 | 8 | 0 |
| `tests/Feature/MarketplacePageTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Feature/Mercadoria/ContentorMercadoriaSyncTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/Mercadoria/MercadoriaAuditContractsTest.php` | 7 | 6 | 0 | 1 | 0 |
| `tests/Feature/Mercadoria/MercadoriaContentorLivewireTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/Mercadoria/MercadoriaLicenciamentoLivewireTest.php` | 7 | 7 | 0 | 0 | 0 |
| `tests/Feature/NavigationIntegrationTest.php` | 14 | 8 | 4 | 2 | 0 |
| `tests/Feature/OperationalDashboardsTest.php` | 17 | 13 | 1 | 3 | 0 |
| `tests/Feature/Portal/ClientePortalSecurityTest.php` | 13 | 13 | 0 | 0 | 0 |
| `tests/Feature/Portal/CustomerPortalDeliveryTest.php` | 35 | 35 | 0 | 0 | 0 |
| `tests/Feature/Processo/ControloCustosTest.php` | 13 | 13 | 0 | 0 | 0 |
| `tests/Feature/Processo/DespesasLivewireTest.php` | 13 | 13 | 0 | 0 | 0 |
| `tests/Feature/Processo/ExportacaoCrudeTest.php` | 15 | 15 | 0 | 0 | 0 |
| `tests/Feature/Processo/ImportarDeclaracaoAsycudaTest.php` | 4 | 4 | 0 | 0 | 0 |
| `tests/Feature/Processo/ProcessoLifecycleAuditTest.php` | 8 | 8 | 0 | 0 | 0 |
| `tests/Feature/Processo/ProcessoLivewireTest.php` | 11 | 11 | 0 | 0 | 0 |
| `tests/Feature/Processo/ProcessoPolicyTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Feature/Processo/ProcessoShowActionsTest.php` | 6 | 6 | 0 | 0 | 0 |
| `tests/Feature/Processo/ProcessoTenantIsolationTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/Processo/ProcessosTableTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Feature/PublicPautaTest.php` | 10 | 0 | 0 | 10 | 0 |
| `tests/Feature/S11RuntimeGateTest.php` | 5 | 3 | 1 | 0 | 1 |
| `tests/Feature/S3FailClosedAuthorizationTest.php` | 20 | 20 | 0 | 0 | 0 |
| `tests/Feature/TenantIsolationTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/V1/ConcurrentOperationsTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/V1/MassOperationsTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/V1/ReleaseReadinessTest.php` | 8 | 8 | 0 | 0 | 0 |
| `tests/Feature/WhatsAppReviewTest.php` | 18 | 18 | 0 | 0 | 0 |
| `tests/Feature/WhatsAppWebhookTest.php` | 14 | 14 | 0 | 0 | 0 |
| `tests/Unit/ActiveTenantContextTest.php` | 14 | 9 | 1 | 4 | 0 |
| `tests/Unit/Arquivo/ArquivoStorageConnectionTest.php` | 10 | 10 | 0 | 0 | 0 |
| `tests/Unit/Billing/AppyPayResponseMapperTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Unit/Billing/BillingDomainTest.php` | 5 | 5 | 0 | 0 | 0 |
| `tests/Unit/Customer/CustomerAutoloadTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Unit/ExampleTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Unit/FacturacaoIntegracao/HongayetuFacturacaoClientTest.php` | 6 | 6 | 0 | 0 | 0 |
| `tests/Unit/FacturacaoIntegracao/LogigateSdkAdapterTest.php` | 10 | 10 | 0 | 0 | 0 |
| `tests/Unit/FacturacaoIntegracao/ProdutoFacturacaoTest.php` | 23 | 23 | 0 | 0 | 0 |
| `tests/Unit/Integracoes/IntegracoesDomainTest.php` | 4 | 4 | 0 | 0 | 0 |
| `tests/Unit/Integrations/AsycudaFinancialPolicyTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Unit/Integrations/AsycudaJsonParserTest.php` | 13 | 13 | 0 | 0 | 0 |
| `tests/Unit/Integrations/AsycudaProcessoMapperTest.php` | 7 | 7 | 0 | 0 | 0 |
| `tests/Unit/Integrations/MercadoriaDataTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Unit/Processo/AtualizarProcessoDTOTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Unit/Processo/ProcessoGuiaFiscalTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Unit/Reports/JasperServiceTest.php` | 5 | 5 | 0 | 0 | 0 |
| `tests/Unit/Reports/ProcessoReportActionsTest.php` | 12 | 12 | 0 | 0 | 0 |
| `tests/Unit/Reports/TemplateContractTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Unit/Reports/ValorPorExtensoTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Unit/Produtos/ProdutoFrontendTest.php` | 9 | 9 | 0 | 0 | 0 |

### Bateria complementar com schema vazio

Os 18 ficheiros inicialmente separados do clone preenchido foram também executados, cada um na sua própria base MySQL. Não foram executados sobre a base da instalação. Para os primeiros ficheiros foi usado o ciclo normal de migrações; nos seguintes o executor criou apenas a estrutura actual, sem copiar dados, e reutilizou essa estrutura no trait `RefreshDatabase`, mantendo as transacções. Esta fase testa os módulos contra o schema actual, não certifica a instalação por todas as migrações históricas.

| Ficheiro | Testes | Aprovados | Falhas | Erros | Ignorados |
| --- | ---: | ---: | ---: | ---: | ---: |
| `tests/Feature/ApiTokenPermissionsTest.php` | 1 | 0 | 0 | 0 | 1 |
| `tests/Feature/AuthenticationTest.php` | 3 | 2 | 1 | 0 | 0 |
| `tests/Feature/BrowserSessionsTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Feature/CreateApiTokenTest.php` | 1 | 0 | 0 | 0 | 1 |
| `tests/Feature/DeleteAccountTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/DeleteApiTokenTest.php` | 1 | 0 | 0 | 0 | 1 |
| `tests/Feature/EmailVerificationTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/ExampleTest.php` | 1 | 1 | 0 | 0 | 0 |
| `tests/Feature/PasswordConfirmationTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/PasswordResetTest.php` | 4 | 4 | 0 | 0 | 0 |
| `tests/Feature/PautaAduaneiraTest.php` | 14 | 13 | 0 | 1 | 0 |
| `tests/Feature/ProfileInformationTest.php` | 2 | 2 | 0 | 0 | 0 |
| `tests/Feature/ProtectedLogsRouteTest.php` | 3 | 2 | 0 | 1 | 0 |
| `tests/Feature/RegistrationTest.php` | 3 | 0 | 2 | 0 | 1 |
| `tests/Feature/TwoFactorAuthenticationSettingsTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Feature/UpdatePasswordTest.php` | 3 | 3 | 0 | 0 | 0 |
| `tests/Unit/FacturacaoIntegracao/ExternalPersistenceModelsTest.php` | 4 | 4 | 0 | 0 | 0 |
| `tests/Unit/FacturacaoIntegracao/FacturacaoIntegracaoActionsTest.php` | 10 | 0 | 0 | 0 | 10 |

Resultados adicionais a investigar:

- **Autenticação local:** 1 falha porque o teste espera `/dashboard`, mas recebe `/empresa-contexto`, compatível com a selecção de empresa introduzida no projecto. A expectativa deve acompanhar o fluxo actual.
- **Pauta aduaneira:** 1 erro ao inserir o texto `Importação` em `TipoProcesso`, que é inteiro no schema actual; a fixture deve usar o ID do regime.
- **Logs protegidos:** 1 erro ao preparar um administrador sem membership/contexto RBAC válido. Os outros cenários deste ficheiro não certificam esse acesso de administrador.
- **Registo local:** 2 falhas, incluindo resposta 500 no ecrã antigo e ausência de autenticação após submissão. Necessitam de diagnóstico próprio; não se devem confundir com o registo pela Honga Yetu aprovado na outra bateria.
- **Casos ignorados:** incluem funcionalidades de API desactivadas, opções de registo e testes de actions de facturação cujo próprio guard exige exactamente `logigate_testing`. Não foi contornado esse guard para os executar na base da instalação. Um ficheiro com código de saída zero pode conter apenas casos ignorados; a coluna «Ignorados» distingue esse resultado de aprovação.

As bases novas foram preservadas localmente. Os seus nomes constam do início de `vazios-*.txt`, sem credenciais. Não foi criada uma ligação entre estas bases e o servidor da porta 8000.

### Limites da prova

Esta bateria automatizada não equivale a percorrer todos os ecrãs pelo navegador, a testar todos os perfis de utilizador ou a simular centenas de utilizadores HTTP simultâneos. O ensaio de concorrência usa dois workers. Faltam a execução dos casos ignorados num ambiente de teste compatível, a resolução dos resultados pendentes, a avaliação visual dos relatórios e uma carga HTTP com volumes e tempos de resposta definidos.

A prova anterior pela interface — login, ligação, pagamento simulado e factura pelo SDK com PDF e anulação — está em [Testes da main de 23/12/2026](resultados-testes-main-2026-12-23.md). Não foi repetida nesta bateria automática.
