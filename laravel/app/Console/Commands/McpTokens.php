<?php

namespace App\Console\Commands;

use App\Models\McpToken;
use App\Models\User;
use Illuminate\Console\Command;

/** Issues, lists and revokes the tokens Claude uses to read ForgeDesk (docs/mcp-connector.md). */
class McpTokens extends Command
{
    protected $signature = 'mcp:tokens
        {email? : Issue a token to this user. Without it, lists the existing tokens}
        {--name=Claude : A label, such as the computer it is for}
        {--days=365 : How long it works}
        {--revoke= : Delete the token with this ID}';

    protected $description = 'Issue, list or revoke read-only Claude connector tokens';

    public function handle(): int
    {
        if ($id = $this->option('revoke')) {
            if (! McpToken::whereKey($id)->delete()) {
                $this->error("No token has the ID {$id}.");

                return self::FAILURE;
            }
            $this->info("Token {$id} revoked.");

            return self::SUCCESS;
        }

        if (! $email = $this->argument('email')) {
            $this->table(['ID', 'User', 'Name', 'Last used', 'Expires'], McpToken::with('user')->orderBy('id')->get()->map(fn ($t) => [
                $t->id, $t->user?->email ?? '(deleted user)', $t->name, $t->last_used_at?->toDateTimeString() ?? 'never', $t->expires_at->toDateString(),
            ])->all());

            return self::SUCCESS;
        }

        $user = User::where('email', $email)->first();
        if (! $user || ! $user->is_active || $user->is_disabled) {
            $this->error("No active user has the email {$email}.");

            return self::FAILURE;
        }
        $days = (int) $this->option('days');
        if ($days < 1 || $days > 730) {
            $this->error('--days must be between 1 and 730.');

            return self::FAILURE;
        }

        [$token, $plain] = McpToken::issue($user, (string) $this->option('name'), $days);
        $this->info("Token {$token->id} for {$user->email} ({$user->role}), works until {$token->expires_at->toDateString()}. It won't be shown again:");
        $this->line($plain);

        return self::SUCCESS;
    }
}
