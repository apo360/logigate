# Migração preparada: AWS S3 → Cloudflare R2

O comando `arquivo:migrar-r2` está preparado para execução futura. Nenhum ficheiro real foi transferido e nenhuma referência real foi alterada durante a preparação. Os testes usam serviços simulados e uma base SQLite em memória.

**Estado do projecto local em 24/12/2026:** o utilizador dispensou esta transferência por se tratar de dados antigos de teste. O R2 foi activado e validado directamente, incluindo as pastas da empresa e o fluxo documental pela interface. Este procedimento fica disponível para ambientes com dados a preservar; não foi executado no projecto local.

## Garantias e âmbito

- Por omissão, apenas inventaria a AWS e as referências. A simulação escreve um manifesto e um relatório locais; não copia objectos nem actualiza a base de dados.
- Copia todos os objectos actualmente visíveis no bucket AWS, incluindo marcadores de pasta, chaves antigas, ficheiros sem registo e documentos em retenção. As chaves são conservadas literalmente; não se mudam nomes, pastas, IDs ou relações.
- O conteúdo passa por um ficheiro temporário em disco, com leitura em blocos e SHA-256. O SDK faz multipart quando necessário. É necessário espaço temporário livre para o maior objecto, além do manifesto.
- Verifica tamanho, hash e metadados do objecto lido novamente do R2. ETags servem para detectar mudanças na origem; não são usados como substituto do hash do conteúdo.
- Se uma chave já existir no R2 com conteúdo e metadados iguais, verifica-a e não a envia novamente. Se divergir, interrompe sem a substituir. As novas escritas usam `If-None-Match: *`, também na conclusão multipart, para impedir sobrescritas concorrentes.
- Não existe fase de exclusão de objectos AWS ou R2. Uma falha multipart só desencadeia a tentativa de abortar o próprio upload incompleto no R2. Se o aborto falhar, o log `R2_MIGRATION_MULTIPART_CLEANUP_FAILED` identifica esse upload.
- A actualização das referências é uma fase separada, numa transacção SQL. Reverifica todos os objectos, os hashes documentais e o inventário antes de escrever. Alterações concorrentes nas referências bloqueiam a operação.

São actualizados apenas:

| Tabela/campo | Tratamento |
|---|---|
| `documentos_arquivos.bucket` | Bucket AWS ou legado vazio/nulo → bucket R2; apenas `storage_disk=s3`. Inclui soft deletes. |
| `empresas.Logotipo` | URL permanente da origem → URL canónica do objecto R2 com a mesma chave. |
| `customers.foto`, `fornecedors.foto` | Apenas URLs permanentes reconhecidas da origem. |
| `produtos.imagem_path`, `users.profile_photo_path` | Apenas URLs permanentes reconhecidas da origem. |

`storage_key`, `storage_disk`, hashes, tamanhos, empresa/cliente/processo, retenção, estados e timestamps não são modificados. Caminhos relativos e URLs de outros serviços não são reescritos. Campos opcionais inexistentes são ignorados; as tabelas documentais obrigatórias têm de existir. Registos de outros buckets não pertencem ao âmbito desta migração.

Logotipos antigos já associados a uma empresa em `Logotipos/`/`logotipos/` ou na pasta `Despachantes/{conta}/` continuam a poder receber uma URL temporária após a mudança. Essas chaves partilhadas não ficam elegíveis para exclusão automática ao substituir um logotipo.

URLs assinadas, versionadas ou com parâmetros/fragments nos campos identificados bloqueiam o inventário e exigem revisão. Não se faz uma substituição global de texto na base de dados; histórico de auditoria, JSON arbitrário e caminhos locais são preservados.

A cópia abrange os objectos actuais, sem versões históricas, ACLs, políticas, etiquetas, retenção/Object Lock da AWS ou regras de bucket. Content-Type, Content-Disposition, Cache-Control, Content-Encoding, Content-Language, Expires e metadados de utilizador são preservados quando presentes. Last-Modified e ETag do destino podem mudar. O bucket R2 deve permanecer privado.

