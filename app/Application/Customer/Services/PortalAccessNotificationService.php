<?php

namespace App\Application\Customer\Services;

use App\Jobs\SendPortalAccessWhatsApp;
use App\Models\ClientePortal;
use App\Models\PortalAccessNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortalAccessNotificationService
{
    public function __construct(private readonly PortalAccessLinkService $links) {}

    public function record(ClientePortal $portal, string $operation): PortalAccessNotification
    {
        PortalAccessNotification::query()->where('cliente_portal_id', $portal->id)->whereNull('consumed_at')->update(['status' => 'superseded']);
        $notification = new PortalAccessNotification([
            'id' => (string) Str::uuid(), 'empresa_id' => $portal->empresa_id, 'customer_id' => $portal->customer_id,
            'cliente_portal_id' => $portal->id, 'operation' => $operation, 'credential_version' => $this->links->version($portal),
            'expires_at' => now()->addMinutes(max(1, (int) config('portal-access.expire_minutes', 60)))->startOfSecond(),
            'recipient' => PortalWhatsAppService::phone($portal->customer?->Telephone), 'attempt' => 1,
        ]);
        $notification->token_hash = hash('sha256', $this->links->token($notification));
        $notification->status = $notification->recipient ? 'queued' : 'missing_number';
        $notification->save();
        $id = $notification->id;
        if ($notification->status === 'queued') {
            DB::afterCommit(fn () => $this->enqueue($id, 1));
        }

        return $notification;
    }

    public function retry(PortalAccessNotification $notification): PortalAccessNotification
    {
        return DB::transaction(function () use ($notification): PortalAccessNotification {
            $row = PortalAccessNotification::query()->whereKey($notification->id)->lockForUpdate()->firstOrFail();
            $portal = $this->links->portal($row);
            if (! $portal || $row->consumed_at || $row->status === 'superseded') {
                throw new \RuntimeException('Este link já não está disponível.');
            }
            if (in_array($row->status, ['queued', 'sending', 'accepted', 'unknown'], true)) {
                return $row;
            }
            $row->recipient = PortalWhatsAppService::phone($portal->customer?->Telephone);
            $row->status = $row->recipient ? 'queued' : 'missing_number';
            $row->failure_code = null;
            $row->attempt++;
            if ($row->expires_at->isPast()) {
                $row->expires_at = now()->addMinutes(max(1, (int) config('portal-access.expire_minutes', 60)))->startOfSecond();
                $row->token_hash = hash('sha256', $this->links->token($row));
            }
            $row->save();
            if ($row->status === 'queued') {
                DB::afterCommit(fn () => $this->enqueue($row->id, $row->attempt));
            }

            return $row;
        });
    }

    private function enqueue(string $id, int $attempt): void
    {
        try {
            $connection = (string) config('portal-access.queue_connection', 'database');
            if (in_array(config('queue.connections.'.$connection.'.driver'), [null, 'sync', 'null'], true)) {
                throw new \RuntimeException('Fila assíncrona necessária.');
            }
            SendPortalAccessWhatsApp::dispatch($id, $attempt)->onConnection($connection)
                ->onQueue(config('portal-access.queue', 'portal-notifications'))->afterCommit();
        } catch (\Throwable) {
            // A committed credential operation must remain successful even if dispatch fails.
            PortalAccessNotification::query()->whereKey($id)->where('attempt', $attempt)->where('status', 'queued')
                ->update(['status' => 'failed', 'failure_code' => 'queue']);
        }
    }
}
