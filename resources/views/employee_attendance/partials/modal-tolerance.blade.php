{{-- ========================================================================= --}}
{{-- MODAL SETTING TOLERANSI KETERLAMBATAN KHUSUS (DISPENSASI HUJAN/DLL)         --}}
{{-- ========================================================================= --}}
<div x-show="toleranceModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto"
    aria-labelledby="tolerance-modal-title">

    {{-- Backdrop --}}
    <div x-show="toleranceModalOpen" x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs transition-opacity"
        @click="toleranceModalOpen = false"></div>

    {{-- Modal Card --}}
    <div x-show="toleranceModalOpen"
        id="tolerance-modal-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="tolerance-modal-title"
        class="relative bg-white rounded-2xl text-left shadow-2xl w-full max-w-2xl my-8 border border-gray-100 z-10">

        {{-- Modal Header --}}
        <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between rounded-t-2xl">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center font-bold text-base shadow-2xs">
                    <i class="fa-solid fa-clock"></i>
                </span>
                <div>
                    <h3 class="text-base font-bold text-gray-900" id="tolerance-modal-title">
                        Setting Toleransi Keterlambatan (Dispensasi)
                    </h3>
                    <p class="text-xs text-gray-500">
                        Atur batas toleransi jam masuk khusus hari ini atau tanggal tertentu (misal karena hujan / macet)
                    </p>
                </div>
            </div>
            <button type="button" @click="toleranceModalOpen = false"
                class="p-1.5 text-gray-400 hover:text-gray-600 rounded-lg hover:bg-gray-100 transition cursor-pointer">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        {{-- Tab Navigation --}}
        <div class="flex items-center gap-2 px-6 pt-2 bg-slate-50 border-b border-gray-200">
            <button type="button" @click="switchToleranceTab('form')"
                :class="toleranceActiveTab === 'form' 
                    ? 'border-amber-600 text-amber-700 bg-white font-bold shadow-2xs' 
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:bg-gray-100 font-medium'"
                class="inline-flex items-center gap-2 px-4 py-2.5 text-xs border-b-2 rounded-t-xl transition cursor-pointer -mb-px">
                <i class="fa-solid fa-pen-to-square text-xs"></i>
                <span x-text="toleranceForm.id ? 'Edit Toleransi' : 'Form Input Toleransi'">Form Input Toleransi</span>
            </button>
            <button type="button" @click="switchToleranceTab('list')"
                :class="toleranceActiveTab === 'list' 
                    ? 'border-amber-600 text-amber-700 bg-white font-bold shadow-2xs' 
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:bg-gray-100 font-medium'"
                class="inline-flex items-center gap-2 px-4 py-2.5 text-xs border-b-2 rounded-t-xl transition cursor-pointer -mb-px">
                <i class="fa-solid fa-list-check text-xs"></i>
                <span>Daftar Toleransi Periode Ini</span>
                <span class="inline-flex items-center justify-center px-1.5 py-0.5 text-[10px] font-extrabold rounded-full bg-amber-100 text-amber-800">
                    {{ !empty($activeTolerances) ? $activeTolerances->count() : 0 }}
                </span>
            </button>
        </div>

        {{-- TAB 1: FORM INPUT TOLERANSI --}}
        <div x-show="toleranceActiveTab === 'form'">
            <form method="POST" action="{{ route('employee-attendance.tolerance.store') }}" @submit="isSubmittingTolerance = true">
                @csrf

                <div class="p-6 space-y-4 max-h-[68vh] overflow-y-auto">

                    {{-- Notice Info --}}
                    <div class="p-3.5 rounded-xl bg-amber-50/80 border border-amber-200 text-amber-900 text-xs flex items-start gap-2.5">
                        <i class="fa-solid fa-circle-info text-amber-600 mt-0.5 shrink-0 text-sm"></i>
                        <div class="leading-relaxed">
                            <span class="font-bold block">Kebijakan Toleransi Khusus:</span>
                            <span>Karyawan yang melakukan presensi tap masuk sebelum atau pas batas jam toleransi akan dicatat sebagai <strong>Tepat Waktu</strong> (bebas status terlambat & potongan denda keterlambatan).</span>
                        </div>
                    </div>

                    {{-- Baris 1: Tanggal & Batas Jam Masuk --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="modal_tol_date" :value="__('Tanggal Berlaku')" class="text-xs font-semibold text-gray-700 mb-1" />
                            <x-text-input type="date" id="modal_tol_date" name="date" x-model="toleranceForm.date" required class="w-full text-xs" />
                            <p class="text-[10px] text-gray-400 mt-1">Tanggal dispensasi diterapkan.</p>
                        </div>

                        <div>
                            <x-input-label for="modal_tol_time" :value="__('Batas Jam Masuk Toleransi')" class="text-xs font-semibold text-gray-700 mb-1" />
                            <x-text-input type="time" id="modal_tol_time" name="tolerance_time" x-model="toleranceForm.tolerance_time" required class="w-full text-xs" />
                            <div class="flex items-center gap-1.5 mt-1.5">
                                <span class="text-[10px] text-gray-400 font-medium">Batas cepat:</span>
                                <button type="button" @click="toleranceForm.tolerance_time = '08:45'" class="text-[10px] px-1.5 py-0.5 rounded bg-gray-100 hover:bg-gray-200 text-gray-700 font-mono transition">08:45</button>
                                <button type="button" @click="toleranceForm.tolerance_time = '09:00'" class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 hover:bg-amber-200 text-amber-800 font-mono font-bold transition">09:00</button>
                                <button type="button" @click="toleranceForm.tolerance_time = '09:30'" class="text-[10px] px-1.5 py-0.5 rounded bg-gray-100 hover:bg-gray-200 text-gray-700 font-mono transition">09:30</button>
                                <button type="button" @click="toleranceForm.tolerance_time = '10:00'" class="text-[10px] px-1.5 py-0.5 rounded bg-gray-100 hover:bg-gray-200 text-gray-700 font-mono transition">10:00</button>
                            </div>
                        </div>
                    </div>

                    {{-- Baris 2: Alasan Toleransi & Quick Reason Buttons --}}
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <x-input-label for="modal_tol_reason" :value="__('Alasan Toleransi / Dispensasi')" class="text-xs font-semibold text-gray-700" />
                            <span class="text-[10px] text-gray-400">Pilih cepat alasan di bawah:</span>
                        </div>
                        <x-text-input type="text" id="modal_tol_reason" name="reason" x-model="toleranceForm.reason" required
                            placeholder="Contoh: Hari ini hujan deras & akses jalan banjir" class="w-full text-xs" />

                        {{-- Quick Reasons Buttons --}}
                        <div class="flex flex-wrap gap-1.5 pt-2">
                            <button type="button" @click="setQuickReason('Hujan Deras / Akses Banjir', '09:00')"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 transition cursor-pointer">
                                <span>🌧️ Hujan Deras / Akses Banjir</span>
                            </button>
                            <button type="button" @click="setQuickReason('Macet Parah / Penutupan & Rekayasa Jalan', '09:00')"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 transition cursor-pointer">
                                <span>🚗 Macet Total / Rekayasa Jalan</span>
                            </button>
                            <button type="button" @click="setQuickReason('Gangguan KRL / Transportasi Publik', '09:00')"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 transition cursor-pointer">
                                <span>🚆 Kendala Transportasi Publik</span>
                            </button>
                            <button type="button" @click="setQuickReason('Kendala Teknis Mesin / Jaringan Presensi', '09:30')"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-purple-50 hover:bg-purple-100 text-purple-800 border border-purple-200 transition cursor-pointer">
                                <span>⚙️ Kendala Mesin / Jaringan</span>
                            </button>
                        </div>
                    </div>

                    {{-- Baris 3: Cakupan Unit (Perusahaan / Proyek) --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                        <div>
                            <x-input-label for="modal_tol_company" :value="__('Perusahaan (Opsional)')" class="text-xs font-semibold text-gray-700 mb-1" />
                            <x-select-input name="company_id" id="modal_tol_company" :noSelect2="true" class="w-full text-xs">
                                <option value="">-- Berlaku untuk Seluruh Perusahaan --</option>
                                @foreach($companies as $comp)
                                    <option value="{{ $comp->id }}">{{ $comp->name }} ({{ $comp->code }})</option>
                                @endforeach
                            </x-select-input>
                            <p class="text-[10px] text-gray-400 mt-1">Kosongkan jika berlaku global untuk semua karyawan.</p>
                        </div>

                        <div>
                            <x-input-label for="modal_tol_project" :value="__('Proyek (Opsional)')" class="text-xs font-semibold text-gray-700 mb-1" />
                            <x-select-input name="project_id" id="modal_tol_project" :noSelect2="true" class="w-full text-xs">
                                <option value="">-- Berlaku untuk Seluruh Proyek --</option>
                                @foreach($projects as $proj)
                                    <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                                @endforeach
                            </x-select-input>
                            <p class="text-[10px] text-gray-400 mt-1">Kosongkan jika tidak spesifik ke proyek tertentu.</p>
                        </div>
                    </div>

                    {{-- Baris 4: Catatan Tambahan Memo HRD --}}
                    <div>
                        <x-input-label for="modal_tol_notes" :value="__('Catatan Tambahan Memo HRD (Opsional)')" class="text-xs font-semibold text-gray-700 mb-1" />
                        <x-text-input type="text" id="modal_tol_notes" name="notes" x-model="toleranceForm.notes"
                            placeholder="Keterangan tambahan atau nomor instruksi memo manajemen..." class="w-full text-xs" />
                    </div>

                    {{-- Baris 5: Opsi Otomatis Reproses Presensi Eksisting --}}
                    <div class="p-3 rounded-xl bg-slate-50 border border-gray-200">
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="auto_recalculate" value="1" x-model="toleranceForm.auto_recalculate"
                                class="rounded border-gray-300 text-amber-600 focus:ring-amber-500 mt-0.5">
                            <div class="text-xs leading-snug">
                                <span class="font-bold text-gray-800 block">Otomatis Proses Ulang Presensi Eksisting</span>
                                <span class="text-gray-500 text-[11px]">
                                    Jika dicentang, seluruh data presensi karyawan pada tanggal tersebut yang sudah tap sebelum batas jam ini akan <strong>otomatis disinkronkan menjadi Tepat Waktu (Dispensasi)</strong>.
                                </span>
                            </div>
                        </label>
                    </div>

                </div>

                {{-- Modal Footer Form --}}
                <div class="px-6 py-4 bg-slate-50 border-t border-gray-100 flex items-center justify-end gap-2.5 rounded-b-2xl">
                    <button type="button" @click="toleranceModalOpen = false"
                        class="px-4 py-2 text-xs font-semibold rounded-xl bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 transition cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" :disabled="isSubmittingTolerance"
                        class="inline-flex items-center gap-2 px-5 py-2 text-xs font-bold rounded-xl bg-amber-600 hover:bg-amber-700 text-white shadow-xs transition cursor-pointer disabled:opacity-50">
                        <span x-show="!isSubmittingTolerance" class="flex items-center gap-1.5">
                            <i class="fa-solid fa-floppy-disk"></i>
                            <span>Simpan & Terapkan Toleransi</span>
                        </span>
                        <span x-show="isSubmittingTolerance" style="display: none;" class="flex items-center gap-1.5">
                            <i class="fa-solid fa-circle-notch fa-spin"></i>
                            <span>Menyimpan & Memproses...</span>
                        </span>
                    </button>
                </div>
            </form>
        </div>

        {{-- TAB 2: DAFTAR TOLERANSI PERIODE INI --}}
        <div x-show="toleranceActiveTab === 'list'" style="display: none;">
            <div class="p-6 max-h-[68vh] overflow-y-auto space-y-3">
                <div class="flex items-center justify-between pb-1">
                    <p class="text-xs text-gray-500">
                        Daftar toleransi yang terdaftar pada periode: 
                        <strong class="text-gray-800">{{ \Carbon\Carbon::parse($startDateStr)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDateStr)->format('d M Y') }}</strong>
                    </p>
                    <button type="button" @click="openNewToleranceModal()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-500 hover:bg-amber-600 text-white shadow-2xs transition cursor-pointer">
                        <i class="fa-solid fa-plus text-xs"></i>
                        <span>Buat Baru</span>
                    </button>
                </div>

                @if(!empty($activeTolerances) && $activeTolerances->isNotEmpty())
                    <div class="space-y-2.5">
                        @foreach($activeTolerances as $tolItem)
                            <div class="p-3.5 rounded-xl bg-white border border-gray-200 hover:border-amber-300 hover:shadow-xs transition flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2 flex-wrap mb-1">
                                        <span class="font-bold text-gray-900 font-mono text-sm">
                                            {{ \Carbon\Carbon::parse($tolItem->date)->translatedFormat('d M Y') }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-extrabold bg-amber-100 text-amber-900 border border-amber-200">
                                            Batas: {{ substr($tolItem->tolerance_time, 0, 5) }} WIB
                                        </span>
                                        @if($tolItem->company)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 border border-blue-200 text-blue-700">
                                                PT: {{ $tolItem->company->code }}
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600">
                                                Semua PT
                                            </span>
                                        @endif
                                        @if($tolItem->project)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 border border-emerald-200 text-emerald-700">
                                                Proyek: {{ $tolItem->project->name }}
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-xs font-semibold text-gray-800">{{ $tolItem->reason }}</p>
                                    @if($tolItem->notes)
                                        <p class="text-[11px] text-gray-500 italic mt-0.5">Catatan: {{ $tolItem->notes }}</p>
                                    @endif
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0 self-end sm:self-center">
                                    {{-- Tombol Reproses --}}
                                    <button type="button" @click="openReprocessModal('{{ $tolItem->date->toDateString() }}')"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 transition cursor-pointer"
                                        title="Reproses presensi karyawan tanggal ini">
                                        <i class="fa-solid fa-rotate text-xs"></i>
                                        <span>Reproses</span>
                                    </button>

                                    {{-- Tombol Edit --}}
                                    <button type="button" @click="openEditToleranceModal(@json($tolItem))"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 transition cursor-pointer"
                                        title="Ubah toleransi ini">
                                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                                        <span>Ubah</span>
                                    </button>

                                    {{-- Tombol Hapus --}}
                                    <form method="POST" action="{{ route('employee-attendance.tolerance.destroy', $tolItem->id) }}" class="inline"
                                        onsubmit="return confirm('Hapus kebijakan toleransi untuk tanggal {{ \Carbon\Carbon::parse($tolItem->date)->translatedFormat('d M Y') }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 transition cursor-pointer" title="Hapus toleransi">
                                            <i class="fa-regular fa-trash-can text-sm"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="p-8 text-center bg-slate-50 rounded-2xl border border-dashed border-gray-200">
                        <div class="w-12 h-12 mx-auto rounded-full bg-amber-100 text-amber-600 flex items-center justify-center text-xl mb-3">
                            <i class="fa-regular fa-calendar-xmark"></i>
                        </div>
                        <h4 class="text-sm font-bold text-gray-800">Belum Ada Toleransi Khusus</h4>
                        <p class="text-xs text-gray-500 mt-1 max-w-sm mx-auto">
                            Belum ada pengaturan dispensasi keterlambatan yang dicatat pada periode ini.
                        </p>
                        <button type="button" @click="openNewToleranceModal()"
                            class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-amber-500 hover:bg-amber-600 text-white shadow-xs transition cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>Buat Toleransi Baru Sekarang</span>
                        </button>
                    </div>
                @endif
            </div>

            {{-- Modal Footer List --}}
            <div class="px-6 py-4 bg-slate-50 border-t border-gray-100 flex items-center justify-between rounded-b-2xl">
                <button type="button" @click="toleranceModalOpen = false"
                    class="px-4 py-2 text-xs font-semibold rounded-xl bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 transition cursor-pointer">
                    Tutup
                </button>
                <button type="button" @click="openNewToleranceModal()"
                    class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold rounded-xl bg-amber-600 hover:bg-amber-700 text-white shadow-xs transition cursor-pointer">
                    <i class="fa-solid fa-plus text-xs"></i>
                    <span>Tambah Toleransi Lain</span>
                </button>
            </div>
        </div>

    </div>
</div>
