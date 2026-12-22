<?php

namespace App\Application\Honga;

use App\Infrastructure\Honga\HongaProjectClient;
use App\Infrastructure\Honga\HongaRequestException;
use App\Models\Empresa;
use App\Models\EmpresaIntegracao;
use App\Models\HongaOperation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LigarEmpresaAoLogigate
{
    public function __construct(private HongaProjectClient $central) {}

    public function execute(Empresa $empresa, User $user, array $details = [], bool $renew = false): EmpresaIntegracao
    {
        abort_unless($user->honga_user_id && ! $user->honga_disabled_at && $user->empresas()->whereKey($empresa->id)->exists(), 403);

        return Cache::lock('honga-company-'.$empresa->id, 90)->block(5, function () use ($empresa, $user, $details, $renew) {
            $integration = DB::transaction(function () use ($empresa, $user) {
                Empresa::whereKey($empresa->id)->lockForUpdate()->firstOrFail();

                return EmpresaIntegracao::firstOrCreate(['empresa_id' => $empresa->id, 'tipo' => 'facturacao', 'provedor' => 'hongayetu_facturacao'],
                    ['estado' => 'em_configuracao', 'config' => [], 'created_by' => $user->id]);
            });
            if ($integration->credentials() && $integration->estado->value === 'activo') {
                return $integration;
            }
            if ($pedido = data_get($integration->config, 'ligacao_pedido')) {
                $integration = $this->verificar($integration);
                if (! $renew || ! in_array(data_get($integration->config, 'ligacao_estado'), ['recusada', 'expirada'], true)) {
                    return $integration;
                }
                $operation = HongaOperation::where('purpose', 'empresa')->where('subject_id', $empresa->id)->firstOrFail();
                $operation->update(['request_key' => (string) Str::uuid()]);

                return $this->pedir($integration, $operation, $user);
            }
            $operation = HongaOperation::firstOrCreate(['purpose' => 'empresa', 'subject_id' => $empresa->id], [
                'empresa_id' => $empresa->id, 'request_key' => (string) Str::uuid(),
                'payload' => array_merge($details, ['tipo' => 'empresa', 'referencia' => 'aduaneiro:empresa:'.$empresa->id,
                    'honga_user_id' => $user->honga_user_id, 'nif' => $empresa->NIF, 'nome' => $empresa->Empresa,
                    'localizacao' => $empresa->Endereco_completo, 'email' => $empresa->Email ?: $user->email,
                    'telefone' => $details['telefone'] ?? $empresa->Contacto_movel]),
            ]);
            try {
                $result = $this->central->send('services', 'POST', 'empresas', $operation->payload, ['Idempotency-Key' => $operation->request_key]);

                return $this->activar($integration, $result['data'] ?? []);
            } catch (HongaRequestException $error) {
                if ($error->status === 422) {
                    $operation->delete();
                }
                if ($error->status !== 409 || ($error->response['codigo_erro'] ?? $error->response['codigo'] ?? null) !== 'NIF_JA_EXISTE') {
                    throw $error;
                }

                return $this->pedir($integration, $operation, $user);
            }
        });
    }

    private function pedir(EmpresaIntegracao $integration, HongaOperation $operation, User $user): EmpresaIntegracao
    {
        $payload = array_intersect_key($operation->payload, array_flip(['nif', 'referencia']));
        $payload['honga_user_id'] = $user->honga_user_id;
        $result = $this->central->send('services', 'POST', 'pedidos-de-ligacao', $payload, ['Idempotency-Key' => $operation->request_key.'-ligacao']);
        $pedido = $result['pedido'] ?? [];
        if (empty($pedido['id'])) {
            throw new \RuntimeException('A central não devolveu o pedido de ligação.');
        }
        $integration->update(['config' => array_merge($integration->config ?? [], ['ligacao_pedido' => $pedido['id'], 'ligacao_estado' => $pedido['estado']])]);

        return $this->verificar($integration);
    }

    public function verificar(EmpresaIntegracao $integration): EmpresaIntegracao
    {
        $id = data_get($integration->config, 'ligacao_pedido');
        if (! $id) {
            return $integration;
        }
        $pedido = $this->central->send('services', 'GET', 'pedidos-de-ligacao/'.rawurlencode($id))['pedido'] ?? [];
        if (($pedido['id'] ?? null) !== $id) {
            throw new \RuntimeException('Pedido de ligação inválido.');
        }
        if (($pedido['estado'] ?? null) === 'activa') {
            $remote = $this->central->send('services', 'POST', 'pedidos-de-ligacao/'.rawurlencode($id).'/token')['data'] ?? [];
            if (($remote['pedido'] ?? null) !== $id) {
                throw new \RuntimeException('Token de outro pedido.');
            }

            return $this->activar($integration, $remote);
        }
        $integration->update(['config' => array_merge($integration->config ?? [], ['ligacao_estado' => $pedido['estado'] ?? 'pendente']),
            'estado' => in_array($pedido['estado'] ?? '', ['recusada', 'expirada']) ? 'inactivo' : 'em_configuracao', 'ultimo_erro' => $pedido['motivo'] ?? null]);

        return $integration;
    }

    public function activar(EmpresaIntegracao $integration, array $remote): EmpresaIntegracao
    {
        if (empty($remote['token']) || empty($remote['empresa_id']) || empty($remote['estabelecimento_id'])) {
            throw new \RuntimeException('Credenciais incompletas da empresa.');
        }
        $integration->setCredentials(['api_token' => $remote['token']]);
        $integration->fill(['config' => array_merge($integration->config ?? [], [
            'ligacao_estado' => 'activa', 'estabelecimento_id' => $remote['estabelecimento_id'],
            'estabelecimento_id_padrao' => $remote['estabelecimento_id'], 'empresa_remota_id' => $remote['empresa_id'],
            'remote_empresa_id' => $remote['empresa_id'], 'remote_empresa_nome' => $remote['empresa']['nome'] ?? null,
            'remote_empresa_nif' => $remote['empresa']['nif'] ?? $integration->empresa->NIF,
        ]), 'estado' => 'activo', 'ultimo_teste_em' => now(), 'ultimo_teste_status' => 'sucesso', 'ultimo_erro' => null])->save();

        return $integration;
    }
}
