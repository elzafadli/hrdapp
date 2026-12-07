<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSetting;
use App\Models\Company;
use App\Models\Project;
use App\Models\ShiftTeam;
use App\Models\ShiftTeamSchedule;
use App\Models\ShiftType;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ShiftScheduleController extends Controller
{
    /**
     * Halaman List Jadwal Shift Tim (menampilkan seluruh periode & tim yang sudah terjadwal).
     */
    public function index(Request $request)
    {
        if (!Schema::hasTable('shift_teams') || !Schema::hasTable('shift_types') || !Schema::hasTable('shift_team_schedules')) {
            return view('shift_schedules.list', [
                'scheduleSummaries' => collect(),
                'projects'          => collect(),
                'teams'             => collect(),
                'shiftTypes'        => collect(),
                'needsMigration'    => true,
            ]);
        }

        $query = DB::table('shift_team_schedules as s')
            ->join('shift_teams as t', 't.id', '=', 's.shift_team_id')
            ->leftJoin('projects as p', 'p.id', '=', 't.project_id')
            ->leftJoin('companies as c', 'c.id', '=', 't.company_id')
            ->selectRaw('
                YEAR(s.date) as year,
                MONTH(s.date) as month,
                s.shift_team_id,
                t.name as team_name,
                t.code as team_code,
                t.color as team_color,
                t.project_id,
                p.name as project_name,
                c.code as company_code,
                COUNT(*) as total_days,
                SUM(CASE WHEN s.is_off = 0 AND s.shift_type_id IS NOT NULL THEN 1 ELSE 0 END) as active_days,
                SUM(CASE WHEN s.is_off = 1 OR s.shift_type_id IS NULL THEN 1 ELSE 0 END) as off_days,
                SUM(CASE WHEN UPPER(s.shift_code) = "P" AND s.is_off = 0 THEN 1 ELSE 0 END) as pagi_days,
                SUM(CASE WHEN UPPER(s.shift_code) = "M" AND s.is_off = 0 THEN 1 ELSE 0 END) as malam_days,
                MAX(s.updated_at) as last_updated_at
            ')
            ->groupByRaw('YEAR(s.date), MONTH(s.date), s.shift_team_id, t.name, t.code, t.color, t.project_id, p.name, c.code')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderBy('t.name');

        if ($request->filled('project_id')) {
            $query->where('t.project_id', $request->project_id);
        }
        if ($request->filled('team_id')) {
            $query->where('s.shift_team_id', $request->team_id);
        }
        if ($request->filled('year')) {
            $query->whereRaw('YEAR(s.date) = ?', [(int) $request->year]);
        }

        // Hitung jumlah anggota per tim sekali query
        $memberCounts = DB::table('shift_team_members')
            ->selectRaw('shift_team_id, COUNT(*) as cnt')
            ->groupBy('shift_team_id')
            ->pluck('cnt', 'shift_team_id');

        $rawRows = $query->get();

        // Gabungkan tim-tim dalam 1 periode (Bulan + Tahun + Project) menjadi 1 baris list
        $grouped = [];
        foreach ($rawRows as $item) {
            $groupKey = $item->year . '-' . $item->month . '-' . ($item->project_id ?: 'global');
            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = (object) [
                    'year'            => (int) $item->year,
                    'month'           => (int) $item->month,
                    'period_label'    => Carbon::createFromDate((int) $item->year, (int) $item->month, 1)->locale('id')->translatedFormat('F Y'),
                    'project_id'      => $item->project_id,
                    'project_name'    => $item->project_name,
                    'company_code'    => $item->company_code,
                    'teams'           => [],
                    'team_ids'        => [],
                    'total_members'   => 0,
                    'total_days'      => 0,
                    'pagi_days'       => 0,
                    'malam_days'      => 0,
                    'active_days'     => 0,
                    'off_days'        => 0,
                    'last_updated_at' => $item->last_updated_at,
                ];
            }

            $memberCnt = (int) ($memberCounts[$item->shift_team_id] ?? 0);
            $grouped[$groupKey]->teams[] = (object) [
                'id'           => $item->shift_team_id,
                'name'         => $item->team_name,
                'member_count' => $memberCnt,
            ];
            $grouped[$groupKey]->team_ids[]    = $item->shift_team_id;
            $grouped[$groupKey]->total_members += $memberCnt;
            $grouped[$groupKey]->total_days    += (int) $item->total_days;
            $grouped[$groupKey]->pagi_days     += (int) $item->pagi_days;
            $grouped[$groupKey]->malam_days    += (int) $item->malam_days;
            $grouped[$groupKey]->active_days   += (int) $item->active_days;
            $grouped[$groupKey]->off_days      += (int) $item->off_days;

            if ($item->last_updated_at && (!$grouped[$groupKey]->last_updated_at || $item->last_updated_at > $grouped[$groupKey]->last_updated_at)) {
                $grouped[$groupKey]->last_updated_at = $item->last_updated_at;
            }
        }

        $scheduleSummaries = collect(array_values($grouped));

        $projects = Project::orderBy('name')->get();
        $companies = Company::orderBy('name')->get();
        $teams = ShiftTeam::with('project')->where('is_active', true)->orderBy('name')->get();
        $shiftTypes = ShiftType::orderBy('code')->get();
        $attendanceSettings = Schema::hasTable('attendance_settings')
            ? AttendanceSetting::with(['company', 'project'])->orderByRaw('project_id IS NULL, company_id IS NULL')->get()
            : collect();

        return view('shift_schedules.list', [
            'scheduleSummaries'  => $scheduleSummaries,
            'projects'           => $projects,
            'companies'          => $companies,
            'teams'              => $teams,
            'shiftTypes'         => $shiftTypes,
            'attendanceSettings' => $attendanceSettings,
            'needsMigration'     => false,
        ]);
    }

    /**
     * Halaman Form / Matriks Kalender Jadwal Shift Tim per Bulan.
     */
    public function matrix(Request $request)
    {
        if (!Schema::hasTable('shift_teams') || !Schema::hasTable('shift_types') || !Schema::hasTable('shift_team_schedules')) {
            return view('shift_schedules.index', [
                'month' => (int) now()->month,
                'year' => (int) now()->year,
                'daysInMonth' => now()->daysInMonth,
                'calendarDays' => [],
                'teams' => collect(),
                'projects' => collect(),
                'shiftTypes' => collect(),
                'scheduleMatrix' => [],
                'needsMigration' => true,
            ]);
        }

        $month = (int) $request->input('month', now()->month);
        $year  = (int) $request->input('year', now()->year);
        if ($month < 1 || $month > 12) {
            $month = (int) now()->month;
        }

        $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endOfMonth   = $startOfMonth->copy()->endOfMonth();
        $daysInMonth  = $startOfMonth->daysInMonth;

        $calendarDays = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $c = Carbon::createFromDate($year, $month, $d);
            $calendarDays[] = [
                'day'        => $d,
                'date'       => $c->toDateString(),
                'day_short'  => $c->format('D'),
                'is_weekend' => $c->isWeekend(),
            ];
        }

        $teamsQuery = ShiftTeam::with(['project', 'employees' => fn($q) => $q->orderBy('name')])
            ->where('is_active', true)
            ->orderBy('name');

        if ($request->filled('project_id')) {
            $teamsQuery->where('project_id', $request->project_id);
        }

        if ($request->filled('team_id')) {
            $teamsQuery->where('id', $request->team_id);
        }

        $teams = $teamsQuery->get();
        $allTeamsQuery = ShiftTeam::where('is_active', true)->orderBy('name');
        if ($request->filled('project_id')) {
            $allTeamsQuery->where('project_id', $request->project_id);
        }
        $allTeams = $allTeamsQuery->get();
        $projects = Project::orderBy('name')->get();
        $shiftTypes = ShiftType::orderBy('code')->get();

        $rawSchedules = ShiftTeamSchedule::with('shiftType')
            ->whereBetween('date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->get();

        $scheduleMatrix = [];
        foreach ($rawSchedules as $item) {
            $dateKey = Carbon::parse($item->date)->toDateString();
            $scheduleMatrix[$item->shift_team_id][$dateKey] = $item;
        }

        return view('shift_schedules.index', [
            'month'          => $month,
            'year'           => $year,
            'startOfMonth'   => $startOfMonth,
            'daysInMonth'    => $daysInMonth,
            'calendarDays'   => $calendarDays,
            'teams'          => $teams,
            'allTeams'       => $allTeams,
            'projects'       => $projects,
            'shiftTypes'     => $shiftTypes,
            'scheduleMatrix' => $scheduleMatrix,
            'needsMigration' => false,
        ]);
    }

    /**
     * Download Template Excel Matriks Shift Bulanan sesuai format contoh.
     */
    public function downloadTemplate(Request $request)
    {
        $month = (int) $request->input('month', now()->month);
        $year  = (int) $request->input('year', now()->year);
        $startOfMonth = Carbon::createFromDate($year, $month, 1);
        $daysInMonth  = $startOfMonth->daysInMonth;

        $teamsQuery = ShiftTeam::with(['employees' => fn($q) => $q->orderBy('name')])
            ->where('is_active', true)
            ->orderBy('name');
        if ($request->filled('project_id')) {
            $teamsQuery->where('project_id', $request->project_id);
        }
        $teams = $teamsQuery->get();

        $shiftTypes = ShiftType::where('is_active', true)->orderBy('code')->get();

        $existingSchedules = ShiftTeamSchedule::with('shiftType')
            ->whereBetween('date', [$startOfMonth->toDateString(), $startOfMonth->copy()->endOfMonth()->toDateString()])
            ->get()
            ->groupBy('shift_team_id')
            ->map(fn($rows) => $rows->keyBy(fn($r) => Carbon::parse($r->date)->day));

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jadwal Shift');

        // Header Bulan & Tanggal (Baris 2 & 3 agar rapi dan langsung terdeteksi parser)
        $monthLabel = $startOfMonth->locale('id')->translatedFormat('F Y');
        $sheet->setCellValue('A2', $monthLabel);
        $sheet->mergeCells('A2:A3');
        $sheet->getColumnDimension('A')->setWidth(20);

        $lastColLetter = Coordinate::stringFromColumnIndex(1 + $daysInMonth);

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $colIdx = 1 + $d;
            $colLetter = Coordinate::stringFromColumnIndex($colIdx);
            $c = Carbon::createFromDate($year, $month, $d);

            $sheet->setCellValue($colLetter . '2', $d);
            $sheet->setCellValue($colLetter . '3', substr($c->format('D'), 0, 2));
            $sheet->getColumnDimension($colLetter)->setWidth(4.5);
        }

        // Styling Header Baris 2-3
        $sheet->getStyle("A2:{$lastColLetter}3")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F2937']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '4B5563']],
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(18);

        // Baris Tim
        $rowIdx = 4;
        $teamPalette = ['D1FAE5', 'DBEAFE', 'EDE9FE', 'FEF3C7', 'FCE7F3'];
        if ($teams->isEmpty()) {
            $dummyTeams = collect([
                (object) ['id' => 0, 'name' => 'TIM A', 'employees' => collect()],
                (object) ['id' => 0, 'name' => 'TIM B', 'employees' => collect()],
                (object) ['id' => 0, 'name' => 'TIM C', 'employees' => collect()],
            ]);
            $teams = $dummyTeams;
        }

        foreach ($teams as $idx => $team) {
            $bgHex = $teamPalette[$idx % count($teamPalette)];
            $sheet->setCellValue('A' . $rowIdx, $team->name);
            $sheet->getStyle('A' . $rowIdx)->applyFromArray([
                'font' => ['bold' => true, 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bgHex]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9CA3AF']]],
            ]);

            $teamSchedMap = $existingSchedules->get($team->id, collect());
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $colLetter = Coordinate::stringFromColumnIndex(1 + $d);
                $sched = $teamSchedMap->get($d);
                $val = ($sched && !$sched->is_off && $sched->shift_code) ? $sched->shift_code : '';
                $sheet->setCellValue($colLetter . $rowIdx, $val);

                $sheet->getStyle($colLetter . $rowIdx)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9CA3AF']]],
                ]);
            }
            $sheet->getRowDimension($rowIdx)->setRowHeight(22);
            $rowIdx++;
        }

        // Keterangan Tim & Jam Kerja di bagian bawah
        $rowIdx += 1;
        $sheet->setCellValue('A' . $rowIdx, 'Keterangan :');
        $sheet->getStyle('A' . $rowIdx)->getFont()->setBold(true)->setUnderline(true);

        $jamKerjaCol = Coordinate::stringFromColumnIndex(min(14, 1 + $daysInMonth));
        $sheet->setCellValue($jamKerjaCol . $rowIdx, 'Jam Kerja :');
        $sheet->getStyle($jamKerjaCol . $rowIdx)->getFont()->setBold(true)->setUnderline(true);

        $ketRow = $rowIdx + 1;
        foreach ($teams as $idx => $team) {
            $bgHex = $teamPalette[$idx % count($teamPalette)];
            $memberNames = $team->employees->pluck('name')->implode(', ');
            $sheet->setCellValue('A' . $ketRow, $team->name);
            $sheet->getStyle('A' . $ketRow)->applyFromArray([
                'font' => ['bold' => true, 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bgHex]],
            ]);
            $sheet->setCellValue('B' . $ketRow, ': ' . ($memberNames ?: '(Belum ada anggota)'));
            $ketRow++;
        }

        $jkRow = $rowIdx + 1;
        $jamKerjaTimeCol = Coordinate::stringFromColumnIndex(min(17, 1 + $daysInMonth));
        foreach ($shiftTypes as $st) {
            $sheet->setCellValue($jamKerjaCol . $jkRow, "{$st->name} ({$st->code})");
            $sheet->setCellValue($jamKerjaTimeCol . $jkRow, substr($st->start_time, 0, 5) . ' s/d ' . substr($st->end_time, 0, 5));
            $sheet->getStyle($jamKerjaTimeCol . $jkRow)->getFont()->setBold(true);
            $jkRow++;
        }

        $noteRow = max($ketRow, $jkRow) + 1;
        $sheet->setCellValue('A' . $noteRow, 'Catatan: Isi kode shift (misal P = Pagi, M = Malam), kosongkan jika OFF / tidak bertugas.');
        $sheet->getStyle('A' . $noteRow)->getFont()->setItalic(true)->setSize(9);

        $fileName = 'Template_Jadwal_Shift_Tim_' . $startOfMonth->format('Y_m') . '.xlsx';
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Upload & Parse Excel Matriks Shift Bulanan (Format TIM A, TIM B, TIM C x Tanggal 1..31).
     */
    public function importExcel(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
            'month'      => 'required|integer|min:1|max:12',
            'year'       => 'required|integer|min:2020|max:2100',
            'project_id' => 'nullable|exists:projects,id',
        ]);

        $month = (int) $request->input('month');
        $year  = (int) $request->input('year');
        $projectId = $request->input('project_id') ?: null;
        $autoCreateTeam = $request->boolean('auto_create_team', true);

        try {
            $spreadsheet = IOFactory::load($request->file('excel_file')->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestDataRow();
            $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

            // 1. Cari baris header tanggal (baris yang berisi angka berurutan 1, 2, 3, ..., dst)
            $headerRow = null;
            $teamColIndex = 1;
            $dayColumnMap = []; // colIndex => dayNumber (1..31)

            for ($r = 1; $r <= min($highestRow, 100); $r++) {
                $tempMap = [];
                $firstDayCol = null;
                for ($c = 1; $c <= $highestColIndex; $c++) {
                    $val = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getCalculatedValue());
                    if (is_numeric($val) && (int) $val >= 1 && (int) $val <= 31 && (string) (int) $val === $val) {
                        $dayNum = (int) $val;
                        $tempMap[$c] = $dayNum;
                        if ($firstDayCol === null) {
                            $firstDayCol = $c;
                        }
                    }
                }

                // Validasi minimal ada 15 tanggal berurutan (1, 2, 3...) pada baris ini
                if (count($tempMap) >= 15 && in_array(1, $tempMap, true) && in_array(2, $tempMap, true) && in_array(15, $tempMap, true)) {
                    $headerRow = $r;
                    $dayColumnMap = $tempMap;
                    $teamColIndex = max(1, $firstDayCol - 1);
                    break;
                }
            }

            if (!$headerRow || empty($dayColumnMap)) {
                return back()->with('error', 'Format Excel tidak dikenali. Pastikan terdapat baris header tanggal (1, 2, 3, ... sampai akhir bulan) dan kolom nama Tim di sebelah kirinya.');
            }

            $daysInMonth = Carbon::createFromDate($year, $month, 1)->daysInMonth;
            $shiftTypesMap = ShiftType::where('is_active', true)->get()
                ->keyBy(fn($st) => strtoupper(trim($st->code)));

            $existingTeamsQuery = ShiftTeam::query();
            if ($projectId) {
                $existingTeamsQuery->where(function ($q) use ($projectId) {
                    $q->where('project_id', $projectId)->orWhereNull('project_id');
                })->orderByRaw('CASE WHEN project_id = ? THEN 0 ELSE 1 END', [$projectId]);
            }
            $existingTeams = $existingTeamsQuery->get();
            $teamLookup = [];
            foreach ($existingTeams as $t) {
                $nameKey = strtolower(trim($t->name));
                if (!isset($teamLookup[$nameKey])) {
                    $teamLookup[$nameKey] = $t;
                }
                if ($t->code) {
                    $codeKey = strtolower(trim($t->code));
                    if (!isset($teamLookup[$codeKey])) {
                        $teamLookup[$codeKey] = $t;
                    }
                }
            }

            $processedTeams = 0;
            $savedCells = 0;
            $unknownCodes = [];
            $skippedTeams = [];
            $dayNameMarkers = ['mo', 'tu', 'we', 'th', 'fr', 'sa', 'su', 'sn', 'sl', 'rb', 'km', 'jm', 'sb', 'mg', 'sen', 'sel', 'rab', 'kam', 'jum', 'sab', 'min'];

            DB::beginTransaction();

            for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
                $teamRaw = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($teamColIndex) . $r)->getCalculatedValue());

                // Cek apakah baris ini adalah baris nama hari (Tu, We, Th...)
                $firstDayCol = array_key_first($dayColumnMap);
                $firstDayVal = strtolower(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($firstDayCol) . $r)->getCalculatedValue()));
                if (empty($teamRaw) && in_array($firstDayVal, $dayNameMarkers, true)) {
                    continue;
                }

                // Hentikan pembacaan jika masuk ke bagian Keterangan / Jam Kerja / Catatan bawah
                $lowerTeam = strtolower($teamRaw);
                if (
                    str_starts_with($lowerTeam, 'keterangan') ||
                    str_starts_with($lowerTeam, 'jam kerja') ||
                    str_starts_with($lowerTeam, 'catatan') ||
                    str_contains($lowerTeam, 'p = pagi')
                ) {
                    break;
                }

                if (empty($teamRaw)) {
                    continue;
                }

                // Cari atau buat Tim
                $team = $teamLookup[$lowerTeam] ?? null;
                if (!$team) {
                    if ($autoCreateTeam) {
                        $code = strtoupper(Str::slug($teamRaw, '-'));
                        $baseCode = $code ?: 'TIM';
                        $suffix = 1;
                        while (ShiftTeam::where('code', $code)->exists()) {
                            $code = $baseCode . '-' . $suffix++;
                        }
                        $team = ShiftTeam::create([
                            'name'       => $teamRaw,
                            'code'       => $code,
                            'project_id' => $projectId,
                            'is_active'  => true,
                        ]);
                        $teamLookup[$lowerTeam] = $team;
                    } else {
                        $skippedTeams[] = $teamRaw;
                        continue;
                    }
                }

                $processedTeams++;

                foreach ($dayColumnMap as $colIdx => $dayNum) {
                    if ($dayNum > $daysInMonth) {
                        continue;
                    }

                    $cellVal = strtoupper(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($colIdx) . $r)->getCalculatedValue()));
                    $dateStr = Carbon::createFromDate($year, $month, $dayNum)->toDateString();

                    if ($cellVal === '' || $cellVal === '-' || $cellVal === 'OFF' || $cellVal === 'LIBUR') {
                        ShiftTeamSchedule::updateOrCreate(
                            ['shift_team_id' => $team->id, 'date' => $dateStr],
                            [
                                'shift_type_id' => null,
                                'shift_code'    => 'OFF',
                                'is_off'        => true,
                                'uploaded_by'   => Auth::id(),
                            ]
                        );
                        $savedCells++;
                        continue;
                    }

                    $shiftType = $shiftTypesMap->get($cellVal);
                    if (!$shiftType) {
                        $unknownCodes[$cellVal] = true;
                        continue;
                    }

                    ShiftTeamSchedule::updateOrCreate(
                        ['shift_team_id' => $team->id, 'date' => $dateStr],
                        [
                            'shift_type_id' => $shiftType->id,
                            'shift_code'    => $shiftType->code,
                            'is_off'        => false,
                            'uploaded_by'   => Auth::id(),
                        ]
                    );
                    $savedCells++;
                }
            }

            DB::commit();

            $monthLabel = Carbon::createFromDate($year, $month, 1)->locale('id')->translatedFormat('F Y');
            $msg = "Import Jadwal Shift {$monthLabel} selesai: {$processedTeams} tim diproses ({$savedCells} hari jadwal tersimpan).";
            if (!empty($unknownCodes)) {
                $msg .= ' Kode tidak dikenal dilewati: ' . implode(', ', array_keys($unknownCodes)) . '.';
            }
            if (!empty($skippedTeams)) {
                $msg .= ' Tim belum terdaftar dilewati: ' . implode(', ', $skippedTeams) . '.';
            }

            return redirect()->route('shift-schedules.index')
                ->with('success', $msg);
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses file Excel: ' . $e->getMessage());
        }
    }

    /**
     * Update satu sel jadwal shift via klik langsung di kalender matriks.
     */
    public function updateCell(Request $request)
    {
        $validated = $request->validate([
            'shift_team_id' => 'required|exists:shift_teams,id',
            'date'          => 'required|date',
            'shift_code'    => 'nullable|string|max:20',
        ]);

        $code = strtoupper(trim((string) ($validated['shift_code'] ?? '')));

        if ($code === '' || $code === 'OFF') {
            $schedule = ShiftTeamSchedule::updateOrCreate(
                ['shift_team_id' => $validated['shift_team_id'], 'date' => $validated['date']],
                [
                    'shift_type_id' => null,
                    'shift_code'    => 'OFF',
                    'is_off'        => true,
                    'uploaded_by'   => Auth::id(),
                ]
            );
        } else {
            $shiftType = ShiftType::whereRaw('UPPER(code) = ?', [$code])->first();
            if (!$shiftType) {
                return response()->json(['success' => false, 'message' => "Kode shift '{$code}' tidak ditemukan."], 422);
            }

            $schedule = ShiftTeamSchedule::updateOrCreate(
                ['shift_team_id' => $validated['shift_team_id'], 'date' => $validated['date']],
                [
                    'shift_type_id' => $shiftType->id,
                    'shift_code'    => $shiftType->code,
                    'is_off'        => false,
                    'uploaded_by'   => Auth::id(),
                ]
            );
        }

        return response()->json([
            'success' => true,
            'schedule' => $schedule->load('shiftType'),
        ]);
    }

    /**
     * Tambah atau Update Master Kode Shift (misal P = Pagi 08:00-20:15, M = Malam 20:00-08:15).
     */
    public function storeShiftType(Request $request)
    {
        $validated = $request->validate([
            'code'                   => 'required|string|max:20',
            'name'                   => 'required|string|max:100',
            'start_time'             => 'required',
            'end_time'               => 'required',
            'late_tolerance_minutes' => 'nullable|integer|min:0|max:240',
            'is_overnight'           => 'nullable|boolean',
            'color'                  => 'nullable|string|max:30',
            'description'            => 'nullable|string|max:255',
        ]);

        $code = strtoupper(trim($validated['code']));
        ShiftType::updateOrCreate(
            ['code' => $code],
            [
                'name'                   => trim($validated['name']),
                'start_time'             => strlen($validated['start_time']) === 5 ? $validated['start_time'] . ':00' : $validated['start_time'],
                'end_time'               => strlen($validated['end_time']) === 5 ? $validated['end_time'] . ':00' : $validated['end_time'],
                'late_tolerance_minutes' => (int) ($validated['late_tolerance_minutes'] ?? 0),
                'is_overnight'           => $request->boolean('is_overnight', false),
                'color'                  => $validated['color'] ?? 'sky',
                'description'            => $validated['description'] ?? null,
                'is_active'              => true,
            ]
        );

        return back()->with('success', "Kode Shift '{$code} - {$validated['name']}' berhasil disimpan.");
    }

    public function destroyShiftType(ShiftType $shiftType)
    {
        $code = $shiftType->code;
        $shiftType->delete();

        return back()->with('success', "Kode Shift '{$code}' berhasil dihapus.");
    }

    /**
     * Hapus jadwal shift tim pada bulan/tahun tertentu (semua tim atau per tim).
     */
    public function destroyMonth(Request $request)
    {
        $validated = $request->validate([
            'month'         => 'required|integer|min:1|max:12',
            'year'          => 'required|integer|min:2020|max:2100',
            'shift_team_id' => 'nullable|exists:shift_teams,id',
            'project_id'    => 'nullable|exists:projects,id',
        ]);

        $startOfMonth = Carbon::createFromDate((int) $validated['year'], (int) $validated['month'], 1)->startOfDay();
        $endOfMonth   = $startOfMonth->copy()->endOfMonth();
        $monthLabel   = $startOfMonth->locale('id')->translatedFormat('F Y');

        $query = ShiftTeamSchedule::whereBetween('date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()]);

        if (!empty($validated['shift_team_id'])) {
            $team = ShiftTeam::find($validated['shift_team_id']);
            $deleted = $query->where('shift_team_id', $validated['shift_team_id'])->delete();
            return back()->with('success', "Jadwal shift {$team?->name} untuk {$monthLabel} berhasil dihapus ({$deleted} hari).");
        }

        if (!empty($validated['project_id'])) {
            $teamIds = ShiftTeam::where('project_id', $validated['project_id'])->pluck('id');
            $deleted = $query->whereIn('shift_team_id', $teamIds)->delete();
            return back()->with('success', "Jadwal shift project pada {$monthLabel} berhasil dihapus ({$deleted} data).");
        }

        $deleted = $query->delete();

        return back()->with('success', "Seluruh jadwal shift tim pada {$monthLabel} berhasil dihapus ({$deleted} data).");
    }

    /**
     * Simpan atau perbarui Lokasi & Radius Absensi langsung dari halaman Jadwal Shift.
     */
    public function saveLocation(Request $request)
    {
        $validated = $request->validate([
            'id'                   => 'nullable|exists:attendance_settings,id',
            'company_id'           => 'nullable|exists:companies,id',
            'project_id'           => 'nullable|exists:projects,id',
            'office_name'          => 'required|string|max:255',
            'latitude'             => 'required|numeric|between:-90,90',
            'longitude'            => 'required|numeric|between:-180,180',
            'radius_meters'        => 'required|integer|min:10|max:50000',
            'allow_outside_radius' => 'nullable|boolean',
            'team_ids'             => 'nullable|array',
            'team_ids.*'           => 'exists:shift_teams,id',
        ]);

        $validated['allow_outside_radius'] = $request->boolean('allow_outside_radius');
        $validated['company_id'] = !empty($validated['company_id']) ? $validated['company_id'] : null;
        $validated['project_id'] = !empty($validated['project_id']) ? $validated['project_id'] : null;

        if (!empty($validated['project_id']) && empty($validated['company_id'])) {
            $proj = Project::find($validated['project_id']);
            if ($proj && $proj->company_id) {
                $validated['company_id'] = $proj->company_id;
            }
        }

        $payload = collect($validated)->except(['id', 'team_ids'])->toArray();

        if (!empty($validated['id'])) {
            $setting = AttendanceSetting::findOrFail($validated['id']);
            $setting->update($payload);
            $actionText = 'diperbarui';
        } else {
            AttendanceSetting::create($payload);
            $actionText = 'ditambahkan';
        }

        $teamCount = 0;
        if (!empty($validated['team_ids'])) {
            $teamCount = ShiftTeam::whereIn('id', $validated['team_ids'])->update([
                'project_id' => $validated['project_id'],
                'company_id' => $validated['company_id'],
            ]);
        }

        $teamNote = $teamCount > 0 ? " dan diterapkan ke {$teamCount} tim." : '.';

        return back()->with('success', "Lokasi absensi '{$validated['office_name']}' berhasil {$actionText}{$teamNote}");
    }
}
