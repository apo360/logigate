---
name: central-de-teste
description: Desenvolver e provar o Aduaneiro (apo360) contra a central de teste da Honga Yetu (`honga-central-teste`), a imitação local da central — a entrada pela conta Honga Yetu (OAuth do `hongayetu/auth-sdk`), a empresa no Logigate e os pedidos de ligação (`/api/v1/servicos/logigate`), a facturação pelo Logigate (`logigate/v1`), o pagamento do plano (`/api/v1/facturacao`) e os avisos assinados. Usa quando o pedido for "arrancar a central de teste", "ligar o apo360 à central", "testar o login pela conta", "simular o pagamento do plano", "aceitar um pedido de ligação", "o aviso não chega", "assinatura inválida", "o .env da central", "passar para a central real", ou sempre que mexeres em código do apo360 que fala com a central (clientes HTTP, actions da ligação e da cobrança, receptores dos avisos).
metadata:
  version: "1.0.0"
---

# A central de teste da Honga Yetu, no apo360

O apo360 depende da central da Honga Yetu para quatro coisas: a entrada pela conta, a empresa no Logigate, a
facturação e o pagamento do plano. Para desenvolver sem acesso à central real, usa-se a **central de teste**: corre
no teu computador, ao lado do apo360, e responde com os mesmos caminhos, os mesmos formatos JSON, os mesmos códigos
de erro e as mesmas assinaturas dos avisos que a central real.

| | |
|---|---|
| Repositório | `https://github.com/HongaYetu/honga-central-teste` (privado, só de leitura para ti) |
| Arrancar | `php bin/arrancar.php` (igual no Windows, no Mac e no Linux; sem Docker nem WSL) |
| Instalação local | `C:\Users\USER\Projetos\honga-central-teste` |
| Painel | `http://localhost:8030/` |
| Pormenores | o `README.md` dela; o `CONTRATOS.md` diz, rota a rota, a que parte da central real corresponde |
| Actualizar | `git pull` na pasta da central de teste |

## 1. Arrancar

Precisa do PHP 8.2 ou mais novo, com `curl`, `mbstring` e o SQLite (`pdo_sqlite` ou `sqlite3`).

```bash
git clone https://github.com/HongaYetu/honga-central-teste.git
cd honga-central-teste
php bin/arrancar.php
```

