<?php

namespace Tests\Support;

use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\LazyOpenStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;

final class MigrationS3Store
{
    public array $objects = [];

    public array $operations = [];

    public ?string $failKey = null;

    public array $uploads = [];

    public bool $failMultipartCompletion = false;

    public function add(string $key, string $body, array $metadata = []): void
    {
        $this->objects[$key] = array_replace(['body' => $body, 'ContentType' => 'text/plain', 'Metadata' => ['origin' => 'aws']], $metadata);
    }

    public function handler(): callable
    {
        return function (CommandInterface $command) {
            $name = $command->getName();
            $key = $command['Key'];
            $this->operations[] = ['name' => $name, 'key' => $key, 'conditional' => $command['IfNoneMatch']];
            if ($name === 'CreateMultipartUpload') {
                $id = 'upload-'.count($this->operations);
                $this->uploads[$id] = ['key' => $key, 'parts' => [], 'metadata' => []];
                foreach (['ContentType', 'CacheControl', 'ContentDisposition', 'ContentEncoding', 'ContentLanguage', 'Expires', 'Metadata'] as $field) {
                    if (isset($command[$field])) {
                        $this->uploads[$id]['metadata'][$field] = $command[$field];
                    }
                }

                return Create::promiseFor(new Result(['UploadId' => $id]));
            }
            if ($name === 'UploadPart') {
                $body = tmpfile();
                while (! $command['Body']->eof()) {
                    fwrite($body, $command['Body']->read(1024 * 1024));
                }
                $this->uploads[$command['UploadId']]['parts'][$command['PartNumber']] = $body;

                return Create::promiseFor(new Result(['ETag' => '"'.$this->bodyHash($body).'"']));
            }
            if ($name === 'CompleteMultipartUpload') {
                if ($command['IfNoneMatch'] !== '*') {
                    throw new \LogicException('Missing conditional multipart completion');
                }
                if ($this->failMultipartCompletion || isset($this->objects[$key])) {
                    throw new S3Exception('simulated completion conflict', $command, ['code' => 'PreconditionFailed', 'response' => new Response(412)]);
                }
                $upload = $this->uploads[$command['UploadId']];
                ksort($upload['parts']);
                $body = tmpfile();
                foreach ($upload['parts'] as $part) {
                    rewind($part);
                    stream_copy_to_stream($part, $body);
                    fclose($part);
                }
                $this->objects[$key] = ['body' => $body] + $upload['metadata'];
                unset($this->uploads[$command['UploadId']]);

                return Create::promiseFor(new Result(['ETag' => '"'.$this->bodyHash($body).'"']));
            }
            if ($name === 'AbortMultipartUpload') {
                foreach ($this->uploads[$command['UploadId']]['parts'] as $part) {
                    fclose($part);
                }
                unset($this->uploads[$command['UploadId']]);

                return Create::promiseFor(new Result);
            }
            if ($name === 'ListObjectsV2') {
                $keys = array_keys($this->objects);
                sort($keys, SORT_STRING);
                $offset = (int) ($command['ContinuationToken'] ?? 0);
                $limit = min(2, $command['MaxKeys'] ?? 2);
                $contents = [];
                foreach (array_slice($keys, $offset, $limit) as $item) {
                    $contents[] = ['Key' => $item, 'Size' => $this->bodySize($this->objects[$item]['body']),
                        'ETag' => '"'.$this->bodyHash($this->objects[$item]['body']).'"', 'LastModified' => '2026-12-24T12:00:00Z'];
                }
                $more = $offset + $limit < count($keys);

                return Create::promiseFor(new Result(['Contents' => $contents, 'IsTruncated' => $more, 'NextContinuationToken' => $more ? (string) ($offset + $limit) : null]));
            }
            if ($name === 'GetObject') {
                if (! isset($this->objects[$key])) {
                    throw new S3Exception('missing test object', $command, ['code' => 'NoSuchKey', 'response' => new Response(404)]);
                }
                $object = $this->objects[$key];
                $etag = '"'.$this->bodyHash($object['body']).'"';
                if (isset($command['IfMatch']) && $command['IfMatch'] !== $etag) {
                    throw new S3Exception('changed test object', $command, ['code' => 'PreconditionFailed', 'response' => new Response(412)]);
                }

                return Create::promiseFor(new Result(array_diff_key($object, ['body' => true]) + [
                    'Body' => is_resource($object['body']) ? new LazyOpenStream(stream_get_meta_data($object['body'])['uri'], 'r') : Utils::streamFor($object['body']),
                    'ContentLength' => $this->bodySize($object['body']), 'ETag' => $etag,
                ]));
            }
            if ($name === 'PutObject') {
                if ($key === $this->failKey) {
                    throw new \RuntimeException('simulated interrupted upload');
                }
                if ($command['IfNoneMatch'] !== '*') {
                    throw new \LogicException('Migration must use conditional writes');
                }
                if (isset($this->objects[$key])) {
                    throw new S3Exception('existing test object', $command, ['code' => 'PreconditionFailed', 'response' => new Response(412)]);
                }
                $this->objects[$key] = ['body' => (string) $command['Body']];
                foreach (['ContentType', 'CacheControl', 'ContentDisposition', 'ContentEncoding', 'ContentLanguage', 'Expires', 'Metadata'] as $field) {
                    if (isset($command[$field])) {
                        $this->objects[$key][$field] = $command[$field];
                    }
                }

                return Create::promiseFor(new Result(['ETag' => '"'.md5($this->objects[$key]['body']).'"']));
            }
            throw new \LogicException('Unexpected migration operation: '.$name);
        };
    }

    public function puts(string $key): int
    {
        return count(array_filter($this->operations, fn ($operation) => $operation['name'] === 'PutObject' && $operation['key'] === $key));
    }

    private function bodySize(mixed $body): int
    {
        return is_resource($body) ? fstat($body)['size'] : strlen($body);
    }

    private function bodyHash(mixed $body): string
    {
        return is_resource($body) ? hash_file('md5', stream_get_meta_data($body)['uri']) : md5($body);
    }
}
