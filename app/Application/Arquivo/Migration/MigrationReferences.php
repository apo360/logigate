<?php

namespace App\Application\Arquivo\Migration;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class MigrationReferences
{
    private const URL_COLUMNS = [
        'empresas' => 'Logotipo', 'customers' => 'foto', 'fornecedors' => 'foto',
        'produtos' => 'imagem_path', 'users' => 'profile_photo_path',
    ];

    public function __construct(private S3Client $source, private S3Client $destination, private array $sourceConfig, private array $destinationConfig) {}

    public function snapshot(MigrationJournal $journal): array
    {
        foreach (['documentos_arquivos', 'empresas'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new MigrationFailure('Falta uma tabela documental obrigatória: '.$table);
            }
        }
        $refs = [];
        $documents = DB::table('documentos_arquivos')->where('storage_disk', 's3')
            ->where(fn ($query) => $query->where('bucket', $this->sourceConfig['bucket'])->orWhereNull('bucket')->orWhere('bucket', ''));
        foreach ($documents->lazyById(500) as $row) {
            $key = (string) $row->storage_key;
            $this->requireObject($journal, $key, 'documentos_arquivos', $row->id);
            $guard = ['storage_disk' => 's3', 'storage_key' => $key, 'size_bytes' => $row->size_bytes, 'sha256_hash' => $row->sha256_hash];
            foreach (['empresa_id', 'customer_id', 'processo_id', 'licenciamento_id', 'folder_id', 'documentable_type', 'documentable_id', 'deleted_at'] as $field) {
                if (property_exists($row, $field)) {
                    $guard[$field] = $row->$field;
                }
            }
            $refs[] = [
                'table' => 'documentos_arquivos', 'id' => (string) $row->id, 'column' => 'bucket', 'key' => $key,
                'before' => $row->bucket, 'after' => $this->destinationConfig['bucket'],
                'guard' => $guard,
            ];
        }
        $bases = $this->sourceBases();
        foreach (self::URL_COLUMNS as $table => $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }
            foreach (DB::table($table)->select(['id', $column])->whereNotNull($column)->lazyById(500) as $row) {
                foreach ($bases as $base) {
                    if (! str_starts_with((string) $row->$column, $base)) {
                        continue;
                    }
                    if (parse_url($row->$column, PHP_URL_QUERY) || parse_url($row->$column, PHP_URL_FRAGMENT)) {
                        throw new MigrationFailure('Referência com URL assinada, versionada ou parametrizada; reveja antes de migrar: '.$table.':'.$row->id);
                    }
                    $key = rawurldecode(explode('?', explode('#', substr($row->$column, strlen($base)), 2)[0], 2)[0]);
                    $this->requireObject($journal, $key, $table, $row->id);
                    $refs[] = [
                        'table' => $table, 'id' => (string) $row->id, 'column' => $column, 'key' => $key,
                        'before' => $row->$column,
                        'after' => $this->destination->getObjectUrl($this->destinationConfig['bucket'], $key), 'guard' => [],
                    ];
                    break;
                }
            }
        }
        usort($refs, static fn ($a, $b) => strcmp($a['table'].':'.$a['id'].':'.$a['column'], $b['table'].':'.$b['id'].':'.$b['column']));

