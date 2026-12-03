<?php

namespace App\Jobs;

use App\Models\CardAttempt;
use App\Services\PayphoneGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** PayPhone no respondio al confirmar: se insiste dentro de los 5 minutos antes de que revierta el cobro. */
class ConfirmCardAttempt implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [5, 15, 30, 60, 90];

    public function __construct(public int $attemptId) {}

    public function handle(PayphoneGateway $gateway): void
    {
        $gateway->confirm(CardAttempt::findOrFail($this->attemptId));
    }
}
