<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShipmentInspection extends Model
{
    protected $fillable = [
        'shipment_id', 'phase', 'result', 'performed_by_user_id', 'submitted_by_external',
        'performed_at', 'notes', 'source', 'submission_uuid', 'signed_by_name', 'signature_path',
    ];

    protected $casts = ['performed_at' => 'datetime'];

    protected $hidden = ['signature_path'];

    protected $appends = ['has_signature'];

    /** A receiver's signature from the field app's Post-Trip (served by ShipmentController::signature). */
    public function getHasSignatureAttribute(): bool
    {
        return (bool) $this->signature_path;
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function items()
    {
        return $this->hasMany(ShipmentInspectionItem::class, 'inspection_id');
    }

    public function photos()
    {
        return $this->hasMany(ShipmentInspectionPhoto::class, 'inspection_id');
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by_user_id');
    }

    /** Any failed critical item fails the inspection; other failures pass with issues. */
    public static function resultFor(iterable $items): string
    {
        $result = 'pass';
        foreach ($items as $item) {
            if (($item['result'] ?? 'pass') === 'fail') {
                if (! empty($item['critical'])) {
                    return 'fail';
                }
                $result = 'pass_with_issues';
            }
        }

        return $result;
    }
}
