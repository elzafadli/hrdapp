<x-app-layout>
    <div class="py-6 bg-slate-50 min-h-screen" x-data="shiftScheduleListApp()">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Header --}}
            <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 mb-6">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-indigo-100 text-indigo-600">
                            <i class="fa-solid fa-calendar-check text-base"></i>
                        </span>
                        <h1 class="text-xl font-bold text-gray-900 tracking-tight">Daftar Jadwal Shift Tim</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        Rekap seluruh riwayat jadwal shift bulanan yang sudah di-upload atau diatur per Tim & Project.
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <a href="{{ route('shift-teams.index') }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 shadow-2xs transition">
                        <i class="fa-solid fa-people-group text-blue-600"></i>
                        <span>Master Tim</span>
                    </a>

                    <button type="button" @click="openLocationModal()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 shadow-2xs transition cursor-pointer">
                        <i class="fa-solid fa-location-dot text-rose-600"></i>
                        <span>Lokasi Absensi</span>
                    </button>

                    <a href="{{ route('shift-schedules.template', array_filter(['month' => now()->month, 'year' => now()->year, 'project_id' => request('project_id')])) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-50 border border-emerald-200 text-emerald-700 hover:bg-emerald-100 shadow-2xs transition">
                        <i class="fa-solid fa-file-excel"></i>
                        <span>Download Template</span>
                    </a>

                    <button type="button" @click="openUploadModal()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-amber-500 hover:bg-amber-600 text-white shadow-xs transition cursor-pointer">
                        <i class="fa-solid fa-cloud-arrow-up text-xs"></i>
                        <span>Upload Excel</span>
                    </button>

                    <a href="{{ route('shift-schedules.matrix') }}"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Atur / Form Matriks Shift</span>
                    </a>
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

            {{-- Filter Opsional --}}
            <form method="GET" action="{{ route('shift-schedules.index') }}" class="mb-5 bg-white p-4 rounded-2xl border border-gray-100 shadow-xs">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                    <div>
                        <x-input-label for="list_filter_project" :value="__('Filter Project')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="list_filter_project" name="project_id" class="w-full text-xs">
                            <option value="">-- Semua Project --</option>
                            @foreach($projects as $p)
                                <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="list_filter_team" :value="__('Filter Tim')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="list_filter_team" name="team_id" class="w-full text-xs">
                            <option value="">-- Semua Tim --</option>
                            @foreach($teams as $t)
                                <option value="{{ $t->id }}" {{ request('team_id') == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="list_filter_year" :value="__('Tahun')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="list_filter_year" name="year" class="w-full text-xs">
                            <option value="">-- Semua Tahun --</option>
                            @foreach(range(now()->year - 1, now()->year + 2) as $y)
                                <option value="{{ $y }}" {{ request('year') == $y ? 'selected' : '' }}>{{ $y }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-900 text-white transition cursor-pointer">
                            <i class="fa-solid fa-filter text-xs"></i>
                            <span>Filter</span>
                        </button>
                        <a href="{{ route('shift-schedules.index') }}"
                            class="px-3.5 py-2 rounded-xl text-xs font-semibold bg-gray-100 hover:bg-gray-200 text-gray-700 transition">
                            Reset
                        </a>
                    </div>
                </div>
            </form>

            {{-- Tabel List Seluruh Jadwal Shift --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50 border-b border-gray-200 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-list-ul text-indigo-600"></i>
                        <h2 class="text-xs font-bold text-gray-800 uppercase tracking-wider">
                            Riwayat Jadwal Shift Terdaftar ({{ $scheduleSummaries->count() }} Data)
                        </h2>
                    </div>
                </div>

                @if($scheduleSummaries->isEmpty())
                    <div class="p-12 text-center">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-2xl mb-3">
                            <i class="fa-regular fa-calendar-xmark"></i>
                        </div>
                        <h3 class="text-sm font-bold text-gray-900">Belum Ada Jadwal Shift yang Di-upload</h3>
                        <p class="text-xs text-gray-500 mt-1 max-w-md mx-auto">
                            Klik tombol <strong>Upload Excel</strong> untuk mengunggah matriks shift bulanan, atau klik <strong>Atur / Form Matriks Shift</strong> untuk mengisi manual.
                        </p>
                        @if(!$needsMigration)
                            <div class="mt-4 flex items-center justify-center gap-2">
                                <button type="button" @click="openUploadModal()"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition cursor-pointer">
                                    <i class="fa-solid fa-cloud-arrow-up text-xs"></i>
                                    <span>Upload Excel Shift</span>
                                </button>
                                <a href="{{ route('shift-schedules.matrix') }}"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 transition">
                                    <i class="fa-solid fa-table-cells text-xs"></i>
                                    <span>Buka Form Matriks</span>
                                </a>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-600 uppercase tracking-wider font-bold text-[11px] border-b border-gray-200">
                                <tr>
                                    <th class="px-5 py-3.5">Periode Bulan</th>
                                    <th class="px-4 py-3.5">Tim / Regu</th>
                                    <th class="px-4 py-3.5">Project / Perusahaan</th>
                                    <th class="px-4 py-3.5 text-center">Anggota</th>
                                    <th class="px-4 py-3.5">Ringkasan Shift</th>
                                    <th class="px-4 py-3.5 text-center">Terakhir Update</th>
                                    <th class="px-5 py-3.5 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($scheduleSummaries as $item)
                                    <tr class="hover:bg-slate-50/70 transition">
                                        <td class="px-5 py-3.5 whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <span class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-700 flex items-center justify-center font-bold text-xs">
                                                    <i class="fa-regular fa-calendar"></i>
                                                </span>
                                                <div>
                                                    <div class="font-bold text-gray-900">{{ $item->period_label }}</div>
                                                    <div class="text-[10px] text-gray-400">{{ count($item->teams) }} tim • {{ $item->total_days }} sel hari</div>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="px-4 py-3.5">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                @foreach($item->teams as $t)
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-[11px] font-extrabold bg-blue-50 text-blue-800 border border-blue-200">
                                                        <span>{{ $t->name }}</span>
                                                        <span class="text-[10px] font-semibold text-blue-500">({{ $t->member_count }})</span>
                                                    </span>
                                                @endforeach
                                            </div>
                                        </td>

                                        <td class="px-4 py-3.5">
                                            @if($item->project_name)
                                                <div class="font-semibold text-gray-800">{{ $item->project_name }}</div>
                                            @else
                                                <span class="text-gray-400 italic">Global / Semua Project</span>
                                            @endif
                                            @if($item->company_code)
                                                <span class="text-[10px] text-gray-500">PT: {{ $item->company_code }}</span>
                                            @endif
                                        </td>

                                        <td class="px-4 py-3.5 text-center">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700">
                                                <i class="fa-solid fa-users text-[10px] text-blue-600"></i>
                                                {{ $item->total_members }} Org
                                            </span>
                                        </td>

                                        <td class="px-4 py-3.5">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                @if((int)$item->pagi_days > 0)
                                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-sky-100 text-sky-900">
                                                        Pagi (P): {{ $item->pagi_days }}
                                                    </span>
                                                @endif
                                                @if((int)$item->malam_days > 0)
                                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-indigo-100 text-indigo-900">
                                                        Malam (M): {{ $item->malam_days }}
                                                    </span>
                                                @endif
                                                @if((int)$item->active_days > ((int)$item->pagi_days + (int)$item->malam_days))
                                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-100 text-emerald-900">
                                                        Lainnya: {{ (int)$item->active_days - ((int)$item->pagi_days + (int)$item->malam_days) }}
                                                    </span>
                                                @endif
                                                <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-600">
                                                    Off: {{ $item->off_days }}
                                                </span>
                                            </div>
                                        </td>

                                        <td class="px-4 py-3.5 text-center text-[11px] text-gray-500 whitespace-nowrap">
                                            {{ $item->last_updated_at ? \Carbon\Carbon::parse($item->last_updated_at)->format('d/m/Y H:i') : '-' }}
                                        </td>

                                        <td class="px-5 py-3.5 text-center whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button"
                                                    @click="openLocationModal({{ $item->project_id ? (int)$item->project_id : 'null' }}, @js(array_map('strval', $item->team_ids ?? [])))"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 transition cursor-pointer"
                                                    title="Edit Lokasi & Radius Absensi">
                                                    <i class="fa-solid fa-location-dot text-[11px]"></i>
                                                    <span>Lokasi</span>
                                                </button>

                                                <a href="{{ route('shift-schedules.matrix', array_filter([
                                                    'month' => $item->month,
                                                    'year' => $item->year,
                                                    'project_id' => $item->project_id,
                                                ])) }}"
                                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 transition">
                                                    <i class="fa-solid fa-table-cells text-[11px]"></i>
                                                    <span>Lihat / Edit</span>
                                                </a>

                                                <form method="POST" action="{{ route('shift-schedules.destroy-month') }}" class="inline"
                                                    onsubmit="return confirm('Hapus seluruh jadwal shift pada periode {{ $item->period_label }}{{ $item->project_name ? ' (' . addslashes($item->project_name) . ')' : '' }}?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="month" value="{{ $item->month }}">
                                                    <input type="hidden" name="year" value="{{ $item->year }}">
                                                    @if($item->project_id)
                                                        <input type="hidden" name="project_id" value="{{ $item->project_id }}">
                                                    @endif
                                                    <button type="submit"
                                                        class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 transition cursor-pointer"
                                                        title="Hapus jadwal periode ini">
                                                        <i class="fa-regular fa-trash-can text-sm"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- MODAL UPLOAD EXCEL SHIFT --}}
        <div x-show="uploadModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div x-show="uploadModalOpen" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="uploadModalOpen = false"></div>

            <div id="list-upload-shift-dialog" role="dialog" aria-modal="true"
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
                                <x-input-label for="list_upload_month" :value="__('Bulan Jadwal')" :required="true" />
                                <x-select-input id="list_upload_month" name="month" :noSelect2="true" class="w-full text-xs mt-1">
                                    @foreach(range(1, 12) as $m)
                                        <option value="{{ $m }}" {{ (int)now()->month === $m ? 'selected' : '' }}>
                                            {{ \Carbon\Carbon::createFromDate(2026, $m, 1)->locale('id')->translatedFormat('F') }}
                                        </option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <div>
                                <x-input-label for="list_upload_year" :value="__('Tahun')" :required="true" />
                                <x-select-input id="list_upload_year" name="year" :noSelect2="true" class="w-full text-xs mt-1">
                                    @foreach(range(now()->year - 1, now()->year + 2) as $y)
                                        <option value="{{ $y }}" {{ (int)now()->year === $y ? 'selected' : '' }}>{{ $y }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                        </div>

                        <div>
                            <x-input-label for="list_upload_project_id" :value="__('Project (Opsional)')" />
                            <x-select-input id="list_upload_project_id" name="project_id" :noSelect2="true" class="w-full text-xs mt-1">
                                <option value="">-- Semua Project / Global --</option>
                                @foreach($projects as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                                @endforeach
                            </x-select-input>
                            <p class="text-[10px] text-gray-400 mt-1">Jika dipilih, tim baru yang otomatis dibuat akan langsung tertaut ke project ini.</p>
                        </div>

                        <div>
                            <x-input-label for="list_excel_file" :value="__('File Excel (.xlsx / .xls / .csv)')" :required="true" />
                            <input type="file" id="list_excel_file" name="excel_file" accept=".xlsx,.xls,.csv" required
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

        {{-- MODAL EDIT LOKASI & RADIUS ABSENSI --}}
        <div x-show="locationModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div x-show="locationModalOpen" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="locationModalOpen = false"></div>

            <div id="location-modal-dialog" role="dialog" aria-modal="true"
                class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-8 border border-gray-100 z-10">
                <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between rounded-t-2xl">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center">
                            <i class="fa-solid fa-location-dot"></i>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">Edit Lokasi & Radius Absensi Tim</h3>
                            <p class="text-[11px] text-gray-500">Atur koordinat GPS dan radius presensi untuk tim/project jadwal shift ini</p>
                        </div>
                    </div>
                    <button type="button" @click="locationModalOpen = false" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('shift-schedules.location.save') }}">
                    @csrf
                    <input type="hidden" name="id" x-model="locationForm.id">

                    <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
                        <div>
                            <x-input-label for="loc_preset" :value="__('Pilih Lokasi Terdaftar (atau Buat Baru)')" />
                            <x-select-input id="loc_preset" :noSelect2="true" class="w-full text-xs mt-1">
                                <option value="">+ Buat Titik Lokasi Baru</option>
                                @foreach($attendanceSettings ?? collect() as $as)
                                    <option value="{{ $as->id }}">
                                        {{ $as->office_name }}
                                        {{ $as->project ? ' — Project: ' . $as->project->name : ($as->company ? ' — PT: ' . $as->company->code : ' — Global') }}
                                        ({{ $as->radius_meters }}m)
                                    </option>
                                @endforeach
                            </x-select-input>
                        </div>

                        <div>
                            <x-input-label for="loc_office_name" :value="__('Nama Kantor / Titik Lokasi')" :required="true" />
                            <x-text-input id="loc_office_name" name="office_name" type="text" x-model="locationForm.office_name" required
                                placeholder="Contoh: Pos Jaga Site A / Kantor Pusat" class="w-full text-xs mt-1" />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="loc_company_id" :value="__('Perusahaan (Opsional)')" />
                                <x-select-input id="loc_company_id" name="company_id" :noSelect2="true" class="w-full text-xs mt-1">
                                    <option value="">-- Global / Semua PT --</option>
                                    @foreach($companies ?? collect() as $c)
                                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->code }})</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <div>
                                <x-input-label for="loc_project_id" :value="__('Project (Opsional)')" />
                                <x-select-input id="loc_project_id" name="project_id" :noSelect2="true" class="w-full text-xs mt-1">
                                    <option value="">-- Semua Project --</option>
                                    @foreach($projects as $p)
                                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                        </div>

                        <div>
                            <x-input-label for="loc_team_ids" :value="__('Tim Shift yang Menggunakan Lokasi Ini')" />
                            <x-select-input id="loc_team_ids" name="team_ids[]" multiple :noSelect2="true" class="w-full text-xs mt-1">
                                @foreach($teams as $t)
                                    <option value="{{ (string)$t->id }}">
                                        {{ $t->name }}{{ $t->project ? ' (Project: ' . $t->project->name . ')' : '' }}
                                    </option>
                                @endforeach
                            </x-select-input>
                            <p class="text-[10px] text-gray-400 mt-1">Tim yang dipilih otomatis ditautkan ke Project & Perusahaan lokasi ini agar seluruh anggotanya absen di titik ini.</p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <x-input-label for="loc_latitude" :value="__('Latitude')" :required="true" />
                                <x-text-input id="loc_latitude" name="latitude" type="text" x-model="locationForm.latitude" required
                                    placeholder="-6.2000000" class="w-full text-xs mt-1 font-mono" />
                            </div>
                            <div>
                                <x-input-label for="loc_longitude" :value="__('Longitude')" :required="true" />
                                <x-text-input id="loc_longitude" name="longitude" type="text" x-model="locationForm.longitude" required
                                    placeholder="106.8166660" class="w-full text-xs mt-1 font-mono" />
                            </div>
                            <div>
                                <x-input-label for="loc_radius" :value="__('Radius (Meter)')" :required="true" />
                                <x-text-input id="loc_radius" name="radius_meters" type="number" min="10" max="50000"
                                    x-model="locationForm.radius_meters" required class="w-full text-xs mt-1 font-mono" />
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-slate-50 border border-gray-200 flex items-center justify-between gap-3 flex-wrap">
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-gray-700">
                                <input type="checkbox" name="allow_outside_radius" value="1" x-model="locationForm.allow_outside_radius"
                                    class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                                <span>Izinkan presensi di luar radius (dengan keterangan)</span>
                            </label>

                            <a href="{{ route('attendance-settings.index') }}" target="_blank"
                                class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 hover:underline">
                                <i class="fa-solid fa-map-location-dot"></i>
                                <span>Buka Peta Lengkap</span>
                            </a>
                        </div>
                    </div>

                    <div class="px-6 py-4 bg-slate-50 border-t border-gray-100 flex items-center justify-end gap-2 rounded-b-2xl">
                        <button type="button" @click="locationModalOpen = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white shadow-xs cursor-pointer">
                            <i class="fa-solid fa-floppy-disk"></i>
                            <span>Simpan Lokasi Absensi</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @php
        $allLocationsData = ($attendanceSettings ?? collect())->map(fn($s) => [
            'id' => $s->id,
            'company_id' => $s->company_id ? (string)$s->company_id : '',
            'project_id' => $s->project_id ? (string)$s->project_id : '',
            'office_name' => $s->office_name,
            'latitude' => (string)$s->latitude,
            'longitude' => (string)$s->longitude,
            'radius_meters' => (int)$s->radius_meters,
            'allow_outside_radius' => (bool)$s->allow_outside_radius,
        ])->values()->all();

        $allTeamsData = ($teams ?? collect())->map(fn($t) => [
            'id' => (string)$t->id,
            'name' => $t->name,
            'project_id' => $t->project_id ? (string)$t->project_id : '',
        ])->values()->all();
    @endphp

    <script>
        function shiftScheduleListApp() {
            const allLocations = @json($allLocationsData);
            const allTeams = @json($allTeamsData);

            return {
                uploadModalOpen: false,
                locationModalOpen: false,
                locationForm: {
                    id: '',
                    company_id: '',
                    project_id: '',
                    office_name: '',
                    latitude: '-6.2000000',
                    longitude: '106.8166660',
                    radius_meters: 150,
                    allow_outside_radius: true,
                    team_ids: [],
                },

                openUploadModal() {
                    this.uploadModalOpen = true;
                    this.$nextTick(() => {
                        setTimeout(() => {
                            if (typeof $ === 'undefined' || !$.fn.select2) return;
                            const $dialog = $('#list-upload-shift-dialog');
                            const $proj = $('#list_upload_project_id');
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

                openLocationModal(projectId = null, preselectedTeamIds = null) {
                    const matched = projectId
                        ? allLocations.find(l => l.project_id === String(projectId))
                        : allLocations[0];

                    const defaultTeams = Array.isArray(preselectedTeamIds) && preselectedTeamIds.length
                        ? preselectedTeamIds
                        : (matched && matched.project_id
                            ? allTeams.filter(t => t.project_id === matched.project_id).map(t => t.id)
                            : []);

                    if (matched) {
                        this.locationForm = { ...matched, team_ids: defaultTeams };
                    } else {
                        this.locationForm = {
                            id: '',
                            company_id: '',
                            project_id: projectId ? String(projectId) : '',
                            office_name: '',
                            latitude: '-6.2000000',
                            longitude: '106.8166660',
                            radius_meters: 150,
                            allow_outside_radius: true,
                            team_ids: defaultTeams,
                        };
                    }

                    this.locationModalOpen = true;
                    this.$nextTick(() => {
                        setTimeout(() => {
                            this.initLocationSelect2();
                        }, 50);
                    });
                },

                initLocationSelect2() {
                    if (typeof $ === 'undefined' || !$.fn.select2) return;
                    const $dialog = $('#location-modal-dialog');
                    if (!$dialog.length) return;

                    ['#loc_preset', '#loc_company_id', '#loc_project_id', '#loc_team_ids'].forEach((sel) => {
                        if ($(sel).hasClass('select2-hidden-accessible')) {
                            $(sel).select2('destroy');
                        }
                    });

                    const cfg = {
                        width: '100%',
                        dropdownParent: $dialog,
                        matcher: window.select2MultiMatcher || undefined,
                    };

                    $('#loc_preset').select2(cfg).val(this.locationForm.id || '').trigger('change.select2');
                    $('#loc_company_id').select2(cfg).val(this.locationForm.company_id || '').trigger('change.select2');
                    $('#loc_project_id').select2(cfg).val(this.locationForm.project_id || '').trigger('change.select2');
                    $('#loc_team_ids').select2({
                        ...cfg,
                        placeholder: 'Pilih Tim Shift yang terdampak (misal TIM A, TIM B)...',
                        closeOnSelect: false,
                    }).val(this.locationForm.team_ids || []).trigger('change.select2');

                    $('#loc_preset').off('change.loc').on('change.loc', (e) => {
                        const val = e.target.value;
                        const found = allLocations.find(l => String(l.id) === String(val));
                        if (found) {
                            const matchedTeams = found.project_id
                                ? allTeams.filter(t => t.project_id === found.project_id).map(t => t.id)
                                : [];
                            this.locationForm = {
                                ...found,
                                team_ids: matchedTeams.length ? matchedTeams : (this.locationForm.team_ids || []),
                            };
                        } else {
                            this.locationForm = {
                                id: '',
                                company_id: '',
                                project_id: '',
                                office_name: '',
                                latitude: '-6.2000000',
                                longitude: '106.8166660',
                                radius_meters: 150,
                                allow_outside_radius: true,
                                team_ids: this.locationForm.team_ids || [],
                            };
                        }
                        $('#loc_company_id').val(this.locationForm.company_id || '').trigger('change.select2');
                        $('#loc_project_id').val(this.locationForm.project_id || '').trigger('change.select2');
                        $('#loc_team_ids').val(this.locationForm.team_ids || []).trigger('change.select2');
                    });

                    $('#loc_company_id').off('change.loc').on('change.loc', (e) => {
                        this.locationForm.company_id = e.target.value;
                    });
                    $('#loc_project_id').off('change.loc').on('change.loc', (e) => {
                        this.locationForm.project_id = e.target.value;
                    });
                    $('#loc_team_ids').off('change.loc').on('change.loc', () => {
                        this.locationForm.team_ids = $('#loc_team_ids').val() || [];
                    });
                },
            };
        }
    </script>

    @push('styles')
    <style>
        #location-modal-dialog .select2-container--open,
        #list-upload-shift-dialog .select2-container--open {
            width: auto !important;
            max-width: 100% !important;
        }
    </style>
    @endpush
</x-app-layout>
