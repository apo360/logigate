# Activação do R2 em produção — VPS/Linux, Nginx e PHP-FPM

Preparado em 24/12/2026. Este procedimento não foi executado em produção. A versão S3/R2 validada é o commit `e78a541`, já na `main` remota. Localmente passaram 113 testes e 978 verificações, além do fluxo real na interface; estes resultados não comprovam a configuração do servidor de produção.

O modelo está em [deploy/r2.production.env.example](../deploy/r2.production.env.example). É um fragmento para integrar no `.env` existente, sem o substituir. O domínio, a directoria da aplicação, o utilizador do serviço e a versão PHP-FPM devem corresponder à VPS real.

## 1. Preparar o destino e a janela de deploy

1. Usar um bucket R2 privado de produção e credenciais próprias desse ambiente, com **Object Read & Write** limitado ao bucket. Não são necessárias permissões de administração de buckets. O diagnóstico necessita de listar e de ler, escrever e apagar os seus objectos em `logigate/diagnosticos/`; a aplicação utiliza também `logigate/empresas/`.
2. Manter desactivado o acesso público por `r2.dev` e por domínio público. Obter o endpoint S3 no painel R2; para buckets com jurisdição, usar o endpoint específico apresentado pelo painel. O projecto reconhece os hosts terminados em `.r2.cloudflarestorage.com`.
3. Confirmar DNS, saída HTTPS/443 da VPS, certificados CA válidos no PHP CLI e PHP-FPM e relógio sincronizado. Não desactivar a validação TLS. O PHP CLI e o FPM devem usar a mesma release, credenciais e extensões necessárias.
4. Guardar uma cópia protegida do `.env`, da base de dados e da release anterior, fora da pasta pública. Preservar a `APP_KEY`: não executar `key:generate` numa instalação existente.
5. Confirmar se existem documentos que precisam de ser preservados antes de trocar o destino. A transferência dos dados antigos de teste foi dispensada pelo utilizador; isso não autoriza apagar outros dados que venham a ser encontrados. Mudar o endpoint não copia ficheiros. Se houver dados a preservar, usar o procedimento separado [R2_MIGRACAO.md](R2_MIGRACAO.md) antes da troca; não executar o comando de migração neste deploy de activação directa.
6. Programar uma janela de manutenção. Se houver workers que escrevem ficheiros, drenar os trabalhos e pausar esses serviços pelo gestor de processos da VPS antes de alterar o destino. `artisan down` não interrompe os workers.

