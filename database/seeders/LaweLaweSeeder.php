<?php

namespace Database\Seeders;

use App\Models\EmpData;
use App\Models\EmpJabatan;
use App\Models\LeaveBalance;
use App\Models\ShiftTeam;
use App\Models\ShiftTeamMember;
use App\Models\ShiftTeamSchedule;
use App\Models\ShiftType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;

class LaweLaweSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $companyId = 1; // PT TIARA JAYA TUNGGAL MANDIRI
        $projectId = 18; // pompa lawe lawe
        $currentYear = (int) date('Y');

        $excelPath = 'c:\Users\elzaf\Downloads\Daftar Nama dan Jabatan Lawe2.xlsx';

        // 1. Data Personel
        $personnel = $this->loadPersonnel($excelPath);

        $this->command->info('=== 1. Sinkronisasi Jabatan, User, dan Data Karyawan Lawe-Lawe ===');

        $empByEmail = [];

        DB::transaction(function () use ($personnel, $excelPath, $companyId, $projectId, $currentYear, &$empByEmail) {
            foreach ($personnel as $item) {
                $email = strtolower(trim($item['email']));
                $name = trim($item['name']);
                $jabatanName = trim($item['jabatan']);

                $jabatan = EmpJabatan::firstOrCreate(['jabatan' => $jabatanName]);

                $user = User::firstOrCreate(
                    ['email' => $email],
                    [
                        'name'     => $name,
                        'password' => Hash::make('password'),
                        'role'     => 'user',
                    ]
                );

                $empPayload = [
                    'name'        => $name,
                    'user_id'     => $user->id,
                    'jabatan_id'  => $jabatan->id,
                    'company_id'  => $companyId,
                    'project_id'  => $projectId,
                    'status_ptkp' => 'TK0',
                    'citizenship' => 'WNI',
                ];

                if (Schema::hasColumn('emp_data', 'gender')) {
                    $empPayload['gender'] = 'male';
                }

                $emp = EmpData::updateOrCreate(
                    ['email' => $email],
                    $empPayload
                );

                LeaveBalance::firstOrCreate(
                    ['emp_id' => $emp->id, 'year' => $currentYear],
                    [
                        'total_leave'     => 12.0,
                        'used_leave'      => 0.0,
                        'remaining_leave' => 12.0,
                        'notes'           => 'Saldo cuti awal tahun ' . $currentYear,
                    ]
                );

                $empByEmail[$email] = $emp;
                $this->command->line("   - {$emp->name} ({$jabatan->jabatan}) -> Emp ID: {$emp->id}, User ID: {$user->id}");
            }

            // 2. Sinkronisasi Tim Shift & Anggota
            $this->command->info("\n=== 2. Sinkronisasi Tim Shift & Anggota ===");

            $teamDefinitions = [
                'TIM A' => [
                    'code'    => 'TIM-A',
                    'color'   => 'blue',
                    'emails'  => [
                        'yudi.susanto@pt-tjtm.com',
                        'fajar.wahyudi@pt-tjtm.com',
                        'choirul.mashuda@pt-tjtm.com',
                    ],
                ],
                'TIM B' => [
                    'code'    => 'TIM-B',
                    'color'   => 'emerald',
                    'emails'  => [
                        'dwi.adhi@pt-tjtm.com',
                        'dery.aryadi@pt-tjtm.com',
                        'yusran@pt-tjtm.com',
                    ],
                ],
                'TIM C' => [
                    'code'    => 'TIM-C',
                    'color'   => 'purple',
                    'emails'  => [
                        'pugoh.budiono@pt-tjtm.com',
                        'm.umar@pt-tjtm.com',
                        'nur.hamid@pt-tjtm.com',
                    ],
                ],
            ];

            $teamsByName = [];
            foreach ($teamDefinitions as $teamName => $def) {
                $team = ShiftTeam::where('code', $def['code'])
                    ->orWhere('name', $teamName)
                    ->first();

                if (!$team) {
                    $team = ShiftTeam::create([
                        'name'       => $teamName,
                        'code'       => $def['code'],
                        'company_id' => $companyId,
                        'project_id' => $projectId,
                        'color'      => $def['color'],
                        'is_active'  => true,
                    ]);
                } else {
                    $team->update([
                        'company_id' => $team->company_id ?? $companyId,
                        'project_id' => $team->project_id ?? $projectId,
                        'is_active'  => true,
                    ]);
                }

                $teamsByName[$teamName] = $team;

                foreach ($def['emails'] as $memberEmail) {
                    $emp = $empByEmail[$memberEmail] ?? EmpData::where('email', $memberEmail)->first();
                    if ($emp) {
                        ShiftTeamMember::firstOrCreate(
                            ['shift_team_id' => $team->id, 'emp_id' => $emp->id],
                            ['is_leader' => false]
                        );
                    }
                }

                $this->command->line("   - {$team->name} (ID: {$team->id}, Code: {$team->code}) -> " . count($def['emails']) . ' anggota ditambahkan');
            }

            // 3. Sinkronisasi Jadwal Shift (Sept - Des 2026)
            $this->command->info("\n=== 3. Sinkronisasi Jadwal Shift Work 2026 ===");

            $shiftTypes = ShiftType::where('is_active', true)->get()
                ->keyBy(fn($st) => strtoupper(trim($st->code)));

            $schedules = $this->loadSchedules($excelPath);
            $now = now()->toDateTimeString();
            $upsertRows = [];

            foreach ($schedules as $entry) {
                $team = $teamsByName[$entry['team']] ?? null;
                if (!$team) {
                    continue;
                }

                $code = strtoupper(trim((string) $entry['code']));
                if ($code === '' || $code === 'OFF' || $code === '-') {
                    $upsertRows[] = [
                        'shift_team_id' => $team->id,
                        'date'          => $entry['date'],
                        'shift_type_id' => null,
                        'shift_code'    => 'OFF',
                        'is_off'        => true,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ];
                    continue;
                }

                $shiftType = $shiftTypes->get($code);
                if (!$shiftType) {
                    continue;
                }

                $upsertRows[] = [
                    'shift_team_id' => $team->id,
                    'date'          => $entry['date'],
                    'shift_type_id' => $shiftType->id,
                    'shift_code'    => $shiftType->code,
                    'is_off'        => false,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ];
            }

            foreach (array_chunk($upsertRows, 200) as $chunk) {
                ShiftTeamSchedule::upsert(
                    $chunk,
                    ['shift_team_id', 'date'],
                    ['shift_type_id', 'shift_code', 'is_off', 'updated_at']
                );
            }

            $savedCount = count($upsertRows);
            $this->command->info("   - Total jadwal shift disimpan/diperbarui: {$savedCount} sel");
        });

        $this->command->info("\nSelesai!");
    }

    private function loadPersonnel(string $excelPath): array
    {
        $fallback = [
            ['name' => 'Choirul Mashuda', 'jabatan' => 'SafetyMan', 'email' => 'choirul.mashuda@pt-tjtm.com'],
            ['name' => 'Nur Hamid', 'jabatan' => 'SafetyMan', 'email' => 'nur.hamid@pt-tjtm.com'],
            ['name' => 'Yusran', 'jabatan' => 'SafetyMan', 'email' => 'yusran@pt-tjtm.com'],
            ['name' => 'Dwi Adhi Putra', 'jabatan' => 'Teknisi', 'email' => 'dwi.adhi@pt-tjtm.com'],
            ['name' => 'Pugoh Budiono', 'jabatan' => 'Teknisi', 'email' => 'pugoh.budiono@pt-tjtm.com'],
            ['name' => 'Yudi Susanto', 'jabatan' => 'Teknisi', 'email' => 'yudi.susanto@pt-tjtm.com'],
            ['name' => 'Dery Aryadi', 'jabatan' => 'Operator', 'email' => 'dery.aryadi@pt-tjtm.com'],
            ['name' => 'Fajar Wahyudi', 'jabatan' => 'Operator', 'email' => 'fajar.wahyudi@pt-tjtm.com'],
            ['name' => 'M. Umar Hadi Wijaya', 'jabatan' => 'Operator', 'email' => 'm.umar@pt-tjtm.com'],
        ];

        if (!file_exists($excelPath)) {
            return $fallback;
        }

        $spreadsheet = IOFactory::load($excelPath);
        $sheet = $spreadsheet->getSheetByName('Daftar Personel');
        if (!$sheet) {
            return $fallback;
        }

        $rows = $sheet->toArray(null, true, true, false);
        $result = [];
        foreach ($rows as $idx => $row) {
            if ($idx === 0) {
                continue;
            }
            $name = trim((string) ($row[1] ?? ''));
            $jabatan = trim((string) ($row[2] ?? ''));
            $email = strtolower(trim((string) ($row[3] ?? '')));
            if ($name !== '' && $email !== '') {
                $result[] = [
                    'name'    => $name,
                    'jabatan' => $jabatan,
                    'email'   => $email,
                ];
            }
        }

        return !empty($result) ? $result : $fallback;
    }

    private function loadSchedules(string $excelPath): array
    {
        if (!file_exists($excelPath)) {
            return [];
        }

        $spreadsheet = IOFactory::load($excelPath);
        $sheet = $spreadsheet->getSheetByName('Shift Work 2026');
        if (!$sheet) {
            return [];
        }

        $rows = $sheet->toArray(null, true, true, false);
        $monthMap = [
            'januari' => 1, 'january' => 1,
            'februari' => 2, 'february' => 2,
            'maret' => 3, 'march' => 3,
            'april' => 4,
            'mei' => 5, 'may' => 5,
            'juni' => 6, 'june' => 6,
            'juli' => 7, 'july' => 7,
            'agustus' => 8, 'august' => 8,
            'september' => 9,
            'oktober' => 10, 'october' => 10,
            'november' => 11,
            'desember' => 12, 'december' => 12,
        ];

        $entries = [];
        $currentYear = null;
        $currentMonth = null;
        $dayCols = [];

        foreach ($rows as $row) {
            $firstCell = trim((string) ($row[0] ?? ''));
            $lowerFirst = strtolower($firstCell);

            if (str_starts_with($lowerFirst, 'keterangan')) {
                break;
            }

            // Deteksi baris header bulan, contoh: "September 2026"
            if (preg_match('/^([a-zA-Z]+)\s+(\d{4})$/', $lowerFirst, $m) && isset($monthMap[$m[1]])) {
                $currentMonth = $monthMap[$m[1]];
                $currentYear = (int) $m[2];
                $dayCols = [];
                foreach ($row as $colIdx => $val) {
                    if ($colIdx === 0) {
                        continue;
                    }
                    $v = trim((string) $val);
                    if (is_numeric($v) && (int) $v >= 1 && (int) $v <= 31) {
                        $dayCols[$colIdx] = (int) $v;
                    }
                }
                continue;
            }

            if ($currentMonth && $currentYear && preg_match('/^TIM\s+[A-Z0-9]+$/i', $firstCell)) {
                $teamName = strtoupper($firstCell);
                $daysInMonth = Carbon::createFromDate($currentYear, $currentMonth, 1)->daysInMonth;

                foreach ($dayCols as $colIdx => $dayNum) {
                    if ($dayNum > $daysInMonth) {
                        continue;
                    }
                    $code = strtoupper(trim((string) ($row[$colIdx] ?? '')));
                    $entries[] = [
                        'team' => $teamName,
                        'date' => Carbon::createFromDate($currentYear, $currentMonth, $dayNum)->toDateString(),
                        'code' => $code,
                    ];
                }
            }
        }

        return $entries;
    }
}
