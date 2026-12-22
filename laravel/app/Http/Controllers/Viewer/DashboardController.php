<?php

namespace App\Http\Controllers\Viewer;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\SensorReading;
use App\Models\AirQualityTrend;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function index()
    {
        $sensorReadings = collect();
        $facultyCards   = collect();
        $trendData      = collect();
        $facultyCount   = config('aerosense.total_faculties', 12); // 12 fakultas kampus

        try {
            $sensorReadings = SensorReading::with('faculty')
                ->latestPerFaculty()
                ->get();

            // Tampilkan seluruh node aktif (termasuk Node 13 Prototype) di kartu real-time
            // selama sudah ada data sensor di database; node tanpa data tetap tampil dengan tanda —.
            if ($sensorReadings->isNotEmpty()) {
                $latestByFaculty = $sensorReadings->keyBy('faculty_id');
                $facultyCards = Faculty::active()
                    ->orderBy('id')
                    ->get()
                    ->map(function (Faculty $faculty) use ($latestByFaculty) {
                        $r = $latestByFaculty->get($faculty->id);

                        return [
                            'faculty_id'        => $faculty->id,
                            'name'              => $faculty->name,
                            'has_data'          => $r !== null,
                            'co2'               => $r ? round($r->co2, 1) : null,
                            'co2_status'        => $r?->co2_status,
                            'co2_status_class'  => $r?->co2_status_class,
                            'temperature'       => $r ? round($r->temperature, 1) : null,
                            'temp_status'       => $r?->temperature_status,
                            'temp_status_class' => $r?->temperature_status_class,
                            'humidity'          => $r ? round($r->humidity, 1) : null,
                            'hum_status'        => $r?->humidity_status,
                            'hum_status_class'  => $r?->humidity_status_class,
                        ];
                    })
                    ->values();
            }

            $trendData = AirQualityTrend::campusWide()
                ->lastDays(30)
                ->orderBy('recorded_date', 'asc')
                ->get();

            // Node prototipe (ID 13) tetap ada, tetapi tidak dihitung sebagai fakultas
            $facultyCount = Faculty::active()->campus()->count() ?: 12;
        } catch (\Exception $e) {
            // DB not yet available — pages render with empty collections
            // Run: php artisan migrate && php artisan db:seed
        }

        return view('viewer.dashboard', compact(
            'sensorReadings',
            'facultyCards',
            'trendData',
            'facultyCount',
        ));
    }
}
