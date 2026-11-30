# Guia de arquitectura da interface Logigate

Revisão: 20/11/2026. Este guia define convenções para novas alterações e identifica os contratos existentes a preservar. A revisão documental não certifica que todas as telas já cumpram os padrões.

Stack declarada: Laravel 12, Livewire 3, Blade, Tailwind CSS e Alpine.js. Consultar os manifestos e o ambiente instalado antes de usar APIs específicas.

## 1. Responsabilidades e camadas

- Blade apresenta dados, estados e mensagens; pode formatar valores e controlar a apresentação, sem consultar a base nem calcular regras de negócio.
- Livewire gere estado, valida a entrada, verifica autorização e chama queries, actions ou serviços.
- Queries e serviços de consulta aplicam filtros, paginação e contexto de empresa; actions executam casos de uso com DTOs quando apropriado.
- Regras de domínio ficam no módulo correspondente, separadas da apresentação.

Leitura e escrita são fluxos distintos: componente → query → dados para a view; componente → validação/DTO → action → resultado. Uma query não deve executar uma action de escrita para renderizar uma página.

O [mapa das camadas](docs/mapa-camadas-2026-11-20.md) descreve a distribuição híbrida actual. Preservar os caminhos existentes até preparar uma migração dos consumidores; não copiar regras para preencher uma nova pasta. As [instruções de desenvolvimento](.github/instructions/Global%20Development%20Guidelines.instructions.md) usam as mesmas convenções.

## 2. Caminho oficial de Processo

Para criação, edição e finalização, usar:

- [CriarProcessoAction](app/Application/Processo/Actions/CriarProcessoAction.php).
- [AtualizarProcessoAction](app/Application/Processo/Actions/AtualizarProcessoAction.php).
- [FinalizarProcessoAction](app/Application/Processo/Actions/FinalizarProcessoAction.php).

As classes ficam em `App\Application\Processo\Actions`, com DTOs, serviços e suporte em `App\Application\Processo`. As regras e tipos existentes ficam em `App\Domains\Processo`.

Entradas de apresentação actuais:

| Finalidade | Classe | View |
| --- | --- | --- |
| Criar | [ProcessoCreate](app/Livewire/Processo/ProcessoCreate.php) | [processo-create](resources/views/livewire/processo/processo-create.blade.php) |
| Editar | [ProcessoEdit](app/Livewire/Processo/ProcessoEdit.php) | [processo-edit](resources/views/livewire/processo/processo-edit.blade.php) |
| Detalhe | [ProcessoShow](app/Livewire/Processo/ProcessoShow.php) | [processo-show](resources/views/livewire/processo/processo-show.blade.php) |
| Listar | [ProcessosTable](app/Livewire/Tables/ProcessosTable.php) | [tables/processos-table](resources/views/livewire/tables/processos-table.blade.php) |

Os formulários partilham os parciais [processo-create-form](resources/views/livewire/processo/partials/processo-create-form.blade.php) e [processo-edit-form](resources/views/livewire/processo/partials/processo-edit-form.blade.php). Não criar um fluxo concorrente em `Processos\Form`.

O [ProcessoService existente](app/Domains/Processo/Services/ProcessoService.php) está em `App\Domains\Processo\Services` e delega criação/edição/finalização nas actions. Não o usar como nova fonte de regras concorrentes.

A versão anterior do guia referia `App\Services\ProcessoService` e `App\Domains\Processos\Actions\CreateProcessAction`; esses caminhos não foram encontrados no checkout da revisão. Não recriá-los. A consulta de listagem ainda existe no componente `ProcessosTable`; não há `ProcessosTableQuery.php` no módulo inventariado. Extrair a consulta será uma alteração de código separada, com testes.

## 3. Convenções de nomes

| Elemento | Convenção para código novo | Compatibilidade |
| --- | --- | --- |
| Classes Livewire | PascalCase, indicando finalidade: `ProcessosTable`, `ProcessoCreate`, `ProcessoEdit`, `ExportadorQuickForm`. O sufixo `Component` não é obrigatório. | Preservar nomes e aliases existentes. Form objects mantêm a convenção própria do módulo. |
| Views/aliases Livewire | Segmentos em kebab-case e separação por namespace, como `processo.processo-create`. | Rever tags, rotas, includes, testes e registos antes de renomear. |
| Actions | Verbo e finalidade, normalmente com sufixo `Action`, como `CriarProcessoAction`. | Manter idioma e nomes públicos existentes; não traduzir classes em massa. |
| Services/queries | Nome descritivo da responsabilidade no módulo. | Evitar criar outro serviço com as mesmas regras. |
| Propriedades Livewire e variáveis Blade | camelCase em contratos novos. | Campos existentes como `customer_id`, `TipoProcesso` e `DataAbertura` continuam válidos nos respectivos bindings/DTOs. |
| Modelos/tabelas | Classe singular em PascalCase; novas tabelas e colunas em snake_case conforme o módulo. | Preservar nomes legados; não alterar schema ou payloads como parte de uma revisão de nomes. |
| Novos eventos | kebab-case, usando `$this->dispatch('event-name')`. | Preservar nomes e payloads antigos até actualizar produtores e consumidores em conjunto. |

Eventos existentes como `exportadorCriado` e `abrirModalCliente` são contratos de compatibilidade. Não os renomear isoladamente. Novos eventos não devem usar `emit()` ou `dispatchBrowserEvent()` dos fluxos antigos.

## 4. Tabelas e filtros

Usar os componentes partilhados disponíveis quando compatíveis com o fluxo:

