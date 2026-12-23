# Prova pela interface na main — 23/12/2026

## Ambiente e âmbito

Teste manual de ponta a ponta executado em `C:\Users\USER\Projetos\logigate`, na branch `main`, commit `c2c90dab77c5b2b1320e0017c84d4a82f3d3d8e9` (integração da PR #3).

| Componente | Ambiente usado |
| --- | --- |
| Projecto | `http://127.0.0.1:8000`, com o `.env` principal |
| Central de teste | `http://localhost:8030`, aplicação Logigate Aduaneiro |
| Instalação da central | `C:\Users\USER\Projetos\honga-central-teste` |
| Base local do projecto | `logigate_testing` |
| SDK de facturação | `hongayetu/logigate-sdk` v1.0.0 |

O percurso foi realizado pelo navegador, criando uma conta, uma empresa, um cliente e um serviço fictícios. As confirmações foram observadas no projecto e no painel da central. Não houve pagamentos reais nem emissão fiscal: os documentos e as referências da central são de exemplo, sem valor fiscal.

## Resultado geral

| Etapa | Resultado observado | Estado |
| --- | --- | --- |
| Entrada pela Honga Yetu | Escolha/criação da conta e regresso à porta 8000 para completar o registo | Aprovado |
| Ligação da empresa | Pedido aceite para a Filial Main; página apresentou «Empresa ligada» | Aprovado |
| Pagamento do plano | 17.100 AOA confirmados; próximo período começa em 23/01/2027 | Aprovado |
| Cliente e serviço | Sincronizados com IDs externos apresentados na interface | Aprovado |
| Emissão pelo SDK | FT EPMD12026/1, total de 1.140 AOA | Aprovado |
| PDF | Descarregado pela interface, renderizado e inspeccionado visualmente | Aprovado |
| Anulação | Projecto apresentou «Cancelada», API 2; central gerou NC EPMD12026/1 | Aprovado |

## 1. Entrada pela Honga Yetu

1. Abrir `/login` e escolher **Entrar com a Honga Yetu**.
2. No ecrã **Escolhe a conta** da central, criar a conta fictícia **Prova Main 23 Dez** (n.º 900003).
3. Confirmar o regresso a `http://127.0.0.1:8000/completar-registo`.

**Resultado:** o ecrã apresentou a conta autenticada e o estado «Conta ligada». O callback usado foi `http://127.0.0.1:8000/honga-auth/callback`. Esta entrada usa a implementação OAuth do projecto; a prova não representa uma instalação do pacote `hongayetu/auth-sdk`.

## 2. Ligação da empresa

Para exercitar o caso de NIF já existente, foi criada na central a empresa fictícia **Empresa Prova Main 23 Dez**, NIF **9231226001**, com os estabelecimentos **Sede Main** e **Filial Main**. Depois, o registo no projecto foi concluído com o mesmo NIF.

- Empresa local: **3980**; empresa na central: **14**.
- A página `/integracoes/ligacao-logigate` apresentou **A aguardar aceitação**.
- Em **Empresas e ligações**, o pedido pendente foi aceite, seleccionando **Filial Main** (estabelecimento **19**).
- Após a entrega do aviso e a actualização da página, o projecto apresentou **Empresa ligada** e **Tudo pronto para continuar**.

**Resultado:** ligação activa, com recolha do token pela aplicação. Nenhum valor do token foi copiado para este relatório.

## 3. Pagamento do plano

Na página **Plano e subscrição**, a empresa tinha o plano gratuito **LogiGate Origem**, válido até **23/01/2027**. Foi escolhido **Confirmar próximo período** no plano **LogiGate Despacho**, modalidade mensal.

| Elemento | Resultado |
| --- | --- |
| Valor base | 15.000 AOA |
| IVA de 14% | 2.100 AOA |
| Total | 17.100 AOA |
| Método | Referência Multicaixa de teste |
| Proforma na central | PP HY72026/7, documento 17 |
| Pagamento local | 188 |
| Factura-recibo na central | FR HY52026/5, documento 18 |

A referência foi gerada no checkout. Em **Cobrança**, na central, foi usada **Simular pagamento** apenas na proforma desta empresa fictícia. A central marcou a proforma e a referência como pagas e gerou a factura-recibo.

**Resultado:** o checkout apresentou **Pagamento confirmado** e «O próximo período foi confirmado e começa em 23/01/2027. O acesso actual foi preservado.» Não se tratou de substituição imediata do período gratuito.

## 4. Facturação pelo SDK

### Cliente e serviço

- Cliente **Cliente Fictício Main SDK**, NIF fictício **9231226002**: criado pelo formulário de clientes, ID local **2321** e ID externo **12**. O detalhe apresentou **Sincronizado**.
- Serviço **Serviço Fictício Main SDK**, código **MAIN-SDK-2312**: ID local **170**, sincronizado pela acção **Sincronizar artigo**, ID externo **6**.
- Preço de venda com IVA: **1.140 AOA**; preço sem IVA: **1.000 AOA**; taxa: **14%**.

### Emissão

Em **Emitir FT manual**, foi seleccionado o cliente sincronizado e adicionada uma unidade do serviço. O estabelecimento **19** foi preenchido explicitamente, e a referência local usada foi **PROVA-MAIN-2312**. Após confirmar os dados, foi submetida **Emitir FT Hongayetu**.

**Resultado:** mensagem **Factura Comercial emitida com sucesso**, número externo **FT EPMD12026/1**. A listagem apresentou **Emitida**, API **0**, total **1.140 AOA**. O documento local é **41**; o documento na central é **19**.

### PDF

Nos detalhes da factura, foi usada **Descarregar PDF**, através de `/integracoes/facturacao-hongayetu/facturas/41/pdf?download=1`.

- Ficheiro local: `C:\Users\USER\Downloads\factura-41.pdf` (artefacto local, não incluído no Git).
- PDF 1.4, uma página A4; renderização com Poppler e inspecção visual concluídas.
- Conferidos número, empresa, cliente, serviço, quantidade, base de 1.000 AOA, IVA de 140 AOA e total de 1.140 AOA.
- O ficheiro foi descarregado **antes da anulação** e apresenta o estado **Por pagar**. Não é uma cópia do documento já anulado.

**Resultado:** descarga e conteúdo do PDF aprovados. Esta execução não validou o visualizador PDF integrado do navegador; na prova anterior ele tinha ficado em branco.

### Anulação

Nos detalhes da mesma factura, foi escolhida **Rectificação** e indicado o motivo fictício: «Prova main: anulação de factura fictícia após emissão pelo SDK e descarga do PDF.» Foi submetida **Anular factura**.

**Resultado no projecto:** mensagem **Factura anulada e confirmada na central**, estado **Cancelada**, API **2**, saldo em dívida **0 AOA**.

**Resultado na central:** **FT EPMD12026/1** marcada como **anulado** e criada **NC EPMD12026/1**, documento **20**, referente ao documento **19**, por **1.140 AOA**.

## 5. Entrega dos avisos

O separador **Registo** da central apresentou os três avisos seguintes como **entregue**, com HTTP **202**, na primeira tentativa:

| Evento | Destino |
| --- | --- |
| `logigate.ligacao_aceite` | `http://127.0.0.1:8000/honga-auth/webhook` |
| `facturacao.factura.aprovada` | `http://127.0.0.1:8000/webhooks/honga-yetu` |
| `gateway.referencia.paga` | `http://127.0.0.1:8000/webhooks/honga-yetu` |

As confirmações de ligação e pagamento foram também observadas no projecto; a conclusão não depende apenas do HTTP 202.

## Limites e preservação

- Esta foi uma prova manual do percurso positivo e da anulação. A suite automática não foi reexecutada nesta sessão; os resultados históricos do guia local não pertencem a esta execução.
- Não foram repetidos nesta prova os ensaios de reentrega/idempotência, assinatura inválida, recusa, expiração, GPO ou isolamento entre empresas.
- O estabelecimento foi indicado explicitamente na emissão; não se conclui que a escolha automática do estabelecimento padrão tenha sido testada.
- Não foi necessário alterar código, configurações, ficheiros `.env` ou credenciais para concluir o percurso. Os dados fictícios criados foram preservados para consulta; os registos anteriores não foram anulados ou apagados.
- Antes desta documentação, o Git apresentava apenas a alteração local preexistente de `.env.example`, que não faz parte do relatório.
- O relatório omite palavras-passe, tokens, segredos, assinaturas, códigos OAuth e conteúdos de ficheiros `.env`.
- A prova usa a central local de teste. A validação contra a central real pela Honga Yetu continua necessária antes de produção.

Para preparar ou repetir o ambiente, consultar [Ambiente local da central de teste](central-de-teste-local.md).
