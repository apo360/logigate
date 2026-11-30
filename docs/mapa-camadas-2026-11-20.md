# Mapa de responsabilidades das camadas

Data: 20/11/2026. Leitura estática do checkout local. Esta etapa documenta caminhos e uma sequência de consolidação; não move classes, altera contratos, executa testes ou valida produção.

## Inventário

| Área | Ficheiros PHP | Responsabilidade observada |
| --- | ---: | --- |
| `app/Actions` | 7 | Fortify (5), Jetstream (1) e activação de subscrição (1). Não é a pasta geral de casos de uso operacionais. |
| `app/Application` | 186 | Casos de uso, DTOs, queries e serviços por módulo; também contém repositórios, policies e clientes externos. |
| `app/Domains` | 171 | Regras e tipos de domínio, mas também actions, queries, serviços de aplicação e implementações Eloquent. |
| `app/Services` | 46 | Serviços transversais e por módulo, integrações, relatórios, dashboards e fluxos ainda consumidos por controllers. |
| Total | 410 | Ficheiros, não número de classes nem funcionalidades validadas. |

O [inventário por ficheiro](inventario-camadas-2026-11-20.md) permite localizar todas as entradas e consultar contagens de referências textuais. As contagens não identificam automaticamente código morto.

### Distribuição por módulo

| Módulo/pasta | Application | Domains |
| --- | ---: | ---: |
| Arquivo | 23 | 10 |
| Billing | 14 | 8 |
| Contentor | 2 | 0 |
| Customer / Customers | 37 | 19 |
| Empresa | 2 | 12 |
| FacturacaoIntegracao | 16 | 11 |
| Importacao | 4 | 0 |
| Integracoes | 8 | 7 |
| Licenciamento | 17 | 14 |
| Marketplace | 1 | 0 |
| Mercadoria | 14 | 0 |
| PautaAduaneira | 20 | 6 |
| Processo | 28 | 15 |
| Banco | 0 | 6 |
| ClientePortal | 0 | 10 |
| Declaracao | 0 | 1 |
| Exportador / Exportadores | 0 | 3 / 14 |
| Produtos | 0 | 13 |
| Usuarios | 0 | 22 |

Em `Services`, há 31 ficheiros na raiz, 6 em `AppyPay` e 9 em `Dashboard`.

## Caminhos para manutenção

O caminho oficial de Processo já está definido no [guia de UI](../LOGIGATE_UI_ARCHITECTURE.md). Para os restantes módulos, a tabela regista a entrada existente a preservar nesta reorganização; não cria automaticamente uma nova API nem declara todos os fluxos consolidados.

