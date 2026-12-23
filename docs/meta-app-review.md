# Demonstrações da Meta — LogiGate Aduaneiro

## Estado observado em 03/12/2026

- Implementação aplicada em `C:\Users\USER\Projetos\logigate`, também disponível no worktree `C:\Users\USER\.codex\worktrees\262e\logigate`.
- Ambiente local: `testing`, base `logigate_testing`, administração em `http://127.0.0.1:8000`. O `APP_URL` mantém-se local; os links usam `PORTAL_ACCESS_PUBLIC_URL` para o HTTPS temporário da mesma instalação.
- HTTPS temporário confirmado: **https://messenger-identity-bingo-rehab.trycloudflare.com**. `/demo-health` confirmou base `logigate_testing`, empresa **2579** e importador **1779**. Gateway limitado ao webhook, aos dois ficheiros estáticos da página de senha e às operações de definir senha deste importador; administração, `.env` e UUIDs alheios devolvem 404. Expiração do gateway: **03/12/2026 às 15:04 de Luanda**. A URL também deixa de responder quando o túnel for parado; não é hospedagem permanente.
- Dados locais persistentes: empresa **Despachante Demonstração Meta**, ID **2579**; importador **Importador Fictício — Demonstração Meta**, ID **1779**. O formulário existente gerou o acesso fictício. Como o telefone permanece vazio, a comunicação está em **missing_number**, sem job nem `wamid`; nenhuma mensagem foi enviada. O link HTTPS abriu com 200 e formulário de senha, continua por usar e expira **03/12/2026 às 14:44 de Luanda**.
- Ligação Meta da empresa fictícia em **em_configuracao**, com os IDs da conta de teste, sem activar envios. O novo token fornecido foi validado na Meta (**is_valid=true**, app **1820009989264127**, permissões messaging e management) e guardado cifrado apenas nesta ligação. O token global antigo não foi copiado para a ligação nem alterado.
- Criação real pelo backend LogiGate: modelo **portal_access_review / pt_PT**, ID **2238832016708880**, categoria proposta **UTILITY**, devolvido como **REJECTED**. O GET confirmou **INCORRECT_CATEGORY**. O motivo passou a ser apresentado na lista de modelos. Não houve nova tentativa de criação nem envio ao destinatário; é necessário rever a categoria/formato e obter aprovação antes de enviar o link.
- App observado: **Logigate Aduaneiro**, ID **1820009989264127**; portefólio **1719010193178210**. Verificação da empresa aprovada; App Review em análise. Nada foi publicado ou submetido por esta preparação.
- WABA própria **1651505030006984**, Phone Number ID **1458402274026547**, número terminado em **0287**, mostrado como **Conectado** no WhatsApp Manager. A API confirmou **platform_type=CLOUD_API**, mas **code_verification_status=NOT_VERIFIED**; a lista de modelos está vazia. Não foi usado para o ensaio nem alterado o registo, a sessão Business ou a Coexistência.
- WABA de teste **1146699181296919**, Phone Number ID **1397174306821759**, remetente terminado em **1131**. A API confirmou **CLOUD_API / VERIFIED**. `hello_world / en_US` e os quatro modelos de exemplo estão **APPROVED**; nenhum é o modelo de acesso ao portal com link. Não foi enviado hello_world em substituição da mensagem de acesso autorizada.
- GET de aplicações subscritas: WABA própria contém **1820009989264127 / Logigate Aduaneiro**; WABA de teste contém apenas **2202427980234937 / WA DevX Webhook Events 1P App**. O encaminhamento de estados do remetente de teste para o webhook LogiGate ainda precisa de ser preparado. Nenhuma subscrição ou callback foi alterado nesta validação.
- Destinatário pessoal terminado em **7887** confirmado na lista de destinatários da Meta e diferente do remetente de teste. Autorização do utilizador limitada a um ensaio com importador fictício e link de teste. Nenhuma mensagem de acesso real foi enviada durante esta preparação.
- Callback configurado na Meta: **https://aduaneiro.hongayetu.com/api/webhooks/whatsapp**. Campo `messages` subscrito em `v27.0`.
- Callback de demonstração: **https://messenger-identity-bingo-rehab.trycloudflare.com/api/webhooks/whatsapp**. Sondagem externa: GET válido **200**, desafio exacto e `text/plain`; POST assinatura inválida **403**; POST assinado com corpo bruto e App Secret local **200**. O callback actualmente configurado na Meta, **https://aduaneiro.hongayetu.com/api/webhooks/whatsapp**, deu os mesmos resultados. Não existe evidência de divergência do App Secret: a suspeita inicial foi causada por reutilização do cabeçalho de assinatura no verificador, já corrigido.
- Foi solicitado pelo painel da Meta um evento de teste `messages` com dados de exemplo; o painel não apresentou uma confirmação conclusiva da resposta HTTP do receptor. Portanto, o recebimento deste evento específico da Meta e entregas reais continuam por confirmar. **O callback actual da Meta não foi alterado**: o acesso SSH continuou recusado, pelo que não foi possível auditar as outras integrações nem os logs efectivos no servidor de produção.
- Migrações do portal e webhook aplicadas. A única migração pendente encontrada, `create_scheduled_tasks_table`, não pertence a este fluxo e não foi aplicada.

