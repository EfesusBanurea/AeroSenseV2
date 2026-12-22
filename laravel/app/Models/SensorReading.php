<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SensorReading extends Model
{
    public $timestamps = false; // uses recorded_at + created_at manually

    protected $fillable = [
        'faculty_id',
        'co2',
        'temperature',
        'humidity',
        'air_quality_status',
        'aqi_index',
        'recorded_at',
    ];

    protected $casts = [
        'co2'         => 'float',
        'temperature' => 'float',
        'humidity'    => 'float',
        'aqi_index'   => 'integer',
        'recorded_at' => 'datetime',
    ];

    // ── Relationships ──────────────────────────────────────────

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    // ── Scopes ─────────────────────────────────────────────────

    /**
     * Returns the latest reading per faculty using a subquery.
     * Used by DashboardController to build the real-time grid.
     */
    public function scopeLatestPerFaculty(Builder $query): Builder
    {
        return $query->whereIn('id', function ($sub) {
            $sub->selectRaw('MAX(id)')
                ->from('sensor_readings')
                ->groupBy('faculty_id');
        })->orderBy('faculty_id');
    }

    // ── Model Events ───────────────────────────────────────────

    protected static function booted(): void
    {
        static::saving(function (self $reading): void {
            $reading->air_quality_status = self::classifyStatus(
                (float) $reading->co2,
                (float) $reading->temperature,
                (float) $reading->humidity,
            );
        });
    }

    // ── Classification Helper (Permenkes RI No. 2 Tahun 2023) ──

    /**
     * Rule-Based Classification mengacu pada SBMKL udara dalam ruang
     * berdasarkan Permenkes RI No. 2 Tahun 2023:
     *   - Estimasi CO₂ relatif : ≤ 1.000 ppm (memenuhi)
     *   - Suhu udara           : 18 – 30 °C (memenuhi)
     *   - Kelembapan relatif   : 40 – 60 %RH (memenuhi)
     *
     * Hasil klasifikasi:
     *   - Baik    : seluruh parameter memenuhi standar
     *   - Waspada : minimal satu parameter tidak memenuhi standar
     */
    public static function classifyStatus(float $co2, float $temperature, float $humidity): string
    {
        $t = config('aerosense.thresholds');

        $co2Ok  = $co2 <= ($t['co2_max'] ?? 1000);
        $tempOk = $temperature >= ($t['temp_min'] ?? 18) && $temperature <= ($t['temp_max'] ?? 30);
        $humOk  = $humidity >= ($t['hum_min'] ?? 40) && $humidity <= ($t['hum_max'] ?? 60);

        return ($co2Ok && $tempOk && $humOk) ? 'Baik' : 'Waspada';
    }

    /**
     * Compute air quality status live using SBMKL 2-tier rules.
     */
    public function getComputedStatusAttribute(): string
    {
        return self::classifyStatus(
            (float) $this->co2,
            (float) $this->temperature,
            (float) $this->humidity,
        );
    }

    /**
     * Returns the CSS class based on live computed status (not stored string).
     */
    public function getStatusClassAttribute(): string
    {
        return match ($this->computed_status) {
            'Baik'    => 'baik',
            'Waspada' => 'waspada',
            default   => 'waspada',
        };
    }
}