        return $refs;
    }

    public function checkDocumentHashes(MigrationJournal $journal): void
    {
        foreach ($journal->references() as $ref) {
            $object = $journal->object($ref['key']);
            if (! $object || ! $object['sha256']) {
                throw new MigrationFailure('Há referências sem objecto verificado.');
            }
            if ($ref['table'] === 'documentos_arquivos') {
                $hash = $ref['guard']['sha256_hash'];
                $size = $ref['guard']['size_bytes'];
                if (($hash && ! hash_equals(strtolower($hash), $object['sha256'])) || ($size !== null && (int) $size !== $object['size'])) {
                    throw new MigrationFailure('Hash ou tamanho do documento não corresponde à origem: '.$ref['id']);
                }
            }
        }
    }

    public function update(MigrationJournal $journal, bool $rollback = false): void
    {
        $refs = $journal->references();
        DB::transaction(function () use ($refs, $journal, $rollback): void {
            // The journal contains a backup of only the fields this migration owns.
            foreach ($refs as $ref) {
                $this->validateReference($ref);
                $row = DB::table($ref['table'])->where('id', $ref['id'])->lockForUpdate()->first();
                $expected = $rollback ? $ref['after'] : $ref['before'];
                if (! $row || $row->{$ref['column']} !== $expected) {
                    throw new MigrationFailure('Referência alterada desde o inventário: '.$ref['table'].':'.$ref['id']);
                }
                foreach ($ref['guard'] as $field => $value) {
                    if ((string) $row->$field !== (string) $value) {
                        throw new MigrationFailure('Metadados do documento alterados desde o inventário: '.$ref['id']);
                    }
                }
            }
            // Detect new/missing source references as well as changed values, before the first write.
            if (! $rollback && $this->snapshot($journal) !== $refs) {
                throw new MigrationFailure('O conjunto de referências mudou. Crie um novo inventário.');
            }
            foreach ($refs as $ref) {
                $replacement = $rollback ? $ref['before'] : $ref['after'];
                if ($ref['before'] !== $ref['after']) {
                    DB::table($ref['table'])->where('id', $ref['id'])->update([$ref['column'] => $replacement]);
                }
            }
        });
    }

    public function isApplied(MigrationJournal $journal): bool
    {
        $saved = [];
        foreach ($journal->references() as $ref) {
            $saved[$ref['table'].':'.$ref['id'].':'.$ref['column']] = $ref;
            $this->validateReference($ref);
            $row = DB::table($ref['table'])->where('id', $ref['id'])->first();
            if (! $row || $row->{$ref['column']} !== $ref['after']) {
                return false;
            }
            foreach ($ref['guard'] as $field => $value) {
                if ((string) $row->$field !== (string) $value) {
                    return false;
                }
            }
        }
        foreach ($this->snapshot($journal) as $ref) {
            $prior = $saved[$ref['table'].':'.$ref['id'].':'.$ref['column']] ?? null;
            if (! $prior || $ref['before'] !== $prior['after'] || $ref['key'] !== $prior['key'] || $ref['guard'] !== $prior['guard']) {
                return false;
            }
        }

        return true;
    }

    private function validateReference(array $ref): void
    {
        $column = $ref['table'] === 'documentos_arquivos' ? 'bucket' : (self::URL_COLUMNS[$ref['table']] ?? null);
        if ($column === null || $column !== $ref['column'] || ! ctype_digit((string) $ref['id'])) {
            throw new MigrationFailure('Referência inválida no manifesto.');
        }
    }

    public function isRestored(MigrationJournal $journal): bool
    {
        foreach ($journal->references() as $ref) {
            $this->validateReference($ref);
            $row = DB::table($ref['table'])->where('id', $ref['id'])->first();
            if (! $row || $row->{$ref['column']} !== $ref['before']) {
                return false;
            }
            foreach ($ref['guard'] as $field => $value) {
                if ((string) $row->$field !== (string) $value) {
                    return false;
                }
            }
        }

        return true;
    }

    public function assertRollbackScope(MigrationJournal $journal): void
    {
        $saved = [];
        foreach ($journal->references() as $ref) {
            $saved[$ref['table'].':'.$ref['id'].':'.$ref['column']] = $ref;
        }
        $reverse = new self($this->destination, $this->source, $this->destinationConfig, $this->sourceConfig);
        foreach ($reverse->snapshot($journal) as $ref) {
            $prior = $saved[$ref['table'].':'.$ref['id'].':'.$ref['column']] ?? null;
            if (! $prior || ! in_array($ref['before'], [$prior['after'], $prior['before']], true) || $ref['key'] !== $prior['key'] || $ref['guard'] !== $prior['guard']) {
                throw new MigrationFailure('Há referências R2 posteriores à migração. A reversão automática foi bloqueada.');
            }
        }
    }

    private function requireObject(MigrationJournal $journal, string $key, string $table, int $id): void
    {
        if ($key === '' || ! $journal->object($key)) {
            throw new MigrationFailure('Referência sem objecto na origem: '.$table.':'.$id);
        }
    }

    private function sourceBases(): array
    {
        $bucket = $this->sourceConfig['bucket'];
        $region = $this->sourceConfig['region'];
        $marker = '__logigate_url_base__';
        $bases = [substr($this->source->getObjectUrl($bucket, $marker), 0, -strlen($marker)), $this->sourceConfig['url'] ?? ''];
        if (empty($this->sourceConfig['endpoint']) || str_ends_with((string) parse_url($this->sourceConfig['endpoint'], PHP_URL_HOST), '.amazonaws.com')) {
            $bases = array_merge($bases, [
                "https://{$bucket}.s3.amazonaws.com/", "https://{$bucket}.s3.{$region}.amazonaws.com/",
                "https://{$bucket}.s3-{$region}.amazonaws.com/", "https://s3.{$region}.amazonaws.com/{$bucket}/",
                "https://{$bucket}.s3.dualstack.{$region}.amazonaws.com/", "https://{$bucket}.s3-accelerate.amazonaws.com/",
                "https://s3-{$region}.amazonaws.com/{$bucket}/",
                "https://s3.amazonaws.com/{$bucket}/",
            ]);
        }

        return array_values(array_unique(array_map(static fn ($base) => rtrim($base, '/').'/', array_filter($bases))));
    }
}