## Configuração antes de gravar

1. Usar o HTTPS temporário acima enquanto estiver válido, ou outra instalação HTTPS que sirva a mesma base do importador fictício. `PORTAL_ACCESS_PUBLIC_URL` permite configurar os links sem mudar a URL da administração. Na ausência dessa variável, mantém-se o comportamento existente por `APP_URL`. Não basta apontar a base local para um hostname de outra instalação.
2. Entrar com o administrador existente; seleccionar **Despachante Demonstração Meta** em `/empresa-contexto`. Abrir `/integracoes` ou `/admin/integracoes`.
3. No cartão **WhatsApp**, clicar **Configurar**. Guardar no servidor: `access_token`, `phone_number_id`, `business_account_id`. Estes campos são credenciais cifradas da empresa, não variáveis globais partilhadas entre empresas. Definir ambiente **teste**, `graph_version=v27.0`, idioma exacto e `portal_access_template`. Activar apenas a ligação da empresa fictícia. Não activar clientes reais.
4. Usar **Verificar remetente**. O backend consulta `/{WABA_ID}/phone_numbers` e `/{WABA_ID}/subscribed_apps`. Confirmar Phone Number ID dentro da WABA e o app subscrito esperado. A subscrição de webhooks não comprova, por si só, o app emissor do token. Essa identidade deve ser verificada nas ferramentas Meta do token, sem o mostrar no vídeo.
5. Confirmar na Meta a verificação actual do destinatário de teste e que difere do remetente. Só então colocar esse contacto na ficha do importador fictício. Não foi incluído o número completo nesta documentação.
6. No servidor do callback, `WHATSAPP_APP_SECRET` é o App Secret do app **1820009989264127**; `WHATSAPP_WEBHOOK_VERIFY_TOKEN` é outro segredo e deve continuar distinto. As sondagens assinadas já deram 200; não é necessário rodar ou substituir segredos com base no diagnóstico inicial. Se houver alterações futuras, confirmar a configuração efectiva e os processos persistentes. Nunca substituir o App Secret por um Access Token.
7. Meta Developers → app → **Conectar no WhatsApp** → **Etapa 2. Configuração da produção** → **Configurar webhooks** → linha **messages** → **Teste**. Enviar um evento de teste pela própria Meta. Confirmar HTTP 200 no receptor e rejeição de assinatura inválida. Isto comprova um POST da Meta, ao contrário de um pedido apenas assinado localmente. Não publicar o app para contornar limitações do ambiente de teste.

Variáveis já usadas pelo projecto:

