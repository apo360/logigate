<?php

namespace App\Console\Commands;

use App\Jobs\ProcessarAvisoHonga;
use App\Models\HongaWebhook;
use Illuminate\Console\Command;

class ProcessarAvisosHonga extends Command
{
    protected $signature = 'honga:processar-avisos';
    protected $description = 'Volta a processar os avisos Honga Yetu ainda pendentes.';

    public function handle(): int
    {
        $failed = false;
        HongaWebhook::whereNull('processed_at')->where('attempts', '<', 10)->orderBy('id')->limit(100)->get()
            ->each(function ($delivery) use (&$failed) {
                try { ProcessarAvisoHonga::dispatchSync($delivery->id); }
                catch (\Throwable) { $failed = true; $this->error('Aviso pendente: '.$delivery->id); }
            });

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
