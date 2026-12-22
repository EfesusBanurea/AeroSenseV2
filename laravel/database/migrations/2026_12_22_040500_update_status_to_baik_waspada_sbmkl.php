<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ubah skema dan data lama ke klasifikasi 2 kategori (Baik / Waspada)
     * mengacu pada SBMKL udara dalam ruang Permenkes RI No. 2 Tahun 2023:
     *   - Suhu       : 18 – 30 °C
     *   - Kelembapan : 40 – 60 %RH
     *   - CO₂        : ≤ 1.000 ppm
     *
     * Baik    : seluruh parameter memenuhi standar
     * Waspada : minimal satu parameter tidak memenuhi standar
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE sensor_readings MODIFY COLUMN air_quality_status VARCHAR(30) NOT NULL DEFAULT 'Baik'");
            DB::statement("ALTER TABLE air_quality_predictions MODIFY COLUMN predicted_status VARCHAR(30) NOT NULL DEFAULT 'Baik'");
        }

        DB::statement("UPDATE sensor_readings SET air_quality_status = CASE
            WHEN co2 <= 1000
                 AND temperature >= 18 AND temperature <= 30
                 AND humidity >= 40 AND humidity <= 60
            THEN 'Baik'
            ELSE 'Waspada'
        END");

        DB::statement("UPDATE air_quality_predictions SET predicted_status = CASE
            WHEN predicted_co2 <= 1000
                 AND predicted_temperature >= 18 AND predicted_temperature <= 30
                 AND predicted_humidity >= 40 AND predicted_humidity <= 60
            THEN 'Baik'
            ELSE 'Waspada'
        END");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE air_quality_predictions MODIFY COLUMN predicted_status ENUM('Baik','Sedang','Tidak Sehat','Sangat Tidak Sehat','Berbahaya') NOT NULL DEFAULT 'Baik'");
        }

        DB::statement("UPDATE sensor_readings SET air_quality_status = CASE
            WHEN co2 <= 1000 THEN 'Baik'
            WHEN co2 <= 2000 THEN 'Sedang'
            ELSE 'Buruk'
        END");

        DB::statement("UPDATE air_quality_predictions SET predicted_status = CASE
            WHEN predicted_co2 <= 1000 THEN 'Baik'
            WHEN predicted_co2 <= 2000 THEN 'Sedang'
            ELSE 'Tidak Sehat'
        END");
    }
};
