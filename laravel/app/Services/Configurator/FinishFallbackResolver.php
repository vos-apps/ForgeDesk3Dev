<?php

namespace App\Services\Configurator;

use App\Models\ConfiguratorMillPart;
use App\Models\Product;

/**
 * Central finish-substitution policy for the configurator: when the exact
 * requested finish isn't stocked for a part number, this defines which
 * finish to try next, in priority order.
 *
 * Anodized colors (BL/DB/C2) fall back to each other before mill (0R). Any
 * other finish code (a custom paint spec like E2550, or 0R itself) only
 * ever falls back to 0R — a custom color must never be silently swapped
 * for a stocked anodized color.
 *
 * Parts tagged "always mill finish" (ConfiguratorMillPart) use 0R whatever the opening's finish.
 */
class FinishFallbackResolver
{
    private const CHAINS = [
        'BL' => ['BL', 'DB', 'C2', '0R'],
        'DB' => ['DB', 'BL', 'C2', '0R'],
        'C2' => ['C2', 'BL', '0R'],
    ];

    /** @var array<string, int>|null tagged part numbers, as keys */
    private ?array $millParts = null;

    private function isMillPart(string $partNumber): bool
    {
        $this->millParts ??= ConfiguratorMillPart::pluck('part_number')->flip()->all();

        return isset($this->millParts[$partNumber]);
    }

    /** Whether the resolved product is a stand-in for the finish asked for, rather than the right one. */
    public function isSubstitute(Product $product, string $finish): bool
    {
        $right = $this->isMillPart((string) $product->part_number) ? '0R' : strtoupper($finish);

        // Stock with no finish at all has none to fall short of.
        return (string) $product->finish !== '' && $product->finish !== $right;
    }

    /**
     * @return array<int, string> finish codes to try, in priority order
     */
    public function chainFor(string $finish): array
    {
        $finish = strtoupper($finish);

        return self::CHAINS[$finish] ?? [$finish, '0R'];
    }

    /**
     * Find the best-available Product for a part number given the desired
     * finish, walking the fallback chain. Returns null if the part number
     * doesn't exist in any finish along the chain.
     */
    public function resolve(string $partNumber, string $finish): ?Product
    {
        $chain = $this->chainFor($finish);
        if ($this->isMillPart($partNumber)) {
            $chain = array_unique(['0R', ...$chain]);
        }
        foreach ($chain as $candidate) {
            $product = Product::where('part_number', $partNumber)->where('finish', $candidate)->first();
            if ($product) {
                return $product;
            }
        }

        // Finish-less stock (e.g. a strike or cover plate with no color) has a NULL/blank
        // finish, which no chain entry matches — without this the part silently vanishes.
        return Product::where('part_number', $partNumber)
            ->where(fn ($q) => $q->whereNull('finish')->orWhere('finish', ''))
            ->first();
    }
}
