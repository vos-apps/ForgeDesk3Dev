<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfiguratorHwlibItemBacker extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id', 'side', 'series', 'pn', 'description', 'qty', 'notes', 'sort_order', 'backer_id', 'manufacturer',
        'cuts_into', 'centered_on', 'hand',
    ];

    protected $casts = ['qty' => 'decimal:3', 'sort_order' => 'integer', 'cuts_into' => 'array'];

    /**
     * Replaces the backers a query selects. Editors that don't know about cuts don't send them, so a backer that
     * is still there keeps its own, for every duty.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  array<int, array>  $rows
     */
    public static function replace($query, array $rows): void
    {
        $key = fn ($r) => implode('|', [$r['side'], $r['manufacturer'] ?? 'Tubelite', $r['backer_id'] ?? '', $r['pn'] ?? '', $r['hand'] ?? '']);
        $cuts = (clone $query)->whereNotNull('cuts_into')->get()->keyBy($key);
        $query->delete();
        foreach ($rows as $row) {
            static::create($row + ($cuts->get($key($row))?->only(['cuts_into', 'centered_on']) ?? []));
        }
    }

    public function item()
    {
        return $this->belongsTo(ConfiguratorHwlibItem::class, 'item_id');
    }

    public function backer()
    {
        return $this->belongsTo(ConfiguratorHwlibBacker::class, 'backer_id');
    }
}
