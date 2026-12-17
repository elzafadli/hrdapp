<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\EmpData;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AttendanceController extends Controller
{
    /**
     * Dapatkan employee untuk user yang sedang login.
     */
    protected function getEmployee()
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        if ($user->role === 'superadmin') {
            return EmpData::find(16);
        }

        return $user->employee
            ?? EmpData::where('user_id', $user->id)->first()
            ?? (!empty($user->email) ? EmpData::where('email', $user->email)->first() : null);
    }

    /**
     * Dapatkan informasi shift/jadwal kerja hari ini untuk karyawan berdasarkan lokasi presensi.
     * - Lokasi proyek/shift -> prioritaskan jadwal Tim Shift.
     * - Lokasi kantor pusat (tanpa project_id) -> gunakan jadwal Reguler (WorkSchedule).
     */
    protected function getTodayShift($employee, $date = null, ?AttendanceSetting $officeSetting = null)
    {
        $targetDate = $date ? Carbon::parse($date) : Carbon::today();
        $isHoliday = Holiday::isHoliday($targetDate);

        $isWorkDayFallback = !$isHoliday && !in_array($targetDate->dayOfWeekIso, [6, 7]);
        if (!$employee) {
            return [
                'name'                   => 'Reguler',
                'start_time'             => '08:00',
                'end_time'               => '17:00',
                'late_tolerance_minutes' => 30,
                'late_tolerance_time'    => $isWorkDayFallback ? '08:30' : null,
                'is_work_day'            => $isWorkDayFallback,
                'label'                  => $isHoliday ? 'Libur Nasional' : (!$isWorkDayFallback ? 'Day Off (Hari Libur)' : 'Reguler • 08:00 - 17:00'),
                'schedule_mode'          => 'regular',
                'shift_type_id'          => null,
                'work_schedule_id'       => null,
            ];
        }

        // Lokasi kantor reguler (bukan lokasi proyek/shift) -> paksa ikut jadwal Reguler
        $allowTeamShift = $officeSetting === null || $officeSetting->isShiftLocation();

        // Prioritas 1: Cek apakah karyawan memiliki jadwal shift dari Tim Shift pada tanggal ini
        $teamShift = $allowTeamShift ? $employee->getTeamShiftForDate($targetDate) : null;
        if ($teamShift) {
            $teamName = $teamShift->team?->name ?? 'Tim Shift';
            if ($teamShift->is_off || !$teamShift->shiftType) {
                return [
                    'name'                   => $teamName . ' (Off)',
                    'start_time'             => '08:00',
                    'end_time'               => '17:00',
                    'late_tolerance_minutes' => 0,
                    'late_tolerance_time'    => null,
                    'is_work_day'            => false,
                    'label'                  => $teamName . ' • Day Off (Tidak Bertugas)',
                    'schedule_mode'          => 'shift',
                    'shift_type_id'          => null,
                    'work_schedule_id'       => null,
                ];
            }

            $shiftType = $teamShift->shiftType;
            $startTime = substr($shiftType->start_time, 0, 5);
            $endTime   = substr($shiftType->end_time, 0, 5);
            $tolMins   = (int) ($shiftType->late_tolerance_minutes ?? 0);
            $tolTime   = Carbon::parse($targetDate->toDateString() . ' ' . $startTime)->addMinutes($tolMins)->format('H:i');

            return [
                'name'                   => $teamName . ' • ' . $shiftType->name,
                'start_time'             => $startTime,
                'end_time'               => $endTime,
                'late_tolerance_minutes' => $tolMins,
                'late_tolerance_time'    => $tolTime,
                'is_work_day'            => true,
                'label'                  => "{$teamName} • {$shiftType->name} ({$startTime} - {$endTime})",
                'schedule_mode'          => 'shift',
                'shift_type_id'          => $shiftType->id,
                'work_schedule_id'       => null,
            ];
        }

        $schedule = $employee->getWorkScheduleForDate($targetDate);
        $dayOfWeek = $targetDate->dayOfWeekIso; // 1: Senin ... 7: Minggu
        $scheduleDay = $schedule ? $schedule->days->where('day_of_week', $dayOfWeek)->first() : null;

        $isWorkDay = ($scheduleDay ? $scheduleDay->is_work_day : !in_array($dayOfWeek, [6, 7])) && !$isHoliday;
        $startTime = $scheduleDay && $scheduleDay->start_time ? substr($scheduleDay->start_time, 0, 5) : '08:00';
        $endTime = $scheduleDay && $scheduleDay->end_time ? substr($scheduleDay->end_time, 0, 5) : '17:00';

        $lateToleranceMinutes = $schedule ? ($schedule->late_tolerance_minutes ?? 30) : 30;
        $lateToleranceTime = null;
        if ($isWorkDay) {
            if ($scheduleDay && !empty($scheduleDay->late_tolerance_time)) {
                $lateToleranceTime = substr($scheduleDay->late_tolerance_time, 0, 5);
            } else {
                $lateToleranceTime = Carbon::parse($startTime)->addMinutes($lateToleranceMinutes)->format('H:i');
            }
        }

        if ($isHoliday) {
            $shiftLabel = 'Libur Nasional';
        } elseif (!$isWorkDay) {
            $shiftLabel = 'Day Off (Hari Libur)';
        } else {
            $schedName = $schedule ? $schedule->name : 'Reguler';
            $timeRange = $startTime . ' - ' . $endTime;
            $shiftLabel = str_contains($schedName, $timeRange) ? $schedName : ($schedName . ' • ' . $timeRange);
        }

        return [
            'name'                   => $schedule ? $schedule->name : 'Reguler',
            'start_time'             => $startTime,
            'end_time'               => $endTime,
            'late_tolerance_minutes' => $lateToleranceMinutes,
            'late_tolerance_time'    => $lateToleranceTime,
            'is_work_day'            => $isWorkDay,
            'label'                  => $shiftLabel,
            'schedule_mode'          => 'regular',
            'shift_type_id'          => null,
            'work_schedule_id'       => $schedule?->id,
        ];
    }

    /**
     * Hitung jarak dua titik koordinat GPS (meter) dengan formula Haversine.
     */
    protected function calculateDistance($lat1, $lon1, $lat2, $lon2): float
    {
        $earthRadius = 6371000; // Meter
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return round($earthRadius * $c, 2);
    }

    /**
     * Tentukan lokasi presensi terbaik dari daftar lokasi yang diizinkan untuk karyawan.
     */
    protected function resolveAttendanceLocation($employee, ?float $lat, ?float $lng, $selectedSettingId = null): array
    {
        $allowedSettings = AttendanceSetting::getAllowedSettingsForEmployee($employee);
        $selected = $selectedSettingId
            ? $allowedSettings->firstWhere('id', (int) $selectedSettingId)
            : null;

        if ($lat === null || $lng === null) {
            return [
                'setting'  => $selected ?? $allowedSettings->first(),
                'distance' => null,
            ];
        }

        $candidates = $allowedSettings->map(function ($setting) use ($lat, $lng) {
            $dist = ($setting->latitude !== null && $setting->longitude !== null)
                ? $this->calculateDistance($lat, $lng, (float) $setting->latitude, (float) $setting->longitude)
                : null;

            return [
                'setting'   => $setting,
                'distance'  => $dist,
                'in_radius' => $dist !== null && $dist <= (int) $setting->radius_meters,
            ];
        });

        // 1. Prioritaskan lokasi yang dipilih user jika masuk dalam radius
        if ($selected) {
            $selectedCandidate = $candidates->first(fn($c) => $c['setting']->id === $selected->id);
            if ($selectedCandidate && $selectedCandidate['in_radius']) {
                return ['setting' => $selectedCandidate['setting'], 'distance' => $selectedCandidate['distance']];
            }
        }

        // 2. Jika tidak, cari lokasi manapun yang masuk dalam radius (proyek/shift lebih dulu, lalu Kantor Pusat)
        $inRadius = $candidates->first(fn($c) => $c['in_radius']);
        if ($inRadius) {
            return ['setting' => $inRadius['setting'], 'distance' => $inRadius['distance']];
        }

        // 3. Jika semua di luar radius, gunakan lokasi pilihan user atau yang jaraknya paling dekat
        if ($selected) {
            $selectedCandidate = $candidates->first(fn($c) => $c['setting']->id === $selected->id);
            if ($selectedCandidate) {
                return ['setting' => $selectedCandidate['setting'], 'distance' => $selectedCandidate['distance']];
            }
        }

        $closest = $candidates->filter(fn($c) => $c['distance'] !== null)->sortBy('distance')->first();
        if ($closest) {
            return ['setting' => $closest['setting'], 'distance' => $closest['distance']];
        }

        return [
            'setting'  => $allowedSettings->first(),
            'distance' => null,
        ];
    }

    /**
     * Tampilan Halaman Presensi Masuk (Check-In).
     */
    public function checkInView(Request $request)
    {
        $employee = $this->getEmployee();
        $today = Carbon::today()->toDateString();
        $allowedSettings = AttendanceSetting::getAllowedSettingsForEmployee($employee);
        $officeSetting = $allowedSettings->first();
        $shift = $this->getTodayShift($employee, null, $officeSetting);
        $locationOptions = $allowedSettings->map(function ($setting) use ($employee) {
            return array_merge($setting->toLocationOption(), [
                'schedule' => $this->getTodayShift($employee, null, $setting),
            ]);
        })->values();

        $todayAttendance = null;
        if ($employee && Schema::hasTable('attendances')) {
            $todayAttendance = Attendance::where('emp_id', $employee->id)->where('date', $today)->first();
        }

        return view('ess.attendance.check-in', compact('employee', 'shift', 'officeSetting', 'locationOptions', 'todayAttendance'));
    }

    /**
     * Tampilan Halaman Presensi Keluar (Check-Out).
     */
    public function checkOutView(Request $request)
    {
        $employee = $this->getEmployee();
        $today = Carbon::today()->toDateString();
        $allowedSettings = AttendanceSetting::getAllowedSettingsForEmployee($employee);
        $officeSetting = $allowedSettings->first();
        $shift = $this->getTodayShift($employee, null, $officeSetting);
        $locationOptions = $allowedSettings->map(function ($setting) use ($employee) {
            return array_merge($setting->toLocationOption(), [
                'schedule' => $this->getTodayShift($employee, null, $setting),
            ]);
        })->values();

        $todayAttendance = null;
        if ($employee && Schema::hasTable('attendances')) {
            $todayAttendance = Attendance::where('emp_id', $employee->id)->where('date', $today)->first();
        }

        return view('ess.attendance.check-out', compact('employee', 'shift', 'officeSetting', 'locationOptions', 'todayAttendance'));
    }

    /**
     * Simpan foto selfie presensi (dari base64 webcam/kamera HP atau upload file kamera).
     */
    protected function handleAttendancePhoto(Request $request, string $prefix, int $employeeId): ?string
    {
        $year = date('Y');
        $month = date('m');
        $folder = "attendances/{$year}/{$month}";

        // 1. Jika dikirim via file upload kamera langsung
        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            try {
                return $file->store($folder, 'is3');
            } catch (\Throwable $e) {
                return $file->store($folder, 'public');
            }
        }

        // 2. Jika dikirim via base64 data URL (Webcam / Live camera canvas)
        $photoInput = $request->input('photo');
        if (!empty($photoInput) && is_string($photoInput)) {
            if (preg_match('/^data:image\/(\w+);base64,/', $photoInput, $type)) {
                $photoData = substr($photoInput, strpos($photoInput, ',') + 1);
                $ext = strtolower($type[1]);
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                    $ext = 'jpg';
                }
            } else {
                $photoData = $photoInput;
                $ext = 'jpg';
            }

            $decoded = base64_decode($photoData);
            if ($decoded !== false && strlen($decoded) > 100) {
                $fileName = $prefix . '_' . $employeeId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $relativePath = $folder . '/' . $fileName;

                try {
                    \Illuminate\Support\Facades\Storage::disk('is3')->put($relativePath, $decoded);
                    return $relativePath;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Storage::disk('public')->put($relativePath, $decoded);
                    return $relativePath;
                }
            }
        }

        return null;
    }

    /**
     * Simpan Presensi Masuk (Check-In).
     */
    public function storeCheckIn(Request $request)
    {
        $employee = $this->getEmployee();
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Data karyawan tidak ditemukan.'], 404);
        }

        if (!Schema::hasTable('attendances')) {
            return response()->json(['success' => false, 'message' => 'Tabel presensi belum dimigrasi. Silakan jalankan php artisan migrate.'], 500);
        }

        $request->validate([
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'notes'     => 'nullable|string|max:500',
            'photo'     => 'required',
        ], [
            'photo.required' => 'Foto selfie presensi masuk wajib diambil langsung dari kamera HP.',
        ]);

        $photoPath = $this->handleAttendancePhoto($request, 'check_in', $employee->id);
        if (!$photoPath) {
            return response()->json([
                'success' => false,
                'message' => 'Foto selfie presensi masuk tidak valid. Silakan ambil foto ulang dari kamera HP.',
            ], 422);
        }

        $today = Carbon::today()->toDateString();
        $now = Carbon::now();

        $lat = $request->filled('latitude') ? (float) $request->input('latitude') : null;
        $lng = $request->filled('longitude') ? (float) $request->input('longitude') : null;

        $attendance = Attendance::firstOrNew([
            'emp_id' => $employee->id,
            'date'   => $today,
        ]);

        if ($attendance->check_in_time) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah melakukan presensi masuk hari ini pada pukul ' . substr($attendance->check_in_time, 0, 5) . '.',
            ], 422);
        }

        // Kalkulasi jarak GPS terhadap daftar lokasi yang diizinkan (Proyek/Shift + Kantor Pusat)
        $resolved = $this->resolveAttendanceLocation($employee, $lat, $lng, $request->input('attendance_setting_id'));
        $officeSetting = $resolved['setting'];
        $distance = $resolved['distance'];

        // Validasi pembatasan radius presensi jika tidak mengizinkan presensi di luar radius
        if ($officeSetting && !$officeSetting->allow_outside_radius && $distance !== null && $distance > $officeSetting->radius_meters) {
            return response()->json([
                'success' => false,
                'message' => "Posisi Anda berada di luar radius presensi ({$distance} meter dari {$officeSetting->office_name}, batas maksimal {$officeSetting->radius_meters} meter).",
            ], 422);
        }

        // Tentukan jadwal kerja berdasarkan lokasi presensi (Proyek -> Shift Tim, Kantor Pusat -> Reguler)
        $shift = $this->getTodayShift($employee, null, $officeSetting);
        $shiftStart = Carbon::parse($today . ' ' . $shift['start_time']);
        $lateLimitTime = !empty($shift['late_tolerance_time']) ? $shift['late_tolerance_time'] : '08:30';

        // Cek apakah ada toleransi / dispensasi khusus hari ini (misal hujan, banjir, kendala teknis)
        $specialTolerance = \App\Models\AttendanceTolerance::getToleranceForDate($today, $employee);
        if ($specialTolerance) {
            $lateLimitTime = substr($specialTolerance->tolerance_time, 0, 5);
        }

        $toleranceLimit = Carbon::parse($today . ' ' . $lateLimitTime);

        // Terlambat jika melewati batas jam toleransi keterlambatan (misal 08:30 atau batas toleransi khusus)
        $isLate = $now->gt($toleranceLimit);

        if (Schema::hasColumn('attendances', 'attendance_setting_id')) {
            $attendance->attendance_setting_id = $officeSetting?->id;
        }
        if (Schema::hasColumn('attendances', 'schedule_mode')) {
            $attendance->schedule_mode = $shift['schedule_mode'] ?? 'regular';
        }
        if (Schema::hasColumn('attendances', 'shift_type_id')) {
            $attendance->shift_type_id = $shift['shift_type_id'] ?? null;
        }
        if (Schema::hasColumn('attendances', 'work_schedule_id')) {
            $attendance->work_schedule_id = $shift['work_schedule_id'] ?? null;
        }

        $attendance->check_in_time = $now->toTimeString();
        $attendance->check_in_lat = $lat;
        $attendance->check_in_lng = $lng;
        $attendance->check_in_distance = $distance ?? 0;
        if (Schema::hasColumn('attendances', 'check_in_location_name')) {
            $attendance->check_in_location_name = $officeSetting?->office_name;
        }
        $attendance->check_in_status = $isLate ? 'late' : 'on_time';
        $notes = $request->input('notes');
        if ($specialTolerance && !$isLate && $now->gt($shiftStart)) {
            $dispNote = "[Dispensasi: {$specialTolerance->reason} s/d {$lateLimitTime}]";
            $notes = $notes ? "{$notes} | {$dispNote}" : $dispNote;
        }
        $attendance->check_in_notes = $notes;
        if (Schema::hasColumn('attendances', 'check_in_photo')) {
            $attendance->check_in_photo = $photoPath;
        }
        $attendance->status = $isLate ? 'late' : 'present';
        $attendance->save();

        $statusLabel = $isLate ? 'Terlambat' : 'Tepat Waktu';
        $toleranceReasonSuffix = ($specialTolerance && !$isLate) ? " - {$specialTolerance->reason}" : "";
        $toleranceNote = (!$isLate && $now->gt($shiftStart)) ? " (Dispensasi s/d {$lateLimitTime}{$toleranceReasonSuffix})" : "";

        return response()->json([
            'success'  => true,
            'message'  => "Presensi masuk berhasil dicatat pada pukul {$now->format('H:i:s')} di {$officeSetting->office_name} ({$statusLabel}){$toleranceNote}.",
            'time'     => $now->format('H:i:s'),
            'status'   => $isLate ? 'late' : 'on_time',
        ]);
    }

    /**
     * Simpan Presensi Keluar (Check-Out).
     */
    public function storeCheckOut(Request $request)
    {
        $employee = $this->getEmployee();
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Data karyawan tidak ditemukan.'], 404);
        }

        if (!Schema::hasTable('attendances')) {
            return response()->json(['success' => false, 'message' => 'Tabel presensi belum dimigrasi. Silakan jalankan php artisan migrate.'], 500);
        }

        $request->validate([
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'notes'     => 'nullable|string|max:500',
            'photo'     => 'required',
        ], [
            'photo.required' => 'Foto selfie kepulangan wajib diambil langsung dari kamera HP.',
        ]);

        $photoPath = $this->handleAttendancePhoto($request, 'check_out', $employee->id);
        if (!$photoPath) {
            return response()->json([
                'success' => false,
                'message' => 'Foto selfie kepulangan tidak valid. Silakan ambil foto ulang dari kamera HP.',
            ], 422);
        }

        $today = Carbon::today()->toDateString();
        $now = Carbon::now();

        $attendance = Attendance::where('emp_id', $employee->id)->where('date', $today)->first();
        if (!$attendance || !$attendance->check_in_time) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum melakukan presensi masuk hari ini. Silakan presensi masuk terlebih dahulu.',
            ], 422);
        }

        if ($attendance->check_out_time) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah melakukan presensi keluar hari ini pada pukul ' . substr($attendance->check_out_time, 0, 5) . '.',
            ], 422);
        }

        $lat = $request->filled('latitude') ? (float) $request->input('latitude') : null;
        $lng = $request->filled('longitude') ? (float) $request->input('longitude') : null;

        // Kalkulasi jarak GPS terhadap daftar lokasi yang diizinkan (Proyek/Shift + Kantor Pusat)
        $resolved = $this->resolveAttendanceLocation($employee, $lat, $lng, $request->input('attendance_setting_id'));
        $officeSetting = $resolved['setting'];
        $distance = $resolved['distance'];

        // Validasi pembatasan radius presensi jika tidak mengizinkan presensi di luar radius
        if ($officeSetting && !$officeSetting->allow_outside_radius && $distance !== null && $distance > $officeSetting->radius_meters) {
            return response()->json([
                'success' => false,
                'message' => "Posisi Anda berada di luar radius presensi ({$distance} meter dari {$officeSetting->office_name}, batas maksimal {$officeSetting->radius_meters} meter).",
            ], 422);
        }

        $shift = $this->getTodayShift($employee, null, $officeSetting);
        $shiftEnd = Carbon::parse($today . ' ' . $shift['end_time']);
        $isEarly = $now->lt($shiftEnd);

        $checkInDateTime = Carbon::parse($today . ' ' . $attendance->check_in_time);
        $durationMinutes = $checkInDateTime->diffInMinutes($now);

        $attendance->check_out_time = $now->toTimeString();
        $attendance->check_out_lat = $lat;
        $attendance->check_out_lng = $lng;
        $attendance->check_out_distance = $distance ?? 0;
        if (Schema::hasColumn('attendances', 'check_out_location_name')) {
            $attendance->check_out_location_name = $officeSetting?->office_name;
        }
        $attendance->check_out_status = $isEarly ? 'early_leave' : 'normal';
        $attendance->check_out_notes = $request->input('notes');
        if (Schema::hasColumn('attendances', 'check_out_photo')) {
            $attendance->check_out_photo = $photoPath;
        }
        $attendance->work_duration_minutes = $durationMinutes;
        $attendance->save();

        $hours = floor($durationMinutes / 60);
        $mins = $durationMinutes % 60;

        return response()->json([
            'success'  => true,
            'message'  => "Presensi keluar berhasil dicatat pada pukul {$now->format('H:i:s')} di {$officeSetting->office_name} (Durasi kerja: {$hours} jam {$mins} menit).",
            'time'     => $now->format('H:i:s'),
            'duration' => "{$hours} Jam {$mins} Menit",
        ]);
    }

    /**
     * Riwayat Presensi Karyawan.
     */
    public function history(Request $request)
    {
        $employee = $this->getEmployee();
        $month = $request->input('month', date('m'));
        $year = $request->input('year', date('Y'));

        $schedule = $employee ? $employee->getWorkScheduleForDate() : \App\Models\WorkSchedule::getDefault();
        $todayShift = $this->getTodayShift($employee);
        $officeSetting = AttendanceSetting::getSettingForEmployee($employee);

        $attendances = collect();
        if ($employee && Schema::hasTable('attendances')) {
            $attendances = Attendance::where('emp_id', $employee->id)
                ->whereMonth('date', $month)
                ->whereYear('date', $year)
                ->orderBy('date', 'desc')
                ->paginate(31);
        }

        return view('ess.attendance.history', compact('employee', 'attendances', 'month', 'year', 'schedule', 'todayShift', 'officeSetting'));
    }
}

