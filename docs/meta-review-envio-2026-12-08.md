# Ensaio real de messaging — 08/12/2026

- Autorização: uma única mensagem `hello_world` para o destinatário pessoal terminado em **7887**.
- Origem: formulário **Teste do canal — hello_world / en_US**, em `/admin/integracoes`, na empresa fictícia **2579**. O envio foi iniciado pela interface LogiGate, usando o serviço Meta existente.
- Antes do envio, a lista Meta confirmou o destinatário autorizado. O backend LogiGate confirmou **CLOUD_API / VERIFIED** para o remetente terminado em **1131**, Phone Number ID **1397174306821759**, WABA **1146699181296919**.
- `GET /{WABA_ID}/message_templates` executado pelo LogiGate confirmou `hello_world / en_US / APPROVED`.
- Foi activada apenas a ligação de teste desta empresa fictícia. Foi clicado **Enviar teste do canal** uma única vez. Após a resposta, o formulário ficou bloqueado contra repetição.
- Resultado na aplicação: **aceite pela Meta** e referência do envio apresentada no formulário.
- `wamid`: `wamid.HBgMMjQ0OTQ1MTc3ODg3FQIAERgSQ0FFMTM4RUI2MDBENkE5MDNCAA==`.
- Confirmação real de entrega: o painel Meta apresentou um evento `messages`, em **08/12/2026 às 15:48:46 de Luanda**, com `statuses[].status=delivered`, o **mesmo wamid**, o Phone Number ID configurado e o destinatário autorizado. O timestamp do estado é `1796741325`.
- A confirmação foi observada no painel Meta. O formulário do teste do canal continua a apresentar aceitação; não foi injectado um webhook simulado nem criado um estado fictício de entrega na aplicação.
- Não foi enviado link de acesso, senha ou mensagem adicional. O callback actual da Meta não foi alterado.

## Evidência visual

O LogiGate ficou aberto no resultado do envio. O utilizador confirmou nesta conversa a recepção da mensagem no seu WhatsApp: «está confirmado a mensagem». Esta confirmação é do destinatário; não foi feita uma inspecção directa do seu telemóvel. Não foi iniciada uma gravação de vídeo: o controlo do gravador do Windows não permitiu iniciar a captura. Não existe ficheiro MP4 deste ensaio e o envio não foi repetido para uma segunda tomada.

O ensaio real tem agora envio pelo LogiGate, entrega correlacionada pelo wamid na Meta e recepção confirmada pelo destinatário. Para completar a evidência de App Review, falta gravar o vídeo mostrando a aplicação e a interface WhatsApp. Uma nova mensagem para uma nova gravação exige nova autorização; este ensaio usou integralmente a autorização de um único envio.
