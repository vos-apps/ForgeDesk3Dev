<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A company holiday or meeting day, marked on the work and shipping queues. A partial day is a single
 * date with a quarter-day range (0-3, 2h blocks of an 8h shift); a date range is always whole days.
 */
class CompanyCalendarEvent extends Model
{
    public const TYPES = ['holiday', 'meeting', 'other'];

    protected $fillable = ['name', 'type', 'start_date', 'end_date', 'start_quarter', 'end_quarter', 'affects_work', 'affects_shipping', 'notes'];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'start_quarter' => 'integer',
        'end_quarter' => 'integer',
        'affects_work' => 'boolean',
        'affects_shipping' => 'boolean',
    ];
}
