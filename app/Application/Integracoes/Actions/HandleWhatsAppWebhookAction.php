<?php

namespace App\Application\Integracoes\Actions;

use App\Models\EmpresaIntegracao;
use App\Models\PortalAccessNotification;
use Illuminate\Support\Facades\DB;

class HandleWhatsAppWebhookAction
{
    /** Returns true only when a known company's send is still being recorded. */
    public function execute(array $payload): bool
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account' || ! is_array($payload['entry'] ?? null)) {
            return false;
        }
        $retry = false;
        $companies = [];
        foreach ($payload['entry'] as $entry) {
            if (! is_array($entry) || ! is_array($entry['changes'] ?? null)) {
                continue;
            }
            foreach ($entry['changes'] as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages' || ! is_array($change['value'] ?? null)) {
                    continue;
                }
                $value = $change['value'];
                $phoneId = data_get($value, 'metadata.phone_number_id');
                if (! is_string($phoneId) || ! preg_match('/^[0-9]{1,64}$/D', $phoneId) || ! is_array($value['statuses'] ?? null)) {
                    continue;
                }
                if (! array_key_exists($phoneId, $companies)) {
                    $companies[$phoneId] = $this->companyForPhone($phoneId);
                }
                $empresaId = $companies[$phoneId];
                if (! $empresaId) {
                    continue;
                }
                foreach ($value['statuses'] as $status) {
                    if (is_array($status)) {
                        $retry = $this->applyStatus($empresaId, $status) || $retry;
                    }
                }
            }
        }

        return $retry;
    }

    private function companyForPhone(string $phoneId): ?int
    {
        // Existing connection credentials are encrypted, so an SQL JSON lookup
        // would be incorrect. Read Meta connections in bounded batches. A disabled
        // connection can still receive delivery receipts for earlier sends.
        $companies = [];
        foreach (EmpresaIntegracao::query()->where('tipo', 'whatsapp')->where('provedor', 'meta_whatsapp')
            ->select(['id', 'empresa_id', 'credentials_encrypted'])->lazyById(100) as $connection) {
            try {
                $configured = $connection->credentials()['phone_number_id'] ?? null;
            } catch (\Throwable) {
                continue;
            }
            if (is_string($configured) && hash_equals($configured, $phoneId)) {
                $companies[(int) $connection->empresa_id] = true;
            }
        }

        // Never guess a tenant if the same sender ID was configured in two companies.
        return count($companies) === 1 ? (int) array_key_first($companies) : null;
    }

    private function applyStatus(int $empresaId, array $event): bool
    {
        $id = $event['id'] ?? null;
        $status = $event['status'] ?? null;
        $timestamp = $event['timestamp'] ?? null;
        $rank = ['sent' => 1, 'failed' => 2, 'delivered' => 3, 'read' => 4];
        if (! is_string($id) || ! str_starts_with($id, 'wamid.') || strlen($id) > 255
            || ! is_string($status) || ! isset($rank[$status])
            || (! is_string($timestamp) && ! is_int($timestamp)) || ! preg_match('/^[0-9]{1,10}$/D', (string) $timestamp) || (int) $timestamp <= 0) {
            return false;
        }

        return DB::transaction(function () use ($empresaId, $id, $status, $timestamp, $event, $rank): bool {
            $rows = PortalAccessNotification::query()->where('empresa_id', $empresaId)
                ->where('provider_message_id', $id)->lockForUpdate()->limit(2)->get();
            if ($rows->isEmpty()) {
                // A status can precede the response that records its wamid. Ask
                // Meta to retry instead of acknowledging and losing that event.
                return PortalAccessNotification::query()->where('empresa_id', $empresaId)->where('status', 'sending')
                    ->whereNull('provider_message_id')->where('attempted_at', '>=', now()->subMinutes(2))->exists();
            }
            if ($rows->count() !== 1) {
                return false;
            }
            $row = $rows->first();
            // MySQL's default text collation can compare opaque wamids without
            // case sensitivity. Require an exact identifier before changing data.
            if ($row->provider_message_id !== $id) {
                return false;
            }
            $currentRank = $rank[$row->whatsapp_delivery_status] ?? 0;
            if ($rank[$status] <= $currentRank) {
                return false;
            }
            if ($status === 'failed' && $row->whatsapp_status_timestamp !== null && (int) $timestamp < $row->whatsapp_status_timestamp) {
                return false;
            }
            $code = data_get($event, 'errors.0.code');
            $failureCode = (is_int($code) || is_string($code)) && preg_match('/^[0-9]{1,32}$/D', (string) $code) ? (string) $code : null;
            $row->forceFill([
                'whatsapp_delivery_status' => $status, 'whatsapp_status_timestamp' => (int) $timestamp,
                'whatsapp_failure_code' => $status === 'failed' ? $failureCode : null,
            ])->save();

            return false;
        });
    }
}
