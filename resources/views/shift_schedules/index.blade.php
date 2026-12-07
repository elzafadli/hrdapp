<x-app-layout>
    <div class="py-6 bg-slate-50 min-h-screen" x-data="shiftScheduleApp()">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Header --}}
            <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 mb-6">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <a href="{{ route('shift-schedules.index') }}"
                            class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white border border-gray-200 text-gray-600 hover:text-indigo-600 hover:bg-indigo-50 shadow-2xs transition"
                            title="Kembali ke Daftar Jadwal Shift">
                            <i class="fa-solid fa-arrow-left text-sm"></i>
                        </a>
                        <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-indigo-100 text-indigo-600">
                            <i class="fa-solid fa-calendar-days text-base"></i>
                        </span>
                        <h1 class="text-xl font-bold text-gray-900 tracking-tight">Form & Matriks Jadwal Shift Tim</h1>
                        @if(isset($startOfMonth))
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-gray-700 shadow-2xs">
                                <i class="fa-regular fa-calendar text-indigo-600"></i>
                                <span>{{ $startOfMonth->locale('id')->translatedFormat('F Y') }}</span>
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        Upload matriks jadwal shift bulanan per Tim (format P / M / kosong) agar otomatis berlaku ke seluruh anggota tim.
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <a href="{{ route('shift-teams.index') }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 shadow-2xs transition">
                        <i class="fa-solid fa-people-group text-blue-600"></i>
                        <span>Master Tim</span>
                    </a>

                    <a href="{{ route('attendance-settings.index') }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 shadow-2xs transition">
                        <i class="fa-solid fa-location-dot text-rose-600"></i>
                        <span>Lokasi Absensi</span>
                    </a>

                    <button type="button" @click="shiftTypeModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 shadow-2xs transition cursor-pointer">
                        <i class="fa-solid fa-clock text-amber-600"></i>
                        <span>Jam Kerja Shift</span>
                    </button>

                    <a href="{{ route('shift-schedules.template', array_filter(['month' => $month, 'year' => $year, 'project_id' => request('project_id')])) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-50 border border-emerald-200 text-emerald-700 hover:bg-emerald-100 shadow-2xs transition">
                        <i class="fa-solid fa-file-excel"></i>
                        <span>Download Template</span>
                    </a>

                    <button type="button" @click="openUploadModal()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition cursor-pointer">
                        <i class="fa-solid fa-cloud-arrow-up text-xs"></i>
                        <span>Upload Excel Shift</span>
                    </button>
                </div>
            </div>

            @if($needsMigration)
                <div class="mb-5 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600 text-base mt-0.5"></i>
                    <div>
                        <strong class="block font-bold">Database Belum Dimigrasi</strong>
                        <span>Silakan jalankan <code class="px-1.5 py-0.5 rounded bg-amber-100 font-mono">php artisan migrate</code> terlebih dahulu untuk mengaktifkan modul Master Tim & Upload Shift.</span>
                    </div>
                </div>
            @endif

            {{-- Flash Alerts --}}
            @if(session('success'))
                <div class="mb-5 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-start gap-3 shadow-xs">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-base mt-0.5 shrink-0"></i>
                    <div class="flex-1 font-medium">{{ session('success') }}</div>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start gap-3 shadow-xs">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 text-base mt-0.5 shrink-0"></i>
                    <div class="flex-1 font-medium">{{ session('error') }}</div>
                </div>
            @endif

            {{-- Filter Periode, Project & Tim --}}
            <form method="GET" action="{{ route('shift-schedules.matrix') }}" class="mb-5 bg-white p-4 rounded-2xl border border-gray-100 shadow-xs">
                <div class="grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
                    <div>
                        <x-input-label for="filter_month" :value="__('Bulan')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="filter_month" name="month" class="w-full text-xs">
                            @foreach(range(1, 12) as $m)
                                <option value="{{ $m }}" {{ (int)$month === $m ? 'selected' : '' }}>
                                    {{ \Carbon\Carbon::createFromDate(2026, $m, 1)->locale('id')->translatedFormat('F') }}
                                </option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="filter_year" :value="__('Tahun')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="filter_year" name="year" class="w-full text-xs">
                            @foreach(range(now()->year - 1, now()->year + 2) as $y)
                                <option value="{{ $y }}" {{ (int)$year === $y ? 'selected' : '' }}>{{ $y }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="filter_project" :value="__('Project')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="filter_project" name="project_id" class="w-full text-xs">
                            <option value="">-- Semua Project --</option>
                            @foreach($projects ?? collect() as $p)
                                <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="filter_team" :value="__('Filter Tim')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="filter_team" name="team_id" class="w-full text-xs">
                            <option value="">-- Semua Tim --</option>
                            @foreach($allTeams ?? collect() as $t)
                                <option value="{{ $t->id }}" {{ request('team_id') == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-900 text-white transition cursor-pointer">
                            <i class="fa-solid fa-filter text-xs"></i>
                            <span>Tampilkan Jadwal</span>
                        </button>
                    </div>
                </div>
            </form>

            {{-- Matriks Jadwal Shift Bulanan --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden mb-6">
                <div class="px-5 py-3.5 bg-slate-50 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-table-cells text-indigo-600"></i>
                        <h2 class="text-xs font-bold text-gray-800 uppercase tracking-wider">
                            Matriks Jadwal Shift Tim — {{ isset($startOfMonth) ? $startOfMonth->locale('id')->translatedFormat('F Y') : '' }}
                        </h2>
                    </div>
                    <div class="flex items-center gap-3 flex-wrap">
                        <span class="text-[11px] text-gray-500">
                            <i class="fa-regular fa-hand-pointer text-indigo-500 mr-1"></i>
                            Klik sel tanggal untuk ubah shift langsung (<strong>P</strong> / <strong>M</strong> / <strong>Kosong</strong>)
                        </span>
                        @if(!empty($scheduleMatrix))
                            <form method="POST" action="{{ route('shift-schedules.destroy-month') }}"
                                onsubmit="return confirm('Hapus seluruh jadwal shift tim pada {{ isset($startOfMonth) ? $startOfMonth->locale('id')->translatedFormat('F Y') : '' }}?')">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="month" value="{{ $month }}">
                                <input type="hidden" name="year" value="{{ $year }}">
                                <button type="submit"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 transition cursor-pointer">
                                    <i class="fa-regular fa-trash-can"></i>
                                    <span>Hapus Jadwal Bulan Ini</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                @if($teams->isEmpty())
                    <div class="p-10 text-center">
                        <p class="text-xs text-gray-500">
                            Belum ada Tim Shift terdaftar. Silakan buat tim terlebih dahulu di menu
                            <a href="{{ route('shift-teams.index') }}" class="text-blue-600 font-bold hover:underline">Master Tim Shift</a>
                            atau langsung upload file Excel dengan opsi <em>Auto-buat Tim</em>.
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-900 text-white">
                                    <th rowspan="2" class="sticky left-0 z-20 bg-slate-900 px-4 py-2.5 text-left font-bold border-r border-slate-700 min-w-[160px]">
                                        {{ isset($startOfMonth) ? $startOfMonth->locale('id')->translatedFormat('F Y') : 'Tim' }}
                                    </th>
                                    @foreach($calendarDays as $cd)
                                        <th class="px-1.5 py-1.5 text-center font-bold border-r border-slate-700 min-w-[34px] {{ $cd['is_weekend'] ? 'bg-slate-800 text-amber-300' : '' }}">
                                            {{ $cd['day'] }}
                                        </th>
                                    @endforeach
                                </tr>
                                <tr class="bg-slate-800 text-slate-300 text-[10px]">
                                    @foreach($calendarDays as $cd)
                                        <th class="px-1 py-1 text-center font-medium border-r border-slate-700 {{ $cd['is_weekend'] ? 'text-amber-300 font-bold' : '' }}">
                                            {{ substr($cd['day_short'], 0, 2) }}
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @php
                                    $teamBgPalette = ['bg-emerald-50 text-emerald-900', 'bg-sky-50 text-sky-900', 'bg-violet-50 text-violet-900', 'bg-amber-50 text-amber-900', 'bg-rose-50 text-rose-900'];
                                @endphp
                                @foreach($teams as $tIdx => $team)
                                    @php $rowBg = $teamBgPalette[$tIdx % count($teamBgPalette)]; @endphp
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="sticky left-0 z-10 px-4 py-2.5 border-r border-gray-200 font-bold {{ $rowBg }}">
                                            <div class="flex items-center justify-between gap-2">
                                                <div>
                                                    <div class="text-xs font-extrabold">{{ $team->name }}</div>
                                                    <div class="text-[10px] font-normal opacity-80">{{ $team->employees->count() }} anggota</div>
                                                </div>
                                                @if(!empty($scheduleMatrix[$team->id]))
                                                    <form method="POST" action="{{ route('shift-schedules.destroy-month') }}"
                                                        onsubmit="return confirm('Hapus jadwal shift {{ addslashes($team->name) }} bulan {{ isset($startOfMonth) ? $startOfMonth->locale('id')->translatedFormat('F Y') : '' }}?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <input type="hidden" name="month" value="{{ $month }}">
                                                        <input type="hidden" name="year" value="{{ $year }}">
                                                        <input type="hidden" name="shift_team_id" value="{{ $team->id }}">
                                                        <button type="submit" title="Hapus jadwal {{ $team->name }} bulan ini"
                                                            class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-100/80 transition cursor-pointer">
                                                            <i class="fa-regular fa-trash-can text-xs"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>

                                        @foreach($calendarDays as $cd)
                                            @php
                                                $sched = $scheduleMatrix[$team->id][$cd['date']] ?? null;
                                                $code = ($sched && !$sched->is_off && $sched->shift_code) ? strtoupper($sched->shift_code) : '';
                                            @endphp
                                            <td class="p-0.5 border-r border-gray-200 text-center">
                                                <button type="button"
                                                    data-team-id="{{ $team->id }}"
                                                    data-date="{{ $cd['date'] }}"
                                                    data-code="{{ $code }}"
                                                    @click="cycleCell($el)"
                                                    title="{{ $team->name }} • {{ $cd['date'] }} ({{ $code ?: 'OFF / Tidak Bertugas' }})"
                                                    class="w-full h-8 rounded font-extrabold text-[11px] transition cursor-pointer flex items-center justify-center"
                                                    :class="cellClass('{{ $code }}')"
                                                    x-init="$el.dataset.currentCode = '{{ $code }}'">
                                                    <span>{{ $code }}</span>
                                                </button>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Keterangan Tim & Jam Kerja (Mirip Bagian Bawah Excel) --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                {{-- Keterangan Anggota Tim --}}
                <div class="bg-white rounded-2xl border border-gray-100 shadow-xs p-5">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-3 flex items-center gap-2">
                        <i class="fa-solid fa-users text-blue-600"></i>
                        <span>Keterangan Tim & Anggota</span>
                    </h3>
                    @if($teams->isEmpty())
                        <p class="text-xs text-gray-400 italic">Belum ada tim.</p>
                    @else
                        <div class="space-y-2">
                            @foreach($teams as $tIdx => $team)
                                <div class="flex items-start gap-3 text-xs p-2.5 rounded-xl bg-slate-50 border border-gray-100">
                                    <span class="px-2 py-0.5 rounded-md font-extrabold bg-white border border-gray-200 text-gray-800 shrink-0 min-w-[72px] text-center">
                                        {{ $team->name }}
                                    </span>
                                    <div class="text-gray-700 leading-relaxed">
                                        @if($team->employees->isEmpty())
                                            <span class="text-gray-400 italic">Belum ada anggota</span>
                                        @else
                                            {{ $team->employees->pluck('name')->implode(', ') }}
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Jam Kerja Shift --}}
                <div class="bg-white rounded-2xl border border-gray-100 shadow-xs p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-clock text-amber-600"></i>
                            <span>Jam Kerja Shift (Kode Excel)</span>
                        </h3>
                        <button type="button" @click="shiftTypeModalOpen = true"
                            class="text-[11px] font-bold text-indigo-600 hover:underline cursor-pointer">
                            + Kelola Kode Shift
                        </button>
                    </div>
                    <div class="space-y-2">
                        @foreach($shiftTypes as $st)
                            <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-gray-100 text-xs">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-8 h-8 rounded-lg font-extrabold flex items-center justify-center {{ $st->code === 'P' ? 'bg-sky-100 text-sky-800' : 'bg-indigo-100 text-indigo-800' }}">
                                        {{ $st->code }}
                                    </span>
                                    <div>
                                        <div class="font-bold text-gray-900">{{ $st->name }}</div>
                                        @if($st->description)
                                            <div class="text-[11px] text-gray-500">{{ $st->description }}</div>
                                        @endif
                                    </div>
                                </div>
                                <div class="text-right font-mono font-bold text-gray-800">
                                    {{ substr($st->start_time, 0, 5) }} s/d {{ substr($st->end_time, 0, 5) }}
                                    @if($st->is_overnight)
                                        <span class="block text-[10px] font-sans text-indigo-600 font-semibold">(Lintas Hari)</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        <div class="p-2.5 rounded-xl bg-slate-800 text-slate-200 text-[11px] flex items-center gap-2">
                            <span class="w-6 h-6 rounded bg-slate-700 inline-flex items-center justify-center font-bold">-</span>
                            <span><strong>Sel Kosong / OFF</strong> = Tidak Bertugas (Day Off)</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- MODAL UPLOAD EXCEL SHIFT --}}
        <div x-show="uploadModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div x-show="uploadModalOpen" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="uploadModalOpen = false"></div>

            <div id="upload-shift-dialog" role="dialog" aria-modal="true"
                class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg border border-gray-100 z-10">
                <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between rounded-t-2xl">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center">
                            <i class="fa-solid fa-file-excel"></i>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">Upload Jadwal Shift Tim (Excel)</h3>
                            <p class="text-[11px] text-gray-500">Mendukung format matriks Tim x Tanggal (1-31) dengan kode P / M / kosong</p>
                        </div>
                    </div>
                    <button type="button" @click="uploadModalOpen = false" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('shift-schedules.import') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="p-6 space-y-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="upload_month" :value="__('Bulan Jadwal')" :required="true" />
                                <x-select-input id="upload_month" name="month" :noSelect2="true" class="w-full text-xs mt-1">
                                    @foreach(range(1, 12) as $m)
                                        <option value="{{ $m }}" {{ (int)$month === $m ? 'selected' : '' }}>
                                            {{ \Carbon\Carbon::createFromDate(2026, $m, 1)->locale('id')->translatedFormat('F') }}
                                        </option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <div>
                                <x-input-label for="upload_year" :value="__('Tahun')" :required="true" />
                                <x-select-input id="upload_year" name="year" :noSelect2="true" class="w-full text-xs mt-1">
                                    @foreach(range(now()->year - 1, now()->year + 2) as $y)
                                        <option value="{{ $y }}" {{ (int)$year === $y ? 'selected' : '' }}>{{ $y }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                        </div>

                        <div>
                            <x-input-label for="upload_project_id" :value="__('Project (Opsional)')" />
                            <x-select-input id="upload_project_id" name="project_id" :noSelect2="true" class="w-full text-xs mt-1">
                                <option value="">-- Semua Project / Global --</option>
                                @foreach($projects ?? collect() as $p)
                                    <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                                @endforeach
                            </x-select-input>
                            <p class="text-[10px] text-gray-400 mt-1">Jika dipilih, tim baru yang otomatis dibuat akan langsung tertaut ke project ini.</p>
                        </div>

                        <div>
                            <x-input-label for="excel_file" :value="__('File Excel (.xlsx / .xls / .csv)')" :required="true" />
                            <input type="file" id="excel_file" name="excel_file" accept=".xlsx,.xls,.csv" required
                                class="mt-1 block w-full text-xs text-gray-700 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 border border-gray-300 rounded-xl p-1.5" />
                        </div>

                        <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                            <label class="flex items-start gap-2.5 cursor-pointer text-xs">
                                <input type="checkbox" name="auto_create_team" value="1" checked
                                    class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 mt-0.5">
                                <div>
                                    <span class="font-bold text-gray-800 block">Otomatis buat Tim jika belum ada di Master Tim</span>
                                    <span class="text-[11px] text-gray-500">Misal Excel berisi TIM A, TIM B, TIM C yang belum terdaftar, sistem otomatis membuatnya agar tinggal isi anggotanya.</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="px-6 py-4 bg-slate-50 border-t border-gray-100 flex items-center justify-end gap-2 rounded-b-2xl">
                        <button type="button" @click="uploadModalOpen = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs cursor-pointer">
                            <i class="fa-solid fa-upload"></i>
                            <span>Proses & Simpan Jadwal</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- MODAL MASTER KODE & JAM SHIFT --}}
        <div x-show="shiftTypeModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div x-show="shiftTypeModalOpen" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="shiftTypeModalOpen = false"></div>

            <div id="shift-type-dialog" role="dialog" aria-modal="true"
                class="relative bg-white rounded-2xl shadow-2xl w-full max-w-xl border border-gray-100 z-10">
                <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between rounded-t-2xl">
                    <h3 class="text-sm font-bold text-gray-900">Kelola Kode & Jam Kerja Shift</h3>
                    <button type="button" @click="shiftTypeModalOpen = false" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <div class="p-6 space-y-5 max-h-[75vh] overflow-y-auto">
                    <form method="POST" action="{{ route('shift-schedules.shift-types.store') }}" class="p-4 rounded-xl bg-slate-50 border border-gray-200 space-y-3">
                        @csrf
                        <div class="text-xs font-bold text-gray-800">Tambah / Ubah Kode Shift (berdasarkan Kode):</div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <x-input-label for="st_code" :value="__('Kode Excel')" :required="true" />
                                <x-text-input id="st_code" name="code" type="text" required placeholder="P / M / S" class="w-full text-xs mt-1 uppercase" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="st_name" :value="__('Nama Shift')" :required="true" />
                                <x-text-input id="st_name" name="name" type="text" required placeholder="Pagi / Malam / Siang" class="w-full text-xs mt-1" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <x-input-label for="st_start" :value="__('Jam Masuk')" :required="true" />
                                <x-text-input id="st_start" name="start_time" type="time" required value="08:00" class="w-full text-xs mt-1" />
                            </div>
                            <div>
                                <x-input-label for="st_end" :value="__('Jam Pulang')" :required="true" />
                                <x-text-input id="st_end" name="end_time" type="time" required value="20:15" class="w-full text-xs mt-1" />
                            </div>
                            <div>
                                <x-input-label for="st_tol" :value="__('Toleransi (Menit)')" />
                                <x-text-input id="st_tol" name="late_tolerance_minutes" type="number" min="0" value="0" class="w-full text-xs mt-1" />
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <label class="inline-flex items-center gap-2 text-xs text-gray-700 cursor-pointer">
                                <input type="checkbox" name="is_overnight" value="1" class="rounded border-gray-300 text-indigo-600">
                                <span>Shift Malam (Lintas Hari)</span>
                            </label>
                            <button type="submit"
                                class="px-4 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white cursor-pointer">
                                Simpan Kode
                            </button>
                        </div>
                    </form>

                    <div class="space-y-2">
                        @foreach($shiftTypes as $st)
                            <div class="flex items-center justify-between p-3 rounded-xl border border-gray-200 text-xs">
                                <div>
                                    <span class="font-extrabold text-indigo-700 mr-1">[{{ $st->code }}]</span>
                                    <span class="font-bold text-gray-900">{{ $st->name }}</span>
                                    <span class="text-gray-500 ml-2 font-mono">{{ substr($st->start_time, 0, 5) }} - {{ substr($st->end_time, 0, 5) }}</span>
                                </div>
                                <form method="POST" action="{{ route('shift-schedules.shift-types.destroy', $st->id) }}"
                                    onsubmit="return confirm('Hapus kode shift {{ $st->code }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-rose-500 hover:text-rose-700 p-1 cursor-pointer">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function shiftScheduleApp() {
            const availableCodes = @json($shiftTypes->pluck('code')->map(fn($c) => strtoupper($c))->values());

            return {
                uploadModalOpen: false,
                shiftTypeModalOpen: false,

                openUploadModal() {
                    this.uploadModalOpen = true;
                    this.$nextTick(() => {
                        setTimeout(() => {
                            if (typeof $ === 'undefined' || !$.fn.select2) return;
                            const $dialog = $('#upload-shift-dialog');
                            const $proj = $('#upload_project_id');
                            if ($proj.hasClass('select2-hidden-accessible')) {
                                $proj.select2('destroy');
                            }
                            $proj.select2({
                                width: '100%',
                                dropdownParent: $dialog,
                                matcher: window.select2MultiMatcher || undefined,
                            });
                        }, 50);
                    });
                },

                cellClass(code) {
                    if (code === 'P') return 'bg-sky-100 text-sky-900 hover:bg-sky-200 border border-sky-200';
                    if (code === 'M') return 'bg-indigo-100 text-indigo-900 hover:bg-indigo-200 border border-indigo-200';
                    if (code && code !== 'OFF') return 'bg-emerald-100 text-emerald-900 hover:bg-emerald-200 border border-emerald-200';
                    return 'bg-slate-800/90 text-slate-400 hover:bg-slate-700';
                },

                async cycleCell(el) {
                    const teamId = el.dataset.teamId;
                    const date = el.dataset.date;
                    const current = (el.dataset.currentCode || '').toUpperCase();

                    const cycleList = ['', ...availableCodes];
                    const idx = cycleList.indexOf(current);
                    const nextCode = cycleList[(idx + 1) % cycleList.length];

                    try {
                        const res = await fetch('{{ route('shift-schedules.update-cell') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({
                                shift_team_id: teamId,
                                date: date,
                                shift_code: nextCode || 'OFF',
                            }),
                        });

                        const json = await res.json();
                        if (json.success) {
                            el.dataset.currentCode = nextCode;
                            el.querySelector('span').textContent = nextCode;
                            el.className = 'w-full h-8 rounded font-extrabold text-[11px] transition cursor-pointer flex items-center justify-center ' + this.cellClass(nextCode);
                        }
                    } catch (e) {
                        alert('Gagal memperbarui shift sel.');
                    }
                }
            };
        }
    </script>
</x-app-layout>
