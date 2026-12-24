<?php

namespace App\Console\Commands;

use App\Application\Arquivo\Migration\MigrationFailure;
use App\Application\Arquivo\Migration\MigrationJournal;
use App\Application\Arquivo\Migration\R2Migration;
use App\Infrastructure\Storage\S3CompatibleDiskFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MigrateFilesToR2 extends Command
{
    protected $signature = 'arquivo:migrar-r2
        {--run= : Identificador do inventário local, sem caminhos}
        {--execute : Copiar e verificar os objectos; não altera a base de dados}
        {--update-database : Reverificar os objectos e actualizar as referências}
        {--rollback-database : Restaurar apenas as referências guardadas no manifesto}
        {--report : Exportar o manifesto privado, sem acesso aos serviços ou à base de dados}';

    protected $description = 'Preparar ou executar uma migração AWS→R2 preservando chaves, com simulação por omissão';

    public function handle(): int
    {
        $modes = array_filter(['execute', 'update-database', 'rollback-database', 'report'], fn ($mode) => $this->option($mode));
        if (count($modes) > 1 || ($modes && ! $this->option('run'))) {
            $this->error('Escolha uma única fase e indique o --run existente para executar.');

            return self::FAILURE;
        }
        $run = $this->option('run') ?: 'r2-'.Str::uuid();
        if (! preg_match('/^[a-zA-Z0-9_-]{1,80}$/', $run)) {
            $this->error('O --run só pode conter letras, números, hífen e underscore.');

            return self::FAILURE;
        }

        $lock = null;
        try {
            $source = config('storage_migration.source', []);
            $destination = config('storage_migration.destination', []);
            foreach ($this->option('report') ? [] : [$source, $destination] as $config) {
                foreach (['key', 'secret', 'region', 'bucket'] as $required) {
                    if (empty($config[$required])) {
                        throw new MigrationFailure('Configure MIGRATION_AWS_* e MIGRATION_R2_* antes de criar o inventário.');
                    }
                }
                foreach (['endpoint', 'url'] as $field) {
                    if (! empty($config[$field])) {
                        $parts = parse_url($config[$field]);
                        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
                            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                            throw new MigrationFailure('Utilize endpoints e URLs base HTTPS, sem credenciais nem parâmetros na URL.');
                        }
                    }
                }
            }
            if (! $this->option('report') && (S3CompatibleDiskFactory::isR2($source) || ! S3CompatibleDiskFactory::isR2($destination))) {
                throw new MigrationFailure('A origem deve ser AWS S3 e o destino um endpoint oficial do R2.');
            }
            $directory = storage_path('app/private/r2-migration');
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new MigrationFailure('Não foi possível criar a pasta privada dos manifestos.');
            }
            $lock = fopen($directory.'/migration.lock', 'c+');
            if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new MigrationFailure('Já existe uma migração em execução neste projecto.');
            }
            $path = $directory.'/'.$run.'.sqlite';
            if ($modes && ! is_file($path)) {
                throw new MigrationFailure('O inventário indicado não existe. Execute primeiro a simulação.');
            }
            $journal = new MigrationJournal($path);
            if ($this->option('report')) {
                $journal->export($path.'.report.jsonl');
                $this->line('Relatório privado: '.$path.'.report.jsonl');

                return self::SUCCESS;
            }
            $migration = new R2Migration(Storage::build($source)->getClient(), Storage::build($destination)->getClient(), $source, $destination);
            if ($this->option('execute')) {
                $done = 0;
                $migration->copy($journal, function () use (&$done, $journal): void {
                    $done++;
                    $this->line('Objectos verificados: '.$done.'/'.$journal->count());
                });
            } elseif ($this->option('update-database')) {
                $migration->updateDatabase($journal);
            } elseif ($this->option('rollback-database')) {
                $migration->rollbackDatabase($journal);
            } else {
                $migration->plan($journal);
                $this->info('Simulação concluída: nenhuma cópia ou actualização na base de dados.');
            }
            $journal->set('last_error', null);
            $this->info('Estado: '.$journal->get('status').'; objectos: '.$journal->count().'; bytes: '.$journal->get('bytes').'; referências: '.count($journal->references()));
            $journal->export($path.'.report.jsonl');
            $this->line('Run: '.$run);
            $this->line('Manifesto privado: '.$path);
            $this->line('Relatório privado: '.$path.'.report.jsonl');

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            if (isset($journal)) {
                try {
                    $journal->set('last_error', ['class' => $exception::class, 'at' => gmdate(DATE_ATOM)]);
                } catch (\Throwable) {
                    // Preserve the original failure when the local journal itself is unavailable.
                }
            }
            $this->error($exception instanceof MigrationFailure ? $exception->getMessage() : 'Migração interrompida ('.class_basename($exception).'). Reveja a configuração, o acesso aos serviços e retome o mesmo --run.');
            $this->line('Run: '.$run);

            return self::FAILURE;
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }
}