```dotenv
APP_URL=
PORTAL_ACCESS_PUBLIC_URL=
WHATSAPP_WEBHOOK_VERIFY_TOKEN=
WHATSAPP_APP_SECRET=
PORTAL_ACCESS_EXPIRE_MINUTES=
PORTAL_ACCESS_QUEUE_CONNECTION=
PORTAL_ACCESS_QUEUE=
```

Valores operacionais por defeito: expiração **60 minutos**, conexão **database**, fila **portal-notifications**. Não usar `sync` ou `null` para este job. O job guarda apenas UUID da comunicação e tentativa; senha, link e token não entram nos dados da fila.

Worker, na pasta da instalação de demonstração:

```powershell
php artisan queue:work database --queue=portal-notifications --tries=1 --timeout=30 --sleep=1
```

Preparação idempotente de novos dados fictícios, apenas em `local`, `testing` ou `development`:

```powershell
php artisan whatsapp:prepare-review EMAIL_DO_ADMINISTRADOR_EXISTENTE
```

O comando associa esse utilizador à empresa fictícia e atribui apenas nessa empresa as permissões de integrações e importadores necessárias. Provisiona o módulo de clientes apenas nessa empresa, numa subscrição local de demonstração com valor zero, validade de um dia e sem renovação automática; o plano fica inactivo no catálogo para não ser contratado por outros clientes. Não cria utilizadores, senhas ou envios e recusa ambientes de produção. Em repetições preserva o telefone já introduzido. Não se deve contratar um plano pago para este ensaio.

O túnel foi iniciado com o executável oficial `cloudflared` **2026.11.2**, sem instalar um serviço permanente. O gateway PHP escuta apenas `127.0.0.1:8001`. Os PIDs e o prazo estão em `storage/app/runtime/meta-review-*.pid` e `meta-review-https.json`; os eventos locais guardam apenas tipo, método, estado HTTP, empresa e indicação de abertura móvel, sem assinatura, corpo, token ou senha. Os access logs do servidor PHP temporário foram descartados para não guardar o token de verificação presente no GET. A estrutura segue os [Quick Tunnels oficiais da Cloudflare](https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/).

## Vídeo 1 — whatsapp_business_messaging

### Fluxo completo do portal, após aprovação do modelo

1. Abrir `/integracoes`, já autenticado na empresa fictícia. Manter modais de credenciais fechados durante a gravação.
2. Clicar **Validar modelo do portal**. A mensagem deve confirmar nome exacto, idioma, `APPROVED` e BODY com três parâmetros posicionais: `{{1}}` empresa, `{{2}}` utilizador, `{{3}}` link. Confirmar no texto que esse é também o significado de cada posição. Não usar modelo com botão dinâmico ou cabeçalho de média com este payload.
3. Abrir `/customers/1779` na instalação local ou a ficha indicada pelo comando na instalação de demonstração. Abrir o modal existente de **Credenciais do Cliente Portal**. Mostrar o nome fictício e o contacto de teste com o número pessoal oculto na gravação.
4. Clicar **Criar Credenciais**, uma única vez. Se já houver acesso, usar **Redefinir Password** uma única vez. A operação é gravada, cria um link temporário de uso único e coloca a comunicação em fila após o commit.
5. Mostrar **em fila** → **em processamento** → **aceite pela Meta; entrega ainda não confirmada**. O modal consulta os estados de cinco em cinco segundos durante a fila e, depois da aceitação, por até dez minutos. Mostra a referência `wamid` do envio.
6. Aguardar o evento real `delivered` ou `failed`. A correlação existente usa o `phone_number_id` da ligação e o `wamid` apenas dentro da empresa correspondente. Uma assinatura inválida nunca actualiza o envio. **Aceite não significa entregue.**
7. Mostrar no WhatsApp Web ou no telemóvel a mesma mensagem com empresa fictícia, utilizador e link HTTPS. Não filmar outras conversas. Confirmar a recepção com o mesmo ensaio e horário.
8. No telemóvel do utilizador, abrir o link. Deve surgir **Definir senha** no domínio HTTPS da mesma instalação. A escolha e submissão da senha cabem ao utilizador; não gravar a senha. Confirmar que o link usado deixa de poder ser consumido novamente. O token vai num fragmento da URL, para não ser incluído no pedido de página nem nos access logs.

