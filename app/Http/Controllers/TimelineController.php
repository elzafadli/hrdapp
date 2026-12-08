<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\LeaveRequestDate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class TimelineController extends Controller
{
    /**
     * Tampilan utama timeline pengajuan pribadi karyawan.
     * Menampilkan cuti/izin/sakit milik user yang login beserta status approval-nya.
     * Lembur dikecualikan sesuai instruksi.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        if ($user) {
            $user->loadMissing(['employee.jabatan', 'employee.company', 'employee.project.company']);
        }
        $employee = $user?->employee;
        $defaultCompany = $employee?->effective_company ?? Company::first();

        // Filter tab: 'all', 'leave' (cuti), 'permit' (izin), 'sick' (sakit)
        $filterTab = $request->input('tab', 'all');

        // Rentang waktu timeline: 45 hari ke belakang hingga 7 hari ke depan
        $today = Carbon::today();
        $startDate = $today->copy()->subDays(45);
        $endDate = $today->copy()->addDays(7);

        // 1. Ambil pengajuan Cuti, Cuti Khusus, Izin, Sakit milik user sendiri (semua status kecuali cancelled)
        // Lembur (OvertimeRequest) TIDAK dimasukkan
        $leavePosts = collect();
        if (Schema::hasTable('leave_request_dates') && Schema::hasTable('leave_requests')) {
            $leaveDates = LeaveRequestDate::with([
                'leaveRequest.employee.jabatan',
                'leaveRequest.employee.company',
                'leaveRequest.employee.project.company',
                'leaveRequest.specialLeaveType',
                'leaveRequest.permitType',
            ])
            ->whereHas('leaveRequest', function ($q) use ($filterTab, $employee) {
                if ($employee) {
                    $q->where('emp_id', $employee->id);
                } else {
                    $q->whereRaw('1 = 0');
                }
                $q->where('status', '!=', 'cancelled');
                if ($filterTab === 'leave' || $filterTab === 'annual') {
                    $q->whereIn('leave_type', ['annual', 'special']);
                } elseif ($filterTab === 'permit') {
                    $q->where('leave_type', 'permit');
                } elseif ($filterTab === 'sick') {
                    $q->where('leave_type', 'sick');
                } else {
                    $q->whereIn('leave_type', ['annual', 'special', 'permit', 'sick']);
                }
            })
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->orderByDesc('date')
            ->get();

            // Grouping berdasarkan tanggal
            $groupedLeaves = $leaveDates->groupBy(function ($item) {
                return Carbon::parse($item->date)->format('Y-m-d');
            });

            foreach ($groupedLeaves as $dateKey => $items) {
                $dateObj = Carbon::parse($dateKey);

                // Group by leave_request_id agar tiap pengajuan tampil dengan status approval masing-masing
                $reqGroups = $items->groupBy('leave_request_id');
                $employeesList = [];

                foreach ($reqGroups as $reqId => $reqItems) {
                    $firstItem = $reqItems->first();
                    $leaveReq = $firstItem->leaveRequest;
                    $emp = $leaveReq?->employee;
                    if (!$emp || !$leaveReq) {
                        continue;
                    }

                    $badges = [];

                    if ($leaveReq->leave_type === 'annual') {
                        $badges[] = [
                            'type' => 'annual',
                            'label' => 'Cuti Tahunan',
                            'dot_class' => 'bg-rose-500',
                            'badge_class' => 'bg-rose-50 text-rose-700 border-rose-100',
                        ];
                    } elseif ($leaveReq->leave_type === 'special') {
                        $badges[] = [
                            'type' => 'special',
                            'label' => 'Cuti Khusus',
                            'dot_class' => 'bg-blue-500',
                            'badge_class' => 'bg-blue-50 text-blue-700 border-blue-100',
                        ];
                        if ($leaveReq->specialLeaveType) {
                            $badges[] = [
                                'type' => 'special_sub',
                                'label' => $leaveReq->specialLeaveType->name,
                                'dot_class' => 'bg-sky-500',
                                'badge_class' => 'bg-sky-50 text-sky-700 border-sky-100',
                            ];
                        }
                    } elseif ($leaveReq->leave_type === 'permit') {
                        $badges[] = [
                            'type' => 'permit',
                            'label' => 'Izin',
                            'dot_class' => 'bg-amber-500',
                            'badge_class' => 'bg-amber-50 text-amber-700 border-amber-100',
                        ];
                        if ($leaveReq->permitType) {
                            $badges[] = [
                                'type' => 'permit_sub',
                                'label' => $leaveReq->permitType->name,
                                'dot_class' => 'bg-amber-600',
                                'badge_class' => 'bg-amber-50 text-amber-800 border-amber-200',
                            ];
                        }
                    } elseif ($leaveReq->leave_type === 'sick') {
                        $badges[] = [
                            'type' => 'sick',
                            'label' => 'Sakit',
                            'dot_class' => 'bg-purple-500',
                            'badge_class' => 'bg-purple-50 text-purple-700 border-purple-100',
                        ];
                    }

                    $statusBadge = match ($leaveReq->status) {
                        'approved', 'completed' => [
                            'label' => 'Disetujui',
                            'badge_class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'icon' => 'fa-circle-check',
                        ],
                        'pending' => [
                            'label' => 'Menunggu Persetujuan',
                            'badge_class' => 'bg-amber-50 text-amber-700 border-amber-200',
                            'icon' => 'fa-clock',
                        ],
                        'rejected' => [
                            'label' => 'Ditolak',
                            'badge_class' => 'bg-rose-50 text-rose-700 border-rose-200',
                            'icon' => 'fa-circle-xmark',
                        ],
                        default => [
                            'label' => ucfirst($leaveReq->status),
                            'badge_class' => 'bg-gray-50 text-gray-700 border-gray-200',
                            'icon' => 'fa-circle',
                        ],
                    };

                    $employeesList[] = [
                        'employee' => $emp,
                        'name' => $emp->name,
                        'initials' => $this->getInitials($emp->name),
                        'avatar_color' => $this->getAvatarColorClass($emp->name),
                        'photo' => $emp->photo_url ?? null,
                        'jabatan' => $emp->jabatan?->jabatan ?? 'Karyawan',
                        'company' => $emp->effective_company ?? $defaultCompany,
                        'badges' => $badges,
                        'status_badge' => $statusBadge,
                    ];
                }

                if (!empty($employeesList)) {
                    $postCompany = $employeesList[0]['company'] ?? $defaultCompany;
                    $leavePosts->push([
                        'type' => 'leave',
                        'date' => $dateObj,
                        'date_key' => $dateKey,
                        'is_today' => $dateObj->isToday(),
                        'relative_time' => $this->formatRelativeTime($dateObj),
                        'company' => $postCompany,
                        'employees' => $employeesList,
                        'count' => count($employeesList),
                    ]);
                }
            }
        }

        $feed = $leavePosts->values();

        // Hitung statistik ringkas untuk header / widget
        $todayLeaveCount = $leavePosts->where('is_today', true)->sum('count');

        return view('timeline.index', compact(
            'feed',
            'filterTab',
            'defaultCompany',
            'employee',
            'todayLeaveCount'
        ));
    }

    /**
     * Hitung teks waktu relatif yang elegan (e.g. Hari ini, sehari yang lalu, 2 hari yang lalu).
     */
    protected function formatRelativeTime(Carbon $date): string
    {
        $today = Carbon::today();
        if ($date->isToday()) {
            return 'Hari ini';
        }
        if ($date->isYesterday()) {
            return 'sehari yang lalu';
        }
        $diff = $today->diffInDays($date->startOfDay(), false);
        if ($diff < 0) {
            $absDays = abs($diff);
            return "{$absDays} hari yang lalu";
        }
        if ($diff === 1) {
            return 'Besok';
        }
        return "Dalam {$diff} hari";
    }

    /**
     * Ambil 2 huruf inisial dari nama karyawan.
     */
    protected function getInitials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name));
        if (count($words) >= 2) {
            return strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
        }
        return strtoupper(substr($name, 0, 2));
    }

    /**
     * Berikan warna avatar lembut yang serasi berdasarkan nama karyawan.
     */
    protected function getAvatarColorClass(string $name): string
    {
        $colors = [
            'bg-emerald-100 text-emerald-700 border-emerald-200',
            'bg-blue-100 text-blue-700 border-blue-200',
            'bg-violet-100 text-violet-700 border-violet-200',
            'bg-amber-100 text-amber-700 border-amber-200',
            'bg-rose-100 text-rose-700 border-rose-200',
            'bg-teal-100 text-teal-700 border-teal-200',
            'bg-sky-100 text-sky-700 border-sky-200',
        ];
        $idx = abs(crc32($name)) % count($colors);
        return $colors[$idx];
    }
}
