{{-- ========================================================================= --}}
{{-- MODAL REPROSES PRESENSI KHUSUS / TANGGAL TERTENTU                         --}}
{{-- ========================================================================= --}}
<div x-show="reprocessModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto"
    aria-labelledby="reprocess-modal-title">

    {{-- Backdrop --}}
    <div x-show="reprocessModalOpen" x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs transition-opacity"
        @click="reprocessModalOpen = false"></div>

    {{-- Modal Card --}}
    <div x-show="reprocessModalOpen"
        id="reprocess-modal-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="reprocess-modal-title"
        class="relative bg-white rounded-2xl text-left shadow-2xl w-full max-w-lg my-8 border border-gray-100 z-10">

        {{-- Modal Header --}}
        <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between rounded-t-2xl">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold text-base shadow-2xs">
                    <i class="fa-solid fa-rotate"></i>
                </span>
                <div>
                    <h3 class="text-base font-bold text-gray-900" id="reprocess-modal-title">
                        Reproses Ulang Presensi Karyawan
                    </h3>
                    <p class="text-xs text-gray-500">
                        Sinkronkan status keterlambatan jika toleransi baru ditetapkan belakangan
                    </p>
                </div>
            </div>
            <button type="button" @click="reprocessModalOpen = false"
                class="p-1.5 text-gray-400 hover:text-gray-600 rounded-lg hover:bg-gray-100 transition cursor-pointer">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        {{-- Modal Form --}}
        <form method="POST" action="{{ route('employee-attendance.reprocess') }}" @submit="isReprocessing = true">
            @csrf

            <div class="p-6 space-y-4">

                {{-- Explanatory Banner --}}
                <div class="p-3.5 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-900 text-xs flex items-start gap-2.5">
                    <i class="fa-solid fa-wand-magic-sparkles text-indigo-600 mt-0.5 shrink-0 text-sm"></i>
                    <div class="leading-relaxed">
                        <span class="font-bold block">Cara Kerja Reproses:</span>
                        <span>Jika karyawan sudah terlanjur melakukan presensi pagi hari dan kemudian HRD menetapkan toleransi keterlambatan khusus (misal karena hujan/banjir mendadak), fitur ini akan menghitung ulang seluruh presensi pada tanggal tersebut agar karyawan yang masuk sebelum batas toleransi menjadi <strong>Tepat Waktu (Dispensasi)</strong>.</span>
                    </div>
                </div>

                {{-- Tanggal Presensi yang Diproses Ulang --}}
                <div>
                    <x-input-label for="modal_rep_date" :value="__('Tanggal Presensi yang Diproses Ulang')" class="text-xs font-semibold text-gray-700 mb-1" />
                    <x-text-input type="date" id="modal_rep_date" name="date" x-model="reprocessForm.date" required class="w-full text-xs" />
                    <p class="text-[10px] text-gray-400 mt-1">Pilih tanggal kehadiran yang ingin disinkronkan ulang.</p>
                </div>

                {{-- Filter Perusahaan (Opsional) --}}
                <div>
                    <x-input-label for="modal_rep_company" :value="__('Filter Perusahaan (Opsional)')" class="text-xs font-semibold text-gray-700 mb-1" />
                    <x-select-input name="company_id" id="modal_rep_company" :noSelect2="true" class="w-full text-xs">
                        <option value="">-- Seluruh Perusahaan --</option>
                        @foreach($companies as $comp)
                            <option value="{{ $comp->id }}">{{ $comp->name }} ({{ $comp->code }})</option>
                        @endforeach
                    </x-select-input>
                </div>

                {{-- Filter Proyek (Opsional) --}}
                <div>
                    <x-input-label for="modal_rep_project" :value="__('Filter Proyek (Opsional)')" class="text-xs font-semibold text-gray-700 mb-1" />
                    <x-select-input name="project_id" id="modal_rep_project" :noSelect2="true" class="w-full text-xs">
                        <option value="">-- Seluruh Proyek --</option>
                        @foreach($projects as $proj)
                            <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                        @endforeach
                    </x-select-input>
                </div>

            </div>

            {{-- Modal Footer --}}
            <div class="px-6 py-4 bg-slate-50 border-t border-gray-100 flex items-center justify-end gap-2.5 rounded-b-2xl">
                <button type="button" @click="reprocessModalOpen = false"
                    class="px-4 py-2 text-xs font-semibold rounded-xl bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit" :disabled="isReprocessing"
                    class="inline-flex items-center gap-2 px-5 py-2 text-xs font-bold rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition cursor-pointer disabled:opacity-50">
                    <span x-show="!isReprocessing" class="flex items-center gap-1.5">
                        <i class="fa-solid fa-rotate"></i>
                        <span>Mulai Reproses Presensi</span>
                    </span>
                    <span x-show="isReprocessing" style="display: none;" class="flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-notch fa-spin"></i>
                        <span>Memproses Sinkronisasi...</span>
                    </span>
                </button>
            </div>
        </form>

    </div>
</div>