Repetir geração/redefinição invalida o link anterior e cria outra operação: não usar estes botões para tentar reenviar uma mensagem incerta. Falhas confirmadas de envio podem ser repetidas no botão existente sem redefinir o acesso. Uma aceitação com falha posterior de entrega é apresentada separadamente, sem reenvio automático.

### Alternativa explícita: teste do canal

Usar apenas com indicação do utilizador quando o modelo do portal não estiver aprovado; isto não é a mensagem de acesso com link autorizada para o ensaio final.

1. Abrir `/integracoes` → **WhatsApp — Modelos e demonstração** → expandir **Teste do canal — hello_world / en_US**.
2. Introduzir apenas o destinatário autorizado já verificado na Meta; assinalar a confirmação da lista verificada.
3. Clicar **Enviar teste do canal** uma vez. O backend verifica a WABA, o remetente distinto e `hello_world/en_US/APPROVED`, reutiliza o serviço de envio e mostra o `wamid` devolvido. O botão bloqueia novas tentativas automáticas durante o ensaio, incluindo resultado incerto.
4. Mostrar a chegada da mensagem no WhatsApp. A aplicação apresenta aceitação, não inventa estado de entrega para este ensaio separado, que não cria uma comunicação de acesso ao portal.
5. Identificar no vídeo como **teste do canal iniciado no LogiGate**. Não apresentar `hello_world` como modelo do portal nem como aprovação do fluxo com link.

## Vídeo 2 — whatsapp_business_management

1. Na empresa fictícia, abrir `/integracoes` → **WhatsApp — Modelos e demonstração**.
2. Mostrar **Verificar remetente** e a WABA da ligação; o token permanece no backend. Não mostrar `.env`, DevTools ou o modal com credenciais.
3. Em **Criar modelo na Meta**, introduzir `portal_access_review` ou outro nome ainda disponível e escolher **Português (Portugal) — pt_PT**. Categoria proposta **UTILITY**. Mostrar o texto fixo e a ordem dos três parâmetros; os exemplos são fictícios e usam `example.com`.
4. Clicar **Criar modelo**, confirmar no diálogo e mostrar o resultado do POST `/{WABA_ID}/message_templates`: nome, idioma, categoria, ID e estado real devolvido. Se for `PENDING`, mostrar `PENDING`; não afirmar aprovação.
5. O filtro fica com o nome criado. Clicar **Consultar modelos (GET)** para chamar `/{WABA_ID}/message_templates` e confirmar a criação na mesma WABA. A lista é limitada aos primeiros 100 resultados; filtrar pelo nome exacto se houver mais modelos.
6. Repetir **Consultar modelos (GET)** sempre que for necessário executar a chamada de teste solicitada pelo painel da Meta. Não repetir a criação de um nome existente. Não copiar um cURL com Bearer Token para o vídeo.
7. Parar a gravação. Publicação, submissão da App Review e activação para clientes reais permanecem a cargo do utilizador.

O endpoint e os parâmetros de criação/listagem seguem a [referência oficial de modelos WhatsApp da Meta](https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/message_templates/).

## Ficheiros deste trabalho

