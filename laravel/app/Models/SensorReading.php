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
     * Rule-Based Classification per parameter mengacu pada SBMKL udara dalam ruang
     * berdasarkan Permenkes RI No. 2 Tahun 2023:
     *   - Estimasi CO₂ relatif : ≤ 1.000 ppm → Baik, > 1.000 ppm → Waspada
     *   - Suhu udara           : 18 – 30 °C  → Baik, selain itu  → Waspada
     *   - Kelembapan relatif   : 40 – 60 %RH → Baik, selain itu  → Waspada
     */
    public static function classifyCo2(float $co2): string
    {
        $t = config('aerosense.thresholds');
        return $co2 <= ($t['co2_max'] ?? 1000) ? 'Baik' : 'Waspada';
    }

    public static function classifyTemperature(float $temperature): string
    {
        $t = config('aerosense.thresholds');
        return ($temperature >= ($t['temp_min'] ?? 18) && $temperature <= ($t['temp_max'] ?? 30))
            ? 'Baik'
            : 'Waspada';
    }

    public static function classifyHumidity(float $humidity): string
    {
        $t = config('aerosense.thresholds');
        return ($humidity >= ($t['hum_min'] ?? 40) && $humidity <= ($t['hum_max'] ?? 60))
            ? 'Baik'
            : 'Waspada';
    }

    /**
     * Evaluasi gabungan untuk kolom DB / kompatibilitas API:
     *   - Baik    : seluruh parameter berstatus Baik
     *   - Waspada : minimal satu parameter berstatus Waspada
     */
    public static function classifyStatus(float $co2, float $temperature, float $humidity): string
    {
        return (
            self::classifyCo2($co2) === 'Baik' &&
            self::classifyTemperature($temperature) === 'Baik' &&
            self::classifyHumidity($humidity) === 'Baik'
        ) ? 'Baik' : 'Waspada';
    }

    public function getCo2StatusAttribute(): string
    {
        return self::classifyCo2((float) $this->co2);
    }

    public function getTemperatureStatusAttribute(): string
    {
        return self::classifyTemperature((float) $this->temperature);
    }

    public function getHumidityStatusAttribute(): string
    {
        return self::classifyHumidity((float) $this->humidity);
    }

    public function getCo2StatusClassAttribute(): string
    {
        return strtolower($this->co2_status);
    }

    public function getTemperatureStatusClassAttribute(): string
    {
        return strtolower($this->temperature_status);
    }

    public function getHumidityStatusClassAttribute(): string
    {
        return strtolower($this->humidity_status);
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
