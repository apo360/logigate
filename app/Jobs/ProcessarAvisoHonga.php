<?php

namespace App\Jobs;

use App\Application\Honga\TratarAvisoHonga;
use App\Models\HongaWebhook;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessarAvisoHonga implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public int $backoff = 60;

    public function __construct(public int $deliveryId) {}

    public function handle(TratarAvisoHonga $handler): void
    {
        try {
            DB::transaction(function () use ($handler) {
                $delivery = HongaWebhook::lockForUpdate()->findOrFail($this->deliveryId);
                if ($delivery->processed_at) {
                    return;
                }
                $handler->execute($delivery);
                $delivery->update(['processed_at' => now()]);
            }, 3);
        } catch (\Throwable $error) {
            HongaWebhook::whereKey($this->deliveryId)->increment('attempts');
            Log::warning('Falha ao processar aviso Honga Yetu.', ['aviso_id' => $this->deliveryId]);
            throw $error;
        }
    }
}
