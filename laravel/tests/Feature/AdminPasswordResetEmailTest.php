<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Admin > People: email a user the link to choose their own new password. */
class AdminPasswordResetEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_an_admin_can_send_a_user_the_reset_email(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $user = User::factory()->create(['role' => 'office_staff', 'is_active' => true, 'email' => 'pat@example.com']);

        $this->postJson("/api/v1/users/{$user->id}/send-reset-email")->assertOk()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'pat@example.com'));

        Notification::assertSentTo($user, PasswordResetNotification::class);
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', 'pat@example.com')->count());

        // Sending again replaces the earlier link rather than adding a second one.
        $this->postJson("/api/v1/users/{$user->id}/send-reset-email")->assertOk();
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', 'pat@example.com')->count());
    }

    public function test_inactive_users_and_non_admins_on_admin_accounts_are_refused(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $inactive = User::factory()->create(['role' => 'office_staff', 'is_active' => false]);
        $this->postJson("/api/v1/users/{$inactive->id}/send-reset-email")->assertStatus(422);

        $staff = User::factory()->create(['role' => 'office_staff', 'is_active' => true]);
        Sanctum::actingAs($staff, ['*']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->postJson("/api/v1/users/{$admin->id}/send-reset-email")->assertForbidden();

        Notification::assertNothingSent();
    }

    public function test_forgot_password_still_sends_its_link(): void
    {
        $user = User::factory()->create(['is_active' => true, 'email' => 'sam@example.com']);

        $this->postJson('/api/password/forgot', ['email' => 'sam@example.com'])->assertOk();

        Notification::assertSentTo($user, PasswordResetNotification::class);
    }
}
