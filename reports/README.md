# Relatórios Jasper

Os templates ativos são `nota_despesa.jrxml`, `extrato_mercadoria.jrxml` e `Requisicao.jrxml`.
O layout existente foi mantido. Todos recebem um snapshot XML preparado por ações autorizadas da aplicação; não consultam a base de dados nem recebem credenciais JDBC.

## Emissão

- `ProcessoController` e os downloads Livewire usam as mesmas ações e `ProcessoJasperService`.
- `JasperService` permite apenas os três templates ativos, copia o template para uma pasta privada e executa JasperStarter com argumentos separados, sem interpolação de dados em comandos de shell.
- Cada geração utiliza uma pasta UUID sob `storage/app/reports/processos/{id}`. O XML e a cópia do template são removidos após a execução; os controladores e o Livewire removem o PDF depois de o enviar. Gerações interrompidas pelo encerramento do processo podem deixar PDFs, que devem ser abrangidos pela política de retenção do servidor.
- A requisição consulta o saldo no servidor e não cria movimentos de conta corrente ou facturas. As opções de emissão financeira foram retiradas deste percurso. Pedidos antigos com `emitirComFatura=1` são rejeitados.
- O extrato utiliza `ProcessoTributacaoService`, no regime geral, incluindo IEQ e IVA da pauta. É uma estimativa segundo a pauta atual, não uma liquidação definitiva. Mercadorias sem pauta ou processos com dados insuficientes não produzem cálculos parciais silenciosos.
- A nota utiliza `EmolumentoTarifaTotalsService`, incluindo multas, juros e órgãos oficiais. O FOB corresponde a `fob_total`; a conversão para moeda estrangeira fica vazia quando não existe câmbio positivo.
- O motor usa locale `en_US` para interpretar os números decimais do XML sem separadores de milhares. Datas de negócio são formatadas pela aplicação.

## Configuração

Java e JasperStarter devem estar instalados no servidor. `JASPERSTARTER_BINARY` permite indicar o caminho absoluto do executável; por omissão é usado o binário incluído em `geekcom/phpjasper`. `JASPER_REPORT_TIMEOUT` define o limite de execução em segundos (120 por omissão). Aplicar as alterações ao cache de configuração durante a publicação.

## Validação

Testes isolados, sem base de dados externa (os testes de ações usam SQLite em memória):

```sh
php vendor/phpunit/phpunit/phpunit --no-configuration --bootstrap tools/reports/bootstrap.php --do-not-cache-result tests/Unit/Reports
```

Para reutilizar dependências de outro checkout, definir `REPORT_TEST_AUTOLOAD` com o caminho do seu `vendor/autoload.php`. O bootstrap redireciona as classes da aplicação para este checkout.

Os testes cobrem repetição/falha da requisição sem débitos, isolamento empresarial, autorização, cálculos por mercadoria, datas inclusivas, escaping XML, concorrência e limpeza dos snapshots. Validam também os três templates contra os XSD do JAR JasperReports instalado, quando disponível. Não substituem a compilação e renderização Java.

Com Java e JasperStarter disponíveis, gerar PDFs sintéticos de zero, uma e 25 mercadorias:

```sh
php tools/reports/smoke.php --binary=/caminho/absoluto/jasperstarter
```

O comando não consulta a base de dados. Rever em `storage/app/testing/reports-smoke` os totais, acentos, ausência de logótipo, descrições longas e quebras de página. Os dados são fictícios e os PDFs são conservados para inspeção.

## Histórico

`legacy/` conserva o relatório de processo do esquema antigo, a fatura demonstrativa e os binários/PDF anteriores. Não são utilizados na emissão. O antigo `ReportService::renderProcessReport` delega na nota autorizada; a emissão de faturas pelo template demonstrativo é recusada, devendo usar a integração de facturação.

Os relatórios de licenciamento continuam em HTML: os filtros de datas aplicam-se a todos os tipos, incluem o último dia e os resultados vazios são tratados.