| Módulo | Entrada a usar/preservar | Pontos de atenção |
| --- | --- | --- |
| Processo | `Application/Processo/Actions`, DTOs, Queries e Services; regras em `Domains/Processo`. | O service em Domains delega criação/edição/finalização às actions. `Services/ProcessoFormService` consulta o tipo de processo e deve ser avaliado separadamente. |
| Licenciamento | `Application/Licenciamento/Actions`, DTOs e serviços; cálculos/repositórios em `Domains/Licenciamento`. | `Services/LicenciamentoService` continua injectado no controller e atende `storeDraft`; o rascunho precisa de contrato próprio antes de substituir o serviço. |
| Customer | `Application/Customer/Actions` e Queries; tipos/repositórios em `Domains/Customers`. | Singular e plural são namespaces distintos em uso. `Domains/Customers/Services/CustomerService` adapta o formulário para `CreateCustomerAction`. Não renomear por uniformidade visual. |
| Exportadores | `Domains/Exportadores`, sobretudo `Actions/CreateOrAssociateExportadorAction`. | `Domains/Exportador` é compatibilidade; o `CreateExportadorAction` no plural também delega. Preservar adapters até rever consumidores e contratos. |
| Mercadoria / Contentor | `Application/Mercadoria` e `Application/Contentor`. | Conservar regras de associação, agregação e acesso à empresa nos fluxos existentes. |
| Arquivo | `Application/Arquivo` para catálogo, uploads e acesso; tipos em `Domains/Arquivo`. | `Services/FileService` ainda atende o gestor legado. Tem prefixo diferente e operações directas no storage. Não substituir por simples troca de namespace. |
| Pauta / declaração | `Application/PautaAduaneira`; tipos em `Domains/PautaAduaneira` e política financeira em `Domains/Declaracao`. | Importação/exportação ASYCUDA de Processo tem actions próprias em `Application/Processo`. Não inferir equivalência com `Services/AsyscudaParse`. |
| Importações | `Application/Importacao` (`RowsImport`, `ImportReferences`, `ImportExecutionContext`, `BatchResult`). | Preservar o contexto de execução, resultados por linha e chamadas a partir de imports/jobs. |
| Produtos | `Domains/Produtos/Actions`, Data e Queries. | `ProdutoController` mistura actions com `Services/ProdutoService` e injecção de `ProdutoPriceService`. Importação/exportação e estatísticas ainda dependem do primeiro serviço. |
| Empresa / utilizadores | `Domains/Empresa` e `Domains/Usuarios`; estabelecimento de contexto e consolidação RBAC em `Application/Empresa`. | Criação de empresa participa no registo Fortify. Uma mudança de localização pode afectar autenticação, membership e permissões. |
| Portal do cliente | `Domains/ClientePortal` e credenciais em `Application/Customer`. | Comparar contratos, guards e consumidores antes de consolidar; não fundir apenas por semelhança de nomes. |
| Banco | `Domains/Banco` (serviços, DTO, contrato de repositório). | Manter validação de IBAN e contexto de empresa. |
| Integrações | `Application/Integracoes`, tipos/contratos em `Domains/Integracoes`. | Separar configuração/teste da integração dos casos de emissão de factura. |
| Facturação externa | `Application/FacturacaoIntegracao` e `Domains/FacturacaoIntegracao`. | Módulo protegido; esta etapa apenas inventaria. |
| Billing / subscrições / pagamentos | `Application/Billing`, `Domains/Billing`, `Services` de billing, `Services/AppyPay`, `Actions/Subscriptions`. | Distribuição existente preservada; módulo protegido. |
| Autenticação | `Actions/Fortify` e `Actions/Jetstream`, registadas nos providers respectivos. | Contratos do framework; não mover para uma nova pasta de negócio. |
| Marketplace | `Application/Marketplace/MarketplaceExperience`. | Manter a entrada existente. |
| Dashboards / navegação / relatórios / tarefas | Serviços em `Services/Dashboard` e na raiz de `Services`. | Mapear consumidores por funcionalidade antes de escolher um destino; não tratar toda a pasta como legado removível. |

## Sobreposições confirmadas

### Processo: referências antigas no guia

O guia congela `App\Services\ProcessoService` e `App\Domains\Processos\Actions\CreateProcessAction`. Esses ficheiros não foram encontrados no checkout. O ficheiro existente é [Domains/Processo/Services/ProcessoService](../app/Domains/Processo/Services/ProcessoService.php), que delega nas actions de Application. Não foi encontrada referência textual ao seu FQCN em outros ficheiros de `app`, `routes` ou `tests` na pesquisa inicial; isso não comprova ausência de resolução dinâmica ou relativa.

Revisão documental concluída em 20/11/2026: o guia e as instruções de desenvolvimento passaram a indicar os caminhos actuais, preservando a decisão de usar Application/Processo. As referências antigas acima ficam como registo do diagnóstico; não recriar esses caminhos.

### Exportadores: adapters, não duas implementações independentes

[Exportador/Actions/CreateExportadorAction](../app/Domains/Exportador/Actions/CreateExportadorAction.php) converte o DTO antigo e delega na criação canónica. [Exportadores/Actions/CreateExportadorAction](../app/Domains/Exportadores/Actions/CreateExportadorAction.php) também delega em [CreateOrAssociateExportadorAction](../app/Domains/Exportadores/Actions/CreateOrAssociateExportadorAction.php). O [controller](../app/Http/Controllers/ExportadorController.php) e o [formulário rápido](../app/Livewire/Forms/ExportadorQuickForm.php) usam esta última action.

Acção seguinte: rever consumidores relativos, bindings e testes dos adapters antes de os descontinuar. Não unificar automaticamente o perfil Exportador com Customer; o plano de homologação mantém esse contrato em análise.

