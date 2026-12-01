<?php

namespace App\Services;

use App\Application\Processo\Actions\EmitirNotaDespesaProcessoAction;
use App\Models\Processo;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;

class ReportService
{
    public function renderProcessReport(int $processoId, int $userId): string
    {
        $user = Auth::user();
        abort_unless($user && (int) $user->id === $userId, 403);
        $processo = Processo::query()->where('empresa_id', TenantContext::empresaId())->findOrFail($processoId);

        return app(EmitirNotaDespesaProcessoAction::class)->execute($user, $processo)['path'];
    }

}
