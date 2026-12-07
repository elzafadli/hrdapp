<x-app-layout>
    <div class="py-6 bg-slate-50 min-h-screen" x-data="shiftTeamApp()">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Header --}}
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <div>
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-blue-100 text-blue-600">
                            <i class="fa-solid fa-people-group text-base"></i>
                        </span>
                        <h1 class="text-xl font-bold text-gray-900 tracking-tight">Master Tim Shift</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        Kelompokkan karyawan ke dalam Tim / Regu (misal TIM A, TIM B, TIM C) agar jadwal shift cukup di-upload per tim.
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <a href="{{ route('shift-schedules.index') }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 shadow-2xs transition">
                        <i class="fa-solid fa-calendar-week text-indigo-600"></i>
                        <span>Jadwal & Upload Shift Tim</span>
                    </a>
                    <button type="button" @click="openCreateModal()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs transition cursor-pointer">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Tambah Tim Baru</span>
                    </button>
                </div>
            </div>

            @if($needsMigration)
                <div class="mb-5 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600 text-base mt-0.5"></i>
                    <div>
                        <strong class="block font-bold">Database Belum Dimigrasi</strong>
                        <span>Silakan jalankan <code class="px-1.5 py-0.5 rounded bg-amber-100 font-mono">php artisan migrate</code> terlebih dahulu untuk membuat tabel <code>shift_teams</code>, <code>shift_team_members</code>, <code>shift_types</code>, dan <code>shift_team_schedules</code>.</span>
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

            @if($errors->any())
                <div class="mb-5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs shadow-xs">
                    <strong class="block font-bold mb-1">Validasi Gagal:</strong>
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Filter Bar --}}
            <form method="GET" action="{{ route('shift-teams.index') }}" class="mb-6 bg-white p-4 rounded-2xl border border-gray-100 shadow-xs">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                    <div>
                        <x-input-label for="filter_search" :value="__('Cari Tim / Karyawan')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-text-input id="filter_search" name="search" type="text" value="{{ request('search') }}"
                            placeholder="Nama tim atau nama karyawan..." class="w-full text-xs" />
                    </div>
                    <div>
                        <x-input-label for="filter_company" :value="__('Perusahaan')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="filter_company" name="company_id" class="w-full text-xs">
                            <option value="">-- Semua Perusahaan --</option>
                            @foreach($companies as $c)
                                <option value="{{ $c->id }}" {{ request('company_id') == $c->id ? 'selected' : '' }}>
                                    {{ $c->name }} ({{ $c->code }})
                                </option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="filter_project" :value="__('Proyek')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-select-input id="filter_project" name="project_id" class="w-full text-xs">
                            <option value="">-- Semua Proyek --</option>
                            @foreach($projects as $p)
                                <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>
                                    {{ $p->name }}
                                </option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-900 text-white transition cursor-pointer">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                            <span>Filter</span>
                        </button>
                        <a href="{{ route('shift-teams.index') }}"
                            class="px-3.5 py-2 rounded-xl text-xs font-semibold bg-gray-100 hover:bg-gray-200 text-gray-700 transition">
                            Reset
                        </a>
                    </div>
                </div>
            </form>

            {{-- Teams Grid --}}
            @if($teams->isEmpty())
                <div class="bg-white rounded-2xl border border-dashed border-gray-300 p-10 text-center">
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl mb-3">
                        <i class="fa-solid fa-people-group"></i>
                    </div>
                    <h3 class="text-sm font-bold text-gray-900">Belum Ada Tim Shift</h3>
                    <p class="text-xs text-gray-500 mt-1 max-w-md mx-auto">
                        Buat tim terlebih dahulu (misal: <strong>TIM A</strong>, <strong>TIM B</strong>, <strong>TIM C</strong>) lalu masukkan daftar karyawan ke masing-masing tim.
                    </p>
                    @if(!$needsMigration)
                        <button type="button" @click="openCreateModal()"
                            class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Buat Tim Pertama</span>
                        </button>
                    @endif
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach($teams as $team)
                        @php
                            $colorMap = [
                                'blue'    => 'bg-blue-100 text-blue-700 border-blue-200',
                                'emerald' => 'bg-emerald-100 text-emerald-700 border-emerald-200',
                                'purple'  => 'bg-purple-100 text-purple-700 border-purple-200',
                                'amber'   => 'bg-amber-100 text-amber-800 border-amber-200',
                                'rose'    => 'bg-rose-100 text-rose-700 border-rose-200',
                                'indigo'  => 'bg-indigo-100 text-indigo-700 border-indigo-200',
                            ];
                            $badgeStyle = $colorMap[$team->color] ?? $colorMap['blue'];
                        @endphp
                        <div class="bg-white rounded-2xl border border-gray-100 shadow-xs flex flex-col justify-between overflow-hidden hover:shadow-md transition">
                            <div class="p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="px-2.5 py-1 rounded-lg text-xs font-extrabold border {{ $badgeStyle }}">
                                                {{ $team->name }}
                                            </span>
                                            @if(!$team->is_active)
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-500">Nonaktif</span>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-2 mt-2 flex-wrap text-[11px] text-gray-500">
                                            @if($team->company)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-medium">
                                                    <i class="fa-regular fa-building text-[10px]"></i> {{ $team->company->code }}
                                                </span>
                                            @endif
                                            @if($team->project)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-medium">
                                                    <i class="fa-solid fa-diagram-project text-[10px]"></i> {{ $team->project->name }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 shrink-0">
                                        <i class="fa-solid fa-users text-[10px] text-blue-600"></i>
                                        {{ $team->employees_count }} Orang
                                    </span>
                                </div>

                                @if($team->description)
                                    <p class="text-xs text-gray-500 mt-2.5">{{ $team->description }}</p>
                                @endif

                                {{-- Daftar Anggota Tim --}}
                                <div class="mt-4 pt-3 border-t border-gray-100">
                                    <div class="text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Anggota Tim:</div>
                                    @if($team->employees->isEmpty())
                                        <p class="text-xs text-gray-400 italic">Belum ada karyawan di tim ini.</p>
                                    @else
                                        <div class="flex flex-wrap gap-1.5 max-h-36 overflow-y-auto pr-1">
                                            @foreach($team->employees as $emp)
                                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] font-medium bg-slate-50 border border-gray-200 text-gray-800"
                                                    title="NIK: {{ $emp->nik_karyawan ?? '-' }} • {{ $emp->jabatan?->jabatan ?? '-' }}">
                                                    <i class="fa-regular fa-user text-[10px] text-gray-400"></i>
                                                    <span>{{ $emp->name }}</span>
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Card Actions --}}
                            <div class="px-5 py-3 bg-slate-50 border-t border-gray-100 flex items-center justify-between gap-2">
                                <button type="button"
                                    @click="openMembersModal({{ $team->id }}, @js($team->name), @js($team->employees->pluck('id')->map(fn($id) => (string)$id)->values()))"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-2xs transition cursor-pointer">
                                    <i class="fa-solid fa-user-plus text-[11px]"></i>
                                    <span>Atur Anggota</span>
                                </button>

                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                        @click="openEditModal(@js([
                                            'id' => $team->id,
                                            'name' => $team->name,
                                            'code' => $team->code,
                                            'company_id' => $team->company_id ? (string)$team->company_id : '',
                                            'project_id' => $team->project_id ? (string)$team->project_id : '',
                                            'color' => $team->color ?? 'blue',
                                            'description' => $team->description ?? '',
                                            'is_active' => (bool)$team->is_active,
                                            'emp_ids' => $team->employees->pluck('id')->map(fn($id) => (string)$id)->values()->all(),
                                        ]))"
                                        class="p-1.5 rounded-lg text-slate-600 hover:bg-slate-200 transition cursor-pointer" title="Edit Tim">
                                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                                    </button>

                                    <form method="POST" action="{{ route('shift-teams.destroy', $team->id) }}" class="inline"
                                        onsubmit="return confirm('Hapus Tim {{ addslashes($team->name) }} beserta jadwal shift tim ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 transition cursor-pointer" title="Hapus Tim">
                                            <i class="fa-regular fa-trash-can text-xs"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- MODAL CREATE / EDIT TIM --}}
        <div x-show="teamModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div x-show="teamModalOpen" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="teamModalOpen = false"></div>

            <div id="team-modal-dialog" role="dialog" aria-modal="true"
                class="relative bg-white rounded-2xl shadow-2xl w-full max-w-3xl my-8 border border-gray-100 z-10">
                <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between rounded-t-2xl">
                    <h3 class="text-base font-bold text-gray-900" x-text="isEdit ? 'Edit Tim Shift' : 'Tambah Tim Shift Baru'"></h3>
                    <button type="button" @click="teamModalOpen = false" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <form method="POST" :action="isEdit ? '{{ url('shift-teams') }}/' + form.id : '{{ route('shift-teams.store') }}'">
                    @csrf
                    <input type="hidden" name="sync_members" value="1">
                    <template x-if="isEdit">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="team_name" :value="__('Nama Tim (Sesuai Excel)')" :required="true" />
                                <x-text-input id="team_name" name="name" type="text" x-model="form.name" required
                                    placeholder="Contoh: TIM A" class="w-full text-xs mt-1" />
                            </div>
                            <div>
                                <x-input-label for="team_code" :value="__('Kode Tim (Opsional)')" />
                                <x-text-input id="team_code" name="code" type="text" x-model="form.code"
                                    placeholder="Otomatis jika kosong" class="w-full text-xs mt-1" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="team_company_id" :value="__('Perusahaan (Opsional)')" />
                                <x-select-input id="team_company_id" name="company_id" :noSelect2="true" class="w-full text-xs mt-1">
                                    <option value="">-- Semua Perusahaan --</option>
                                    @foreach($companies as $c)
                                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->code }})</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <div>
                                <x-input-label for="team_project_id" :value="__('Proyek (Opsional)')" />
                                <x-select-input id="team_project_id" name="project_id" :noSelect2="true" class="w-full text-xs mt-1">
                                    <option value="">-- Semua Proyek --</option>
                                    @foreach($projects as $p)
                                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="team_color" :value="__('Warna Badge Tim')" />
                                <x-select-input id="team_color" name="color" :noSelect2="true" class="w-full text-xs mt-1">
                                    <option value="blue">Biru</option>
                                    <option value="emerald">Hijau (Emerald)</option>
                                    <option value="purple">Ungu (Purple)</option>
                                    <option value="amber">Kuning (Amber)</option>
                                    <option value="indigo">Indigo</option>
                                    <option value="rose">Merah (Rose)</option>
                                </x-select-input>
                            </div>
                            <div class="flex items-end pb-2">
                                <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-gray-700">
                                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active"
                                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                    <span>Tim Aktif</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <x-input-label for="team_emp_ids" :value="__('Anggota Karyawan dalam Tim (Opsional)')" />
                            <x-select-input id="team_emp_ids" name="emp_ids[]" multiple :noSelect2="true" class="w-full text-xs mt-1">
                                @foreach($employees as $emp)
                                    <option value="{{ $emp->id }}">
                                        {{ $emp->name }} — {{ $emp->nik_karyawan ?? '-' }}{{ $emp->jabatan?->jabatan ? ' (' . $emp->jabatan->jabatan . ')' : '' }}
                                    </option>
                                @endforeach
                            </x-select-input>
                            <p class="text-[11px] text-gray-400 mt-1">Bisa pilih banyak karyawan sekaligus (ketik nama atau NIK untuk mencari).</p>
                        </div>

                        <div>
                            <x-input-label for="team_description" :value="__('Keterangan (Opsional)')" />
                            <x-text-input id="team_description" name="description" type="text" x-model="form.description"
                                placeholder="Contoh: Regu Security / Operator Lapangan..." class="w-full text-xs mt-1" />
                        </div>
                    </div>

                    <div class="px-6 py-4 bg-slate-50 border-t border-gray-100 flex items-center justify-end gap-2 rounded-b-2xl">
                        <button type="button" @click="teamModalOpen = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-5 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs cursor-pointer">
                            Simpan Tim
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- MODAL ATUR ANGGOTA TIM (MULTI-SELECT SELECT2) --}}
        <div x-show="membersModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div x-show="membersModalOpen" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" @click="membersModalOpen = false"></div>

            <div id="members-modal-dialog" role="dialog" aria-modal="true"
                class="relative bg-white rounded-2xl shadow-2xl w-full max-w-3xl my-8 border border-gray-100 z-10">
                <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between rounded-t-2xl">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">
                            Atur Anggota Tim: <span class="text-blue-600" x-text="membersTeamName"></span>
                        </h3>
                        <p class="text-xs text-gray-500">Pilih banyak karyawan sekaligus menggunakan pencarian Select2 agar jadwal shift tim otomatis berlaku ke seluruh anggota.</p>
                    </div>
                    <button type="button" @click="membersModalOpen = false" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <form method="POST" :action="'{{ url('shift-teams') }}/' + membersTeamId + '/members'">
                    @csrf
                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between">
                            <x-input-label for="members_emp_select" :value="__('Pilih Anggota Karyawan')" class="text-xs font-semibold text-gray-700" />
                            <div class="flex items-center gap-3 text-xs">
                                <span class="text-gray-500">Terpilih: <strong class="text-blue-600" x-text="selectedEmpIds.length"></strong> karyawan</span>
                                <button type="button" @click="clearMembersSelect()" class="text-rose-600 hover:underline font-semibold cursor-pointer">Kosongkan Pilihan</button>
                            </div>
                        </div>

                        <div>
                            <x-select-input id="members_emp_select" name="emp_ids[]" multiple :noSelect2="true" class="w-full text-xs">
                                @foreach($employees as $emp)
                                    <option value="{{ (string)$emp->id }}">
                                        {{ $emp->name }} — NIK: {{ $emp->nik_karyawan ?? '-' }}{{ $emp->jabatan?->jabatan ? ' • ' . $emp->jabatan->jabatan : '' }}{{ $emp->project ? ' • ' . $emp->project->name : '' }}
                                    </option>
                                @endforeach
                            </x-select-input>
                        </div>
                    </div>

                    <div class="px-6 py-4 bg-slate-50 border-t border-gray-100 flex items-center justify-end gap-2 rounded-b-2xl">
                        <button type="button" @click="membersModalOpen = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs cursor-pointer">
                            <i class="fa-solid fa-floppy-disk"></i>
                            <span>Simpan Anggota Tim</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function shiftTeamApp() {
            return {
                teamModalOpen: false,
                isEdit: false,
                form: {
                    id: null,
                    name: '',
                    code: '',
                    company_id: '',
                    project_id: '',
                    color: 'blue',
                    description: '',
                    is_active: true,
                    emp_ids: [],
                },

                membersModalOpen: false,
                membersTeamId: null,
                membersTeamName: '',
                selectedEmpIds: [],

                openCreateModal() {
                    this.isEdit = false;
                    this.form = {
                        id: null,
                        name: '',
                        code: '',
                        company_id: '',
                        project_id: '',
                        color: 'blue',
                        description: '',
                        is_active: true,
                        emp_ids: [],
                    };
                    this.teamModalOpen = true;
                    this.$nextTick(() => {
                        setTimeout(() => {
                            this.initTeamModalSelect2();
                        }, 50);
                    });
                },

                openEditModal(team) {
                    this.isEdit = true;
                    this.form = { ...team, emp_ids: Array.isArray(team.emp_ids) ? team.emp_ids : [] };
                    this.teamModalOpen = true;
                    this.$nextTick(() => {
                        setTimeout(() => {
                            this.initTeamModalSelect2();
                        }, 50);
                    });
                },

                openMembersModal(teamId, teamName, empIds) {
                    this.membersTeamId = teamId;
                    this.membersTeamName = teamName;
                    this.selectedEmpIds = Array.isArray(empIds) ? empIds : [];
                    this.membersModalOpen = true;
                    this.$nextTick(() => {
                        setTimeout(() => {
                            this.initMembersModalSelect2();
                        }, 50);
                    });
                },

                initTeamModalSelect2() {
                    if (typeof $ === 'undefined' || !$.fn.select2) return;
                    const $dialog = $('#team-modal-dialog');
                    if (!$dialog.length) return;

                    ['#team_company_id', '#team_project_id', '#team_color', '#team_emp_ids'].forEach((sel) => {
                        if ($(sel).hasClass('select2-hidden-accessible')) {
                            $(sel).select2('destroy');
                        }
                    });

                    const baseConfig = {
                        width: '100%',
                        dropdownParent: $dialog,
                        matcher: window.select2MultiMatcher || undefined,
                    };

                    $('#team_company_id').select2(baseConfig).val(this.form.company_id || '').trigger('change.select2');
                    $('#team_project_id').select2(baseConfig).val(this.form.project_id || '').trigger('change.select2');
                    $('#team_color').select2(baseConfig).val(this.form.color || 'blue').trigger('change.select2');
                    $('#team_emp_ids').select2({
                        ...baseConfig,
                        placeholder: 'Pilih satu atau lebih karyawan...',
                        closeOnSelect: false,
                    }).val(this.form.emp_ids || []).trigger('change.select2');
                },

                initMembersModalSelect2() {
                    if (typeof $ === 'undefined' || !$.fn.select2) return;
                    const $dialog = $('#members-modal-dialog');
                    if (!$dialog.length) return;

                    const $sel = $('#members_emp_select');
                    if ($sel.hasClass('select2-hidden-accessible')) {
                        $sel.select2('destroy');
                    }

                    $sel.select2({
                        width: '100%',
                        dropdownParent: $dialog,
                        placeholder: 'Ketik nama / NIK karyawan untuk memilih...',
                        closeOnSelect: false,
                        matcher: window.select2MultiMatcher || undefined,
                    }).val(this.selectedEmpIds || []).trigger('change.select2');

                    $sel.off('change.members').on('change.members', () => {
                        this.selectedEmpIds = $sel.val() || [];
                    });
                },

                clearMembersSelect() {
                    this.selectedEmpIds = [];
                    if (typeof $ !== 'undefined' && $('#members_emp_select').length) {
                        $('#members_emp_select').val([]).trigger('change');
                    }
                }
            };
        }
    </script>

    @push('styles')
    <style>
        #team-modal-dialog .select2-container--open,
        #members-modal-dialog .select2-container--open {
            width: auto !important;
            max-width: 100% !important;
        }
        #team-modal-dialog .select2-selection--multiple,
        #members-modal-dialog .select2-selection--multiple {
            min-height: 44px !important;
            padding: 0.35rem 0.5rem !important;
            border: 1px solid #d1d5db !important;
            border-radius: 0.5rem !important;
            font-size: 0.75rem !important;
        }
        #team-modal-dialog .select2-selection--multiple .select2-selection__choice,
        #members-modal-dialog .select2-selection--multiple .select2-selection__choice {
            background-color: #eff6ff !important;
            border: 1px solid #bfdbfe !important;
            color: #1d4ed8 !important;
            font-weight: 600 !important;
            border-radius: 0.375rem !important;
            padding: 2px 8px !important;
            font-size: 0.75rem !important;
        }
    </style>
    @endpush
</x-app-layout>
