<?php

namespace App\Infrastructure\Storage;

use Aws\CommandInterface;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemManager;
use InvalidArgumentException;

final class S3CompatibleDiskFactory
{
    public static function isR2(array $config): bool
    {
        $host = strtolower((string) parse_url((string) ($config['endpoint'] ?? ''), PHP_URL_HOST));

        return str_ends_with($host, '.r2.cloudflarestorage.com');
    }

    public function create(FilesystemManager $manager, array $config): AwsS3V3Adapter
    {
        $r2 = self::isR2($config);
        if ($r2) {
            // Optional AWS checksum algorithms and ACL operations are not portable to R2.
            $config['request_checksum_calculation'] = 'when_required';
            $config['response_checksum_validation'] = 'when_required';
            $config['retain_visibility'] = false;
            $config['visibility'] = 'private';
        }

        $disk = $manager->createS3Driver($config);
        if ($r2) {
            $disk->getClient()->getHandlerList()->appendInit(
                static fn (callable $next): callable => static function (CommandInterface $command, $request = null) use ($next) {
                    if (in_array($command->getName(), ['GetObjectAcl', 'PutObjectAcl'], true)) {
                        throw new InvalidArgumentException('O R2 não suporta ACLs de objectos. Utilize o bucket privado e URLs temporárias.');
                    }
                    if (isset($command['ACL'])) {
                        if ($command['ACL'] !== 'private') {
                            throw new InvalidArgumentException('O arquivo R2 apenas permite objectos privados.');
                        }
                        unset($command['ACL']);
                    }

                    return $next($command, $request);
                },
                'logigate.r2.compatibility',
            );
        }

        return $disk;
    }
}
