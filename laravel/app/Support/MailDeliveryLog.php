<?php

namespace App\Support;

use App\Models\InventoryTransaction;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Counts emails for the status page. One delivery is one recipient (to, cc or bcc) of a message the mail server
 * accepted, which doesn't mean it reached the inbox.
 */
class MailDeliveryLog
{
    /** The email has already gone out, so a counting problem is reported and never fails the sender. */
    public static function record(MessageSent $event): void
    {
        try {
            DB::table('mail_deliveries')->insert([
                'recipients' => count($event->sent->getEnvelope()->getRecipients()),
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array{today: int, last_7_days: int, last_30_days: int, total: int, since: ?string} */
    public static function counts(): array
    {
        $since = fn (?Carbon $from) => (int) DB::table('mail_deliveries')
            ->when($from, fn ($q) => $q->where('sent_at', '>=', $from))->sum('recipients');
        $first = DB::table('mail_deliveries')->min('sent_at');

        return [
            'today' => $since(InventoryTransaction::shopPeriodStart('day')),
            'last_7_days' => $since(now()->subDays(7)),
            'last_30_days' => $since(now()->subDays(30)),
            'total' => $since(null),
            'since' => $first ? Carbon::parse($first, 'UTC')->toIso8601String() : null,
        ];
    }
}
