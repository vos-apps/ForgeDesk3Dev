<?php

namespace App\Jobs;

use App\Models\ShipmentRequest;
use App\Services\Shipping\ShipmentRequestNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The "awaiting approval" email, held for a quiet period. Sent only if the request is still pending and
 * no later change (a second drag, a revised date) replaced this one's token; that change holds its own.
 */
class SendShipmentRequestNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(
        public readonly int $requestId,
        public readonly string $token,
    ) {}

    public function handle(ShipmentRequestNotifier $notifier): void
    {
        $r = ShipmentRequest::find($this->requestId);
        if (! $r || $r->status !== 'pending' || $r->mail_token !== $this->token) {
            return;
        }
        $notifier->sendRequested($r);
    }
}
