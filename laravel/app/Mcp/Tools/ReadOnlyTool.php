<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Support\Pricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Base for every connector tool: checks the permission, blocks writes in the database, hides prices from people
 * who can't see them, and logs the call. A tool only says which permission it needs and how to read its answer.
 */
abstract class ReadOnlyTool extends Tool
{
    /** The permission the matching ForgeDesk page needs. */
    abstract protected function permission(): string;

    /** @return array<string, mixed> validation rules for the arguments */
    abstract protected function rules(): array;

    /**
     * Name each field returned: whole models carry computed fields that query once per row.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>|string the answer, or a message saying why there isn't one
     */
    abstract protected function read(array $args, User $user): array|string;

    /** Tells Claude the tool changes nothing. Set here because PHP attributes aren't inherited. */
    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'openWorldHint' => false] + parent::annotations();
    }

    /** A tool the person can't use is neither listed nor callable. */
    public function shouldRegister(Request $request): bool
    {
        return (bool) $request->user()?->hasPermission($this->permission());
    }

    public function handle(Request $request): Response
    {
        $args = $request->validate($this->rules());
        $user = $request->user();

        Log::channel('mcp')->info($this->name(), ['user_id' => $user->id, 'args' => $args]);

        $result = $this->readOnly(fn () => $this->read($args, $user));

        if (is_string($result)) {
            return Response::error($result);
        }

        return Response::json(Pricing::visible($user) ? $result : self::withoutPrices($result));
    }

    /** Postgres itself refuses any write made inside, whatever the code does. */
    protected function readOnly(\Closure $read): mixed
    {
        return DB::transaction(function () use ($read) {
            // SQLite (tests) has no such mode, and Postgres only takes it before the first query of a transaction.
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION READ ONLY');
            }

            return $read();
        });
    }

    /** Pricing::redact() only looks at object keys, so go through JSON as the RedactPricing middleware does. */
    private static function withoutPrices(array $result): mixed
    {
        return Pricing::redact(json_decode(json_encode($result)));
    }
}