| Tag Blade | Contrato existente |
| --- | --- |
| `x-table.wrap` | Slots `head`, `body` e `footer`; toolbar opcional. |
| `x-table.th-sort` | `field`, `sortField`, `sortDirection`; o componente Livewire fornece `sortBy`. |
| `x-table.td-money`, `x-table.td-date`, `x-table.td-badge` | Apresentação de células tipadas; rever props antes de usar. |
| `x-table.td-actions` | URLs de detalhe/edição e acção de eliminação; rever evento de confirmação. |
| `x-table.pagination` | Prop `data` com paginator compatível. |

Os templates estão em [components/table](resources/views/components/table). Não existem ali componentes genéricos `x-table.th` ou `x-table.td`; usar `th`/`td` HTML para cabeçalhos e células sem componente especializado, mantendo estilo e acessibilidade.

Organizar as listagens em filtros, cabeçalho, linhas, acções e paginação. O uso de componentes é o padrão para evolução; não implica que a listagem actual de Processo já utilize todos eles.

Filtros devem ter labels e bindings Livewire apropriados. Reiniciar a página ao alterar pesquisa/filtros; limitar os campos de ordenação a uma lista permitida no servidor. Consultas devem incluir a empresa activa e as permissões aplicáveis.

Uma barra de filtros partilhada é um objectivo de consolidação. Não presumir que já existe um componente único; reaproveitar a implementação compatível do módulo antes de criar outro.

## 5. Formulários

Organizar por secções/cartões, grupos de campos e acções, com feedback de gravação. Usar os parciais actuais de Processo como referência de estrutura, sem copiar a lógica do módulo.

Há [x-form.layout](resources/views/components/form/layout.blade.php), [x-form.builder](resources/views/components/form/builder.blade.php), [x-ui.input](resources/views/components/ui/input.blade.php), [x-input](resources/views/components/input.blade.php), [x-select](resources/views/components/select.blade.php) e [x-checkbox](resources/views/components/checkbox.blade.php). Escolher de acordo com props, tipo de campo e bindings necessários. O guia anterior citava `x-form.input`, `x-form.select`, `x-form.textarea` e `x-form.checkbox`, que não existem no conjunto local inspeccionado.

Mostrar erros junto do campo com o nome correcto da validação e labels acessíveis. Os campos devem preservar o estado durante erros; botões de submissão devem indicar carregamento e evitar submissões repetidas. A autorização tem de ser verificada no servidor em cada operação protegida.

## 6. Modais

A unificação dos modais continua pendente. Existem contratos diferentes:

- [x-ui.modal](resources/views/components/ui/modal.blade.php): props `id`/`title`; eventos `open-modal` e `close-modal` com `detail.id`.
- [x-modal](resources/views/components/modal.blade.php): abertura por trigger ou evento `open-modal` comparando `detail` directamente com o ID do elemento.
- [x-dialog-modal](resources/views/components/dialog-modal.blade.php): usa `x-modal` e slots `title`, `content` e `footer`.
- [x-confirmation-modal](resources/views/components/confirmation-modal.blade.php) e [x-ui.delete-confirm](resources/views/components/ui/delete-confirm.blade.php): rever o contrato antes de usar numa confirmação.

Reutilizar o componente cujo contrato serve o fluxo. Não trocar wrappers apenas pelo nome: comparar estado Livewire/Alpine, eventos, slots e payloads. Uma consolidação futura deve testar abertura, fecho, teclado/foco, backdrop, erros, carregamento e confirmação, actualizando os consumidores em conjunto.

## 7. Consultas e desempenho

- Não executar consultas à base em Blade nem por linha de uma tabela.
- Manter `render()` limitado à preparação da apresentação; extrair consultas complexas para queries/serviços.
- Usar eager loading e agregações (`withCount`, `withSum`) quando apropriado para evitar N+1 e cálculos repetidos.
- `#[Computed]` pode reutilizar resultados durante o ciclo aplicável; não substitui uma consulta eficiente nem autorização.
- Calcular totais/regras fora de Blade. Formatação de datas, valores e paginação pode permanecer nos componentes de apresentação.
- Rever carregamentos de relações, número de consultas e comportamento dos filtros ao refactorizar listagens.

## 8. Terminologia e contratos de dados

`Customer` representa o cadastro de cliente; `Processo`, a operação aduaneira; `Licenciamento`, o licenciamento; `Mercadoria`, os itens associados; `ContaCorrente`, os movimentos do cliente.

Não inferir nomes de campos a partir desta descrição. Os campos `entity_type` e `trade_role` do guia anterior não foram confirmados no modelo/DTO de criação de Customer inspeccionados. Consultar o [modelo Customer](app/Models/Customer.php), o [CreateCustomerDTO](app/Application/Customer/DTOs/CreateCustomerDTO.php), as migrations e o schema do ambiente antes de alterar contratos.

O cadastro Exportador tem entradas próprias e adapters; a relação com Customer permanece sujeita à decisão de domínio descrita no plano de homologação.

## 9. Refactorização e verificação

Avançar por módulo e caso de uso: rever contratos e consumidores, preparar a mudança mínima, actualizar testes relevantes e verificar compatibilidade. Tabelas, formulários e modais podem ser recortes independentes; não é necessário reestruturar todas as camadas de uma vez.

Preservar rotas, aliases Livewire, nomes/payloads de eventos, DTOs, dados e migrations existentes. Mudanças de contrato exigem migração dos consumidores, não apenas movimentação de ficheiros. Confirmar empresa activa e isolamento positivo/negativo nos testes de operações de negócio.

Executar testes revistos no ambiente isolado descrito no [README](README.md). Alterações de UI também exigem revisão visual do fluxo afectado. Uma revisão exclusivamente documental valida caminhos e coerência, sem necessidade de executar operações da aplicação.

Pendências e sequência: [TODO](TODO.md) e [mapa das camadas](docs/mapa-camadas-2026-11-20.md).
