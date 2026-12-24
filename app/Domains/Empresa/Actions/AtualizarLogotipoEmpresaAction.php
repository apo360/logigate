<?php

namespace App\Domains\Empresa\Actions;

use App\Application\Arquivo\Services\EmpresaLogoUrlService;
use App\Application\Arquivo\Services\FileStorageService;
use App\Application\Arquivo\Services\S3PathBuilder;
use App\Domains\Arquivo\ValueObjects\S3Path;
use App\Domains\Empresa\Repositories\EmpresaRepositoryInterface;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class AtualizarLogotipoEmpresaAction
{
    public function __construct(
        private readonly EmpresaRepositoryInterface $empresas,
        private readonly S3PathBuilder $pathBuilder,
        private readonly FileStorageService $storage,
        private readonly EmpresaLogoUrlService $logos,
    ) {}

    public function execute(User $actor, Empresa $empresa, UploadedFile $file): Empresa
    {
        Gate::forUser($actor)->authorize('update', $empresa);

        $oldPath = $this->logos->path($empresa);

        $name = Str::uuid().'.'.$file->getClientOriginalExtension();
        $path = $this->pathBuilder->empresaLogotipo($empresa, $name);
        $this->storage->put($path, $file);
        try {
            $url = Storage::disk($this->storage->disk())->url($path->value());
            $updated = DB::transaction(fn () => $this->empresas->update($empresa, ['Logotipo' => $url]));
        } catch (\Throwable $exception) {
            $this->cleanup($empresa, $path);
            throw $exception;
        }

        if ($oldPath) {
            $this->cleanup($empresa, new S3Path($oldPath));
        }

        return $updated;
    }

    private function cleanup(Empresa $empresa, S3Path $path): void
    {
        try {
            $this->storage->delete($path);
        } catch (\Throwable $exception) {
            Log::warning('EMPRESA_LOGO_CLEANUP_FAILED', [
                'empresa_id' => $empresa->id,
                'storage_key' => $path->value(),
                'exception' => $exception::class,
            ]);
        }
    }
}