## Credenciais e configuração

São necessárias **credenciais AWS válidas para ler a origem**, além das novas credenciais R2. A chave AWS inválida identificada anteriormente não permite retirar os ficheiros. Para a origem são necessários `s3:ListBucket` e `s3:GetObject`; não se pede `s3:DeleteObject`. Objectos SSE-KMS poderão exigir também permissão de desencriptação na respectiva chave.

No `.env` do projecto local, manter o disco activo na AWS durante a preparação e preencher separadamente:

```dotenv
MIGRATION_AWS_ACCESS_KEY_ID=<chave AWS válida de leitura>
MIGRATION_AWS_SECRET_ACCESS_KEY=<segredo AWS>
MIGRATION_AWS_SESSION_TOKEN=
MIGRATION_AWS_REGION=us-east-1
MIGRATION_AWS_BUCKET=logigate-arquivos-aduaneiro
MIGRATION_AWS_ENDPOINT=
MIGRATION_AWS_URL=
MIGRATION_AWS_PATH_STYLE=false

MIGRATION_R2_ACCESS_KEY_ID=<Access Key ID R2>
MIGRATION_R2_SECRET_ACCESS_KEY=<Secret Access Key R2>
MIGRATION_R2_BUCKET=<bucket R2>
MIGRATION_R2_ENDPOINT=https://<ACCOUNT_ID>.r2.cloudflarestorage.com
MIGRATION_R2_PATH_STYLE=false
```

Se havia um `AWS_URL` personalizado, guardar a base antiga em `MIGRATION_AWS_URL`, para reconhecer essas referências e permitir a reversão. Endpoints e bases têm de ser HTTPS, sem credenciais ou parâmetros na URL. O token R2 deve permitir Object Read & Write no bucket escolhido. O PHP precisa de PDO SQLite para o manifesto local.

