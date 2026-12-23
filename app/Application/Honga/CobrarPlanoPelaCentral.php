<?php

namespace App\Application\Honga;

use App\Actions\Subscriptions\ActivateSubscriptionAction;
use App\Application\Billing\DTOs\PaymentViewData;
use App\Application\Billing\UseCases\BuildPaymentViewData;
use App\Application\Billing\UseCases\ReservePayment;
use App\Domains\Billing\Enums\PaymentMethod;
use App\Infrastructure\Honga\HongaProjectClient;
use App\Models\Empresa;
use App\Models\HongaOperation;
use App\Models\PagamentoOnline;
use App\Models\Subscricao;
use App\Models\User;
use App\Services\BillingAccess;
use App\Services\SubscriptionQuote;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CobrarPlanoPelaCentral
{
    public function __construct(private HongaProjectClient $central) {}

    public function execute(Subscricao $sub, User $user, PaymentMethod $method, ?string $phone): PaymentViewData
    {
        app(BillingAccess::class)->authorize((int) $sub->empresa_id, $user->id);

        return Cache::lock('honga-checkout-'.$sub->id, 90)->block(5, function () use ($sub, $user, $method, $phone) {
            $op = DB::transaction(function () use ($sub, $user, $method, $phone) {
                Empresa::whereKey($sub->empresa_id)->lockForUpdate()->firstOrFail();
                $existing = HongaOperation::where('purpose', 'cobranca')->where('subject_id', $sub->id)->first();
                if ($existing) {
                    return $existing;
                }
                [$payment, $created] = app(ReservePayment::class)->execute($sub, $method, $phone);
                if (! $created && $payment->provider !== 'honga_yetu') {
                    throw new \InvalidArgumentException('Já existe um pagamento em curso para este plano.');
                }
                $payment->update(['provider' => 'honga_yetu']);
                $quote = app(SubscriptionQuote::class)->forSubscription($sub->fresh());
                $empresa = $sub->empresa;

                return HongaOperation::create(['purpose' => 'cobranca', 'subject_id' => $sub->id,
                    'empresa_id' => $sub->empresa_id, 'request_key' => (string) Str::uuid(), 'remote_id' => (string) $payment->id,
                    'payload' => ['servico' => ['ident' => 'aduaneiro_plano_iva_'.(int) round($quote['vat_rate'] * 10000), 'nome' => 'Plano Aduaneiro', 'taxa' => round($quote['vat_rate'] * 100, 2)],
                        'cliente' => ['referencia' => 'empresa:'.$empresa->id, 'nome' => $empresa->Empresa, 'nif' => $empresa->NIF,
                            'email' => $empresa->Email ?: $user->email, 'endereco' => mb_substr((string) $empresa->Endereco_completo, 0, 255), 'tipo' => 0],
                        'linhas' => [['descricao' => mb_substr($quote['plan_name'].' — '.$quote['cycle'], 0, 255), 'preco' => $quote['total'], 'quantidade' => 1]],
                        'metadata' => ['subscricao_id' => $sub->id, 'empresa_id' => $sub->empresa_id], 'dias_vencimento' => 7],
                ]);
            });
            $payment = PagamentoOnline::where('empresa_id', $sub->empresa_id)->findOrFail($op->remote_id);
            if ($payment->status === 'paid') {
                return app(BuildPaymentViewData::class)->fromSubscription($sub->fresh(), $payment);
            }
            if (! $payment->honga_factura_id) {
                $invoice = $this->central->send('billing', 'POST', 'facturas', $op->payload, ['Idempotency-Key' => $op->request_key])['factura'] ?? [];
                if (empty($invoice['id'])) {
                    throw new \RuntimeException('A central não devolveu a proforma.');
                }
                $this->assertInvoice($payment, $invoice, false);
                // Persist before starting a charge: a payment notice may arrive immediately.
                $payment->update(['honga_factura_id' => $invoice['id']]);
            }
            $this->reconcile($payment);
            $payment->refresh();
            if ($payment->status === 'paid') {
                return app(BuildPaymentViewData::class)->fromSubscription($sub->fresh(), $payment);
            }
            if ($payment->status === 'failed') {
                throw new \InvalidArgumentException('A proforma foi anulada. Cancela a subscrição pendente e escolhe novamente o plano.');
            }
            $charge = $this->central->send('billing', 'POST', 'facturas/'.$payment->honga_factura_id.'/cobranca', [
                'metodo_pagamento' => strtolower($method->value), 'telefone_pagamento' => $phone,
                'external_user_id' => $user->honga_user_id, 'trocar_metodo' => true,
            ])['cobranca'] ?? [];
            if (empty($charge['uuid']) || ! is_numeric($charge['valor'] ?? null)
                || (int) round($charge['valor'] * 100) !== (int) round($payment->amount * 100)) {
                throw new \RuntimeException('Cobrança não corresponde à proforma.');
            }
            DB::transaction(function () use ($payment, $charge, $method, $phone) {
                $locked = PagamentoOnline::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'paid') {
                    return;
                }
                $locked->update(['method' => $method->value, 'phone' => $phone, 'status' => 'pending',
                    'reference_entity' => $charge['numero_entidade'] ?? null, 'reference_number' => $charge['numero_referencia'] ?? null,
                    'reference_due_date' => $charge['data_limite'] ?? null, 'raw_response' => ['cobranca' => $charge]]);
            });

            return app(BuildPaymentViewData::class)->fromSubscription($sub->fresh(), $payment->fresh(), data_get($charge, 'apresentacao.instrucao'));
        });
    }

    public function reconcile(PagamentoOnline $payment): void
    {
        if (! $payment->honga_factura_id || $payment->status === 'paid') {
            return;
        }
        $invoice = $this->central->send('billing', 'GET', 'facturas/'.$payment->honga_factura_id)['factura'] ?? [];
        $this->assertInvoice($payment, $invoice);
        $chargeExpired = false;
        if ((int) ($invoice['estado'] ?? -1) === 0 && $payment->provider === 'honga_yetu') {
            $charge = $this->central->send('billing', 'GET', 'facturas/'.$payment->honga_factura_id.'/cobranca')['cobranca'] ?? null;
            $chargeExpired = $charge
                ? in_array($charge['estado'] ?? '', ['expirado', 'cancelado', 'erro'], true)
                : (bool) data_get($payment->raw_response, 'cobranca.uuid');
        }

        DB::transaction(function () use ($payment, $invoice, $chargeExpired) {
            Empresa::whereKey($payment->empresa_id)->lockForUpdate()->firstOrFail();
            $locked = PagamentoOnline::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'paid') {
                return;
            }
            $sub = Subscricao::withoutGlobalScopes()->whereNull('deleted_at')->whereKey($locked->subscription_id)
                ->where('empresa_id', $locked->empresa_id)->lockForUpdate()->firstOrFail();
            if ((int) ($invoice['estado'] ?? -1) === 1 && ! empty($invoice['recibo_id'])) {
                $locked->update(['status' => 'paid', 'paid_at' => now()]);
                app(ActivateSubscriptionAction::class)->execute($sub);
            } elseif ((int) ($invoice['estado'] ?? -1) === 2) {
                $locked->update(['status' => 'failed', 'failed_at' => now()]);
            } elseif ($chargeExpired) {
                $locked->update(['status' => 'expired']);
            }
        }, 3);
    }

    private function assertInvoice(PagamentoOnline $payment, array $invoice, bool $matchId = true): void
    {
        if (($matchId && (int) ($invoice['id'] ?? 0) !== (int) $payment->honga_factura_id)
            || ! is_numeric($invoice['total'] ?? null) || (int) round($invoice['total'] * 100) !== (int) round($payment->amount * 100)
            || strtoupper($payment->currency) !== 'AOA') {
            throw new \RuntimeException('Factura não corresponde à cobrança local.');
        }
    }
}
