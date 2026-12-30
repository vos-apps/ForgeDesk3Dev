<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The status page counts email deliveries, one per recipient (dev item #88). */
class MailDeliveryCountTest extends TestCase
{
    use RefreshDatabase;

    private function send(): void
    {
        Mail::raw('Hi', fn ($m) => $m->to('a@example.com')->cc('b@example.com')->bcc('c@example.com')->subject('Hi'));
    }

    public function test_counts_every_recipient_by_period(): void
    {
        Carbon::setTestNow('2026-12-30 17:00:00'); // noon in New York
        // 04:59 UTC is still the day before in the shop.
        foreach (['2026-12-30 04:59:00' => 2, '2026-12-10 12:00:00' => 5, '2026-10-01 12:00:00' => 7] as $at => $recipients) {
            DB::table('mail_deliveries')->insert(['recipients' => $recipients, 'sent_at' => $at]);
        }
        $this->send();

        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))->getJson('/api/v1/status')->assertOk()
            ->assertJsonPath('email.today', 3)->assertJsonPath('email.last_7_days', 5)
            ->assertJsonPath('email.last_30_days', 10)->assertJsonPath('email.total', 17)
            ->assertJsonPath('email.since', '2026-10-01T12:00:00+00:00');
    }

    public function test_a_counting_failure_does_not_stop_the_email(): void
    {
        Schema::drop('mail_deliveries');
        $this->send();

        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
    }
}