O [guia de autenticação do R2](https://developers.cloudflare.com/r2/api/tokens/) descreve o âmbito das credenciais e os endpoints por jurisdição. A [configuração PHP oficial](https://developers.cloudflare.com/r2/examples/aws/aws-sdk-php/) utiliza região `auto`.

## 2. Integrar as variáveis no `.env` de produção

Preencher os valores reais no servidor ou no seu gestor de segredos. Deixar apenas uma definição de cada variável e verificar se o ambiente do PHP-FPM, Supervisor ou contentor sobrepõe o `.env`.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://DOMINIO_REAL_DA_APLICACAO
SESSION_SECURE_COOKIE=true

FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=ACCESS_KEY_ID_R2_DE_PRODUCAO
AWS_SECRET_ACCESS_KEY=SECRET_ACCESS_KEY_R2_DE_PRODUCAO
AWS_SESSION_TOKEN=
AWS_DEFAULT_REGION=auto
AWS_BUCKET=BUCKET_R2_DE_PRODUCAO
AWS_ENDPOINT=https://ACCOUNT_ID_REAL.r2.cloudflarestorage.com
AWS_USE_PATH_STYLE_ENDPOINT=false
AWS_URL=
```

- `AWS_ACCESS_KEY_ID` e `AWS_SECRET_ACCESS_KEY` recebem as credenciais S3 do R2, não a Global API Key nem o texto de outro API token Cloudflare.
- `AWS_SESSION_TOKEN` fica vazio para as credenciais R2 de longa duração usadas neste procedimento; remover qualquer token AWS antigo.
- `AWS_ENDPOINT` é o endpoint da conta/jurisdição, sem acrescentar o nome do bucket ao caminho. `AWS_DEFAULT_REGION=auto` é intencional.
- `AWS_URL` fica vazio. A aplicação gera URLs temporárias no endpoint S3; as [URLs assinadas do R2](https://developers.cloudflare.com/r2/api/s3/presigned-urls/) não usam domínios personalizados.
- Não acrescentar `MIGRATION_AWS_*` para esta activação. Preservar as configurações de base de dados, conta Honga, email, cache e filas que já pertencem à produção. O `.env.example` da raiz contém valores da central local e não deve substituir o ambiente de produção.
- Não é necessária uma variável `LIVEWIRE_*`: `config/livewire.php` fixa o disco temporário como `local`. Os ficheiros definitivos continuam a ser escritos no disco `s3` do R2.

Proteger o `.env` com permissões de leitura apenas para os utilizadores de deploy/serviço necessários; não o colocar no Git nem no directório público. Não imprimir as credenciais ou URLs assinadas em logs de deploy.

## 3. Requisitos do Nginx e PHP-FPM

O document root deve apontar para `public/`. O utilizador do PHP-FPM necessita de escrita em `storage/` e `bootstrap/cache/`, incluindo `storage/app/livewire-tmp`. Esse directório temporário não pode ficar acessível pela web; o eventual link `public/storage` deve apontar apenas para `storage/app/public`.

O formulário permite até oito ficheiros de 10 MiB. Garantir limites coerentes no proxy, Nginx e PHP-FPM. Exemplo para suportar o lote completo, a ajustar à política da VPS:

```ini
; php.ini carregado pelo PHP-FPM
upload_max_filesize = 12M
post_max_size = 96M
max_file_uploads = 8
```

```nginx
# No server/location que recebe os uploads da aplicação
client_max_body_size 96m;
```

Validar a configuração com `nginx -t` antes de recarregar o Nginx. Usar o nome real do serviço PHP-FPM instalado para recarregar o PHP e o OPcache, sem assumir uma versão. O projecto requer PHP 8.2 ou superior, respeitando também os requisitos do `composer.lock`.

Os anexos chegam primeiro ao servidor e depois ao R2; não é necessário habilitar CORS público no bucket para este fluxo. Numa instalação com vários nós, usar armazenamento temporário partilhado ou afinidade de sessão que mantenha todo o fluxo Livewire no mesmo nó.

## 4. Deploy na VPS

Executar como o utilizador de deploy na directoria da aplicação, com backups concluídos. Parar ao primeiro erro; não usar `reset --hard` para ultrapassar alterações locais. Se houver um pipeline de releases, executar estas operações na release preparada por esse pipeline e fazer a troca de release segundo o procedimento da VPS.

Antes de actualizar, colocar a aplicação existente em manutenção e pausar os workers de escrita conforme o ponto 1:

```bash
php artisan down --retry=60
git status --short
git fetch origin main
git merge --ff-only origin/main
git rev-parse HEAD
git merge-base --is-ancestor e78a541 HEAD
```

Rever o SHA exacto da release: `e78a541` é a versão mínima validada para S3/R2; se a `main` contiver alterações posteriores, essas alterações também precisam da validação normal da release. Uma árvore com alterações pendentes deve ser resolvida antes do merge.

Integrar o fragmento R2 no `.env` de produção e instalar os artefactos da release:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
composer check-platform-reqs --no-dev
npm ci
npm run build
php artisan config:clear
php artisan migrate:status
```

A compilação dos assets pode acontecer no CI; nesse caso publicar `public/build` com o manifesto e dispensar Node na VPS. Não executar `composer update` durante este deploy. Preservar a autenticação Composer já configurada para dependências privadas.

O commit S3/R2 não cria novas migrations, mas a instalação tem de conter as tabelas `documentos_arquivos`, `arquivo_pastas` e os campos documentais já existentes na `main`. Se `migrate:status` mostrar migrations pendentes, rever o lote e o backup antes de executar:

```bash
php artisan migrate --force
```

Não executar `migrate:fresh`, seeds de teste ou a suíte PHPUnit contra a base de produção.

Reconstruir os caches usados neste fluxo e validar a configuração efectiva depois do cache:

```bash
php artisan config:cache
php artisan view:cache
php artisan about --only=environment
php artisan arquivo:diagnosticar-s3
php artisan arquivo:diagnosticar-s3 --write
```

Ambos os diagnósticos têm de terminar com código de saída **0**. O primeiro apenas lista um prefixo único; o segundo cria dois objectos sintéticos, verifica leitura, cópia e download HTTP e remove apenas esses objectos. Não altera referências na base de dados. Exigir estas mensagens:

```text
Listagem S3: OK
Escrita privada: OK
Leitura e integridade: OK
Cópia e integridade: OK
Download por URL temporária: OK
Limpeza dos objectos de diagnóstico: OK
```

Confirmar, sem imprimir segredos, que `APP_ENV=production`, debug desactivado e disco `s3` estão efectivos. Para o endpoint e bucket, confirmar os valores de produção no ambiente/cache de forma reservada; o diagnóstico isoladamente não distingue um bucket de teste de um bucket de produção válido.

Recarregar o serviço PHP-FPM real para que web e OPcache usem a release/configuração nova. Se o Nginx foi alterado, executar `sudo nginx -t` e só recarregar após sucesso. Para filas Laravel persistentes, com o gestor de processos preparado para as reiniciar:

```bash
php artisan queue:restart
```

Retomar os serviços de workers pausados, confirmar que os processos novos usam a configuração de produção e retirar a manutenção apenas depois dos diagnósticos aprovados:

```bash
php artisan up
```

O [deploy do Laravel 12](https://laravel.com/docs/12.x/deployment) descreve os requisitos de permissões, cache de configuração e reinício dos serviços persistentes. O Nginx/PHP-FPM continua a servir a aplicação; `artisan serve` não é o servidor de produção.

## 5. Validar pela interface HTTPS

1. Entrar normalmente com uma conta autorizada de produção e confirmar o nome da empresa activa. A autenticação deve usar a configuração de produção existente, não a central local de teste.
2. Abrir **Integrações → Storage → Verificar ligação**. Exigir sucesso, região `auto`, bucket esperado e caminho da empresa correcta. A designação `s3` na interface é o nome do disco compatível e continua a ser usada para o R2.
3. Accionar **Criar/Reparar raiz** e abrir **Arquivo**. Confirmar raiz e pastas padrão. Repetir para cada empresa que deva ser activada; o `.env` configura o destino global, não muda a empresa activa nem executa uma migração em massa.
4. Criar um texto sintético com nome único, por exemplo `r2-validacao-producao-AAAAMMDD-UUID.txt`. Enviar para **Temporários** e confirmar a pasta, o nome e a contagem no Arquivo. Não utilizar documentos pessoais ou ficheiros reais para este teste.
5. Usar **Abrir** e verificar o texto; usar **Download** e comparar tamanho e SHA-256 com o original. Em Linux pode usar `sha256sum` nos dois ficheiros. Confirmar o comportamento pelo browser público, não apenas pelo PHP CLI.
6. Remover apenas a linha desse ficheiro e confirmar que desaparece da lista activa. A aplicação aplica exclusão lógica com retenção de 90 dias; isto não comprova nem executa uma eliminação física do objecto. O diagnóstico do passo 4 já valida a eliminação física dos seus próprios objectos. Não criar uma regra de lifecycle para eliminar indiscriminadamente os documentos da aplicação.
7. Registar SHA da release, hora, empresa, resultado dos diagnósticos e igualdade dos hashes, sem credenciais nem URLs assinadas. Confirmar ausência de novos erros de upload/ligação nos logs e manter a observação após a abertura do tráfego.

Critério de conclusão: CLI com cache activo aprovada, interface HTTPS aprovada, empresa/pastas correctas e nenhum ficheiro alheio alterado. Falhas na interface após sucesso do CLI exigem verificar o ambiente e permissões do PHP-FPM, limites de upload e configuração efectiva dos processos.

## 6. Reversão

Se os diagnósticos falharem, manter a manutenção e os workers de escrita pausados. Restaurar a configuração anterior protegida e a release compatível, reconstruir `config:cache` e recarregar os processos antes de reabrir. Não remover ficheiros criados, tabelas ou referências para forçar a reversão.

Se já houver documentos novos gravados no R2, não voltar simplesmente ao endpoint AWS: esses documentos deixariam de estar acessíveis por esse destino. Suspender novas escritas e reconciliar objectos/referências, ou repor uma configuração válida para o mesmo bucket R2. Não executar `migrate:rollback` em massa nem revogar a única credencial válida durante a recuperação.

Falhas frequentes: credenciais/token antigos, endpoint de outra conta/jurisdição, permissões insuficientes no bucket, cache de configuração antigo, workers/FPM não recarregados, certificados CA ausentes ou relógio desajustado. Corrigir a causa e repetir a validação completa.
