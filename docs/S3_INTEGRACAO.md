# Integração e diagnóstico S3

**Destino activo no projecto local desde 24/12/2026: Cloudflare R2.** Consultar [R2_CONFIGURACAO.md](R2_CONFIGURACAO.md) para o ambiente e os resultados actuais. As observações da conta AWS abaixo são históricas.

Validação mais recente em 24/12/2026 no projecto local: **113 testes aprovados, 978 assertions**. O diagnóstico real do R2 passou: escrita, leitura, integridade, cópia, download por URL temporária e limpeza dos dois objectos de diagnóstico. Pela interface, foram criadas e verificadas as pastas da empresa e concluídos upload, abertura, download com conteúdo idêntico e remoção lógica de um ficheiro sintético. A transferência AWS → R2 foi dispensada pelo utilizador porque os dados antigos eram de teste; o comando preparado não foi executado. Os resultados da ronda de 23/12/2026 abaixo foram preservados como histórico.

## Configuração

Os serviços documentais e o gestor legado usam o disco `filesystems.disks.s3`. A configuração é compatível com `config:cache`, endpoint personalizado, path style e credenciais temporárias (`AWS_SESSION_TOKEN`). As operações do disco lançam excepções em caso de falha.

Definir no `.env` do ambiente que executa a aplicação:

```dotenv
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=<chave existente válida>
AWS_SECRET_ACCESS_KEY=<segredo correspondente>
AWS_SESSION_TOKEN=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=logigate-arquivos-aduaneiro
AWS_URL=
AWS_ENDPOINT=
AWS_USE_PATH_STYLE_ENDPOINT=false
```

Não guardar credenciais no Git nem em mensagens. O token só é necessário para credenciais temporárias. Depois de actualizar o ambiente, executar `php artisan config:clear`; em produção, reconstruir o cache com `php artisan config:cache`.

O prefixo documental actual é `logigate/empresas/{chave-da-empresa}/`; o gestor legado mantém `empresa/{id}/files/`. Os caminhos existentes foram preservados. Não mover objectos manualmente sem actualizar os respectivos registos.

## Diagnóstico real

```powershell
php artisan arquivo:diagnosticar-s3
php artisan arquivo:diagnosticar-s3 --write
```

Sem opções, o comando apenas lista um prefixo vazio. Com `--write`, cria dois objectos de texto sintético em `logigate/diagnosticos/{uuid}/`, verifica escrita, leitura, integridade, cópia e download HTTP por URL temporária. No final, tenta apagar apenas esses objectos e verifica a limpeza. Falhas devolvem código de saída 1. As URLs e credenciais não são impressas. Se a limpeza falhar, o comando identifica a chave que necessita de remoção.

O diagnóstico requer `s3:ListBucket` para o prefixo de diagnóstico e `s3:PutObject`, `s3:GetObject` e `s3:DeleteObject` para os seus objectos. A aplicação necessita de permissões equivalentes nos seus próprios prefixos; uma política limitada a empresas pode rejeitar o prefixo de diagnóstico. SSE-KMS exigiria também as permissões da chave, caso fosse adoptado.

## Validação em 23/12/2026

79 testes passaram, com 747 assertions, tanto no worktree como no projecto local:

```powershell
php vendor/phpunit/phpunit/phpunit tests/Unit/Arquivo tests/Feature/Arquivo tests/Feature/S3FailClosedAuthorizationTest.php tests/Feature/Empresa/EmpresaLivewireFormsTest.php tests/Feature/Portal/ClientePortalSecurityTest.php
```

Os testes funcionais usam a base `logigate_testing`, transacções e armazenamento simulado. As credenciais MySQL do ambiente local foram fornecidas ao processo de teste, sem alterar o `phpunit.xml`. Os assets compilados e as dependências foram copiados da instalação local para este worktree.

Cobertura: configuração partilhada, token e endpoint; paginação; marcadores de pasta; isolamento de empresa; rejeição de caminhos inválidos; movimento para a mesma chave; origem preservada após cópia falhada; upload e hash; metadados sem inserção após falha de escrita; pasta documental; download autorizado; retenção após soft delete; renderização Livewire; portal; logotipo; diagnóstico e limpeza simulados. Os resultados locais estão em `storage/logs/s3-tests.txt` e `storage/logs/s3-tests.xml`.

A segunda ronda acrescentou regressões para rollback dos metadados e limpeza do objecto em uploads administrativos e do portal; preservação do erro original quando a limpeza falha; substituição do logotipo com preservação do anterior; URL temporária para logotipos privados; rejeição de caminhos de outras empresas; autorização dos endpoints legados; erros de armazenamento sem detalhes técnicos no formulário; HTTP 422 para extensões bloqueadas; recusa de cópias/movimentos que colidem com nomes existentes.

