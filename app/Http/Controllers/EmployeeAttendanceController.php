<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceTolerance;
use App\Models\Company;
use App\Models\EmpData;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestDate;
use App\Models\Project;
use App\Models\ShiftTeamMember;
use App\Models\ShiftTeamSchedule;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class EmployeeAttendanceController extends Controller
{
    /**
     * Tampilan Rekap Presensi Karyawan & Monitoring Klarifikasi Terlambat.
     */
    public function index(Request $request)
    {
        [$startDate, $endDate] = $this->resolveDateRange($request);
        $startDateStr = $startDate->toDateString();
        $endDateStr = $endDate->toDateString();

        $todayStr = Carbon::today()->toDateString();
        $companies = Schema::hasTable('companies') ? Company::orderBy('name')->get() : collect();
        $projects = Schema::hasTable('projects') ? Project::orderBy('name')->get() : collect();

        $activeTolerances = collect();
        $todayTolerance = null;
        if (Schema::hasTable('attendance_tolerances')) {
            $activeTolerances = AttendanceTolerance::with(['company', 'project', 'creator'])
                ->whereBetween('date', [$startDateStr, $endDateStr])
                ->orderBy('date', 'desc')
                ->get();

            $todayTolerance = AttendanceTolerance::where('date', $todayStr)->where('is_active', true)->first();
        }

        return view('employee_attendance.index', [
            'startDateStr'     => $startDateStr,
            'endDateStr'       => $endDateStr,
            'companies'        => $companies,
            'projects'         => $projects,
            'activeTolerances' => $activeTolerances,
            'todayTolerance'   => $todayTolerance,
            'todayStr'         => $todayStr,
        ]);
    }

    /**
     * Endpoint JSON untuk memuat data rekapitulasi presensi secara client-side.
     */
    public function recapData(Request $request)
    {
        $data = $this->buildRecapData($request, false, false);

        $rows = collect($data['recapData'])->map(function ($row) {
            return [
                'emp_id'             => $row->emp_id,
                'nama'               => $row->nama,
                'initial'            => strtoupper(substr($row->nama, 0, 1)),
                'jabatan'            => $row->jabatan ?? '-',
                'nid'                => (string) $row->nid,
                'jam_kerja_label'    => $row->jam_kerja_label ?? '-',
                'jam_kerja_time'     => $row->jam_kerja_time ?? '',
                'is_shift'           => (bool) ($row->is_shift ?? false),
                'jumlah_hari_kerja'  => (int) $row->jumlah_hari_kerja,
                'total_masuk'        => (int) $row->total_masuk,
                'jumlah_tepat_waktu' => (int) $row->jumlah_tepat_waktu,
                'total_izin_cuti'    => (int) $row->total_izin_cuti,
                'tidak_klarifikasi'  => (int) $row->tidak_klarifikasi,
                'total_tidak_masuk'  => (int) $row->total_tidak_masuk,
            ];
        })->values();

        return response()->json([
            'startDateStr' => $data['startDateStr'],
            'endDateStr'   => $data['endDateStr'],
            'rows'         => $rows,
        ]);
    }

    /**
     * Resolve rentang tanggal filter atau default cut-off tanggal 25.
     */
    protected function resolveDateRange(Request $request): array
    {
        if ($request->filled('start_date') && $request->filled('end_date')) {
            return [
                Carbon::parse($request->input('start_date'))->startOfDay(),
                Carbon::parse($request->input('end_date'))->endOfDay(),
            ];
        }

        $now = Carbon::today();
        if ($now->day < 25) {
            return [
                $now->copy()->subMonth()->day(25)->startOfDay(),
                $now->copy()->day(25)->endOfDay(),
            ];
        }

        return [
            $now->copy()->day(25)->startOfDay(),
            $now->copy()->addMonth()->day(25)->endOfDay(),
        ];
    }

    /**
     * Simpan / Perbarui Toleransi Keterlambatan Khusus Harian (misal Hari Ini Hujan, Banjir, Kendala Sistem).
     */
    public function storeTolerance(Request $request)
    {
        $validated = $request->validate([
            'date'             => 'required|date',
            'tolerance_time'   => 'required',
            'reason'           => 'required|string|max:255',
            'company_id'       => 'nullable|exists:companies,id',
            'project_id'       => 'nullable|exists:projects,id',
            'notes'            => 'nullable|string|max:1000',
            'auto_recalculate' => 'nullable',
        ], [
            'date.required'           => 'Tanggal toleransi wajib dipilih.',
            'tolerance_time.required' => 'Batas jam toleransi wajib diisi.',
            'reason.required'         => 'Alasan dispensasi / toleransi wajib diisi.',
        ]);

        $toleranceTime = $validated['tolerance_time'];
        if (strlen($toleranceTime) === 5) {
            $toleranceTime .= ':00';
        }

        $tolerance = AttendanceTolerance::updateOrCreate(
            [
                'date'       => $validated['date'],
                'company_id' => $validated['company_id'] ?: null,
                'project_id' => $validated['project_id'] ?: null,
            ],
            [
                'tolerance_time'   => $toleranceTime,
                'reason'           => $validated['reason'],
                'notes'            => $validated['notes'] ?? null,
                'auto_recalculate' => $request->boolean('auto_recalculate', true),
                'created_by'       => auth()->id(),
                'is_active'        => true,
            ]
        );

        $reprocessedCount = 0;
        if ($request->boolean('auto_recalculate', true)) {
            $reprocessedCount = $this->applyToleranceToDate(
                $tolerance->date->toDateString(),
                $tolerance->tolerance_time,
                $tolerance->reason,
                $tolerance->company_id,
                $tolerance->project_id
            );
        }

        $formattedDate = Carbon::parse($tolerance->date)->translatedFormat('d F Y');
        $msg = "Kebijakan toleransi keterlambatan untuk tanggal {$formattedDate} berhasil disimpan (Batas: " . substr($tolerance->tolerance_time, 0, 5) . " WIB, Alasan: {$tolerance->reason}).";
        if ($reprocessedCount > 0) {
            $msg .= " Sebanyak {$reprocessedCount} presensi karyawan pada tanggal tersebut telah otomatis diproses ulang!";
        }

        return back()->with('success', $msg);
    }

    /**
     * Reproses Ulang Presensi Karyawan untuk Menyesuaikan dengan Toleransi / Dispensasi.
     * Berguna jika presensi sudah terlanjur tercatat dan toleransi baru diinput belakangan.
     */
    public function reprocessTolerance(Request $request)
    {
        $date = $request->input('date', Carbon::today()->toDateString());
        $companyId = $request->filled('company_id') ? (int) $request->input('company_id') : null;
        $projectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;

        // Cari toleransi spesifik atau toleransi yang berlaku pada tanggal ini
        $query = AttendanceTolerance::where('date', $date)->where('is_active', true);
        if ($companyId) {
            $query->where('company_id', $companyId);
        }
        if ($projectId) {
            $query->where('project_id', $projectId);
        }
        $tolerance = $query->first() ?? AttendanceTolerance::getToleranceForDate($date);

        $toleranceTime = $tolerance ? $tolerance->tolerance_time : '08:30:00';
        $reason = $tolerance ? $tolerance->reason : 'Pemberian Toleransi / Dispensasi';

        $updatedCount = $this->applyToleranceToDate($date, $toleranceTime, $reason, $companyId, $projectId);

        $formattedDate = Carbon::parse($date)->translatedFormat('d F Y');
        $msg = "Proses ulang presensi tanggal {$formattedDate} berhasil: {$updatedCount} data presensi disinkronkan dengan batas toleransi " . substr($toleranceTime, 0, 5) . " WIB ({$reason}).";

        return back()->with('success', $msg);
    }

    /**
     * Batalkan / Hapus Kebijakan Toleransi.
     */
    public function destroyTolerance(AttendanceTolerance $tolerance)
    {
        $date = $tolerance->date->toDateString();
        $tolerance->delete();

        return back()->with('success', 'Kebijakan toleransi untuk tanggal ' . Carbon::parse($date)->translatedFormat('d F Y') . ' berhasil dihapus.');
    }

    /**
     * Eksekusi penyesuaian status presensi pada tanggal tertentu berdasarkan batas jam toleransi.
     */
    protected function applyToleranceToDate(string $date, string $toleranceTime, string $reason, ?int $companyId = null, ?int $projectId = null): int
    {
        if (!Schema::hasTable('attendances')) {
            return 0;
        }

        if (strlen($toleranceTime) === 5) {
            $toleranceTime .= ':00';
        }

        $query = Attendance::with('shiftType')->where('date', $date)->whereNotNull('check_in_time');

        // Filter berdasarkan company atau project jika ditentukan
        if ($companyId || $projectId) {
            $query->whereHas('employee', function ($q) use ($companyId, $projectId) {
                if ($companyId) {
                    $q->where('company_id', $companyId);
                }
                if ($projectId) {
                    $q->where('project_id', $projectId);
                }
            });
        }

        $attendances = $query->get();
        $updatedCount = 0;
        $dispTag = "[Dispensasi: {$reason} s/d " . substr($toleranceTime, 0, 5) . "]";

        foreach ($attendances as $att) {
            // Jangan paksa tandai terlambat jika karyawan sedang jadwal shift (mis. Shift Malam 20:00) saat reproses toleransi pagi
            if (($att->schedule_mode ?? null) === 'shift' && $att->shiftType) {
                $shiftStart = substr($att->shiftType->start_time, 0, 5) . ':00';
                if ($shiftStart > $toleranceTime) {
                    continue;
                }
            }

            $checkIn = strlen($att->check_in_time) === 5 ? "{$att->check_in_time}:00" : $att->check_in_time;
            $changed = false;

            // Karyawan masuk sebelum atau pas batas toleransi
            if ($checkIn <= $toleranceTime) {
                if ($att->check_in_status === 'late' || $att->status === 'late') {
                    $att->check_in_status = 'on_time';
                    if ($att->status === 'late') {
                        $att->status = 'present';
                    }
                    if (!str_contains($att->check_in_notes ?? '', 'Dispensasi')) {
                        $att->check_in_notes = trim(($att->check_in_notes ? $att->check_in_notes . ' | ' : '') . $dispTag);
                    }
                    $changed = true;
                }
            } else {
                // Karyawan masuk melebihi batas toleransi
                if ($att->check_in_status === 'on_time') {
                    $att->check_in_status = 'late';
                    if ($att->status === 'present') {
                        $att->status = 'late';
                    }
                    $changed = true;
                }
            }

            if ($changed) {
                $att->save();
                $updatedCount++;
            }
        }

        return $updatedCount;
    }

    /**
     * Ekspor Rekap Presensi & Rincian Keterlambatan ke Excel (.xlsx).
     */
    public function export(Request $request)
    {
        $data = $this->buildRecapData($request, false);
        $recapData = $data['recapData'];
        $startDateStr = $data['startDateStr'];
        $endDateStr = $data['endDateStr'];

        $startDateFormatted = Carbon::parse($startDateStr)->translatedFormat('d F Y');
        $endDateFormatted = Carbon::parse($endDateStr)->translatedFormat('d F Y');

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator(config('app.name', 'HRD Antigravity'))
            ->setTitle('Rekap Presensi Karyawan ' . $startDateStr . ' - ' . $endDateStr)
            ->setSubject('Rekapitulasi Presensi & Monitoring Keterlambatan');

        // =========================================================================
        // SHEET 1: REKAPITULASI PRESENSI KARYAWAN
        // =========================================================================
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Rekap Presensi');

        // Title Block
        $sheet1->setCellValue('A1', 'LAPORAN REKAPITULASI PRESENSI KARYAWAN');
        $sheet1->mergeCells('A1:K1');
        $sheet1->getStyle('A1')->getFont()->setSize(14)->setBold(true)->getColor()->setRGB('1E293B');

        $sheet1->setCellValue('A2', 'Periode Cut-Off: ' . $startDateFormatted . ' s/d ' . $endDateFormatted);
        $sheet1->mergeCells('A2:K2');
        $sheet1->getStyle('A2')->getFont()->setSize(10)->setItalic(true)->getColor()->setRGB('475569');

        $sheet1->setCellValue('A3', 'Dicetak pada: ' . now()->translatedFormat('d F Y H:i:s') . ' WIB');
        $sheet1->mergeCells('A3:K3');
        $sheet1->getStyle('A3')->getFont()->setSize(9)->getColor()->setRGB('94A3B8');

        // Table Headers
        $headers1 = [
            'A5' => 'No',
            'B5' => 'Nama Karyawan',
            'C5' => 'NID / NIK',
            'D5' => 'Jabatan',
            'E5' => 'Perusahaan',
            'F5' => 'Total Hari Kerja',
            'G5' => 'Total Masuk',
            'H5' => 'Tepat Waktu',
            'I5' => 'Izin / Cuti',
            'J5' => 'Tidak Klarifikasi',
            'K5' => 'Tidak Masuk (Alpa)',
            'L5' => 'Total Terlambat',
            'M5' => '% Kehadiran',
        ];

        foreach ($headers1 as $cell => $text) {
            $sheet1->setCellValue($cell, $text);
        }

        // Header Styling
        $sheet1->getStyle('A5:M5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']], // Dark Blue
        ]);
        $sheet1->getRowDimension(5)->setRowHeight(28);

        // Fill Data Rows
        $currentRow = 6;
        $no = 1;

        foreach ($recapData as $row) {
            $pct = $row->jumlah_hari_kerja > 0 ? round(($row->total_masuk / $row->jumlah_hari_kerja) * 100, 1) : 0;
            $totalLate = $row->tidak_klarifikasi;

            $sheet1->setCellValue('A' . $currentRow, $no++);
            $sheet1->setCellValue('B' . $currentRow, $row->nama);
            $sheet1->setCellValueExplicit('C' . $currentRow, (string) $row->nid, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet1->setCellValue('D' . $currentRow, $row->jabatan ?? '-');
            $sheet1->setCellValue('E' . $currentRow, $row->company ?? '-');
            $sheet1->setCellValue('F' . $currentRow, $row->jumlah_hari_kerja);
            $sheet1->setCellValue('G' . $currentRow, $row->total_masuk);
            $sheet1->setCellValue('H' . $currentRow, $row->jumlah_tepat_waktu);
            $sheet1->setCellValue('I' . $currentRow, $row->total_izin_cuti ?? 0);
            $sheet1->setCellValue('J' . $currentRow, $row->tidak_klarifikasi);
            $sheet1->setCellValue('K' . $currentRow, $row->total_tidak_masuk ?? 0);
            $sheet1->setCellValue('L' . $currentRow, $totalLate);
            $sheet1->setCellValue('M' . $currentRow, $pct . '%');

            // Alignments & Styles per Row
            $sheet1->getStyle('A' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet1->getStyle('C' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet1->getStyle('E' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet1->getStyle('F' . $currentRow . ':L' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet1->getStyle('M' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            // Highlight tidak klarifikasi jika > 0
            if ($row->tidak_klarifikasi > 0) {
                $sheet1->getStyle('J' . $currentRow)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'DC2626']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEE2E2']],
                ]);
            }

            // Highlight tidak masuk / alpa jika > 0
            if (($row->total_tidak_masuk ?? 0) > 0) {
                $sheet1->getStyle('K' . $currentRow)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'DC2626']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEE2E2']],
                ]);
            }

            // Zebra striping
            if ($no % 2 === 0) {
                $sheet1->getStyle('A' . $currentRow . ':I' . $currentRow)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
                $sheet1->getStyle('L' . $currentRow . ':M' . $currentRow)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            }

            $currentRow++;
        }

        // Summary Row
        $lastDataRow = $currentRow - 1;
        if ($lastDataRow >= 6) {
            $sheet1->setCellValue('A' . $currentRow, 'TOTAL KESELURUHAN');
            $sheet1->mergeCells('A' . $currentRow . ':E' . $currentRow);
            $sheet1->setCellValue('F' . $currentRow, "=SUM(F6:F{$lastDataRow})");
            $sheet1->setCellValue('G' . $currentRow, "=SUM(G6:G{$lastDataRow})");
            $sheet1->setCellValue('H' . $currentRow, "=SUM(H6:H{$lastDataRow})");
            $sheet1->setCellValue('I' . $currentRow, "=SUM(I6:I{$lastDataRow})");
            $sheet1->setCellValue('J' . $currentRow, "=SUM(J6:J{$lastDataRow})");
            $sheet1->setCellValue('K' . $currentRow, "=SUM(K6:K{$lastDataRow})");
            $sheet1->setCellValue('L' . $currentRow, "=SUM(L6:L{$lastDataRow})");
            $sheet1->setCellValue('M' . $currentRow, "-");

            $sheet1->getStyle('A' . $currentRow . ':M' . $currentRow)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                    'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '475569']],
                ],
            ]);
            $sheet1->getStyle('A' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet1->getStyle('F' . $currentRow . ':M' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet1->getRowDimension($currentRow)->setRowHeight(24);

            // Border grid for all data
            $sheet1->getStyle('A5:M' . $currentRow)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        }

        // Auto column width
        foreach (range('A', 'M') as $col) {
            $sheet1->getColumnDimension($col)->setAutoSize(true);
        }

        // =========================================================================
        // SHEET 2: RINCIAN KETERLAMBATAN & KLARIFIKASI
        // =========================================================================
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Rincian Keterlambatan');

        $sheet2->setCellValue('A1', 'RINCIAN KETERLAMBATAN & MONITORING KLARIFIKASI');
        $sheet2->mergeCells('A1:I1');
        $sheet2->getStyle('A1')->getFont()->setSize(14)->setBold(true)->getColor()->setRGB('1E293B');

        $sheet2->setCellValue('A2', 'Periode Cut-Off: ' . $startDateFormatted . ' s/d ' . $endDateFormatted);
        $sheet2->mergeCells('A2:I2');
        $sheet2->getStyle('A2')->getFont()->setSize(10)->setItalic(true)->getColor()->setRGB('475569');

        $headers2 = [
            'A4' => 'No',
            'B4' => 'Nama Karyawan',
            'C4' => 'NID / NIK',
            'D4' => 'Tanggal Terlambat',
            'E4' => 'Jam Masuk (Tap)',
            'F4' => 'Batas Toleransi',
            'G4' => 'Nomor Dokumen Izin / Cuti',
            'H4' => 'Status Klarifikasi',
            'I4' => 'Catatan / Alasan',
        ];

        foreach ($headers2 as $cell => $text) {
            $sheet2->setCellValue($cell, $text);
        }

        $sheet2->getStyle('A4:I4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']], // Slate 700
        ]);
        $sheet2->getRowDimension(4)->setRowHeight(26);

        $curRow2 = 5;
        $no2 = 1;

        foreach ($recapData as $row) {
            if (empty($row->late_details)) continue;

            foreach ($row->late_details as $late) {
                $statusLabel = $late['status'] ?: 'Belum Klarifikasi';

                $sheet2->setCellValue('A' . $curRow2, $no2++);
                $sheet2->setCellValue('B' . $curRow2, $late['nama']);
                $sheet2->setCellValueExplicit('C' . $curRow2, (string) $late['nid'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet2->setCellValue('D' . $curRow2, $late['tgl_telat']);
                $sheet2->setCellValue('E' . $curRow2, $late['check_in_time']);
                $sheet2->setCellValue('F' . $curRow2, $late['tolerance_time'] ?? '08:30');
                $sheet2->setCellValue('G' . $curRow2, $late['izin_cuti'] ?: '-');
                $sheet2->setCellValue('H' . $curRow2, $statusLabel);
                $sheet2->setCellValue('I' . $curRow2, $late['notes'] ?: '-');

                $sheet2->getStyle('A' . $curRow2)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet2->getStyle('C' . $curRow2)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet2->getStyle('D' . $curRow2 . ':F' . $curRow2)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet2->getStyle('G' . $curRow2)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet2->getStyle('H' . $curRow2)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                if (!$late['has_clarification']) {
                    $sheet2->getStyle('H' . $curRow2)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'DC2626']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEE2E2']],
                    ]);
                } elseif ($late['status_badge'] === 'success') {
                    $sheet2->getStyle('H' . $curRow2)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '15803D']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DCFCE7']],
                    ]);
                }

                $curRow2++;
            }
        }

        if ($curRow2 > 5) {
            $sheet2->getStyle('A4:I' . ($curRow2 - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        } else {
            $sheet2->setCellValue('A5', 'Tidak ada riwayat keterlambatan pada periode ini.');
            $sheet2->mergeCells('A5:I5');
            $sheet2->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        foreach (range('A', 'I') as $col) {
            $sheet2->getColumnDimension($col)->setAutoSize(true);
        }

        // Set active sheet back to Sheet 1
        $spreadsheet->setActiveSheetIndex(0);

        // Download Response
        $fileName = 'Rekap_Presensi_' . $startDateStr . '_sd_' . $endDateStr . '.xlsx';
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Impor Presensi dari file mesin biometric/fingerprint (.xls/.xlsx).
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:20480', // max 20 MB
        ], [
            'file.required' => 'Silakan pilih berkas Excel/laporan presensi yang ingin diimpor.',
            'file.file'     => 'Berkas unggahan tidak valid.',
            'file.max'      => 'Ukuran berkas maksimal adalah 20 MB.',
        ]);

        $file = $request->file('file');
        $updateExisting = $request->boolean('update_existing', true);
        $toleranceTime = $request->input('tolerance_time', '08:30:00');
        if (strlen($toleranceTime) === 5) {
            $toleranceTime .= ':00';
        }

        try {
            $parsedRows = $this->parseAttendanceFile($file);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membaca berkas: ' . $e->getMessage());
        }

        if (empty($parsedRows)) {
            return back()->with('warning', 'Tidak ditemukan data tap presensi yang valid dalam berkas.');
        }

        // Pre-cache employees untuk pencarian cepat (by nik_karyawan, by id, by name)
        $employees = EmpData::all();
        $empByNik = $employees->whereNotNull('nik_karyawan')->keyBy(fn($e) => (string) $e->nik_karyawan);
        $empById = $employees->keyBy(fn($e) => (string) $e->id);
        $empByName = $employees->keyBy(fn($e) => strtolower(trim($e->name)));

        $insertedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $unmatchedPersons = [];

        foreach ($parsedRows as $row) {
            $personId = (string) $row['person_id'];
            $name = trim($row['name']);
            $date = $row['date'];
            $recordsStr = $row['records'];

            // Match employee
            $emp = $empByNik->get($personId)
                ?? $empById->get($personId)
                ?? $empByName->get(strtolower($name));

            if (!$emp) {
                // Fuzzy/contains match on name
                $emp = $employees->first(function ($e) use ($name) {
                    return stripos($e->name, $name) !== false || stripos($name, $e->name) !== false;
                });
            }

            if (!$emp) {
                $unmatchedPersons[$personId] = $name;
                continue;
            }

            // Parse tap times
            $times = preg_split('/[\s,]+/', trim($recordsStr));
            $times = array_values(array_filter($times, function ($t) {
                return preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $t);
            }));

            if (empty($times)) {
                $skippedCount++;
                continue;
            }

            // Normalisasi ke H:i:s
            $times = array_map(function ($t) {
                return strlen($t) === 5 ? "{$t}:00" : $t;
            }, $times);
            sort($times);

            $firstTime = $times[0];
            $lastTime = count($times) > 1 ? end($times) : null;
            if ($lastTime === $firstTime) {
                $lastTime = null;
            }

            $isLate = ($firstTime > $toleranceTime);
            $checkInStatus = $isLate ? 'late' : 'on_time';
            $mainStatus = $isLate ? 'late' : 'present';

            $checkOutStatus = null;
            $workDuration = null;
            if ($lastTime !== null) {
                $checkOutStatus = ($lastTime < '17:00:00') ? 'early_leave' : 'normal';
                try {
                    $inC = Carbon::parse("{$date} {$firstTime}");
                    $outC = Carbon::parse("{$date} {$lastTime}");
                    $workDuration = $inC->diffInMinutes($outC);
                } catch (\Throwable $e) {
                    $workDuration = null;
                }
            }

            $existing = Attendance::where('emp_id', $emp->id)->where('date', $date)->first();

            if ($existing) {
                if ($updateExisting) {
                    $existing->update([
                        'check_in_time'         => $firstTime,
                        'check_in_status'       => $checkInStatus,
                        'check_out_time'        => $lastTime,
                        'check_out_status'      => $checkOutStatus,
                        'work_duration_minutes' => $workDuration,
                        'status'                => $mainStatus,
                    ]);
                    $updatedCount++;
                } else {
                    $skippedCount++;
                }
            } else {
                Attendance::create([
                    'emp_id'                => $emp->id,
                    'date'                  => $date,
                    'check_in_time'         => $firstTime,
                    'check_in_status'       => $checkInStatus,
                    'check_out_time'        => $lastTime,
                    'check_out_status'      => $checkOutStatus,
                    'work_duration_minutes' => $workDuration,
                    'status'                => $mainStatus,
                ]);
                $insertedCount++;
            }
        }

        $msg = "Impor presensi berhasil diproses: {$insertedCount} data baru ditambahkan, {$updatedCount} data diperbarui";
        if ($skippedCount > 0) {
            $msg .= ", {$skippedCount} data dilewati (sudah ada)";
        }
        $msg .= ".";

        if (!empty($unmatchedPersons)) {
            $unmatchedList = [];
            foreach (array_slice($unmatchedPersons, 0, 5, true) as $pid => $pname) {
                $unmatchedList[] = "{$pname} (ID: {$pid})";
            }
            $moreCount = count($unmatchedPersons) - count($unmatchedList);
            $moreText = $moreCount > 0 ? " dan {$moreCount} lainnya" : "";
            $msg .= " Catatan: " . count($unmatchedPersons) . " ID karyawan tidak ditemukan di master data: " . implode(', ', $unmatchedList) . $moreText . ".";
        }

        return back()->with('success', $msg);
    }

    /**
     * Deteksi dan parsing file laporan presensi (HTML-based .xls atau binary .xlsx/.xls).
     */
    protected function parseAttendanceFile($file): array
    {
        $realPath = $file->getRealPath();
        $head = file_get_contents($realPath, false, null, 0, 1024);

        // Jika diawali tag HTML / table (seperti output mesin ZKTeco / Punch Report)
        if (stripos($head, '<html') !== false || stripos($head, '<table') !== false) {
            return $this->parseHtmlAttendance(file_get_contents($realPath));
        }

        // Binary spreadsheet (.xlsx atau .xls)
        return $this->parseSpreadsheetAttendance($realPath);
    }

    /**
     * Parse laporan mesin format HTML (contoh: report 25 sept - 25 okt.xls).
     */
    protected function parseHtmlAttendance(string $html): array
    {
        $rawRows = explode('</tr>', $html);
        $parsed = [];

        foreach ($rawRows as $r) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/is', $r, $tds);
            if (empty($tds[1])) continue;

            $cells = array_map(function ($c) {
                $c = strip_tags($c);
                $c = html_entity_decode($c, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                return trim($c);
            }, $tds[1]);

            // Format standard mesin: Index, Person ID, Name, Department, Position, Gender, Date, Day, Timetable, Records
            if (count($cells) >= 10 && is_numeric($cells[0])) {
                $personId = $cells[1];
                $name     = $cells[2];
                $dateRaw  = $cells[6];
                $records  = $cells[9];

                try {
                    $date = Carbon::parse($dateRaw)->toDateString();
                } catch (\Throwable $e) {
                    continue;
                }

                if ($records !== '-' && !empty($records)) {
                    $parsed[] = [
                        'person_id' => $personId,
                        'name'      => $name,
                        'date'      => $date,
                        'records'   => $records,
                    ];
                }
            }
        }

        return $parsed;
    }

    /**
     * Parse file spreadsheet format Excel biasa (.xlsx/.xls) via PhpSpreadsheet.
     */
    protected function parseSpreadsheetAttendance(string $filePath): array
    {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        if (empty($rows)) return [];

        $headerRowIdx = null;
        $colIndex = [];

        foreach ($rows as $idx => $row) {
            $rowLower = array_map(fn($val) => strtolower(trim((string)$val)), $row);
            if (in_array('person id', $rowLower) || in_array('nid', $rowLower) || in_array('nik', $rowLower) || in_array('records', $rowLower)) {
                $headerRowIdx = $idx;
                foreach ($rowLower as $cIdx => $cName) {
                    if (str_contains($cName, 'person id') || $cName === 'nid' || $cName === 'nik') $colIndex['person_id'] = $cIdx;
                    if (str_contains($cName, 'name') || str_contains($cName, 'nama')) $colIndex['name'] = $cIdx;
                    if (str_contains($cName, 'date') || str_contains($cName, 'tanggal')) $colIndex['date'] = $cIdx;
                    if (str_contains($cName, 'record') || str_contains($cName, 'jam') || str_contains($cName, 'masuk')) $colIndex['records'] = $cIdx;
                }
                break;
            }
        }

        $parsed = [];
        $startIdx = $headerRowIdx !== null ? $headerRowIdx + 1 : 1;

        for ($i = $startIdx; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (empty($row) || !array_filter($row)) continue;

            $personId = isset($colIndex['person_id']) ? ($row[$colIndex['person_id']] ?? '') : ($row[1] ?? '');
            $name     = isset($colIndex['name']) ? ($row[$colIndex['name']] ?? '') : ($row[2] ?? '');
            $dateRaw  = isset($colIndex['date']) ? ($row[$colIndex['date']] ?? '') : ($row[6] ?? '');
            $records  = isset($colIndex['records']) ? ($row[$colIndex['records']] ?? '') : ($row[9] ?? ($row[3] ?? ''));

            if (empty($personId) && empty($name)) continue;

            try {
                $date = Carbon::parse($dateRaw)->toDateString();
            } catch (\Throwable $e) {
                continue;
            }

            if ($records !== '-' && !empty($records)) {
                $parsed[] = [
                    'person_id' => (string) $personId,
                    'name'      => (string) $name,
                    'date'      => $date,
                    'records'   => (string) $records,
                ];
            }
        }

        return $parsed;
    }

    /**
     * Hitung Rekapitulasi Presensi Karyawan & Rincian Keterlambatan.
     */
    protected function buildRecapData(Request $request, bool $paginate = false, bool $includeDetails = true): array
    {
        // 1. Filter Rentang Tanggal (Default Cut-Off Penggajian Tanggal 25)
        [$startDate, $endDate] = $this->resolveDateRange($request);

        $startDateStr = $startDate->toDateString();
        $endDateStr = $endDate->toDateString();

        // 2. Query Karyawan
        $employeeQuery = EmpData::with(['jabatan', 'project.company', 'company', 'schedules.workSchedule.days'])->orderBy('name');

        if ($request->filled('employee_id')) {
            $employeeQuery->where('id', $request->input('employee_id'));
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $employeeQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('nik_karyawan', 'like', "%{$search}%")
                  ->orWhere('id', $search);
            });
        }

        if ($paginate) {
            $employees = $employeeQuery->paginate(100)->withQueryString();
            $empIds = $employees->pluck('id')->toArray();
        } else {
            $employees = $employeeQuery->get();
            $empIds = $employees->pluck('id')->toArray();
        }

        // 3. Pre-fetch Data Attendances & Leave Requests
        $attendances = collect();
        if (Schema::hasTable('attendances') && !empty($empIds)) {
            $attendances = Attendance::with(['shiftType', 'workSchedule.days'])
                ->whereIn('emp_id', $empIds)
                ->whereBetween('date', [$startDateStr, $endDateStr])
                ->orderBy('date', 'asc')
                ->get()
                ->groupBy('emp_id');
        }

        $leaveDates = collect();
        if (Schema::hasTable('leave_request_dates') && !empty($empIds)) {
            $leaveDates = LeaveRequestDate::with(['leaveRequest.approvals', 'leaveRequest.files'])
                ->whereIn('emp_id', $empIds)
                ->whereBetween('date', [$startDateStr, $endDateStr])
                ->get()
                ->groupBy('emp_id');
        }

        // Pre-fetch LeaveRequest fallback agar tidak terjadi N+1 query di dalam loop tanggal
        $leaveRequestsByEmp = collect();
        if (Schema::hasTable('leave_requests') && !empty($empIds)) {
            $leaveRequestsByEmp = LeaveRequest::with(['approvals', 'files'])
                ->whereIn('emp_id', $empIds)
                ->where(function ($q) use ($startDateStr, $endDateStr) {
                    $q->where(function ($sub) use ($startDateStr, $endDateStr) {
                        $sub->whereDate('full_day_start_date', '<=', $endDateStr)
                            ->whereDate('full_day_end_date', '>=', $startDateStr);
                    })->orWhere(function ($sub) use ($startDateStr, $endDateStr) {
                        $sub->whereDate('half_day_start_date', '<=', $endDateStr)
                            ->whereDate('half_day_end_date', '>=', $startDateStr);
                    });
                })
                ->get()
                ->groupBy('emp_id');
        }

        $holidayDates = Holiday::getHolidayDatesBetween($startDate, $endDate);
        $defaultSchedule = WorkSchedule::getDefault();

        $tolerances = collect();
        if (Schema::hasTable('attendance_tolerances')) {
            $tolerances = AttendanceTolerance::whereBetween('date', [$startDateStr, $endDateStr])
                ->where('is_active', true)
                ->get();
        }

        // Preload Shift Tim & Jadwal Shift Tim untuk periode ini (jika tabel sudah dimigrasi)
        $empTeamMap = collect();
        $empTeamNames = collect();
        $teamSchedulesByTeam = collect();
        if (Schema::hasTable('shift_team_members') && Schema::hasTable('shift_team_schedules') && !empty($empIds)) {
            $empTeamMembers = ShiftTeamMember::with('team')
                ->whereIn('emp_id', $empIds)
                ->whereHas('team', fn($q) => $q->where('is_active', true))
                ->get()
                ->groupBy('emp_id');
            $empTeamMap = $empTeamMembers->map(fn($items) => $items->pluck('shift_team_id')->all());
            $empTeamNames = $empTeamMembers->map(fn($items) => $items->first()?->team?->name);

            $allTeamIds = $empTeamMap->flatten()->unique()->values()->all();
            if (!empty($allTeamIds)) {
                $teamSchedulesByTeam = ShiftTeamSchedule::with('shiftType')
                    ->whereIn('shift_team_id', $allTeamIds)
                    ->whereBetween('date', [$startDateStr, $endDateStr])
                    ->get()
                    ->groupBy('shift_team_id')
                    ->map(fn($items) => $items->keyBy(fn($s) => Carbon::parse($s->date)->toDateString()));
            }
        }

        // 4. Kalkulasi Rekapitulasi per Karyawan
        $recapData = [];

        foreach ($employees as $emp) {
            $empAtts = $attendances->get($emp->id, collect());
            $empLeaves = $leaveDates->get($emp->id, collect())->keyBy(function ($ld) {
                return Carbon::parse($ld->date)->toDateString();
            });

            // Kumpulkan data attendances berdasarkan tanggal
            $empAttsByDate = $empAtts->keyBy(function ($att) {
                return Carbon::parse($att->date)->toDateString();
            });

            // Jadwal kerja karyawan (gunakan relasi yang sudah di-eager load)
            $empSchedule = $emp->schedules
                ->filter(function ($s) use ($startDateStr) {
                    $eff = $s->effective_date ? $s->effective_date->toDateString() : null;
                    $end = $s->end_date ? $s->end_date->toDateString() : null;
                    return $eff && $eff <= $startDateStr && (!$end || $end >= $startDateStr);
                })
                ->sortByDesc('effective_date')
                ->first();
            $schedule = ($empSchedule && $empSchedule->workSchedule) ? $empSchedule->workSchedule : $defaultSchedule;
            $workDaysMap = $schedule ? $schedule->days->pluck('is_work_day', 'day_of_week')->toArray() : [1 => true, 2 => true, 3 => true, 4 => true, 5 => true];

            $period = CarbonPeriod::create($startDate, $endDate);
            $workingDays = 0;
            $attendanceDetails = [];
            $lateDetails = [];
            $onTimeCount = 0;
            $tidakKlarifikasiCount = 0;
            $absentCount = 0;
            $leaveCount = 0;
            $processedDates = [];

            // Iterasi per HARI KERJA karyawan
            $empTeamIds = $empTeamMap->get($emp->id, []);
            foreach ($period as $currentDate) {
                $dateStr = $currentDate->toDateString();
                $dayOfWeek = $currentDate->dayOfWeekIso; // 1 = Senin, ..., 7 = Minggu
                $isHoliday = in_array($dateStr, $holidayDates);
                $att = $empAttsByDate->get($dateStr);

                // Cek apakah ada jadwal Shift Tim pada tanggal ini
                $teamScheduleForDate = null;
                foreach ($empTeamIds as $tid) {
                    $teamDays = $teamSchedulesByTeam->get($tid);
                    if ($teamDays && $teamDays->has($dateStr)) {
                        $teamScheduleForDate = $teamDays->get($dateStr);
                        break;
                    }
                }

                // Jika karyawan absen di kantor (schedule_mode === 'regular'), ikuti hari kerja reguler
                if ($att && ($att->schedule_mode ?? null) === 'regular') {
                    $isWorkDay = !$isHoliday && !empty($workDaysMap[$dayOfWeek]);
                } elseif ($teamScheduleForDate) {
                    $isWorkDay = !$teamScheduleForDate->is_off && $teamScheduleForDate->shiftType !== null;
                } else {
                    $isWorkDay = !$isHoliday && !empty($workDaysMap[$dayOfWeek]);
                }

                // Hanya proses hari kerja!
                if (!$isWorkDay) {
                    continue;
                }

                $workingDays++;
                $processedDates[] = $dateStr;
                $dateCarbon = $currentDate->copy();

                // Cek pengajuan izin / cuti / sakit pada tanggal ini
                $leaveDateRecord = $empLeaves->get($dateStr);
                $leaveReq = $leaveDateRecord?->leaveRequest;

                if (!$leaveReq) {
                    $leaveReq = $leaveRequestsByEmp->get($emp->id, collect())->first(function ($lr) use ($dateStr) {
                        $fStart = $lr->full_day_start_date ? Carbon::parse($lr->full_day_start_date)->toDateString() : null;
                        $fEnd   = $lr->full_day_end_date ? Carbon::parse($lr->full_day_end_date)->toDateString() : null;
                        $hStart = $lr->half_day_start_date ? Carbon::parse($lr->half_day_start_date)->toDateString() : null;
                        $hEnd   = $lr->half_day_end_date ? Carbon::parse($lr->half_day_end_date)->toDateString() : null;

                        return ($fStart && $fEnd && $fStart <= $dateStr && $fEnd >= $dateStr)
                            || ($hStart && $hEnd && $hStart <= $dateStr && $hEnd >= $dateStr);
                    });
                }

                $hasClarification = $leaveReq !== null;
                $izinCuti = '';
                $statusText = '';
                $statusBadge = 'none';

                if ($hasClarification) {
                    $prefix = match ($leaveReq->leave_type) {
                        'permit'  => 'SI',
                        'annual'  => 'SC',
                        'special' => 'SCK',
                        'sick'    => 'SK',
                        default   => 'IZ',
                    };

                    $reqNum = $leaveReq->request_number ?? '';
                    if (!empty($reqNum) && preg_match('/^(\d+)/', $reqNum, $matches)) {
                        $seq = ltrim($matches[1], '0');
                        $izinCuti = "{$prefix} " . (!empty($seq) ? $seq : $matches[1]);
                    } elseif (!empty($reqNum)) {
                        $izinCuti = "{$prefix} " . $reqNum;
                    } else {
                        $izinCuti = "{$prefix} " . $leaveReq->id;
                    }

                    if (in_array($leaveReq->status, ['completed', 'approved'])) {
                        $statusText = 'Ok';
                        $statusBadge = 'success';
                    } elseif ($leaveReq->status === 'pending') {
                        $pendingApproval = $leaveReq->getCurrentPendingApproval();
                        $level = $pendingApproval ? $pendingApproval->level : 1;
                        $statusText = "Aproval {$level}";
                        $statusBadge = 'warning';
                    } elseif ($leaveReq->status === 'rejected') {
                        $statusText = 'Ditolak';
                        $statusBadge = 'danger';
                    } else {
                        $statusText = ucfirst($leaveReq->status);
                        $statusBadge = 'secondary';
                    }
                }

                $attachmentUrl = null;
                if ($leaveReq && $leaveReq->files && $leaveReq->files->isNotEmpty()) {
                    $attachmentUrl = $leaveReq->files->first()->url ?? null;
                }

                // Cek apakah ada toleransi khusus pada tanggal dan karyawan ini
                $specialTolerance = null;
                if ($tolerances->isNotEmpty()) {
                    $dateTols = $tolerances->where('date', $dateStr);
                    if ($dateTols->isNotEmpty()) {
                        if (!empty($emp->company_id) && !empty($emp->project_id)) {
                            $specialTolerance = $dateTols->where('company_id', $emp->company_id)->where('project_id', $emp->project_id)->first();
                        }
                        if (!$specialTolerance && !empty($emp->company_id)) {
                            $specialTolerance = $dateTols->where('company_id', $emp->company_id)->whereNull('project_id')->first();
                        }
                        if (!$specialTolerance) {
                            $specialTolerance = $dateTols->whereNull('company_id')->whereNull('project_id')->first();
                        }
                    }
                }

                // KONDISI 1: ADA ABSENSI MASUK
                if ($att && !empty($att->check_in_time)) {
                    $scheduleToleranceFull = $this->getScheduleToleranceTime(
                        $emp,
                        $dateCarbon,
                        $att,
                        $schedule,
                        $teamScheduleForDate,
                        true
                    );
                    $effectiveToleranceFull = $specialTolerance
                        ? (strlen($specialTolerance->tolerance_time) === 5 ? $specialTolerance->tolerance_time . ':00' : $specialTolerance->tolerance_time)
                        : $scheduleToleranceFull;
                    $effectiveToleranceTime = substr($effectiveToleranceFull, 0, 5);

                    $inFull = strlen($att->check_in_time) === 5 ? $att->check_in_time . ':00' : $att->check_in_time;
                    if ($specialTolerance) {
                        $isLate = ($inFull > $effectiveToleranceFull);
                    } else {
                        $isLate = ($att->check_in_status === 'late' || $att->status === 'late') && ($inFull > $effectiveToleranceFull);
                    }

                    $attendanceStatus = 'Tepat Waktu';
                    if ($isLate) {
                        if ($hasClarification) {
                            $leaveCount++;
                            $type = 'leave';
                            $attendanceStatus = match ($leaveReq->leave_type) {
                                'permit'  => 'Izin',
                                'annual'  => 'Cuti Tahunan',
                                'special' => 'Cuti Khusus',
                                'sick'    => 'Sakit',
                                default   => 'Izin / Cuti',
                            };
                        } else {
                            $tidakKlarifikasiCount++;
                            $type = 'unclarified';
                            $attendanceStatus = 'Terlambat';
                            $izinCuti = '';
                            $statusText = '';
                            $statusBadge = 'none';
                        }
                    } else {
                        $onTimeCount++;
                        $type = 'on_time';
                    }

                    if ($includeDetails) {
                        $detailItem = [
                            'nama'              => $emp->name,
                            'nid'               => (string) ($emp->nik_karyawan ?: $emp->id),
                            'hari'              => $dateCarbon->translatedFormat('l'),
                            'tgl_telat'         => $dateCarbon->format('d/m/Y'),
                            'tgl_lengkap'       => $dateCarbon->translatedFormat('l, d/m/Y'),
                            'tgl_raw'           => $dateStr,
                            'is_late'           => $type === 'unclarified',
                            'tolerance_time'    => $effectiveToleranceTime,
                            'tolerance_reason'  => $specialTolerance ? $specialTolerance->reason : null,
                            'type'              => $type,
                            'attendance_type'   => $type,
                            'attendance_status' => $attendanceStatus,
                            'izin_cuti'         => $izinCuti,
                            'full_doc_number'   => $leaveReq?->request_number ?? '',
                            'status'            => $statusText,
                            'status_badge'      => $statusBadge,
                            'has_clarification' => $hasClarification,
                            'check_in_time'     => substr($att->check_in_time, 0, 5),
                            'check_out_time'    => $att->check_out_time ? substr($att->check_out_time, 0, 5) : '-',
                            'check_in_location' => $att->check_in_location_name ?? null,
                            'check_out_location'=> $att->check_out_location_name ?? null,
                            'photo_url'         => $att->check_in_photo_url,
                            'check_out_photo'   => $att->check_out_photo_url,
                            'attachment_url'    => $attachmentUrl,
                            'notes'             => $att->check_in_notes ?: ($leaveReq?->reason ?: '-'),
                        ];

                        $attendanceDetails[] = $detailItem;
                        if ($type === 'unclarified') {
                            $lateDetails[] = $detailItem;
                        }
                    }
                }
                // KONDISI 2: TIDAK ADA ABSENSI MASUK PADA HARI KERJA INI
                else {
                    $isFuture = $currentDate->isFuture();

                    if ($hasClarification) {
                        $leaveCount++;
                        if ($includeDetails) {
                            $type = 'leave';
                            $attendanceStatus = match ($leaveReq->leave_type) {
                                'permit'  => 'Izin',
                                'annual'  => 'Cuti Tahunan',
                                'special' => 'Cuti Khusus',
                                'sick'    => 'Sakit',
                                default   => 'Izin / Cuti',
                            };
                            $notes = $leaveReq->reason ?: 'Izin / Cuti terdaftar';
                        }
                    } elseif ($isFuture) {
                        if ($includeDetails) {
                            $type = 'upcoming';
                            $attendanceStatus = 'Belum Berjalan';
                            $notes = 'Jadwal hari kerja mendatang';
                        }
                    } else {
                        $absentCount++;
                        if ($includeDetails) {
                            $type = 'absent';
                            $attendanceStatus = 'Tidak Masuk / Alpa';
                            $statusText = 'Tanpa Keterangan';
                            $statusBadge = 'danger';
                            $notes = 'Tidak melakukan presensi masuk (Alpha)';
                        }
                    }

                    if ($includeDetails) {
                        $detailItem = [
                            'nama'              => $emp->name,
                            'nid'               => (string) ($emp->nik_karyawan ?: $emp->id),
                            'hari'              => $dateCarbon->translatedFormat('l'),
                            'tgl_telat'         => $dateCarbon->format('d/m/Y'),
                            'tgl_lengkap'       => $dateCarbon->translatedFormat('l, d/m/Y'),
                            'tgl_raw'           => $dateStr,
                            'is_late'           => false,
                            'type'              => $type,
                            'attendance_type'   => $type,
                            'attendance_status' => $attendanceStatus,
                            'izin_cuti'         => $izinCuti,
                            'full_doc_number'   => $leaveReq?->request_number ?? '',
                            'status'            => $statusText,
                            'status_badge'      => $statusBadge,
                            'has_clarification' => $hasClarification,
                            'check_in_time'     => '-',
                            'check_out_time'    => '-',
                            'photo_url'         => null,
                            'check_out_photo'   => null,
                            'attachment_url'    => $attachmentUrl,
                            'notes'             => $notes,
                        ];

                        $attendanceDetails[] = $detailItem;
                    }
                }
            }

            if ($includeDetails) {
                // Tambahkan jika ada presensi yang dilakukan di luar hari kerja reguler (misal lembur Sabtu/Minggu/Libur)
                foreach ($empAtts as $att) {
                    $dateStr = Carbon::parse($att->date)->toDateString();
                    if (in_array($dateStr, $processedDates) || empty($att->check_in_time)) {
                        continue;
                    }
                    $dateCarbon = Carbon::parse($att->date);
                    $detailItem = [
                        'nama'              => $emp->name,
                        'nid'               => (string) ($emp->nik_karyawan ?: $emp->id),
                        'hari'              => $dateCarbon->translatedFormat('l'),
                        'tgl_telat'         => $dateCarbon->format('d/m/Y'),
                        'tgl_lengkap'       => $dateCarbon->translatedFormat('l, d/m/Y'),
                        'tgl_raw'           => $dateStr,
                        'is_late'           => false,
                        'type'              => 'holiday_work',
                        'attendance_type'   => 'on_time',
                        'attendance_status' => 'Lembur / Masuk Hari Libur',
                        'izin_cuti'         => '',
                        'full_doc_number'   => '',
                        'status'            => 'Lembur',
                        'status_badge'      => 'secondary',
                        'has_clarification' => false,
                        'check_in_time'     => substr($att->check_in_time, 0, 5),
                        'check_out_time'    => $att->check_out_time ? substr($att->check_out_time, 0, 5) : '-',
                        'check_in_location' => $att->check_in_location_name ?? null,
                        'check_out_location'=> $att->check_out_location_name ?? null,
                        'photo_url'         => $att->check_in_photo_url,
                        'check_out_photo'   => $att->check_out_photo_url,
                        'attachment_url'    => null,
                        'notes'             => $att->check_in_notes ?: 'Presensi di luar jadwal hari kerja',
                    ];
                    $attendanceDetails[] = $detailItem;
                }

                // Urutkan attendanceDetails berdasarkan tanggal ascending
                usort($attendanceDetails, function ($a, $b) {
                    return strcmp($a['tgl_raw'], $b['tgl_raw']);
                });
            }

            $totalMasuk = $onTimeCount + $tidakKlarifikasiCount;

            $isShiftEmp = !empty($empTeamIds);
            if ($isShiftEmp) {
                $teamName = $empTeamNames->get($emp->id);
                $jamKerjaLabel = $teamName ? "Shift: {$teamName}" : 'Shift Tim';
                $jamKerjaTime = 'Jadwal Shift';
            } else {
                $jamKerjaLabel = $schedule?->name ?? 'Reguler';
                $firstWorkDay = $schedule?->days?->where('is_work_day', true)->sortBy('day_of_week')->first();
                $jamKerjaTime = ($firstWorkDay && !empty($firstWorkDay->start_time) && !empty($firstWorkDay->end_time))
                    ? substr($firstWorkDay->start_time, 0, 5) . ' - ' . substr($firstWorkDay->end_time, 0, 5)
                    : '-';
            }

            $recapData[] = (object) [
                'emp_id'                => $emp->id,
                'employee'              => $emp,
                'nama'                  => $emp->name,
                'nid'                   => (string) ($emp->nik_karyawan ?: $emp->id),
                'jabatan'               => $emp->jabatan?->jabatan ?? '-',
                'jam_kerja_label'       => $jamKerjaLabel,
                'jam_kerja_time'        => $jamKerjaTime,
                'is_shift'              => $isShiftEmp,
                'company'               => $emp->company?->code ?? ($emp->project?->company?->code ?? '-'),
                'project'               => $emp->project?->name ?? '-',
                'jumlah_hari_kerja'     => $workingDays,
                'total_masuk'           => $totalMasuk,
                'jumlah_tepat_waktu'    => $onTimeCount,
                'tidak_klarifikasi'     => $tidakKlarifikasiCount,
                'total_tidak_masuk'     => $absentCount,
                'total_izin_cuti'       => $leaveCount,
                'late_details'          => $lateDetails,
                'attendance_details'    => $attendanceDetails,
            ];
        }

        return [
            'employees'    => $employees,
            'recapData'    => $recapData,
            'startDateStr' => $startDateStr,
            'endDateStr'   => $endDateStr,
        ];
    }

    /**
     * Endpoint API JSON untuk mengambil detail keterlambatan karyawan (opsional).
     */
    public function getLateDetail(Request $request, EmpData $employee)
    {
        if ($request->input('mode') === 'full') {
            $detailRequest = $request->duplicate();
            $detailRequest->merge(['employee_id' => $employee->id]);
            $data = $this->buildRecapData($detailRequest, false, true);
            $recap = $data['recapData'][0] ?? null;

            return response()->json([
                'employee' => [
                    'id'          => $employee->id,
                    'name'        => $employee->name,
                    'nid'         => (string) ($employee->nik_karyawan ?: $employee->id),
                    'total_masuk' => $recap?->total_masuk ?? 0,
                ],
                'attendance_details' => $recap?->attendance_details ?? [],
                'late_details'       => $recap?->late_details ?? [],
            ]);
        }

        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());

        $lateAtts = Attendance::with(['shiftType', 'workSchedule.days'])
            ->where('emp_id', $employee->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->where(function ($q) {
                $q->where('check_in_status', 'late')->orWhere('status', 'late');
            })
            ->orderBy('date', 'asc')
            ->get();

        $empLeaves = LeaveRequestDate::with(['leaveRequest.approvals', 'leaveRequest.files'])
            ->where('emp_id', $employee->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->get()
            ->keyBy(fn($ld) => Carbon::parse($ld->date)->toDateString());

        $tolerances = Schema::hasTable('attendance_tolerances')
            ? AttendanceTolerance::whereBetween('date', [$startDate, $endDate])->where('is_active', true)->get()
            : collect();

        $details = [];
        foreach ($lateAtts as $late) {
            $dateStr = Carbon::parse($late->date)->toDateString();

            $specialTol = null;
            if ($tolerances->isNotEmpty()) {
                $dateTols = $tolerances->where('date', $dateStr);
                if (!empty($employee->company_id) && !empty($employee->project_id)) {
                    $specialTol = $dateTols->where('company_id', $employee->company_id)->where('project_id', $employee->project_id)->first();
                }
                if (!$specialTol && !empty($employee->company_id)) {
                    $specialTol = $dateTols->where('company_id', $employee->company_id)->whereNull('project_id')->first();
                }
                if (!$specialTol) {
                    $specialTol = $dateTols->whereNull('company_id')->whereNull('project_id')->first();
                }
            }
            $dateCarbon = Carbon::parse($late->date);
            $scheduleToleranceFull = $this->getScheduleToleranceTime($employee, $dateCarbon, $late);
            $effectiveTolFull = $specialTol
                ? (strlen($specialTol->tolerance_time) === 5 ? $specialTol->tolerance_time . ':00' : $specialTol->tolerance_time)
                : $scheduleToleranceFull;
            $effectiveTolTime = substr($effectiveTolFull, 0, 5);

            // Jika jam masuk karyawan masih dalam batas toleransi (jadwal/dispensasi), maka bukan terlambat
            $inFull = $late->check_in_time ? (strlen($late->check_in_time) === 5 ? $late->check_in_time . ':00' : $late->check_in_time) : null;
            if ($inFull && $inFull <= $effectiveTolFull) {
                continue;
            }

            $leaveReq = $empLeaves->get($dateStr)?->leaveRequest;

            $hasClarification = $leaveReq !== null;
            $izinCuti = '';
            $statusText = '';
            $statusBadge = 'none';

            if ($hasClarification) {
                $prefix = match ($leaveReq->leave_type) {
                    'permit'  => 'SI',
                    'annual'  => 'SC',
                    'special' => 'SCK',
                    'sick'    => 'SK',
                    default   => 'IZ',
                };

                $reqNum = $leaveReq->request_number ?? '';
                if (!empty($reqNum) && preg_match('/^(\d+)/', $reqNum, $matches)) {
                    $seq = ltrim($matches[1], '0');
                    $izinCuti = "{$prefix} " . (!empty($seq) ? $seq : $matches[1]);
                } elseif (!empty($reqNum)) {
                    $izinCuti = "{$prefix} " . $reqNum;
                } else {
                    $izinCuti = "{$prefix} " . $leaveReq->id;
                }

                if (in_array($leaveReq->status, ['completed', 'approved'])) {
                    $statusText = 'Ok';
                    $statusBadge = 'success';
                } elseif ($leaveReq->status === 'pending') {
                    $pendingApproval = $leaveReq->getCurrentPendingApproval();
                    $level = $pendingApproval ? $pendingApproval->level : 1;
                    $statusText = "Aproval {$level}";
                    $statusBadge = 'warning';
                } elseif ($leaveReq->status === 'rejected') {
                    $statusText = 'Ditolak';
                    $statusBadge = 'danger';
                } else {
                    $statusText = ucfirst($leaveReq->status);
                    $statusBadge = 'secondary';
                }
            }

            $attachmentUrl = null;
            if ($leaveReq && $leaveReq->files && $leaveReq->files->isNotEmpty()) {
                $attachmentUrl = $leaveReq->files->first()->url ?? null;
            }

            $details[] = [
                'nama'              => $employee->name,
                'nid'               => (string) ($employee->nik_karyawan ?: $employee->id),
                'tgl_telat'         => Carbon::parse($late->date)->format('d/m/Y'),
                'tgl_raw'           => $dateStr,
                'tolerance_time'    => $effectiveTolTime,
                'tolerance_reason'  => $specialTol ? $specialTol->reason : null,
                'izin_cuti'         => $izinCuti,
                'status'            => $statusText,
                'status_badge'      => $statusBadge,
                'has_clarification' => $hasClarification,
                'check_in_time'     => $late->check_in_time ? substr($late->check_in_time, 0, 5) : '-',
                'check_in_location' => $late->check_in_location_name ?? null,
                'check_out_location'=> $late->check_out_location_name ?? null,
                'photo_url'         => $late->check_in_photo_url,
                'check_out_photo'   => $late->check_out_photo_url,
                'attachment_url'    => $attachmentUrl,
                'notes'             => $late->check_in_notes ?: ($leaveReq?->reason ?: '-'),
            ];
        }

        return response()->json([
            'employee' => [
                'name' => $employee->name,
                'nid'  => (string) ($employee->nik_karyawan ?: $employee->id),
            ],
            'details'  => $details,
        ]);
    }

    /**
     * Ambil batas waktu toleransi keterlambatan (H:i:s) berdasarkan jadwal aktual pada record presensi
     * (jika tersedia schedule_mode/shift_type_id/work_schedule_id) atau fallback ke jadwal karyawan.
     */
    protected function getScheduleToleranceTime(
        EmpData $emp,
        Carbon $dateCarbon,
        ?Attendance $att = null,
        ?WorkSchedule $preloadedSchedule = null,
        ?ShiftTeamSchedule $preloadedTeamShift = null,
        bool $hasPreloadedTeamShift = false
    ): string {
        $mode = $att?->schedule_mode;

        if ($mode === 'shift' || (!$mode && $att && !empty($att->shift_type_id))) {
            $teamShift = $hasPreloadedTeamShift ? $preloadedTeamShift : $emp->getTeamShiftForDate($dateCarbon);
            $shiftType = $att->shiftType ?? $teamShift?->shiftType;
            if ($shiftType) {
                $startTime = substr($shiftType->start_time, 0, 5);
                $tolMins   = (int) ($shiftType->late_tolerance_minutes ?? 0);
                return Carbon::parse($dateCarbon->toDateString() . ' ' . $startTime)
                    ->addMinutes($tolMins)
                    ->format('H:i:s');
            }
        }

        if ($mode !== 'regular' && !$att?->work_schedule_id) {
            $teamShift = $hasPreloadedTeamShift ? $preloadedTeamShift : $emp->getTeamShiftForDate($dateCarbon);
            if ($teamShift && !$teamShift->is_off && $teamShift->shiftType) {
                $startTime = substr($teamShift->shiftType->start_time, 0, 5);
                $tolMins   = (int) ($teamShift->shiftType->late_tolerance_minutes ?? 0);
                return Carbon::parse($dateCarbon->toDateString() . ' ' . $startTime)
                    ->addMinutes($tolMins)
                    ->format('H:i:s');
            }
        }

        $schedule = ($att && $att->workSchedule)
            ? $att->workSchedule
            : ($preloadedSchedule ?? $emp->getWorkScheduleForDate($dateCarbon));
        if ($schedule) {
            $scheduleDay = $schedule->days->where('day_of_week', $dateCarbon->dayOfWeekIso)->first();
            if ($scheduleDay && !empty($scheduleDay->late_tolerance_time)) {
                return strlen($scheduleDay->late_tolerance_time) === 5
                    ? $scheduleDay->late_tolerance_time . ':00'
                    : $scheduleDay->late_tolerance_time;
            }
            $startTime = ($scheduleDay && !empty($scheduleDay->start_time))
                ? substr($scheduleDay->start_time, 0, 5)
                : '08:00';
            $tolMins = (int) ($schedule->late_tolerance_minutes ?? 30);
            return Carbon::parse($dateCarbon->toDateString() . ' ' . $startTime)
                ->addMinutes($tolMins)
                ->format('H:i:s');
        }

        return '08:30:00';
    }
}
