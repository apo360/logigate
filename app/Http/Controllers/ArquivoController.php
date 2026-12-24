<?php

namespace App\Http\Controllers;

use App\Application\Arquivo\Actions\UploadDocumentoAction;
use App\Application\Arquivo\DTOs\UploadDocumentoDTO;
use App\Application\Arquivo\Services\ArquivoUploadError;
use App\Domains\Arquivo\Enums\DocumentoCategoriaEnum;
use App\Domains\Arquivo\Enums\DocumentoContextoEnum;
use App\Domains\Arquivo\Exceptions\UploadDocumentoInvalidoException;
use App\Models\DocumentoArquivo;
use App\Services\FileService;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ArquivoController extends AuthenticatedController
{
    /**
     * Display a listing of the resource.
     */
    public function __construct(private readonly FileService $fileService)
    {
        parent::__construct();
    }

    public function index()
    {
        Gate::authorize('viewAny', [DocumentoArquivo::class, $this->empresa]);
        try {
            $items = $this->fileService->listItems($this->resolveEmpresaId());

            return view('arquivos.index', compact('items'));
        } catch (\Exception $e) {
            return back()->with('error', $this->storageFailure($e, 'Não foi possível listar as pastas. Tente novamente.'));
        }
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create($dir = null)
    {
        Gate::authorize('upload', [DocumentoArquivo::class, $this->empresa]);

        return view('arquivos.upload', compact('dir'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, UploadDocumentoAction $uploadDocumento)
    {
        Gate::authorize('upload', [DocumentoArquivo::class, $this->empresa]);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:8'],
            'files.*' => ['file', 'max:10240'],
            'categoria' => ['nullable', 'string'],
        ]);

        try {
            $empresaId = $this->resolveEmpresaId();
            $categoria = DocumentoCategoriaEnum::tryFrom((string) $request->input('categoria', DocumentoCategoriaEnum::DOCUMENTOS->value))
                ?? DocumentoCategoriaEnum::DOCUMENTOS;

            foreach ($request->file('files', []) as $file) {
                $uploadDocumento->execute(new UploadDocumentoDTO(
                    file: $file,
                    contexto: DocumentoContextoEnum::EMPRESA,
                    categoria: $categoria,
                    entidadeId: $empresaId,
                    uploadedBy: (int) Auth::id(),
                ));
            }
        } catch (UploadDocumentoInvalidoException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['error' => ArquivoUploadError::message($e)], 500);
        }

        return response()->json(['success' => 'Arquivos carregados com sucesso!'], 200);
    }

    /**
     * Processa as ações em lote (excluir, mover ou copiar arquivos).
     *
     * @return Response
     */
    public function bulkActions(Request $request)
    {
        Gate::authorize('manage', [DocumentoArquivo::class, $this->empresa]);
        // Valida os arquivos selecionados
        $validated = $request->validate([
            'files' => 'required|array|min:1',
            'files.*' => 'required|string|max:1024',
            'action' => 'required|string|in:delete,move,copy',
            'destination_folder' => 'nullable|string', // Necessário para mover ou copiar
        ]);

        // Obtém a lista de arquivos selecionados e a ação
        $files = $validated['files'];
        $action = $validated['action'];
        $destinationFolder = $validated['destination_folder'] ?? null;

        try {
            if (in_array($action, ['move', 'copy'], true) && ! $destinationFolder) {
                session()->flash('error', 'O destino para a ação selecionada não foi especificado!');

                return back();
            }

            $this->fileService->bulkAction($this->resolveEmpresaId(), $files, $action, $destinationFolder);
            session()->flash('success', 'Arquivos processados com sucesso!');
        } catch (AuthorizationException|HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('ARQUIVO_BULK_FAILED', ['exception' => $e::class]);
            session()->flash('error', 'Não foi possível concluir a operação. Verifique os ficheiros e tente novamente.');
        }

        return back();
    }

    /**
     * Display the specified resource.
     */
    public function show($arquivo)
    {
        Gate::authorize('viewAny', [DocumentoArquivo::class, $this->empresa]);
        try {
            $files = $this->fileService->listFolderContents($this->resolveEmpresaId(), $arquivo);

            return view('arquivos.show', compact('files', 'arquivo'));
        } catch (\Exception $e) {
            return back()->with('error', $this->storageFailure($e, 'Não foi possível listar os arquivos. Tente novamente.'));
        }
    }

    /**
     * Criar a Pasta Principal do Cliente na Pasta Despachantes.
     */
    public function createMasterFolder($empresa_id)
    {
        Gate::authorize('manage', [DocumentoArquivo::class, $this->empresa]);
        $currentEmpresaId = $this->resolveEmpresaId();
        abort_if((int) $empresa_id !== (int) $currentEmpresaId, 403, 'Sem permissão para esta empresa.');

        try {
            $this->fileService->createMasterFolder($currentEmpresaId);

            return redirect()->back()->with('success', 'Pasta Raiz criada com sucesso.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $this->storageFailure($e, 'Não foi possível criar a pasta raiz. Tente novamente.'));
        }
    }

    /**
     * Show the form for creating a new folder.
     */
    public function PastaView($dir = null)
    {
        Gate::authorize('manage', [DocumentoArquivo::class, $this->empresa]);
        $conta = $this->fileService->tenantPrefix($this->resolveEmpresaId());

        return view('arquivos.criar_pasta', compact('dir', 'conta'));
    }

    public function criarPasta(Request $request)
    {
        Gate::authorize('manage', [DocumentoArquivo::class, $this->empresa]);
        $request->validate([
            'nome_pasta' => 'required|string|max:255',
            'pasta_raiz' => 'required|string',
        ]);

        try {
            $this->fileService->createFolder(
                $this->resolveEmpresaId(),
                $request->input('nome_pasta'),
                $request->input('pasta_raiz')
            );

            return redirect()->back()->with('success', 'Pasta criada com sucesso.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $this->storageFailure($e, 'Não foi possível criar a pasta. Tente novamente.'));
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($arquivo)
    {
        Gate::authorize('manage', [DocumentoArquivo::class, $this->empresa]);
        try {
            $this->fileService->deleteObject($this->resolveEmpresaId(), $arquivo);

            return redirect()->back()->with('success', 'Documento excluído com sucesso!');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $this->storageFailure($e, 'Não foi possível excluir o documento. Tente novamente.'));
        }
    }

    public function download($key)
    {
        $this->denyLegacyKeyRoute();
        Gate::authorize('manage', [DocumentoArquivo::class, $this->empresa]);

        try {
            $result = $this->fileService->downloadObject($this->resolveEmpresaId(), $key);

            return response($result['body'])
                ->header('Content-Type', $result['content_type'])
                ->header('Content-Disposition', 'attachment; filename="'.$result['filename'].'"');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $this->storageFailure($e, 'Não foi possível baixar o documento. Tente novamente.'));
        }
    }

    public function visualizar($key)
    {
        $this->denyLegacyKeyRoute();
        Gate::authorize('manage', [DocumentoArquivo::class, $this->empresa]);

        try {
            $presignedUrl = $this->fileService->createPreviewUrl($this->resolveEmpresaId(), $key);

            return redirect($presignedUrl);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $this->storageFailure($e, 'Não foi possível visualizar o documento. Tente novamente.'));
        }
    }

    /**
     * Resolve tenant id from authenticated user or deny access.
     */
    private function resolveEmpresaId(): int
    {
        $empresaId = TenantContext::empresaId();
        abort_if(! $empresaId, 403, 'Nenhuma empresa associada ao usuário autenticado.');

        return (int) $empresaId;
    }

    private function denyLegacyKeyRoute(): void
    {
        abort_unless(
            (bool) env('ALLOW_LEGACY_FILE_KEY_ROUTES', false),
            403,
            'Rotas legadas por chave de arquivo estão bloqueadas até migração para autorização por documento.'
        );
    }

    private function storageFailure(\Throwable $exception, string $message): string
    {
        if ($exception instanceof AuthorizationException
            || $exception instanceof HttpExceptionInterface) {
            throw $exception;
        }
        Log::warning('ARQUIVO_OPERATION_FAILED', ['exception' => $exception::class]);

        return $message;
    }
}
