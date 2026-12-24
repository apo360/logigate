# Cloudflare R2 para o arquivo documental

O destino passa a ser o Cloudflare R2 através da API compatível com S3. O código continua a usar o disco Laravel `s3`, os mesmos caminhos e as bibliotecas já instaladas. Os nomes `AWS_*` no ambiente são os parâmetros do cliente S3; neste caso recebem os valores do R2.

Para activar numa VPS/Linux com Nginx e PHP-FPM, seguir [R2_PRODUCAO.md](R2_PRODUCAO.md) e integrar o [fragmento de ambiente de produção](../deploy/r2.production.env.example) no `.env` existente.

## Ambiente

Para configurar outro ambiente, actualizar o respectivo `.env`. No projecto local `C:\Users\USER\Projetos\logigate`, as credenciais R2 já foram inseridas pelo utilizador e validadas:

```dotenv
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=<Access Key ID do token R2>
AWS_SECRET_ACCESS_KEY=<Secret Access Key do token R2>
AWS_SESSION_TOKEN=
AWS_DEFAULT_REGION=auto
AWS_BUCKET=<nome-do-bucket-r2>
AWS_ENDPOINT=https://<ACCOUNT_ID>.r2.cloudflarestorage.com
AWS_USE_PATH_STYLE_ENDPOINT=false
AWS_URL=
```

Usar as credenciais S3 geradas para o R2, em vez da Global API Key da Cloudflare. O token deve ter **Object Read & Write**, limitado ao bucket escolhido. Usar o endpoint S3 indicado no painel do R2, incluindo a jurisdição quando aplicável. Esta é a configuração documentada pela [Cloudflare para PHP](https://developers.cloudflare.com/r2/examples/aws/aws-sdk-php/) e para [autenticação do R2](https://developers.cloudflare.com/r2/api/tokens/).

Manter o bucket privado, sem acesso público por `r2.dev` ou domínio público. Os downloads e logotipos usam URLs temporárias do endpoint S3. `AWS_URL` fica vazio; não colocar aí um domínio público para resolver problemas de acesso.

Depois da alteração:

```powershell
php artisan config:clear
php artisan arquivo:diagnosticar-s3
php artisan arquivo:diagnosticar-s3 --write
```

Em produção, reconstruir o cache de configuração após validar o ambiente. O teste com `--write` usa texto sintético num prefixo único e limpa apenas os objectos que cria.

## Compatibilidade implementada

`S3CompatibleDiskFactory` identifica o hostname oficial do R2 e utiliza o driver S3 normal do Laravel. Para esse destino, remove a ACL `private` que o SDK acrescentaria aos pedidos e recusa ACLs públicas ou chamadas às APIs de ACLs. A privacidade depende da configuração do bucket privado. A [matriz de compatibilidade do R2](https://developers.cloudflare.com/r2/api/s3/api/) não implementa as ACLs da AWS.

O cliente usa checksums opcionais apenas quando exigidos pela operação, evitando o CRC32 automático de uploads incompatível com o R2. O hash SHA-256 dos documentos, as verificações de conteúdo e a validação HTTPS continuam activos. Os pedidos destinados à AWS mantêm o comportamento normal do driver.

Os testes usam o SDK e a serialização HTTP reais com transporte simulado. Cobrem upload, leitura, cópia, remoção, marcadores de pasta, URL assinada na região `auto`, inicialização multipart, rejeição de ACL pública, preservação do comportamento AWS e execução/limpeza do comando de diagnóstico. Não substituem a validação com a conta R2 real.

Em 24/12/2026, a bateria foi executada na pasta local `C:\Users\USER\Projetos\logigate`: **85 testes aprovados, 814 assertions**, incluindo seis testes novos de compatibilidade R2. Sintaxe e formatação também passaram. A criação de pastas foi corrigida para usar a API de directórios do Flysystem, que conserva o marcador S3 terminado em `/`. As correcções desta ronda estão no projecto local e as cópias anteriores no worktree em `storage/app/r2-backup-20261224`.

## Ficheiros já existentes na AWS

O procedimento executável com simulação, retoma e reversão está preparado em [R2_MIGRACAO.md](R2_MIGRACAO.md). Deve ser seguido antes de activar definitivamente o R2 num ambiente com documentos existentes.

Após a preparação da migração, a bateria foi ampliada para **111 testes aprovados e 951 assertions** no projecto local. A transferência real ainda não foi executada.

Mudar o endpoint não transfere os objectos antigos. Antes de activar a troca num ambiente com documentos existentes, é necessário copiar os objectos para o R2 conservando as chaves e verificar conteúdo/hash, contagens e referências ao bucket nos metadados. Os logotipos guardados como URLs da AWS também precisam de ser revistos. Os objectos da AWS devem permanecer disponíveis até a validação da migração estar concluída.

## Validação real concluída em 24/12/2026

- `arquivo:diagnosticar-s3 --write`: listagem, upload privado, leitura, integridade, cópia, download HTTP por URL temporária e limpeza passaram. Foram removidos apenas os dois objectos do diagnóstico.
- Na interface local, a empresa de teste **Empresa Prova Main 23 Dez** usa a raiz `logigate/empresas/hylga000082026/`. A raiz e as dez pastas padrão foram verificadas por leitura no R2; o módulo Arquivo apresenta as pastas lógicas e permite navegar nelas.
- Um ficheiro sintético de 111 bytes foi enviado para **Processos**, aberto e descarregado pela interface. O SHA-256 do download coincide com o original. Só esse documento foi removido pela interface e a empresa voltou a ter zero documentos activos. A remoção é lógica e conserva o objecto durante a retenção normal de 90 dias.
- Os uploads temporários do Livewire usam o disco local, permitindo múltiplos anexos sem o modo S3 directo. O formulário chama `uploadDocumentos`, evitando o nome reservado `upload` do cliente Livewire.
- A acção **Abrir** usa a rota de preview autorizada. **Download** assina `ResponseContentDisposition=attachment` para descarregar o ficheiro com o nome original. As verificações de acesso e as URLs temporárias continuam a ser aplicadas.
- O ecrã administrativo recebe o estado real verificado, corrigindo o indicador de falha que aparecia mesmo com a ligação bem-sucedida.
- A bateria final no projecto local passou com **113 testes e 978 assertions**, cobrindo arquivo, compatibilidade R2, diagnóstico, migração simulada, autorizações, empresa e portal. Não corresponde à suíte completa do projecto.

A transferência dos objectos antigos da AWS foi dispensada pelo utilizador: eram dados de teste. O comando de migração permanece disponível para outros ambientes, sem ter sido executado neste ambiente. O `.env` real e os ficheiros temporários de diagnóstico não fazem parte do commit.