- `app/Application/Integracoes/Services/MetaWhatsAppManagementService.php`: chamadas administrativas, validação do modelo e verificação do ensaio.
- `app/Livewire/Empresa/WhatsAppReview.php` e `resources/views/livewire/empresa/whats-app-review.blade.php`: gestão de modelos e ensaio separado do canal.
- `resources/views/livewire/empresa/empresa-integracoes.blade.php`: inclusão na interface existente.
- `app/Application/Customer/Services/PortalWhatsAppService.php`: reutilização de envio para o teste e recusa de links HTTP nas mensagens de acesso.
- `app/Livewire/Customers/PortalCredenciaModal.php` e respectiva vista: actualização de entrega, falha e referência do envio.
- `app/Console/Commands/PrepareWhatsAppReviewDemo.php`: dados fictícios locais, sem envio nem senha.
- `scripts/meta-review-gateway.php`: entrada HTTPS temporária limitada ao importador fictício e ao webhook.
- `config/portal-access.php`, `.env.example` e `app/Application/Customer/Services/PortalAccessLinkService.php`: URL HTTPS específica dos links.
- `app/Domains/Integracoes/Repositories/EloquentEmpresaIntegracaoRepository.php`: renovação parcial do token preserva os IDs existentes; o formulário continua a limpar o segredo depois de gravar.
- `tests/Feature/WhatsAppReviewTest.php` e `tests/Feature/Portal/CustomerPortalDeliveryTest.php`: novas verificações e regressões.
- Este documento. Não foi necessária uma nova migração.

## Validação

Reexecução em **08/12/2026**: **69 testes passaram, com 349 verificações**, nas suites do portal, webhook e gestão WhatsApp. Foi corrigida a repetição da preparação após expirar a subscrição fictícia: o comando local renova apenas a demonstração gratuita e as suas activaçōes já activas, preservando revogações. A regressão verifica passagem do tempo, ausência de duplicados e ausência de envios. Esta execução usou transacções e API simulada; não renovou dados persistentes nem confirmou novamente o token, a aprovação Meta ou o HTTPS temporário de 03/12.

Suite completa anterior: **67 testes passaram, com 331 verificações**. Após acrescentar a apresentação da rejeição real, a execução focada de `WhatsAppReviewTest` passou com **16 testes e 59 verificações**. `npm run build` concluiu com sucesso na preparação da interface. Verificação pública adicional do gateway, repetida com o novo token guardado: base/empresa/importador correspondentes, página HTTPS de senha 200, GET do webhook 200, POST HMAC válido 200, assinatura inválida 403 e acessos fora da demonstração 404.

Os testes usam transacções, HTTP simulado e números fictícios `+15550000001` / `+15550000002`. Não usam `RefreshDatabase`, não apagam tabelas e não contactam destinatários reais. A suite do webhook já cobre GET, assinatura bruta, assinatura inválida, evento repetido e isolamento entre empresas. As suites do portal cobrem geração, redefinição, uso único, expiração, falhas, fila sem senha/token e reenvio sem redefinição.

Comando usado nesta máquina, com o runner que carrega apenas as credenciais da base de teste existente e recusa outra base:

```powershell
php C:/Users/USER/.codex/worktrees/262e/logigate/storage/app/portal-build/run-tests.php --do-not-cache-result tests/Feature/Portal tests/Feature/WhatsAppWebhookTest.php tests/Feature/WhatsAppReviewTest.php
```

Também executados: Pint nos PHP alterados, `git diff --check` nos ficheiros deste trabalho e `npm run build` no projecto original. A compilação terminou com sucesso; os avisos existentes sobre Browserslist e um typehint Tailwind não impediram o build.

Confirmado: novo token válido do app correcto, respectivas permissões, armazenamento cifrado, chamadas reais às duas WABAs, criação real e rejeição do modelo por categoria, HTTPS da base fictícia, GET 200, POST com HMAC válido 200 e inválido 403 e página de senha HTTPS 200. **Ainda não confirmado:** POST específico da Meta aceite pelo callback, aprovação do modelo do portal, número próprio verificado para envio, envio único de acesso, `delivered` correlacionado e abertura do link no telemóvel. O bloqueio imediato é **REJECTED / INCORRECT_CATEGORY**; também falta encaminhar os estados do remetente de teste para o app LogiGate. O callback actual da Meta permanece inalterado. Não afirmar que o recebimento no WhatsApp ou no telemóvel já ocorreu.
