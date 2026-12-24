<?php

namespace App\Application\Arquivo\Migration;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\DB;

final readonly class R2Migration
{
    private MigrationReferences $references;

    private MigrationObjectTransfer $transfer;

    public function __construct(private S3Client $source, private S3Client $destination, private array $sourceConfig, private array $destinationConfig)
    {
        $this->references = new MigrationReferences($source, $destination, $sourceConfig, $destinationConfig);
        $this->transfer = new MigrationObjectTransfer($source, $destination, $sourceConfig['bucket'], $destinationConfig['bucket']);
    }

    public function plan(MigrationJournal $journal): void
    {
        if ($journal->get('binding') !== null) {
            throw new MigrationFailure('Este inventário já existe. Retome a execução ou escolha outro --run.');
        }
        $journal->set('binding', $this->binding());
        $journal->set('status', 'planning');
        $this->destination->listObjectsV2(['Bucket' => $this->destinationConfig['bucket'], 'MaxKeys' => 1]);
        $bytes = 0;
        foreach ($this->inventory() as $object) {
            $journal->addObject($object);
            $bytes += $object['size'];
        }
        foreach ($this->references->snapshot($journal) as $ref) {
            $journal->addReference($ref);
        }
        $journal->set('bytes', $bytes);
        $journal->set('created_at', gmdate(DATE_ATOM));
        $journal->set('status', 'planned');
    }

    public function copy(MigrationJournal $journal, ?callable $progress = null): void
    {
        $this->assertMaintenance();
        $this->assertBinding($journal);
        if (! in_array($journal->get('status'), ['planned', 'copying', 'copied'], true)) {
            throw new MigrationFailure('O inventário não está pronto para cópia.');
        }
        $this->assertSourceUnchanged($journal);
        $journal->set('status', 'copying');
        foreach ($journal->objects() as $object) {
            $journal->set('current_key', $object['key']);
            $journal->verified($object['key'], $this->transfer->verify($object, true));
            if ($progress) {
                $progress();
            }
        }
        $this->references->checkDocumentHashes($journal);
        $this->assertSourceUnchanged($journal);
        $journal->set('status', 'copied');
        $journal->set('current_key', null);
    }

    public function updateDatabase(MigrationJournal $journal): void
    {
        $this->assertMaintenance();
        $this->assertBinding($journal);
        $this->assertActiveDisk($this->destinationConfig);
        if (! in_array($journal->get('status'), ['copied', 'applying', 'applied'], true)) {
            throw new MigrationFailure('Conclua a cópia verificada antes de actualizar a base de dados.');
        }
        $this->assertSourceUnchanged($journal);
        // A checkpoint is not evidence that an object still exists or has the same content.
        foreach ($journal->objects() as $object) {
            $hash = $this->transfer->verify($object, false);
            if ($object['sha256'] === null || ! hash_equals($object['sha256'], $hash)) {
                throw new MigrationFailure('Falta uma verificação válida no manifesto.');
            }
        }
        $this->references->checkDocumentHashes($journal);
        if (in_array($journal->get('status'), ['applying', 'applied'], true) && $this->references->isApplied($journal)) {
            $journal->set('status', 'applied');

            return;
        }
        $journal->set('status', 'applying');
        $this->references->update($journal);
        $journal->set('status', 'applied');
        $journal->set('applied_at', gmdate(DATE_ATOM));
    }

    public function rollbackDatabase(MigrationJournal $journal): void
    {
        $this->assertMaintenance();
        $this->assertBinding($journal);
        $this->assertActiveDisk($this->sourceConfig);
        if ($journal->get('status') === 'rolled_back') {
            return;
        }
        if (! in_array($journal->get('status'), ['applied', 'applying', 'rolling_back'], true)) {
            throw new MigrationFailure('Não há actualização de referências pronta para reverter.');
        }
        $this->assertSourceUnchanged($journal);
        foreach ($journal->objects() as $object) {
            $this->transfer->verifySource($object);
        }
        $this->references->assertRollbackScope($journal);
        if ($this->references->isRestored($journal)) {
            $journal->set('status', 'rolled_back');

            return;
        }
        $journal->set('status', 'rolling_back');
        $this->references->update($journal, true);
        $journal->set('status', 'rolled_back');
    }

    private function inventory(): \Generator
    {
        foreach ($this->source->getPaginator('ListObjectsV2', ['Bucket' => $this->sourceConfig['bucket']]) as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                yield [
                    'key' => $object['Key'], 'size' => (int) $object['Size'], 'etag' => $object['ETag'],
                    'modified' => isset($object['LastModified']) ? (string) $object['LastModified'] : null,
                ];
            }
        }
    }

    private function assertSourceUnchanged(MigrationJournal $journal): void
    {
        $count = 0;
        foreach ($this->inventory() as $object) {
            $saved = $journal->object($object['key']);
            if (! $saved || array_intersect_key($saved, $object) !== $object) {
                throw new MigrationFailure('O inventário da AWS mudou. Crie um novo --run antes de continuar.');
            }
            $count++;
        }
        if ($count !== $journal->count()) {
            throw new MigrationFailure('Há objectos da AWS ausentes desde o inventário.');
        }
    }

    private function assertBinding(MigrationJournal $journal): void
    {
        if ($journal->get('binding') !== $this->binding()) {
            throw new MigrationFailure('O manifesto pertence a outro par de buckets ou a outra base de dados.');
        }
    }

    private function binding(): array
    {
        $connection = DB::connection();

        return [
            'version' => 1, 'source' => $this->identity($this->sourceConfig), 'destination' => $this->identity($this->destinationConfig),
            'source_url' => $this->sourceConfig['url'] ?? null,
            'database' => [$connection->getDriverName(), $connection->getConfig('host'), $connection->getConfig('port'), $connection->getDatabaseName()],
        ];
    }

    private function identity(array $config): array
    {
        return ['driver' => $config['driver'] ?? null, 'bucket' => $config['bucket'] ?? null, 'endpoint' => rtrim((string) ($config['endpoint'] ?? ''), '/'),
            'region' => $config['region'] ?? null, 'path_style' => (bool) ($config['use_path_style_endpoint'] ?? false),
            'url' => rtrim((string) ($config['url'] ?? ''), '/')];
    }

    private function assertActiveDisk(array $expected): void
    {
        if ($this->identity(config('filesystems.disks.s3', [])) !== $this->identity($expected)) {
            throw new MigrationFailure('O disco activo s3 não corresponde ao destino desta fase. Actualize o ambiente mantendo a manutenção.');
        }
    }

    private function assertMaintenance(): void
    {
        if (! app()->isDownForMaintenance()) {
            throw new MigrationFailure('Active a manutenção e pare os workers antes desta fase.');
        }
    }
}
