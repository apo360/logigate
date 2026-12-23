# Plano de trabalho do Logigate

Revisão documental: 20/11/2026. Base: leitura do código e dos relatórios locais. Não foram executados testes, migrations ou chamadas externas nesta revisão.

Itens marcados indicam apenas a entrega descrita. A existência de código não comprova funcionamento no ambiente final nem aprovação de produção.

## 1. Reorganização

- [x] Substituir o README padrão por uma apresentação do projecto, mapa de pastas e orientações locais.
- [x] Criar um índice que distingue guias, implementações, auditorias e propostas.
- [x] Rever o plano de documentos da Fase 3 com referências ao código existente.
- [x] Inventariar responsabilidades em `app/Actions`, `app/Application`, `app/Domains` e `app/Services`; documentar entradas existentes, caminhos oficiais e sequência de consolidação no [mapa das camadas](docs/mapa-camadas-2026-11-20.md), com [inventário dos 410 ficheiros](docs/inventario-camadas-2026-11-20.md).
- [x] Alinhar as instruções de desenvolvimento e o guia de UI: nomes Livewire, caminhos de Processo, componentes Blade existentes, eventos e preservação dos contratos legados.
- [ ] Consolidar os contratos de modais e avaliar uma barra de filtros partilhada, com testes e revisão visual; o guia documenta as variantes existentes.
- [ ] Inventariar referências a `backup_antigo`, `html`, `latex` e `ocean_system` e decidir o destino após confirmar utilização.
- [ ] Classificar scripts de auditoria, preview, alteração de dados e verificação, documentando pré-condições.
- [ ] Refactorizar um módulo por vez, verificando compatibilidade de rotas, namespaces, views e testes.

## 2. Fase 3 — documentos e armazenamento

O plano anterior apresentava todas as etapas como não iniciadas. A leitura confirmou uma implementação parcial; os objectivos abaixo distinguem o código localizado da validação pendente.

### Descoberta e caminhos S3

- [x] Localizar a implementação em `app/Application/Arquivo`, `app/Domains/Arquivo`, `app/Livewire/Arquivo` e `app/Models/DocumentoArquivo.php`.
- [x] Identificar a construção de caminhos em `app/Application/Arquivo/Services/S3PathBuilder.php` e os serviços de armazenamento no mesmo directório.
- [ ] Comparar os caminhos actuais por empresa/contexto com a proposta anterior Customer/Processos, Customer/Licenciamentos, Customer/Facturas e Customer/Comprovativos; documentar a decisão antes de alterar paths.
- [ ] Mapear uploads e leituras legados para comprovar utilização uniforme dos serviços.

### Catálogo de documentos

- [x] Localizar o modelo `DocumentoArquivo` e as migrations de criação/extensão de `documentos_arquivos` em `database/migrations`.
- [x] Identificar `app/Application/Arquivo/Repositories/EloquentDocumentoRepository.php`.
- [ ] Confirmar o schema aplicado no ambiente alvo.
- [ ] Comprovar que todos os acessos e metadados usam o catálogo, incluindo fluxos legados.

### UUID e compatibilidade de rotas

- [x] Confirmar o campo UUID no modelo e na migration inicial.
- [ ] Implementar e testar download/preview por UUID: o binding de `documentoArquivo` em `app/Providers/AppServiceProvider.php` ainda consulta `whereKey`, e o controller passa IDs inteiros às actions.
- [ ] Inventariar endpoints que aceitam ou expõem chaves brutas de storage e definir o tratamento de cada caso.
- [ ] Planear compatibilidade das rotas internas e do portal antes de descontinuar acessos por ID/chave; definir flags de transição se necessárias.

### Autorização e portal

- [x] Localizar `app/Application/Arquivo/Policies/DocumentoPolicy.php`, registada no `AppServiceProvider`. O nome difere de `DocumentoArquivoPolicy`, previsto no plano anterior.
- [x] Identificar regras internas por empresa/permissão e regras específicas do portal na policy.
- [ ] Validar acessos positivos/negativos de listagem, preview, download e upload, incluindo isolamento entre empresas/clientes.
- [ ] Comprovar aplicação das regras de visibilidade em todas as consultas do portal.

### Ciclo de vida

- [x] Identificar campos de estado/visibilidade, `SoftDeletes`, `DeleteDocumentoAction` e `RestoreDocumentoAction`.
- [ ] Definir e validar o ciclo completo previsto: created, available, visible_to_customer, archived e deleted. Os campos e actions existentes não comprovam todas as transições.
- [ ] Verificar retenção, restauro e consistência entre catálogo e storage em cenários de falha.

### Migração e backfill

- [ ] Definir mapeamento dos objectos existentes para empresa, cliente, entidade e contexto.
- [ ] Localizar ou implementar um comando de backfill revisto; não foi encontrado um comando dedicado em `app/Console` nesta leitura.
- [ ] Ensaiar inventário, simulação, idempotência e reconciliação antes de escrever sobre objectos existentes.

### Testes e entregáveis

- [x] Localizar cobertura relacionada em `tests/Feature/S3FailClosedAuthorizationTest.php`, `tests/Feature/S11RuntimeGateTest.php` e `tests/Feature/Portal/ClientePortalSecurityTest.php`.
- [ ] Rever e executar testes seleccionados num ambiente isolado; completar cobertura de UUID, ciclo de vida e storage simulado onde necessário.
- [ ] Produzir relatório de arquitectura S3 com caminhos adoptados e estratégia de transição.
- [ ] Consolidar relatório de segurança de documentos, referenciando evidências S1/S1.1/S2 sem as tratar como auditoria completa da Fase 3.
- [ ] Produzir relatório de prontidão do portal com cobertura, limitações e pendências.

## 3. Homologação

- [ ] Rever as pendências do [plano de liberação da V1](docs/liberacao-v1.md) face ao código actual.
- [ ] Actualizar evidências para o runtime final; os [resultados de 05/10/2026](docs/resultados-testes-v1-2026-10-05.md) são históricos.
- [ ] Comprovar migrations, concorrência, workers, backup/restauro e rollback conforme o plano de homologação.

Consultar o [índice da documentação](docs/README.md) para implementações e propostas sujeitas a decisão.
