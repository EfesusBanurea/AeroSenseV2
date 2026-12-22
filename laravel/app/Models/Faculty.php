<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Faculty extends Model
{
    /**
     * ID node prototipe (uji coba). Node ini tetap tampil di sistem,
     * tetapi tidak dihitung sebagai fakultas kampus (12 fakultas).
     */
    public const PROTOTYPE_ID = 13;

    protected $fillable = [
        'name',
        'code',
        'location_description',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'latitude'  => 'float',
        'longitude' => 'float',
    ];

    // ── Relationships ──────────────────────────────────────────

    public function sensorReadings(): HasMany
    {
        return $this->hasMany(SensorReading::class);
    }

    public function airQualityTrends(): HasMany
    {
        return $this->hasMany(AirQualityTrend::class);
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(AirQualityPrediction::class);
    }

    // ── Scopes ─────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Hanya 12 fakultas kampus (node prototipe tidak dihitung). */
    public function scopeCampus($query)
    {
        return $query->where('id', '!=', self::PROTOTYPE_ID);
    }

    // ── Accessors ──────────────────────────────────────────────

    public function getLatestReadingAttribute(): ?SensorReading
    {
        return $this->sensorReadings()->latest('recorded_at')->first();
    }
}
