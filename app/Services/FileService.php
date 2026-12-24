<?php

namespace App\Services;

use Aws\S3\S3Client;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileService
{
    public function __construct(private readonly ?S3Client $s3Client = null) {}

    public function listItems(int $empresaId): array
    {
        $pages = $this->client()->getPaginator('ListObjectsV2', [
            'Bucket' => $this->bucket(),
            'Prefix' => $this->tenantPrefix($empresaId),
            'Delimiter' => '/',
        ]);

        $folders = [];
        $files = [];
        foreach ($pages as $result) {
            $folders = array_merge($folders, $result['CommonPrefixes'] ?? []);
            $files = array_merge($files, array_filter($result['Contents'] ?? [],
                static fn (array $file): bool => ! str_ends_with($file['Key'], '/')));
        }

        $items = array_map(function ($folder) {
            return [
                'name' => basename($folder['Prefix']),
                'path' => $folder['Prefix'],
                'type' => 'folder',
            ];
        }, $folders);

        return array_merge($items, array_map(function ($file) {
            return [
                'name' => basename($file['Key']),
                'path' => $file['Key'],
                'size' => $file['Size'],
                'last_modified' => $file['LastModified'],
                'type' => 'file',
            ];
        }, $files));
    }

    public function uploadFiles(int $empresaId, array $files, ?string $pastaRaiz = null): void
    {
        $pastaRaiz = $this->normalizeTenantRelativePath($empresaId, $pastaRaiz);

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $filename = basename($file->getClientOriginalName());
            $relativePath = trim($pastaRaiz.'/'.$filename, '/');
            $filePath = $this->buildTenantKey($empresaId, $relativePath);

            $this->client()->putObject([
                'Bucket' => $this->bucket(),
                'Key' => $filePath,
                'SourceFile' => $file->getPathname(),
            ]);
        }
    }

    public function bulkAction(int $empresaId, array $files, string $action, ?string $destinationFolder = null): void
    {
        if (! in_array($action, ['delete', 'move', 'copy'], true)) {
            throw new \InvalidArgumentException('Acção de arquivo inválida.');
        }
        // Validate the complete batch before making any changes.
        $sources = array_map(fn (string $key): string => $this->normalizeTenantKey($empresaId, $key), $files);
        $destination = $action === 'delete' ? '' : $this->normalizeTenantRelativePath($empresaId, $destinationFolder);
        $disk = Storage::disk('s3');

        $targets = [];
        if ($action !== 'delete') {
            foreach ($sources as $source) {
                $target = $this->buildTenantKey($empresaId, trim($destination.'/'.basename($source), '/'));
                if ($source === $target) {
                    continue;
                }
                if (isset($targets[$target]) || $disk->exists($target)) {
                    throw new \RuntimeException('O destino já contém um ficheiro com o mesmo nome.');
                }
                $targets[$target] = true;
            }
        }

        foreach ($sources as $normalizedSource) {

            if ($action === 'delete') {
                if (! $disk->delete($normalizedSource)) {
                    throw new \RuntimeException('Falha ao excluir arquivo no S3.');
                }

                continue;
            }

            $newKey = $this->buildTenantKey(
                $empresaId,
                trim($destination.'/'.basename($normalizedSource), '/')
            );
            if ($newKey === $normalizedSource) {
                continue;
            }
            if (! $disk->copy($normalizedSource, $newKey)) {
                throw new \RuntimeException('Falha ao copiar arquivo no S3; origem preservada.');
            }

            if ($action === 'move') {
                if (! $disk->delete($normalizedSource)) {
                    throw new \RuntimeException('Arquivo copiado, mas a origem não pôde ser excluída.');
                }
            }
        }
    }

    public function listFolderContents(int $empresaId, string $arquivo): array
    {
        $prefix = $this->buildTenantKey($empresaId, $this->normalizeTenantRelativePath($empresaId, $arquivo), true);
        $pages = $this->client()->getPaginator('ListObjectsV2', [
            'Bucket' => $this->bucket(),
            'Prefix' => $prefix,
        ]);

        $files = [];
        foreach ($pages as $result) {
            $files = array_merge($files, array_filter($result['Contents'] ?? [],
                static fn (array $file): bool => ! str_ends_with($file['Key'], '/')));
        }

        return $files;
    }

    public function createMasterFolder(int $empresaId): void
    {
        $this->client()->putObject([
            'Bucket' => $this->bucket(),
            'Key' => $this->tenantPrefix($empresaId),
            'Body' => '',
        ]);
    }

    public function createFolder(int $empresaId, string $nomePasta, string $pastaRaiz): void
    {
        $caminhoCompleto = $this->buildTenantKey(
            $empresaId,
            trim($this->normalizeTenantRelativePath($empresaId, $pastaRaiz).'/'.$this->normalizeTenantRelativePath($empresaId, $nomePasta), '/'),
            true
        );

        $this->client()->putObject([
            'Bucket' => $this->bucket(),
            'Key' => $caminhoCompleto,
            'Body' => '',
        ]);
    }

    public function deleteObject(int $empresaId, string $arquivo): void
    {
        $this->client()->deleteObject([
            'Bucket' => $this->bucket(),
            'Key' => $this->normalizeTenantKey($empresaId, $arquivo),
        ]);
    }

    public function downloadObject(int $empresaId, string $key): array
    {
        $normalizedKey = $this->normalizeTenantKey($empresaId, $key);
        $result = $this->client()->getObject([
            'Bucket' => $this->bucket(),
            'Key' => $normalizedKey,
        ]);

        return [
            'body' => $result['Body'],
            'content_type' => $result['ContentType'],
            'filename' => basename($normalizedKey),
        ];
    }

    public function createPreviewUrl(int $empresaId, string $key): string
    {
        $normalizedKey = $this->normalizeTenantKey($empresaId, $key);
        $command = $this->client()->getCommand('GetObject', [
            'Bucket' => $this->bucket(),
            'Key' => $normalizedKey,
        ]);

        return (string) $this->client()->createPresignedRequest($command, '+20 minutes')->getUri();
    }

    public function tenantPrefix(int $empresaId): string
    {
        return 'empresa/'.$empresaId.'/files/';
    }

    private function normalizeTenantRelativePath(int $empresaId, ?string $path): string
    {
        $normalized = trim((string) $path);
        $normalized = urldecode($normalized);
        $normalized = str_replace('\\', '/', $normalized);
        $normalized = preg_replace('#/+#', '/', $normalized);
        $normalized = ltrim($normalized, '/');

        $tenantPrefix = 'empresa/'.$empresaId.'/files/';
        if (Str::startsWith($normalized, $tenantPrefix)) {
            $normalized = substr($normalized, strlen($tenantPrefix));
        }

        if (preg_match('#^empresa/(\d+)/files/#', $normalized, $matches) === 1 && (int) $matches[1] !== $empresaId) {
            abort(403, 'Acesso negado ao arquivo.');
        }

        if (preg_match('#^Despachantes/[^/]+/?#', $normalized)) {
            $normalized = preg_replace('#^Despachantes/[^/]+/?#', '', $normalized) ?? '';
        }

        if ($normalized === '' || $normalized === '/') {
            return '';
        }

        $segments = array_filter(explode('/', $normalized), static fn ($segment) => $segment !== '');
        foreach ($segments as $segment) {
            abort_if($segment === '.' || $segment === '..', 403, 'Caminho inválido.');
        }

        return implode('/', $segments);
    }

    private function buildTenantKey(int $empresaId, string $relativePath, bool $asFolder = false): string
    {
        $relativePath = trim($relativePath, '/');
        $key = $this->tenantPrefix($empresaId).($relativePath !== '' ? $relativePath : '');

        return $asFolder ? rtrim($key, '/').'/' : $key;
    }

    private function normalizeTenantKey(int $empresaId, ?string $incomingKey): string
    {
        $relativePath = $this->normalizeTenantRelativePath($empresaId, $incomingKey);
        $normalizedKey = $this->buildTenantKey($empresaId, $relativePath);

        abort_unless(Str::startsWith($normalizedKey, $this->tenantPrefix($empresaId)), 403, 'Acesso negado ao arquivo.');

        return $normalizedKey;
    }

    private function client(): S3Client
    {
        return $this->s3Client ?? Storage::disk('s3')->getClient();
    }

    private function bucket(): string
    {
        return (string) config('filesystems.disks.s3.bucket');
    }
}
