<x-filament-panels::page>

    {{-- ⟳ Auto-refresh every 10 seconds to pick up new IoT sensor data --}}
    <div wire:poll.60s></div>

    @php
        $latestReading = $faculty_id
            ? \App\Models\SensorReading::where('faculty_id', $faculty_id)->latest('recorded_at')->first()
            : null;
        $suhuVal          = $latestReading ? number_format($latestReading->temperature, 1, ',', '.') : '—';
        $kelembapanVal    = $latestReading ? number_format($latestReading->humidity, 1, ',', '.')    : '—';
        $co2Val           = $latestReading ? number_format($latestReading->co2, 1, ',', '.')         : '—';
        $suhuStatus       = $latestReading?->temperature_status;
        $kelembapanStatus = $latestReading?->humidity_status;
        $co2Status        = $latestReading?->co2_status;
        $lastUpdated      = $latestReading ? $latestReading->recorded_at->diffForHumans()  : 'Belum ada data';
    @endphp

    {{-- Filter Section + Live Badge --}}
    <style>
        .aero-live { display:flex; justify-content:flex-end; margin-bottom:0.6rem; }
        .aero-live__text { display:flex; align-items:center; flex-wrap:wrap; gap:0.4rem; font-size:0.76rem; color:#6b7280; }
        .aero-filters { display:flex; flex-wrap:wrap; align-items:flex-end; gap:1rem; }
        .aero-filters__field { flex:1.5 1 200px; min-width:0; }
        .aero-filters__params { flex:0 1 auto; min-width:0; }
        .aero-param-btns { display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center; }
        .aero-label { display:block; font-size:0.8rem; font-weight:500; margin-bottom:0.3rem; color:#6b7280; }
        .aero-stats { display:grid; gap:1rem; grid-template-columns:repeat(var(--aero-cols, 3), minmax(0, 1fr)); }
        .aero-stats > * { min-width:0; }
        @media (max-width: 640px) {
            .aero-live { justify-content:flex-start; }
            .aero-filters__field, .aero-filters__params { flex:1 1 100%; }
            .aero-stats { grid-template-columns:1fr; }
        }
        @keyframes aeroPulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.2; } }
    </style>
    <x-filament::section>
        {{-- Live badge top-right --}}
        <div class="aero-live">
            <div class="aero-live__text">
                <span style="width:8px; height:8px; border-radius:50%; background:#22c55e; display:inline-block; animation:aeroPulse 1.5s infinite;"></span>
                Pembaruan otomatis &bull; Terakhir: <strong>{{ $lastUpdated }}</strong>
            </div>
        </div>

        {{-- Filters: satu baris di desktop, bertumpuk rapi di seluler --}}
        <div class="aero-filters">

            <div class="aero-filters__field">
                <label class="aero-label">Fakultas</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="faculty_id">
                        @foreach($this->getFacultyOptions() as $id => $name)
                            <option value="{{ $id }}" @selected($faculty_id == $id)>{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div class="aero-filters__field">
                <label class="aero-label">Rentang Waktu (5 jam)</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="time_range">
                        @foreach($this->getTimeRangeOptions() as $value => $label)
                            <option value="{{ $value }}" @selected($time_range === $value)>{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div class="aero-filters__params">
                <label class="aero-label">Parameter</label>
                <div class="aero-param-btns">
                    <button type="button" wire:click="toggleParameter('suhu')" wire:loading.attr="disabled"
                        style="display:inline-flex; align-items:center; gap:0.35rem; border-radius:9999px; padding:0.4rem 0.9rem; font-size:0.8rem; font-weight:600; cursor:pointer; transition:all 0.15s; white-space:nowrap; border:none; outline:none;
                        {{ in_array('suhu', $parameters) ? 'background:#f97316; color:#fff;' : 'background:transparent; color:#f97316; outline:1.5px solid #f97316;' }}">
                        <x-heroicon-m-fire style="width:13px;height:13px;flex-shrink:0;" /> Suhu
                    </button>
                    <button type="button" wire:click="toggleParameter('kelembapan')" wire:loading.attr="disabled"
                        style="display:inline-flex; align-items:center; gap:0.35rem; border-radius:9999px; padding:0.4rem 0.9rem; font-size:0.8rem; font-weight:600; cursor:pointer; transition:all 0.15s; white-space:nowrap; border:none; outline:none;
                        {{ in_array('kelembapan', $parameters) ? 'background:#3b82f6; color:#fff;' : 'background:transparent; color:#3b82f6; outline:1.5px solid #3b82f6;' }}">
                        <x-heroicon-m-cloud style="width:13px;height:13px;flex-shrink:0;" /> Kelembapan
                    </button>
                    <button type="button" wire:click="toggleParameter('co2')" wire:loading.attr="disabled"
                        style="display:inline-flex; align-items:center; gap:0.35rem; border-radius:9999px; padding:0.4rem 0.9rem; font-size:0.8rem; font-weight:600; cursor:pointer; transition:all 0.15s; white-space:nowrap; border:none; outline:none;
                        {{ in_array('co2', $parameters) ? 'background:#22c55e; color:#fff;' : 'background:transparent; color:#22c55e; outline:1.5px solid #22c55e;' }}">
                        <x-heroicon-m-sparkles style="width:13px;height:13px;flex-shrink:0;" /> CO₂
                    </button>
                </div>
            </div>
        </div>
    </x-filament::section>

    {{-- Stats Cards (reactive — pulled fresh on every poll) --}}
    @if(count($parameters) > 0)
    <div class="aero-stats" style="--aero-cols:{{ count($parameters) }};">
        @if(in_array('suhu', $parameters))
        <x-filament::section>
            <div style="border-left:4px solid #f97316; padding-left:0.75rem;">
                <div style="display:flex; align-items:center; gap:0.4rem; color:#6b7280; font-size:0.82rem; margin-bottom:0.4rem;">
                    <x-heroicon-m-fire style="width:15px;height:15px;color:#f97316;flex-shrink:0;" /> Suhu (°C)
                </div>
                <div style="display:flex; align-items:center; gap:0.65rem; flex-wrap:wrap;">
                    <div style="font-size:2.2rem; font-weight:700; line-height:1.1;">{{ $suhuVal }}</div>
                    @if($suhuStatus)
                        <span style="background:{{ $suhuStatus === 'Baik' ? '#16a34a' : '#d97706' }}; color:#ffffff; font-size:0.75rem; font-weight:600; padding:0.2rem 0.65rem; border-radius:9999px; line-height:1.3;">
                            {{ $suhuStatus }}
                        </span>
                    @endif
                </div>
            </div>
        </x-filament::section>
        @endif
        @if(in_array('kelembapan', $parameters))
        <x-filament::section>
            <div style="border-left:4px solid #3b82f6; padding-left:0.75rem;">
                <div style="display:flex; align-items:center; gap:0.4rem; color:#6b7280; font-size:0.82rem; margin-bottom:0.4rem;">
                    <x-heroicon-m-cloud style="width:15px;height:15px;color:#3b82f6;flex-shrink:0;" /> Kelembapan (%)
                </div>
                <div style="display:flex; align-items:center; gap:0.65rem; flex-wrap:wrap;">
                    <div style="font-size:2.2rem; font-weight:700; line-height:1.1;">{{ $kelembapanVal }}</div>
                    @if($kelembapanStatus)
                        <span style="background:{{ $kelembapanStatus === 'Baik' ? '#16a34a' : '#d97706' }}; color:#ffffff; font-size:0.75rem; font-weight:600; padding:0.2rem 0.65rem; border-radius:9999px; line-height:1.3;">
                            {{ $kelembapanStatus }}
                        </span>
                    @endif
                </div>
            </div>
        </x-filament::section>
        @endif
        @if(in_array('co2', $parameters))
        <x-filament::section>
            <div style="border-left:4px solid #22c55e; padding-left:0.75rem;">
                <div style="display:flex; align-items:center; gap:0.4rem; color:#6b7280; font-size:0.82rem; margin-bottom:0.4rem;">
                    <x-heroicon-m-sparkles style="width:15px;height:15px;color:#22c55e;flex-shrink:0;" /> CO₂ (ppm)
                </div>
                <div style="display:flex; align-items:center; gap:0.65rem; flex-wrap:wrap;">
                    <div style="font-size:2.2rem; font-weight:700; line-height:1.1;">{{ $co2Val }}</div>
                    @if($co2Status)
                        <span style="background:{{ $co2Status === 'Baik' ? '#16a34a' : '#d97706' }}; color:#ffffff; font-size:0.75rem; font-weight:600; padding:0.2rem 0.65rem; border-radius:9999px; line-height:1.3;">
                            {{ $co2Status }}
                        </span>
                    @endif
                </div>
            </div>
        </x-filament::section>
        @endif
    </div>
    @endif


    {{-- Chart has moved to the dedicated "Grafik Tren Data" page in the sidebar --}}
    <x-filament::section>
        <div style="text-align:center; padding:1.5rem; color:#6b7280; font-size:0.85rem;">
            <x-heroicon-o-chart-bar style="width:32px;height:32px;margin:0 auto 0.5rem;color:#d1d5db;" />
            <div>Grafik tren tersedia di halaman <strong>Grafik Tren Data</strong> pada sidebar.</div>
        </div>
    </x-filament::section>

</x-filament-panels::page>

