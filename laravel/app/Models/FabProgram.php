<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A CNC program, reusable across jobs. Its first run on each job needs a first article inspection. */
class FabProgram extends Model
{
    protected $fillable = ['program_number', 'revision', 'machine_id', 'description', 'created_by_user_id'];

    public static function normalizeNumber(string $number): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/', ' ', $number)));
    }

    public function label(): string
    {
        return $this->program_number.($this->revision !== '' && $this->revision !== null ? " rev {$this->revision}" : '');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function elevations(): BelongsToMany
    {
        return $this->belongsToMany(FdWoElevation::class, 'elevation_programs', 'fab_program_id', 'elevation_id')->withTimestamps();
    }

    public function faiRequirements(): HasMany
    {
        return $this->hasMany(FaiRequirement::class);
    }
}
