<?php

namespace App\Mart;

use Illuminate\Database\Eloquent\Model;

class MartDeviceInfo extends Model
{
    /**
     * The connection name for the model.
     */
    protected $connection = 'mart';

    /**
     * The table associated with the model.
     */
    protected $table = 'mart_device_info';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'participant_id',
        'case_id',
        'os',
        'os_version',
        'model',
        'manufacturer',
        'detected_at',
        'detected_at_ms',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'detected_at' => 'datetime',
        'detected_at_ms' => 'integer',
    ];

    /**
     * Scope to get device info for a specific participant.
     */
    public function scopeForParticipant($query, $participantId)
    {
        return $query->where('participant_id', $participantId);
    }

    /**
     * Scope to get device info for a specific case.
     */
    public function scopeForCase($query, $caseId)
    {
        return $query->where('case_id', $caseId);
    }

    /**
     * The case's current device: its newest row.
     */
    public static function latestForCase(int $caseId): ?self
    {
        return static::forCase($caseId)->orderByDesc('id')->first();
    }

    /**
     * Whether this row describes the same device state as the given values.
     *
     * @param  array{os: string, os_version: string, model: string, manufacturer: string}  $device
     */
    public function describes(array $device): bool
    {
        foreach (['os', 'os_version', 'model', 'manufacturer'] as $field) {
            if ((string) $this->{$field} !== (string) $device[$field]) {
                return false;
            }
        }

        return true;
    }
}