- O comando põe a central a correr e, no mesmo terminal, o **despachador**, que manda os avisos ao apo360 e escreve
  cada um no ecrã («… → http://127.0.0.1:8000/honga-auth/webhook: entregue (HTTP 200)»). Pára tudo com Ctrl+C.
- Opções: `--porta=8031`, `--dados=dados/outra.sqlite`. Se a porta estiver ocupada, ele diz qual usar.
- **Windows:** corre na Linha de comandos ou no PowerShell, com o mesmo PHP do apo360. No `php.ini` (o `php --ini`
  diz qual é), as linhas `extension=curl`, `extension=mbstring` e `extension=pdo_sqlite` não podem ter `;` no início.
  Se faltar alguma, o arranque diz qual. O PHP do Windows atende um pedido de cada vez, e o `php artisan serve`
  também: funciona na mesma, porque a central nunca avisa o apo360 de dentro de um pedido.
- Os dados ficam em `dados/central.sqlite`, fora do git.

## 2. Registar o apo360 e preencher o `.env`

No painel, em «Registar uma aplicação», com os endereços do apo360 (troca `127.0.0.1:8000` pelo teu `APP_URL`):

| Campo | Valor |
|---|---|
| Nome | Aduaneiro |
| Endereços de volta do OAuth | `http://127.0.0.1:8000/honga-auth/callback` |
| Endereço dos avisos da conta e do Logigate | `http://127.0.0.1:8000/honga-auth/webhook` |
| Endereço dos avisos de pagamento | `http://127.0.0.1:8000/webhooks/honga-yetu` |

A página da aplicação mostra um **bloco `.env`**. Copia-o para o `.env` do apo360. São estas chaves:
`HONGA_AUTH_URL`, `HONGA_AUTH_CLIENT_ID`, `HONGA_AUTH_CLIENT_SECRET`, `HONGA_AUTH_LOGOUT_URL`, `HONGA_WEBHOOK_SECRET`,
`HONGAYETU_FACTURACAO_API_URL`, `HONGAYETU_FACTURACAO_SERVICOS_URL`, `HONGA_COBRANCA_URL`, mais os
`*_HOST_HEADER` e os `*_TOKEN`, que ficam vazios. Depois:

```bash
php artisan config:clear
php artisan serve
```

- `HONGA_LOGIN_LOCAL=false`: a entrada é sempre pela conta (o «Escolhe a conta» da central de teste).
- `QUEUE_CONNECTION=sync` serve: os avisos tratam-se no próprio pedido.
- **Para ir para a central real, muda-se só o `.env`** (os endereços, as chaves e os `*_HOST_HEADER` que a Honga Yetu
  te der). O código do apo360 não muda. Nunca ponhas segredos no git.

## 3. Onde o apo360 fala com a central

| Parte | No apo360 | Na central de teste |
|---|---|---|
| Entrada pela conta | pacote `hongayetu/auth-sdk` (rotas `/honga-auth/*`), `routes/entrada.php` | `/oauth/*`, `/sair`, `/api/v1/auth/*`, `/api/v1/sso/*`; «Escolhe a conta» em vez do login |
| Empresa no Logigate e pedidos de ligação | `HttpHongayetuServicosClient` (`criarEmpresa`, `pedirLigacao`, `verPedido`, `recolherToken`, `cancelarPedido`), `LigarEmpresaAoLogigateAction`, `VerificarPedidoDeLigacaoAction`, `CompletarRegistoController` | `/api/v1/servicos/logigate/*`; separador «Empresas e ligações» |
| Avisos da ligação (`logigate.ligacao_aceite`, `.ligacao_recusada`, `.pedido_expirado`) | `TratarWebhooksDaLigacaoAoLogigate`, `TratarWebhookDaLigacaoAction` (o aviso nunca traz o token: vai-se buscá-lo) | Aceitar, Recusar e Expirar no painel |
| Facturação pelo Logigate | `HttpHongayetuFacturacaoClient`, `App\Livewire\Integracoes\FacturacaoHongayetu`, `/integracoes/facturacao-hongayetu` | `/logigate/v1/*`; separador «Facturação» (documentos, PDF de exemplo, anular) |
| Pagamento do plano | `HttpCobrancaHongaYetuClient`, `App\Application\Cobranca\*`, `App\Livewire\PagarPlano` | `/api/v1/facturacao/*`; separador «Cobrança» |
| Avisos de pagamento (`facturacao.factura.aprovada`, `.anulada`, `.recusada`, `gateway.referencia.paga`) | `POST /webhooks/honga-yetu` → `WebhookHongaYetuController`, `TratarAvisoDaCobrancaAction` | «Simular pagamento», Anular e Recusar no painel |
| Rede de segurança | `subscricoes:reconciliar` (de 10 em 10 min), `subscricoes:expirar` (02:30) | `GET /api/v1/facturacao/facturas/{id}` |

## 4. Simular cada fluxo

1. **Entrar:** no apo360, «Entrar com a Honga Yetu» → «Escolhe a conta» (cria uma conta de exemplo na hora, ou em
   «Contas» no painel). As contas de exemplo começam no n.º 900001. Nunca uses dados de pessoas reais.
2. **Completar o registo com um NIF novo:** a empresa nasce no Logigate da central de teste e aparece em «Empresas e
   ligações», com o token da API (só o prefixo e os últimos 4 caracteres).
3. **NIF que já existe:** no painel, em «Um NIF que «já existe»», cria a empresa com esse NIF. No apo360, completa o
   registo com o mesmo NIF: a central responde `409 NIF_JA_EXISTE` e nasce um pedido de ligação. No painel, Aceitar
   (escolhendo o estabelecimento), Recusar (com motivo) ou Expirar. O aviso chega ao apo360 pelo despachador.
4. **Facturação:** emite no apo360 e confere no separador «Facturação» do painel (com o PDF de exemplo). Anular cria a
   nota de crédito.
5. **Plano pago:** escolhe um plano pago no apo360. A proforma e a cobrança aparecem em «Cobrança». **Simular
   pagamento** aprova a proforma, gera a factura-recibo e manda os avisos `facturacao.factura.aprovada` e
   `gateway.referencia.paga`. A subscrição fica activa.
6. **Registo:** cada pedido do apo360 à central e cada aviso enviado (estado, resposta, tentativas). **Reenviar**
   manda o mesmo aviso outra vez: serve para provar que o apo360 o trata uma só vez.

Para começar do zero numa aplicação: «Repor os dados» (apaga as empresas, os documentos, as cobranças e os avisos
dela, e deixa as credenciais).

## 5. Regras quando mexes em código que fala com a central

1. **O contrato é o da central, não se inventa.** Antes de usar uma rota, um campo ou um código de erro, confere no
   `CONTRATOS.md` da central de teste. Os erros vêm em `{estado: 'erro', texto, …}`: mostra o `texto` como vem.
2. **Falta uma rota ou um campo na central de teste?** (404, campo vazio, resposta diferente da documentação.) Não
   contornes no apo360 e não mudes o repositório da central de teste: pede à Honga Yetu. A central real e a de teste
   mudam juntas, e recebes a mudança com `git pull`.
3. **Os avisos:**
   - confere sempre a assinatura (`X-Honga-Signature` nos da conta, `X-PayYetu-Signature` nos de pagamento, HMAC-SHA256
     do corpo cru com o `HONGA_WEBHOOK_SECRET`);
   - trata cada aviso uma só vez (o mesmo pode chegar duas vezes: prova com «Reenviar»);
   - responde depressa com um 2xx: a central de teste espera 20 segundos e, sem resposta, volta a tentar mais tarde.
     Trabalho pesado (pastas, ficheiros, emails) faz-se depois de responder ou numa fila.
4. **Testes automáticos do apo360** usam `Http::fake` com as respostas da central real (por exemplo
   `tests/Feature/Cobranca/CobrancaDoPlanoPelaHongaYetuTest.php`, `tests/Feature/Integracoes/LigacaoAoLogigateTest.php`)
   e correm com `DatabaseTransactions` na `logigate_testing`. A central de teste é para a prova de ponta a ponta à mão.
   Nunca corras testes com `RefreshDatabase` contra uma base com dados.
5. **Antes de produção**, a Honga Yetu prova contra a central real. Passar na central de teste não basta.

## 6. Problemas comuns

| Sintoma | Causa e solução |
|---|---|
| O painel diz «Os avisos não estão a sair» | O despachador não está a correr. Arranca com `php bin/arrancar.php` (e não com `php -S` à mão). |
| «A porta 8030 já está ocupada» | Outra central de teste já corre. Usa essa, ou `--porta=8031` (e actualiza os endereços no `.env`). |
| «Falta a extensão … do PHP» | Liga-a no `php.ini` (ver o ponto 1). |
| O OAuth recusa o endereço de volta | O endereço de volta registado tem de ter o mesmo anfitrião e a mesma porta do apo360 (`127.0.0.1` e `localhost` são diferentes). Corrige-o na configuração da aplicação, no painel. |
| O aviso fica «a tentar» com HTTP 401 | O `HONGA_WEBHOOK_SECRET` do apo360 não é o «Segredo dos avisos» da aplicação (por exemplo, depois de «Gerar segredo dos avisos novo»). Copia de novo e corre `php artisan config:clear`. |
| O aviso fica «a tentar» sem resposta | O apo360 levou mais de 20 segundos a responder. Vê o `storage/logs` do apo360 e tira o trabalho pesado do pedido. |
| O `.env` mudou e nada mudou | Configuração em cache: `php artisan config:clear`. |
| `401 TOKEN_REVOGADO` / `LIGACAO_TERMINADA` | O token da empresa foi revogado no painel: a ligação terminou. É o comportamento da central real. |
| A proforma não se emite (403) | A bandeira «Cobrança do plano ligada» está desligada na aplicação, no painel. |

## 7. O que a central de teste não faz

Nada sai para fora: nem AGT, nem AppyPay, nem SMS, nem email. As referências (entidade 99999) e os PDF são de
exemplo, sem valor fiscal. Não há login a sério nem os dois passos da conta. Só tem as rotas que o apo360 usa. A
lista completa está no fim do `README.md` dela.
