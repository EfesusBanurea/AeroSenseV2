<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\SensorReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SensorDataController extends Controller
{
    /**
     * POST /api/send-data
     *
     * Accepts the exact payload format sent by the Arduino/ESP32:
     *   [{"Temp":"27.5","Hum":"65.2","CO2":"234","FacultyId":"1"}]
     *
     * Also supports a simpler flat format:
     *   {"Temp":"27.5","Hum":"65.2","CO2":"234","FacultyId":"1"}
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $body = $request->all();

            // Support both array-wrapped [{ ... }] and flat { ... } payloads
            $data = isset($body[0]) ? $body[0] : $body;

            // Validate required fields (case-insensitive key normalisation below)
            $temp     = $this->extractFloat($data, ['Temp', 'temp', 'temperature']);
            $hum      = $this->extractFloat($data, ['Hum', 'hum', 'humidity']);
            $co2      = $this->extractFloat($data, ['CO2', 'co2', 'Co2']);
            $facultyId = $this->extractFacultyId($data, $request);

            // Validate ranges
            if ($temp === null || $hum === null || $co2 === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Missing required fields: Temp, Hum, CO2',
                ], 422);
            }

            if ($temp < -50 || $temp > 100) {
                return response()->json(['success' => false, 'message' => 'Temperature out of range'], 422);
            }
            if ($hum < 0 || $hum > 100) {
                return response()->json(['success' => false, 'message' => 'Humidity out of range'], 422);
            }

            // Determine air quality status from CO2 level
            $status = $this->calculateAirQuality((float)$co2, (float)$temp, (float)$hum);

            // ── Throttle: Node 13 (Prototype) = 5 menit (300 dtk), Node 1–12 = 1 jam (3600 dtk) ──
            $throttleSeconds = $this->getThrottleSeconds($facultyId);
            $lastReading = SensorReading::where('faculty_id', $facultyId)->latest('recorded_at')->first();
            $diffSeconds = $lastReading ? abs(now()->diffInSeconds($lastReading->recorded_at)) : ($throttleSeconds + 1);
            if ($lastReading && $diffSeconds < $throttleSeconds) {
                $label = $throttleSeconds === 300 ? '5 minute' : '1 hour';
                return response()->json([
                    'success'    => true,
                    'message'    => "Data skipped ({$label} throttling active)",
                    'id'         => $lastReading->id,
                    'faculty_id' => $facultyId,
                    'status'     => $status,
                    'timestamp'  => now()->toIso8601String(),
                ], 201);
            }

            // Save to database
            $reading = SensorReading::create([
                'faculty_id'         => $facultyId,
                'temperature'        => round((float)$temp, 2),
                'humidity'           => round((float)$hum, 2),
                'co2'                => round((float)$co2, 2),
                'air_quality_status' => $status,
                'recorded_at'        => now(),
            ]);

            Log::info("Sensor data saved: Faculty #{$facultyId} | T={$temp} H={$hum} CO2={$co2}");


            return response()->json([
                'success'    => true,
                'message'    => 'Data received successfully',
                'id'         => $reading->id,
                'faculty_id' => $facultyId,
                'status'     => $status,
                'timestamp'  => $reading->recorded_at->toIso8601String(),
            ], 201);

        } catch (\Throwable $e) {
            Log::error('Sensor API error: ' . $e->getMessage(), ['payload' => $request->all()]);
            return response()->json([
                'success' => false,
                'message' => 'Server error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/sensor-readings/latest
     * Returns the latest reading per faculty for the public viewer.
     */
    public function latest(): JsonResponse
    {
        $readings = SensorReading::with('faculty')
            ->whereIn('id', function ($sub) {
                $sub->selectRaw('MAX(id)')
                    ->from('sensor_readings')
                    ->groupBy('faculty_id');
            })
            ->orderBy('faculty_id')
            ->get()
            ->map(fn ($r) => [
                'faculty_id'         => $r->faculty_id,
                'faculty_name'       => $r->faculty->name ?? 'Unknown',
                'temperature'        => $r->temperature,
                'humidity'           => $r->humidity,
                'co2'                => $r->co2,
                'air_quality_status' => $r->air_quality_status,
                'recorded_at'        => $r->recorded_at->toIso8601String(),
            ]);

        return response()->json(['success' => true, 'data' => $readings]);
    }

    /**
     * POST /api/nodes/{facultyId}/data
     *
     * Endpoint per-node: FacultyId diambil langsung dari URL, TIDAK perlu dikirim di body.
     * Payload cukup: { "Temp": "27.5", "Hum": "65.2", "CO2": "850" }
     *
     * Contoh penggunaan di ESP32 Fakultas Teknik (ID=1):
     *   http.begin("http://server/api/nodes/1/data");
     *
     * Contoh penggunaan di ESP32 Sekolah Vokasi (ID=12):
     *   http.begin("http://server/api/nodes/12/data");
     */
    public function storeByNode(Request $request, int $facultyId): JsonResponse
    {
        // Pastikan node/fakultas benar-benar ada di database
        $faculty = Faculty::find($facultyId);
        if (! $faculty) {
            return response()->json([
                'success' => false,
                'message' => "Node tidak ditemukan: Faculty ID {$facultyId} tidak ada di database.",
                'hint'    => 'Cek daftar ID yang valid di GET /api/nodes/list',
            ], 404);
        }

        if (! $faculty->is_active) {
            return response()->json([
                'success' => false,
                'message' => "Node Faculty ID {$facultyId} ({$faculty->name}) sedang nonaktif.",
            ], 403);
        }

        try {
            $body = $request->all();
            $data = isset($body[0]) ? $body[0] : $body;

            $temp = $this->extractFloat($data, ['Temp', 'temp', 'temperature']);
            $hum  = $this->extractFloat($data, ['Hum', 'hum', 'humidity']);
            $co2  = $this->extractFloat($data, ['CO2', 'co2', 'Co2']);

            if ($temp === null || $hum === null || $co2 === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Field wajib tidak lengkap. Kirimkan: Temp, Hum, CO2',
                    'example' => ['Temp' => 27.5, 'Hum' => 65.2, 'CO2' => 850],
                ], 422);
            }

            if ($temp < -50 || $temp > 100) {
                return response()->json(['success' => false, 'message' => 'Suhu di luar rentang (-50 s/d 100°C)'], 422);
            }
            if ($hum < 0 || $hum > 100) {
                return response()->json(['success' => false, 'message' => 'Kelembaban di luar rentang (0–100%)'], 422);
            }

            $status = $this->calculateAirQuality((float) $co2, (float) $temp, (float) $hum);

            // Throttle: Node 13 (Prototype) = 5 menit (300 dtk), Node 1–12 = 1 jam (3600 dtk)
            $throttleSeconds = $this->getThrottleSeconds($facultyId);
            $lastReading = SensorReading::where('faculty_id', $facultyId)->latest('recorded_at')->first();
            $diffSeconds = $lastReading ? abs(now()->diffInSeconds($lastReading->recorded_at)) : ($throttleSeconds + 1);
            if ($lastReading && $diffSeconds < $throttleSeconds) {
                $remaining = $throttleSeconds - $diffSeconds;
                $sisaText = $remaining < 60
                    ? ((int) ceil($remaining)) . ' detik'
                    : ((int) ceil($remaining / 60)) . ' menit';
                return response()->json([
                    'success'      => true,
                    'message'      => "Data diskip — throttle aktif. Kirim lagi dalam {$sisaText}.",
                    'node'         => $faculty->name,
                    'faculty_id'   => $facultyId,
                    'next_allowed' => now()->addSeconds($remaining)->toIso8601String(),
                ], 201);
            }

            $reading = SensorReading::create([
                'faculty_id'         => $facultyId,
                'temperature'        => round((float) $temp, 2),
                'humidity'           => round((float) $hum, 2),
                'co2'                => round((float) $co2, 2),
                'air_quality_status' => $status,
                'recorded_at'        => now(),
            ]);

            Log::info("[Node #{$facultyId}] {$faculty->name} | T={$temp} H={$hum} CO2={$co2} | Status={$status}");

            return response()->json([
                'success'    => true,
                'message'    => 'Data berhasil diterima',
                'id'         => $reading->id,
                'node'       => $faculty->name,
                'faculty_id' => $facultyId,
                'status'     => $status,
                'timestamp'  => $reading->recorded_at->toIso8601String(),
            ], 201);

        } catch (\Throwable $e) {
            Log::error("[Node #{$facultyId}] Error: " . $e->getMessage(), ['payload' => $request->all()]);
            return response()->json([
                'success' => false,
                'message' => 'Server error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/nodes/{facultyId}/latest
     * Mengembalikan data sensor terbaru untuk satu node/fakultas tertentu.
     */
    public function latestByNode(int $facultyId): JsonResponse
    {
        $faculty = Faculty::find($facultyId);
        if (! $faculty) {
            return response()->json([
                'success' => false,
                'message' => "Faculty ID {$facultyId} tidak ditemukan.",
            ], 404);
        }

        $reading = SensorReading::where('faculty_id', $facultyId)
            ->latest('recorded_at')
            ->first();

        if (! $reading) {
            return response()->json([
                'success' => true,
                'message' => 'Belum ada data untuk node ini.',
                'node'    => $faculty->name,
                'data'    => null,
            ]);
        }

        return response()->json([
            'success' => true,
            'node'    => [
                'faculty_id'   => $faculty->id,
                'faculty_name' => $faculty->name,
                'code'         => $faculty->code,
            ],
            'data' => [
                'temperature'        => $reading->temperature,
                'humidity'           => $reading->humidity,
                'co2'                => $reading->co2,
                'air_quality_status' => $reading->air_quality_status,
                'recorded_at'        => $reading->recorded_at->toIso8601String(),
            ],
        ]);
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function extractFloat(array $data, array $keys): ?float
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && $data[$key] !== '') {
                return (float)$data[$key];
            }
        }
        return null;
    }

    private function extractFacultyId(array $data, Request $request): int
    {
        // 1. Try from payload (FacultyId, faculty_id, facultyId)
        foreach (['FacultyId', 'faculty_id', 'facultyId', 'FId'] as $key) {
            if (!empty($data[$key])) {
                $faculty = Faculty::find((int)$data[$key]);
                if ($faculty) {
                    return $faculty->id;
                }
            }
        }

        // 2. Try from request header X-Faculty-Id
        if ($request->hasHeader('X-Faculty-Id')) {
            $faculty = Faculty::find((int)$request->header('X-Faculty-Id'));
            if ($faculty) {
                return $faculty->id;
            }
        }

        // 3. Fallback: first faculty in DB
        return Faculty::orderBy('id')->value('id') ?? 1;
    }

    private function getThrottleSeconds(int $facultyId): int
    {
        // Node 13 (Prototype / Test) = 300 detik (5 menit)
        // Node 1–12 (Fakultas)       = 3600 detik (1 jam)
        return $facultyId === 13 ? 300 : 3600;
    }

    private function calculateAirQuality(float $co2, float $temp, float $hum): string
    {
        // Rule-Based Classification — Permenkes RI No. 2 Tahun 2023 (SBMKL):
        //   Baik    : CO₂ ≤ 1.000 ppm, suhu 18–30 °C, kelembapan 40–60 %RH
        //   Waspada : minimal satu parameter tidak memenuhi standar
        return SensorReading::classifyStatus($co2, $temp, $hum);
    }
}