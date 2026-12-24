<?php

namespace App\Application\Arquivo\Actions;

use App\Application\Arquivo\Repositories\DocumentoRepositoryInterface;
use App\Application\Arquivo\Services\FileAccessService;
use App\Application\Arquivo\Services\FileStorageService;
use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\HeaderUtils;

final readonly class GerarUrlAssinadaAction
{
    public function __construct(
        private DocumentoRepositoryInterface $documentos,
        private FileAccessService $access,
        private FileStorageService $storage,
    ) {
    }

    public function execute(int $documentoId, User $user, int $minutes = 5, bool $download = false): string
    {
        $documento = $this->documentos->findOrFail($documentoId);
        $this->access->assertCanView($user, $documento);
        Gate::forUser($user)->authorize('download', $documento);

        $options = [];
        if ($download) {
            $filename = basename(str_replace('\\', '/', $documento->nome_original));
            $filename = preg_replace('/[\x00-\x1F\x7F]/', '', $filename) ?: $documento->stored_name;
            $options['ResponseContentDisposition'] = HeaderUtils::makeDisposition('attachment', $filename, $documento->stored_name);
        }

        return $this->storage->temporaryUrl(new S3Path($documento->storage_key), $minutes, $options);
    }
}
