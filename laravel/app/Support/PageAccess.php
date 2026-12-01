<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/** Answers "can this user use that page?" from config/pages.php. Reads the user's permissions once. */
class PageAccess
{
    /** @var array<string, int> */
    private array $held;

    public function __construct(private User $user)
    {
        $this->held = array_flip($user->roleModel?->permissions()->pluck('name')->all() ?? []);
    }

    /** The rule for a path or menu href, or null if there is none. */
    public static function rule(string $href): array|string|null
    {
        [$path, $tab] = array_pad(explode('#', $href, 2), 2, null);
        $path = trim(Str::before($path, '?'), '/') ?: '/';
        $rules = config('pages.rules');

        if ($tab !== null && isset($rules["{$path}#{$tab}"])) {
            return $rules["{$path}#{$tab}"];
        }
        if (isset($rules[$path])) {
            return $rules[$path];
        }
        foreach ($rules as $pattern => $rule) {
            if (str_contains($pattern, '*') && Str::is($pattern, $path)) {
                return $rule;
            }
        }

        return null;
    }

    public function allows(string $href): bool
    {
        $rule = self::rule($href);
        if ($rule === null || $rule === 'signed-in' || $this->user->isAdmin()) {
            return true;
        }
        if ($rule === 'admin') {
            return false;
        }
        $has = fn (string $permission) => isset($this->held[$permission]);

        return isset($rule['any'])
            ? collect($rule['any'])->contains($has)
            : collect($rule['all'])->every($has) && $this->allowsReport($href);
    }

    /** reports/{key}: a report can ask for more than reports.view. */
    private function allowsReport(string $href): bool
    {
        if (! preg_match('#^/?reports/([A-Za-z0-9]+)#', $href, $m)) {
            return true;
        }
        $needs = collect(config('reports.reports'))->firstWhere('key', $m[1])['permission'] ?? null;

        return $needs === null || isset($this->held[$needs]);
    }
}
