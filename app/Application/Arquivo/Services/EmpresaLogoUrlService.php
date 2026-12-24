<?php

namespace App\Application\Arquivo\Services;

use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Models\Empresa;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final readonly class EmpresaLogoUrlService
{
    public function __construct(private S3PathBuilder $paths, private FileStorageService $storage) {}

    public function path(Empresa $empresa, bool $readLegacy = false): ?string
    {
        $url = (string) $empresa->Logotipo;
        if ($url === '') {
            return null;
        }

        $marker = '__logigate_url_base__';
        $base = rtrim((string) (config('filesystems.disks.s3.url') ?: substr(Storage::disk('s3')->url($marker), 0, -strlen($marker))), '/').'/';
        if (! str_starts_with($url, $base)) {
            return null;
        }
        $path = rawurldecode(explode('?', substr($url, strlen($base)), 2)[0]);
        if (str_contains($path, '\\') || str_contains($path, "\0") || preg_match('#(?:^|/)\.\.?(?:/|$)#', $path)) {
            return null;
        }

        $root = $this->paths->rootEmpresa($empresa)->value();
        // Legacy logos may live in a shared top-level folder. Only sign the
        // persisted association; do not make these paths eligible for deletion.
        if ($readLegacy && $empresa->exists && $empresa->getRawOriginal('Logotipo') === $url) {
            $prefixes = ['Logotipos/', 'logotipos/'];
            if (filled($empresa->conta)) {
                $prefixes[] = 'Despachantes/'.$empresa->conta.'/';
                $prefixes[] = 'despachantes/'.$empresa->conta.'/';
            }
            foreach ($prefixes as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    return $path;
                }
            }
        }

        return str_starts_with($path, $root.'documentos/empresa/logotipos/')
            || str_starts_with($path, 'empresa/'.$empresa->id.'/logotipos/') ? $path : null;
    }

    public function url(Empresa $empresa): ?string
    {
        if (! $empresa->Logotipo) {
            return null;
        }

        try {
            $path = $this->path($empresa, true);

            return $path ? $this->storage->temporaryUrl(new S3Path($path), 10) : $empresa->Logotipo;
        } catch (\Throwable $exception) {
            Log::warning('EMPRESA_LOGO_URL_FAILED', ['empresa_id' => $empresa->id, 'exception' => $exception::class]);

            return null;
        }
    }
}