Uma verificação adicional de quota do portal em `BillingMaturityAuditTest` recusou executar fora do runner descartável de billing. Essa execução não está contabilizada na bateria acima e a protecção foi preservada.

O teste real `arquivo:diagnosticar-s3 --write` falhou na primeira listagem com **InvalidAccessKeyId**, usando a configuração AWS da instalação local. Nenhum objecto de diagnóstico chegou a ser escrito. A sessão do console AWS está autenticada, mas isso não valida as credenciais usadas pelo PHP. Falta actualizar uma credencial existente válida no ambiente e repetir o teste para comprovar escrita, leitura, cópia, download e limpeza reais.

Na tentativa de reparação pela aba AWS, a página IAM de credenciais do utilizador `logigate-aduaneiro` devolveu **AccessDenied para `iam:ListAccessKeys`**. A sessão actual não disponibiliza a gestão das chaves. É necessário um administrador IAM ou uma credencial existente válida; não foi criada nem alterada qualquer chave.

As correcções foram também aplicadas em `C:\Users\USER\Projetos\logigate`, preservando o `.env` e os exemplos da central de teste acrescentados à main. A bateria final foi repetida nessa pasta: **79 testes, 747 assertions, todos aprovados**. O diagnóstico real da ronda anterior devolveu `InvalidAccessKeyId`; a nova execução real aguarda a nova chave. As cópias dos ficheiros anteriores estão no worktree em `storage/app/s3-sync-backup` e `storage/app/s3-sync-backup-2`.

Na consulta do console do bucket `logigate-arquivos-aduaneiro`: região `us-east-1`, encriptação padrão SSE-S3, versionamento desactivado, ACLs habilitadas e bloqueio global de acesso público desactivado. As ACLs do bucket não mostravam concessões aos grupos públicos. Isto não comprova a ausência de acesso público por políticas ou ACLs de objectos; essa avaliação e alterações de configuração permanecem por concluir. Não foram alteradas políticas, ACLs, credenciais ou propriedades do bucket.

## Correcções

- O gestor legado obtém o cliente do disco Laravel, evitando divergências de configuração.
- As listagens percorrem todas as páginas com o [paginador oficial do SDK AWS](https://docs.aws.amazon.com/sdk-for-php/v3/developer-guide/guide_paginators.html).
- Operações em lote validam todos os caminhos antes de começar, usam cópia no servidor e só removem a origem após sucesso; mover para a mesma chave não remove o ficheiro.
- Nomes de pasta passam pela validação de caminhos.
- Uploads enviam visibilidade privada e MIME detectado, fechando o stream mesmo em caso de excepção.
- Os avisos de falha de ligação registam a classe da excepção em vez da mensagem bruta potencialmente sensível.
- Upload e metadados passam pelo serviço `DocumentoUploadService`: uma falha na transacção dos metadados desencadeia a remoção do objecto recém-enviado. Se a remoção falhar, o log `ARQUIVO_UPLOAD_CLEANUP_FAILED` guarda a chave para tratamento administrativo sem ocultar o erro original.
- A substituição do logotipo guarda o novo ficheiro e confirma a actualização da empresa antes de limpar o anterior. Falhas de limpeza ficam registadas; falhas no envio ou na gravação preservam o anterior. A limpeza limita-se aos caminhos de logotipos da própria empresa.
- Os ecrãs da empresa e do logotipo geram URLs temporárias de dez minutos para os objectos privados reconhecidos, mantendo URLs locais/externas anteriores compatíveis.
- Operações legadas sobre chaves exigem permissões explícitas: leitura, envio ou gestão consoante a operação. As rotas antigas de download/preview continuam dependentes da opção de compatibilidade e, quando habilitadas, exigem gestão do arquivo.
- Os formulários ocultam detalhes das excepções do armazenamento e mantêm mensagens de validação accionáveis. Os endpoints de upload devolvem 403 para falta de permissão e 422 para ficheiros inválidos.

Enquanto a nova credencial não estiver disponível, os testes reais AWS ficam pendentes por decisão do utilizador. Não foi feita nova tentativa de criar ou alterar credenciais nesta segunda ronda.

Esta bateria não equivale à execução de toda a suíte do projecto nem à validação de ponta a ponta com AWS real. As falhas de credenciais precisam de ser resolvidas para concluir essa última camada.
