<?php

namespace App\Support;

use App\Models\User;

/** The menu as one user should see it: only what they can use, with no empty sections or stray headings. */
class Navigation
{
    /** @return list<array> sections from a navigation config file; nothing for a signed-out visitor */
    public static function for(?User $user, array $config): array
    {
        if (! $user) {
            return [];
        }
        $access = new PageAccess($user);
        $usable = fn (array $link) => (empty($link['admin_only']) || $user->isAdmin()) && $access->allows($link['href']);

        $sections = [];
        foreach ($config as $section) {
            if (! empty($section['admin_only']) && ! $user->isAdmin()) {
                continue;
            }
            if (empty($section['items'])) {
                if ($usable($section)) {
                    $sections[] = $section;
                }

                continue;
            }
            $items = self::tidy(array_filter($section['items'], fn ($i) => isset($i['href']) ? $usable($i) : true));
            if ($items !== []) {
                $sections[] = ['items' => $items] + $section;
            }
        }

        return $sections;
    }

    /** Drops headings with no link under them, and dividers with no link on both sides. */
    private static function tidy(array $items): array
    {
        $out = [];
        $pending = [];
        foreach ($items as $item) {
            if (isset($item['header'])) {
                $pending = array_values(array_filter($pending, fn ($p) => ! isset($p['header'])));
                $pending[] = $item;
            } elseif (! empty($item['divider'])) {
                $pending = [$item];
            } else {
                if ($out === []) {
                    $pending = array_values(array_filter($pending, fn ($p) => empty($p['divider'])));
                }
                array_push($out, ...$pending, ...[$item]);
                $pending = [];
            }
        }

        return $out;
    }
}
