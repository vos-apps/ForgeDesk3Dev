<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Lets one person's Claude read ForgeDesk through /mcp, with that person's permissions.
 *
 * Kept apart from Sanctum's tokens on purpose: those work on every /api route, including the ones that change
 * data, and expire with SANCTUM_EXPIRATION (8 hours in production). Only a hash is stored, and changing the
 * person's password deletes their tokens (see User::booted()).
 */
class McpToken extends Model
{
    public const PREFIX = 'fdmcp_';

    protected $fillable = ['user_id', 'name', 'token_hash', 'last_used_at', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected $casts = ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: self, 1: string} the token and its plain text, which can't be read again */
    public static function issue(User $user, string $name, int $days): array
    {
        $plain = self::PREFIX.Str::random(48);

        return [self::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays($days),
        ]), $plain];
    }

    public static function findValid(?string $plain): ?self
    {
        if (! $plain || ! str_starts_with($plain, self::PREFIX)) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $plain))->where('expires_at', '>', now())->first();
    }
}