### Licenciamento e Produtos: serviços com consumidores reais

O [LicenciamentoController](../app/Http/Controllers/LicenciamentoController.php) chama `createDraft` do service legado. A [CriarLicenciamentoAction](../app/Application/Licenciamento/Actions/CriarLicenciamentoAction.php) cria o licenciamento definitivo, calcula CIF, gera código e cria pasta: não substitui directamente o rascunho.

O [ProdutoController](../app/Http/Controllers/ProdutoController.php) usa actions do domínio no CRUD, mas chama o service em exportação, importação e estatísticas. A migração deve comparar métodos e resultados, incluindo contexto de empresa, e não só trocar injecções.

### Arquivo e assinatura de documentos: responsabilidades diferentes

[FileService](../app/Services/FileService.php) usa o prefixo `empresa/{id}/files/`. [S3PathBuilder](../app/Application/Arquivo/Services/S3PathBuilder.php) constrói caminhos sob `logigate/empresas/`. Consolidar exige inventário de objectos e compatibilidade de paths, além da integração com o catálogo.

[DocumentoService](../app/Services/DocumentoService.php) assina facturas e consulta um ficheiro de chave em `ocean_system`; não é o serviço do catálogo de arquivos. Esta dependência é motivo para verificar a pasta antes de a classificar como removível. Não foi lido o conteúdo da chave.

## Direcção de dependências

As instruções do projecto descrevem Domain, Application, Infrastructure e Presentation, mas a disposição actual é híbrida. Por exemplo, [CustomerService](../app/Domains/Customers/Services/CustomerService.php) depende de Application; [EloquentCustomerRepository](../app/Domains/Customers/Repositories/EloquentCustomerRepository.php) está em Domains e recebe DTOs de Application. Empresa e Exportadores também têm transacções e orquestração dentro de Domains.

Para a consolidação incremental:

1. Manter regras e tipos de domínio separados da interface; evitar novas dependências de Domain para Application.
2. Colocar novos casos de uso de módulos já consolidados no respectivo `Application/<Modulo>`; manter adapters existentes até migrar consumidores.
3. Em módulos ainda centrados em Domains, preservar as entradas existentes até preparar uma migração completa do caso de uso com os seus testes.
4. Avaliar implementações Eloquent para Infrastructure numa etapa própria, actualizando bindings em conjunto. Não mover os modelos de `app/Models` nesta etapa.
5. Reservar `Services` para serviços transversais com finalidade clara; avaliar os serviços de um único módulo para o destino desse módulo.

Não criar interfaces adicionais nem copiar regras para uma nova camada só para preencher a estrutura.

## Sequência de consolidação

| Ordem | Entrega | Verificação necessária antes de alterar código |
| --- | --- | --- |
| 1 — concluída na documentação | Alinhar o guia de UI com os caminhos actuais e resolver convenções divergentes. | Caminhos e componentes conferidos; classes e aliases preservados. A unificação funcional de modais continua pendente. |
| 2 | Rever adapters de Exportadores e Customer como primeiro recorte de código. | Imports, FQCNs, resolução relativa/dinâmica, bindings e testes de autoload/contrato. |
| 3 | Isolar o rascunho de Licenciamento e os métodos ainda usados dos serviços de Produtos. | Rotas, validação, autorização, empresa activa e testes de comportamento existentes. |
| 4 | Planear a consolidação Arquivo/FileService. | Catálogo, prefixos, UUID, retenção e migração conforme o TODO de documentos. |
| 5 | Reavaliar repositórios e serviços transversais por módulo. | Bindings, dependências e compatibilidade dos consumidores. |

Qualquer mudança que alcance autenticação, billing, pagamentos, Hongayetu, SAFT-AO ou configuração global de S3 segue as restrições já registadas nas instruções de desenvolvimento. Este mapa não amplia o âmbito autorizado para esses módulos.

## Validação desta etapa

Inventário e ligações documentais verificados localmente. A análise é estática e não garante cobertura de referências dinâmicas nem equivalência entre fluxos. Não foram executados testes da aplicação, operações na base ou chamadas externas, pois esta entrega altera apenas documentação.