As variáveis `MIGRATION_*` são independentes das variáveis `AWS_*` do disco activo. O manifesto não guarda chaves ou segredos. Usa-se o [paginador do SDK AWS](https://docs.aws.amazon.com/sdk-for-php/v3/developer-guide/guide_paginators.html), o cliente R2 já adaptado e as [operações condicionais suportadas pelo R2](https://developers.cloudflare.com/r2/api/s3/api/).

## Procedimento futuro

### 1. Rever o inventário sem transferir

```powershell
php artisan config:clear
php artisan arquivo:migrar-r2 --run=aws-r2-previa
php artisan arquivo:migrar-r2 --run=aws-r2-previa --report
```

O relatório privado está em `storage/app/private/r2-migration/aws-r2-previa.sqlite.report.jsonl`. Cada linha JSON contém um resumo, um objecto ou uma referência com os valores anterior/novo. Pode ser aberto num editor. O manifesto SQLite, no mesmo directório, é a fonte de verdade para retoma e reversão; guardar uma cópia segura. `--report` também funciona sem credenciais e sem consultar a base de dados ou os serviços.

O inventário contém nomes e referências privadas: não o publicar nem o colocar no Git. O comando usa um bloqueio local para impedir duas fases simultâneas no mesmo projecto. Um inventário cuja criação falhou não é retomado: usar um novo `--run` após corrigir o problema.

### 2. Congelar escritas e criar o inventário final

Guardar um backup integral e verificado da base de dados. Parar workers, agendamentos, importações, outros clientes que gravem no bucket e uploads em curso. Depois:

```powershell
php artisan down
php artisan arquivo:migrar-r2 --run=aws-r2-final
php artisan arquivo:migrar-r2 --run=aws-r2-final --execute
```

`--execute` exige manutenção, mas o comando não consegue parar todos os writers externos. É responsabilidade operacional manter **AWS, R2 e a base de dados sem escritas concorrentes** até terminar a mudança. Um inventário prévio pode ficar obsoleto; criar o final só depois de congelar as escritas. Há tráfego de leitura AWS na cópia e nas verificações; avaliar o volume apresentado no relatório e a janela necessária.

Se a cópia interromper, repetir o mesmo `--run ... --execute`. Retoma por objecto: verifica novamente os já copiados e envia apenas os que faltam. Não retoma partes de um multipart abortado. Se a AWS mudar, faltarem referências ou houver conflito no R2, rever o problema e criar um novo inventário quando indicado; não editar o manifesto para forçar a passagem.

### 3. Mudar o disco activo e actualizar referências

Só depois do estado `copied`, mantendo a manutenção e os writers parados, configurar o disco activo `AWS_*` com os valores R2 indicados em [R2_CONFIGURACAO.md](R2_CONFIGURACAO.md). Manter as credenciais `MIGRATION_AWS_*` para reverificar a origem. Esvaziar `AWS_URL`; a região activa deve ser `auto` e o bucket/endpoint/path style devem coincidir com `MIGRATION_R2_*`.

```powershell
php artisan config:clear
# Em produção, reconstruir também o cache de configuração.
php artisan arquivo:migrar-r2 --run=aws-r2-final --update-database
php artisan arquivo:migrar-r2 --run=aws-r2-final --report
```

Esta fase relê os conteúdos AWS/R2 e valida todos os hashes antes de actualizar as referências. Se falhar, manter a manutenção e resolver a causa; não abrir a aplicação num estado intermédio. Uma transacção SQL falhada é revertida. Uma interrupção após o commit e antes da gravação do checkpoint pode ser recuperada repetindo a mesma fase.

Confirmar o estado `applied`, fazer o diagnóstico real S3/R2 e verificar downloads e logotipos com utilizadores autorizados. Só depois retirar a manutenção (`php artisan up`) e reiniciar os workers com a configuração R2. Não apagar os ficheiros AWS neste procedimento.

### 4. Reversão das referências, se necessária

A reversão automática é destinada à janela de mudança, antes de começar a criar documentos novos no R2. Se já houver referências novas ou modificadas, a operação é bloqueada: esses ficheiros precisam de um plano próprio antes de voltar à AWS.

Mantendo a manutenção e os writers parados, repor o disco activo `AWS_*` com a configuração AWS original, incluindo o `AWS_URL` antigo quando existia. Depois:

```powershell
php artisan config:clear
php artisan arquivo:migrar-r2 --run=aws-r2-final --rollback-database
```

O comando confirma que os objectos AWS originais continuam íntegros e restaura apenas os campos guardados no manifesto, numa transacção. Não altera objectos em nenhum dos serviços. Se a reversão for bloqueada, manter a manutenção e voltar a configuração activa ao R2 enquanto se revê o caso; não abrir a aplicação apontada à AWS com referências R2 pendentes.

## Preparação e provas

A preparação inclui testes de simulação sem escritas, paginação, chaves com espaços/acentos, marcadores de pasta, cópia condicional, multipart e aborto de falhas, integridade, conflito sem sobrescrita, retoma, mudanças na origem, referências ausentes, documentos em retenção, reversão e falhas transaccionais. A execução real permanece pendente das credenciais de ambos os serviços e da janela operacional.

Validação em 24/12/2026, na pasta `C:\Users\USER\Projetos\logigate`: **111 testes aprovados, 951 assertions**, incluindo 25 testes específicos da migração. Sintaxe PHP, formatação e `git diff --check` passaram. Os resultados estão em `storage/logs/s3-tests.txt` e `storage/logs/s3-tests.xml`. A base de dados usada pelos testes da migração é SQLite em memória; os restantes testes funcionais usam a base local de testes e armazenamento simulado.

Os ficheiros estão aplicados no projecto local. As cópias dos ficheiros anteriores desta ronda estão no worktree em `storage/app/r2-migration-backup-20261224`. O `.env` activo foi preservado.
