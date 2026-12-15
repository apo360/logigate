<?php

namespace App\Jobs;

use App\Application\Customer\Exceptions\PortalWhatsAppException;
use App\Application\Customer\Services\PortalAccessLinkService;
use App\Application\Customer\Services\PortalAccessOtpService;
use App\Application\Customer\Services\PortalWhatsAppService;
use App\Models\PortalAccessNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

class SendPortalAccessWhatsApp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    // No password, token, URL, recipient or credentials are serialized in the job.
    public function __construct(public string $notificationId, public int $attempt) {}

    public function handle(PortalAccessLinkService $links, PortalWhatsAppService $whatsapp): void
    {
        $row = DB::transaction(function () {
            $row = PortalAccessNotification::query()->whereKey($this->notificationId)->lockForUpdate()->first();
            if (! $row || $row->attempt !== $this->attempt || $row->status !== 'queued') {
                return null;
            }
            $row->forceFill(['status' => 'sending', 'attempted_at' => now()])->save();

            return $row;
        });
        if (! $row) {
            return;
        }
        $portal = $links->portal($row);
        if (! $portal) {
            $this->finish('superseded');

            return;
        }
        if ($row->consumed_at || $row->otp_verified_at) {
            // A retry can still be queued when the recipient verifies the previous code.
            // Cancel that send without revoking the password-setup authorization.
            $this->finish('cancelled');

            return;
        }
        if (! $row->expires_at->isFuture() || $row->otp_failures >= PortalAccessOtpService::MAX_FAILURES) {
            $this->finish('failed', 'expired');

            return;
        }
        if ($row->auth_method !== 'otp') {
            try {
                $url = $links->url($row);
            } catch (\Throwable) {
                $this->finish('failed', 'insecure_url');

                return;
            }
        }
        try {
            $messageId = $row->auth_method === 'otp'
                ? $whatsapp->send($row->empresa_id, (string) $row->recipient, 'access_otp', [app(PortalAccessOtpService::class)->code($row)])
                : $whatsapp->send($row->empresa_id, (string) $row->recipient, 'access_link', [(string) $portal->empresas?->Empresa, $portal->username, $url]);
            PortalAccessNotification::query()->whereKey($row->id)->where('attempt', $this->attempt)->where('status', 'sending')
                ->update(['status' => 'accepted', 'provider_message_id' => $messageId, 'accepted_at' => now(), 'failure_code' => null]);
        } catch (PortalWhatsAppException $exception) {
            $this->finish($exception->uncertain ? 'unknown' : 'failed', $exception->failureCode);
        } catch (\Throwable) {
            $this->finish('unknown', 'unconfirmed');
        }
    }

    public function failed(?\Throwable $exception): void
    {
        // A worker crash after POST cannot safely be retried as a new send.
        $this->finish('unknown', 'worker_interrupted');
    }

    private function finish(string $status, ?string $code = null): void
    {
        PortalAccessNotification::query()->whereKey($this->notificationId)->where('attempt', $this->attempt)->where('status', 'sending')
            ->update(['status' => $status, 'failure_code' => $code]);
    }
}
