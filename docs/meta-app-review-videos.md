# Roteiros dos dois vídeos para a App Review

## Actualização de 12/12/2026 — criação de modelos

O formulário de criação passa a enviar `AUTHENTICATION`, BODY predefinido com `add_security_recommendation=true` e botão `OTP / COPY_CODE`. Não envia texto livre, utilizador, URL, exemplos de credenciais ou aviso de expiração: a duração de um OTP só deve ser anunciada quando existir validação correspondente no portal. A Meta fornece a tradução do texto e do botão.

Para o vídeo de gestão: abrir `/admin/integracoes` na empresa de demonstração, consultar os modelos por GET, escolher um nome novo (sugestão: `portal_verification_code_v2`, apenas se disponível), seleccionar o idioma, criar uma única vez e mostrar o ID, categoria e estado reais. Filtrar pelo nome e confirmar com novo GET. A criação real fica para a gravação manual; os testes desta correcção usam HTTP simulado. Não apresentar PENDING como APPROVED.

Esta alteração substitui as instruções antigas de criar o texto de link com categoria UTILITY. O modelo rejeitado não foi alterado nem eliminado. O portal já foi adaptado a OTP: depois de o modelo ser aprovado, seleccionar o nome e idioma na integração e usar **Validar modelo do portal**. A geração/redefinição coloca o código em fila. Email/Copiar fornecem utilizador e página `/portal-cliente/Validar-Codigo`; o WhatsApp fornece apenas o código. No vídeo de envio, mostrar a geração no LogiGate, o estado/`wamid` e a mesma mensagem recebida no WhatsApp. A definição da senha pessoal deve ficar fora da gravação. O ensaio `hello_world` mantém-se independente.

Referência: https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/authentication-templates/copy-code-button-authentication-templates

As secções seguintes registam o roteiro e os bloqueios anteriores; não constituem uma verificação actual do token ou das entregas.

Preparado em 08/12/2026. Estes roteiros não são gravações. Ainda não foram gerados ficheiros de vídeo nem efectuado o envio real do ensaio.

## Estado antes da gravação

- A consulta actual à Meta confirmou token inválido: `is_valid=false`, HTTP 401, código 190. Renovar o token na ligação da empresa de demonstração antes de executar os passos reais.
- Empresa local: **Despachante Demonstração Meta (2579)**. Importador fictício: **1779**. Administração: `http://127.0.0.1:8000`.
- A última consulta válida ao modelo `portal_access_review / pt_PT` devolveu `REJECTED / INCORRECT_CATEGORY`. Com o token inválido não foi possível confirmar um estado mais recente.
- O HTTPS temporário de 03/12/2026 expirou. Preparar e validar um endereço HTTPS actual, ligado à mesma base, antes de gerar o link usado no vídeo. Manter o callback actual da Meta até confirmar a utilização por outras integrações.
- Usar apenas o destinatário autorizado terminado em **7887**, confirmado na lista verificada da Meta e distinto do remetente. O envio autorizado continua limitado a uma mensagem de acesso com importador fictício e link de teste. Não substituir por `hello_world` sem indicação do utilizador.
- Os testes automáticos passaram em 08/12: **69 testes, 349 verificações**, com API simulada. Isto não comprova envio ou recepção real na Meta.

## Vídeo 1: whatsapp_business_messaging

Nome sugerido: `logigate-whatsapp-business-messaging.mp4`.

| Momento | Acção visível | Evidência |
| --- | --- | --- |
| Início | Abrir o LogiGate autenticado e mostrar a empresa fictícia seleccionada. | Identifica a aplicação que vai iniciar o envio. |
| Preparação | Em `/integracoes`, clicar **Validar modelo do portal**. | Nome e idioma exactos, estado `APPROVED` e três parâmetros: empresa, utilizador e link. Não prosseguir com `REJECTED` ou `PENDING`. |
| Operação | Abrir `/customers/1779` → **Cliente Portal** → **Gerir Credenciais**. | Mostra o importador fictício e o formulário existente. |
| Envio | Criar acesso se não existir ou usar a repetição de uma falha confirmada. Se for necessário redefinir o acesso, fazê-lo apenas uma vez. | A operação no LogiGate inicia a comunicação; não enviar pelo painel da Meta para substituir este passo. |
| Resultado | Mostrar o estado em fila, processamento e aceitação pela Meta, com a referência do envio. | Distingue aceitação de entrega. |
| Recepção | Mostrar WhatsApp Web ou telemóvel a receber a mesma mensagem. | Comparar empresa fictícia, utilizador, texto e link com o ensaio iniciado no LogiGate. Não filmar outras conversas. |
| Confirmação | Mostrar `delivered` correlacionado pelo `wamid`, quando o webhook real estiver ligado à demonstração. No telemóvel, abrir o link HTTPS. | Recepção e abertura reais. Não apresentar sondagens assinadas localmente como eventos recebidos da Meta. |

Não mostrar senha, token de acesso, App Secret, `.env` ou cabeçalhos de autorização. A escolha e submissão da senha cabem ao utilizador e devem ficar fora da gravação. Não repetir um envio com resultado incerto para conseguir uma segunda tomada.

## Vídeo 2: whatsapp_business_management

Nome sugerido: `logigate-whatsapp-business-management.mp4`. Gravar num ficheiro separado do vídeo de mensageria.

| Momento | Acção visível | Evidência |
| --- | --- | --- |
| Início | Abrir `/integracoes` na empresa fictícia. | Identifica aplicação e conta da demonstração. |
| Chamada de teste | Clicar **Verificar remetente** e **Consultar modelos (GET)**. | O backend consulta a conta e `GET /{WABA_ID}/message_templates`, sem revelar o token. |
| Preenchimento | Mostrar um nome disponível, o idioma escolhido e o texto com exemplos fictícios. | Não reutilizar um nome já existente. Rever a categoria adequada antes da gravação final. |
| Criação | Clicar **Criar modelo** e confirmar uma única vez. | O backend LogiGate chama `POST /{WABA_ID}/message_templates`. |
| Resultado | Mostrar ID, nome, idioma, categoria e estado real devolvido. | Mostrar `PENDING` se estiver pendente. Se houver rejeição, mostrar o motivo e corrigir o modelo antes da versão final; não afirmar aprovação. |
| Confirmação | Filtrar pelo nome criado e clicar novamente **Consultar modelos (GET)**. | A listagem confirma a criação na mesma WABA e permite repetir a chamada de teste sem duplicar modelos. |

Não gravar chamadas cURL com Bearer Token, DevTools com credenciais ou o modal de configuração aberto. Publicação do app e submissão dos vídeos continuam a cargo do utilizador.

## Bloqueios actuais

1. Token inválido: renovar na ligação da empresa 2579.
2. Modelo de acesso sem aprovação confirmada; último resultado foi rejeição por categoria.
3. HTTPS temporário expirado e encaminhamento dos estados do remetente de teste por preparar.
4. Sem envio real nem confirmação de entrega/abertura no telemóvel; não há ainda evidência em vídeo desses passos.

As instruções técnicas, ficheiros e comandos do worker constam de [meta-app-review.md](meta-app-review.md).
