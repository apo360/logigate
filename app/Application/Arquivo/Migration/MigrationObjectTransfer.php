<?php

namespace App\Application\Arquivo\Migration;

use Aws\Exception\AwsException;
use Aws\Exception\MultipartUploadException;
use Aws\Result;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\StreamInterface;

final readonly class MigrationObjectTransfer
{
    public function __construct(private S3Client $source, private S3Client $destination, private string $sourceBucket, private string $destinationBucket) {}

    public function verify(array $object, bool $copy): string
    {
        $source = $this->source->getObject(['Bucket' => $this->sourceBucket, 'Key' => $object['key'], 'IfMatch' => $object['etag'], '@http' => ['stream' => true]]);
        $temporary = tmpfile();
        if ($temporary === false) {
            throw new MigrationFailure('Não foi possível criar o ficheiro temporário da migração.');
        }

        try {
            [$hash, $size] = $this->digest($source['Body'], $temporary);
            if ($size !== $object['size'] || (isset($source['ContentLength']) && (int) $source['ContentLength'] !== $size)) {
                throw new MigrationFailure('O tamanho do objecto da origem mudou: '.$object['key']);
            }
            $existing = null;
            try {
                $existing = $this->destination->getObject(['Bucket' => $this->destinationBucket, 'Key' => $object['key'], '@http' => ['stream' => true]]);
            } catch (AwsException $exception) {
                if ($exception->getStatusCode() !== 404 || $exception->getAwsErrorCode() === 'NoSuchBucket') {
                    throw $exception;
                }
            }

            if ($existing === null) {
                if (! $copy) {
                    throw new MigrationFailure('Falta um objecto no R2: '.$object['key']);
                }
                rewind($temporary);
                try {
                    $this->destination->upload($this->destinationBucket, $object['key'], $temporary, 'private', [
                        'params' => $this->metadata($source) + ['IfNoneMatch' => '*'],
                    ]);
                } catch (MultipartUploadException $exception) {
                    $id = $exception->getState()->getId();
                    if (! empty($id['UploadId'])) {
                        try {
                            $this->destination->abortMultipartUpload($id);
                        } catch (\Throwable $cleanup) {
                            Log::error('R2_MIGRATION_MULTIPART_CLEANUP_FAILED', [
                                'key' => $object['key'], 'upload_id' => $id['UploadId'], 'exception' => $cleanup::class,
                            ]);
                        }
                    }
                    throw $exception;
                }
                $existing = $this->destination->getObject(['Bucket' => $this->destinationBucket, 'Key' => $object['key'], '@http' => ['stream' => true]]);
            }

            [$targetHash, $targetSize] = $this->digest($existing['Body']);
            if ($targetSize !== $size || ! hash_equals($hash, $targetHash) || $this->metadata($source) !== $this->metadata($existing)) {
                throw new MigrationFailure('Conteúdo ou metadados divergentes no R2; destino preservado: '.$object['key']);
            }
            if ($object['sha256'] !== null && ! hash_equals($object['sha256'], $hash)) {
                throw new MigrationFailure('O conteúdo da origem difere da verificação anterior: '.$object['key']);
            }

            return $hash;
        } finally {
            fclose($temporary);
        }
    }

    private function digest(StreamInterface $body, mixed $copy = null): array
    {
        $context = hash_init('sha256');
        $size = 0;
        try {
            while (! $body->eof()) {
                $chunk = $body->read(1024 * 1024);
                if ($chunk === '' && ! $body->eof()) {
                    throw new MigrationFailure('Leitura interrompida durante a verificação.');
                }
                hash_update($context, $chunk);
                $size += strlen($chunk);
                if (is_resource($copy) && fwrite($copy, $chunk) !== strlen($chunk)) {
                    throw new MigrationFailure('Espaço temporário insuficiente.');
                }
            }
        } finally {
            $body->close();
        }

        return [hash_final($context), $size];
    }

    public function verifySource(array $object): void
    {
        $result = $this->source->getObject(['Bucket' => $this->sourceBucket, 'Key' => $object['key'], 'IfMatch' => $object['etag'], '@http' => ['stream' => true]]);
        [$hash, $size] = $this->digest($result['Body']);
        if ($size !== $object['size'] || ! $object['sha256'] || ! hash_equals($object['sha256'], $hash)) {
            throw new MigrationFailure('A origem já não permite restaurar esta referência: '.$object['key']);
        }
    }

    private function metadata(Result $result): array
    {
        $metadata = [];
        foreach (['ContentType', 'CacheControl', 'ContentDisposition', 'ContentEncoding', 'ContentLanguage', 'Expires', 'Metadata'] as $key) {
            if ($result[$key] !== null && $result[$key] !== []) {
                $metadata[$key] = $result[$key] instanceof \DateTimeInterface ? $result[$key]->format(DATE_ATOM) : $result[$key];
                if (is_array($metadata[$key])) {
                    ksort($metadata[$key]);
                }
            }
        }

        return $metadata;
    }
}
