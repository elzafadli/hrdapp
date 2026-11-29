<?php

namespace App\Console\Commands;

use App\Models\DocumentApproval;
use App\Models\EmpData;
use App\Models\EssNotificationLog;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Services\KirimiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SendPendingApprovalRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ess:send-pending-approval-reminders
                            {--hours=0 : Hanya ingatkan dokumen yang menunggu minimal X jam sejak diajukan}
                            {--cooldown=12 : Jeda waktu minimal (jam) sebelum pengingat dikirim kembali ke penerima yang sama}
                            {--mode=digest : Format pengiriman pesan ("digest" = rekap per approver, "individual" = per dokumen)}
                            {--force : Abaikan cooldown dan paksa pengiriman notifikasi}
                            {--dry-run : Simulasi pengiriman tanpa mengirim pesan WhatsApp sebenarnya}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kirim notifikasi pengingat WhatsApp kepada approver untuk dokumen ESS yang masih menunggu persetujuan';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $hours = (int) $this->option('hours');
        $cooldown = (int) $this->option('cooldown');
        $mode = strtolower((string) $this->option('mode')) === 'individual' ? 'individual' : 'digest';
        $force = (bool) $this->option('force');
        $isDryRun = (bool) $this->option('dry-run');

        $this->info("=== Cronjob Pengingat Notifikasi Approval Pending (WhatsApp) ===");
        if ($isDryRun) {
            $this->warn("MODE DRY-RUN: Pesan hanya ditampilkan di layar dan TIDAK dikirimkan ke WhatsApp.");
        }
        $this->line("Mode Pengiriman : " . strtoupper($mode));
        $this->line("Cooldown        : {$cooldown} jam " . ($force ? '(DIABAIKAN via --force)' : ''));
        if ($hours > 0) {
            $this->line("Filter Umur Dok : Minimal {$hours} jam");
        }
        $this->newLine();

        // 1. Ambil seluruh tahapan approval yang saat ini actionable & pending
        $query = DocumentApproval::actionablePending()
            ->with([
                'approvable.employee.jabatan',
                'approvable.employee.user',
                'approvable.user',
                'approverEmployee.user',
                'approverEmployee.jabatan',
                'jabatan',
            ]);

        if ($hours > 0) {
            $query->where('document_approvals.created_at', '<=', now()->subHours($hours));
        }

        $pendingApprovals = $query->orderBy('document_approvals.created_at', 'asc')->get();

        if ($pendingApprovals->isEmpty()) {
            $this->info("✅ Tidak ada dokumen approval pending yang membutuhkan pengingat saat ini.");
            return Command::SUCCESS;
        }

        $this->info("Ditemukan {$pendingApprovals->count()} tahapan approval aktif yang masih berstatus 'pending'.");
        $this->newLine();

        // 2. Petakan permohonan ke masing-masing approver
        $approverBuckets = [];
        $unreachableApprovers = [];

        foreach ($pendingApprovals as $approval) {
            $approvable = $approval->approvable;
            if (!$approvable) {
                continue;
            }

            if ($approvable instanceof LeaveRequest) {
                $approvable->loadMissing(['specialLeaveType', 'permitType']);
            }

            $docInfo = $this->extractDocumentInfo($approvable, $approval);

            // Dapatkan daftar penerima berwenang untuk tahapan approval ini
            $recipients = $this->resolveApproverEmployees($approval, $approvable);

            if ($recipients->isEmpty()) {
                $targetRole = $approval->jabatan_name;
                $unreachableApprovers[] = [
                    'doc'    => $docInfo['number'],
                    'reason' => "Tidak ada karyawan dengan jabatan '{$targetRole}' yang terdaftar.",
                ];
                continue;
            }

            foreach ($recipients as $emp) {
                $rawPhone = $emp->phone ?? $emp->user?->phone ?? null;
                $formattedPhone = KirimiService::formatPhoneNumber($rawPhone);

                if (!$formattedPhone) {
                    $unreachableApprovers[] = [
                        'doc'    => $docInfo['number'],
                        'reason' => "Approver {$emp->name} ({$emp->jabatan?->jabatan}) tidak memiliki no WhatsApp.",
                    ];
                    continue;
                }

                if (!isset($approverBuckets[$formattedPhone])) {
                    $approverBuckets[$formattedPhone] = [
                        'employee'  => $emp,
                        'phone'     => $formattedPhone,
                        'approvals' => [],
                    ];
                }

                $approverBuckets[$formattedPhone]['approvals'][] = [
                    'approval' => $approval,
                    'doc'      => $docInfo,
                ];
            }
        }

        if (empty($approverBuckets)) {
            $this->warn("⚠️ Tidak ada nomor WhatsApp valid dari approver yang dapat dihubungi.");
            if (!empty($unreachableApprovers)) {
                $this->table(['No. Dokumen', 'Catatan Kendala'], array_slice($unreachableApprovers, 0, 10));
            }
            return Command::SUCCESS;
        }

        $this->line("Jumlah Approver yang memiliki tanggungan persetujuan: " . count($approverBuckets));
        $this->newLine();

        // 3. Proses pengiriman per approver
        $stats = [
            'sent'    => 0,
            'skipped' => 0,
            'failed'  => 0,
        ];

        foreach ($approverBuckets as $phone => $bucket) {
            $employee = $bucket['employee'];
            $items = $bucket['approvals'];
            $itemsCount = count($items);

            $this->line("────────────────────────────────────────────────────────────");
            $this->line("👤 Approver : <comment>{$employee->name}</comment> ({$employee->jabatan?->jabatan})");
            $this->line("📱 WhatsApp : <info>{$phone}</info>");
            $this->line("📋 Dokumen  : {$itemsCount} pengajuan pending");

            // Cek Cooldown jika tidak di-force
            if (!$force && !$isDryRun && Schema::hasTable('ess_notification_logs')) {
                $recentLog = EssNotificationLog::where('receiver_phone', $phone)
                    ->where('event', 'reminder')
                    ->where('status', 'success')
                    ->where('created_at', '>=', now()->subHours($cooldown))
                    ->latest()
                    ->first();

                if ($recentLog) {
                    $sentAgo = Carbon::parse($recentLog->created_at)->diffForHumans();
                    $this->warn("⏩ DILEWATI: Pengingat sudah pernah dikirim {$sentAgo} (cooldown: {$cooldown} jam).");
                    $stats['skipped']++;
                    continue;
                }
            }

            if ($mode === 'individual') {
                // Mode individual: Kirim 1 pesan untuk setiap dokumen
                foreach ($items as $idx => $item) {
                    $message = $this->buildIndividualMessage($employee, $item['doc'], $item['approval']);
                    $this->dispatchOrSimulate($isDryRun, $phone, $employee, $message, [$item], $stats);
                }
            } else {
                // Mode digest (rekap): Kirim 1 pesan rangkuman ke approver
                $message = $this->buildDigestMessage($employee, $items);
                $this->dispatchOrSimulate($isDryRun, $phone, $employee, $message, $items, $stats);
            }
        }

        $this->newLine();
        $this->info("=== Ringkasan Hasil Cronjob Pengingat ===");
        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total Dokumen Pending Diperiksa', $pendingApprovals->count()],
                ['Total Approver Ditemukan', count($approverBuckets)],
                ['Pesan Berhasil Terkirim' . ($isDryRun ? ' (Simulasi)' : ''), $stats['sent']],
                ['Dilewati karena Cooldown', $stats['skipped']],
                ['Gagal Terkirim', $stats['failed']],
            ]
        );

        if (!empty($unreachableApprovers)) {
            $this->newLine();
            $this->warn("Catatan Dokumen Tanpa No WhatsApp Approver Valid (" . count($unreachableApprovers) . " item):");
            $this->table(['No. Dokumen', 'Penyebab'], array_slice($unreachableApprovers, 0, 5));
        }

        return Command::SUCCESS;
    }

    /**
     * Dapatkan daftar karyawan approver untuk tahapan approval tertentu.
     */
    protected function resolveApproverEmployees(DocumentApproval $approval, $approvable): \Illuminate\Support\Collection
    {
        if ($approval->approver_emp_id) {
            $emp = $approval->approverEmployee ?? EmpData::with(['user', 'jabatan'])->find($approval->approver_emp_id);
            return $emp ? collect([$emp]) : collect();
        }

        return EmpData::with(['user', 'jabatan'])
            ->where('jabatan_id', $approval->jabatan_id)
            ->where('id', '!=', $approvable->emp_id ?? 0)
            ->get();
    }

    /**
     * Ekstrak ringkasan informasi dokumen untuk isi pesan notifikasi.
     */
    protected function extractDocumentInfo($approvable, DocumentApproval $approval): array
    {
        $applicantName = $approvable->employee?->name ?? $approvable->user?->name ?? 'Karyawan';
        $applicantJabatan = $approvable->employee?->jabatan?->jabatan ?? 'Staf';
        $number = $approvable->request_number ?? ('#' . $approvable->id);
        $createdAt = $approvable->created_at ? Carbon::parse($approvable->created_at) : now();
        $waitingTime = $createdAt->diffForHumans();

        if ($approvable instanceof LeaveRequest) {
            $typeLabel = match ($approvable->leave_type) {
                'annual'  => 'Cuti Tahunan',
                'special' => 'Cuti Khusus (' . ($approvable->specialLeaveType?->name ?? 'Khusus') . ')',
                'permit'  => 'Izin (' . ($approvable->permitType?->name ?? 'Izin Kerja') . ')',
                'sick'    => 'Izin Sakit',
                default   => 'Permohonan Cuti/Izin',
            };

            $startDate = $approvable->full_day_start_date?->format('d/m/Y')
                ?? $approvable->half_day_start_date?->format('d/m/Y')
                ?? '-';
            $endDate = $approvable->full_day_end_date?->format('d/m/Y')
                ?? $approvable->half_day_end_date?->format('d/m/Y')
                ?? $startDate;

            $dateRange = ($startDate === $endDate) ? $startDate : "{$startDate} s/d {$endDate}";
            $duration = ($approvable->total_days ?? 1) . ' Hari Kerja';
            $reason = $approvable->reason ?? '-';

            $path = match ($approvable->leave_type) {
                'special' => "/special-leave/{$approvable->id}",
                'permit'  => "/permit/{$approvable->id}",
                'sick'    => "/sick/{$approvable->id}",
                default   => "/leave/{$approvable->id}",
            };
            $link = "https://hrd.fincontrol.my.id" . $path;

        } elseif ($approvable instanceof OvertimeRequest) {
            $typeLabel = 'Lembur Kerja';
            $date = $approvable->date?->format('d/m/Y') ?? '-';
            $startTime = substr((string) $approvable->start_time, 0, 5);
            $endTime = substr((string) $approvable->end_time, 0, 5);
            $dateRange = "{$date} ({$startTime} - {$endTime})";
            $duration = ($approvable->total_hours ?? 0) . ' Jam';
            $reason = $approvable->reason ?? $approvable->task_description ?? '-';
            $link = "https://hrd.fincontrol.my.id/overtime/{$approvable->id}";

        } else {
            $typeLabel = 'Permohonan ESS';
            $dateRange = '-';
            $duration = '-';
            $reason = '-';
            $link = 'https://hrd.fincontrol.my.id';
        }

        return [
            'type_label'        => $typeLabel,
            'number'            => $number,
            'applicant_name'    => $applicantName,
            'applicant_jabatan' => $applicantJabatan,
            'date_range'        => $dateRange,
            'duration'          => $duration,
            'reason'            => $reason,
            'link'              => $link,
            'waiting_time'      => $waitingTime,
            'level'             => $approval->level ?? 1,
            'approver_jabatan'  => $approval->jabatan_name ?? 'Atasan',
        ];
    }

    /**
     * Bangun pesan WhatsApp mode digest (rekap ringkas anti-spam).
     */
    protected function buildDigestMessage(EmpData $employee, array $items): string
    {
        $inboxLink = "https://hrd.fincontrol.my.id/approval-inbox";
        $count = count($items);

        // Jika hanya 1 permohonan, kirim pesan rincian lengkap
        if ($count === 1) {
            $doc = $items[0]['doc'];
            $approval = $items[0]['approval'];
            return $this->buildIndividualMessage($employee, $doc, $approval);
        }

        // Hitung pengelompokan berdasarkan jenis pengajuan
        $typeCounts = [];
        foreach ($items as $item) {
            $t = $item['doc']['type_label'] ?? 'Permohonan';
            $typeCounts[$t] = ($typeCounts[$t] ?? 0) + 1;
        }

        $lines = [];
        $lines[] = "⏰ *HRD NOTIFIKASI - PENGINGAT PERSETUJUAN*";
        $lines[] = "";
        $lines[] = "Halo Bapak/Ibu *{$employee->name}*,";
        $lines[] = "Anda memiliki *{$count} permohonan* yang masih menunggu persetujuan Anda di ESS HRD:\n";

        // Tampilkan ringkasan kategori jika jenis pengajuan beragam atau jumlah > 3
        if ($count > 3 && count($typeCounts) > 1) {
            $lines[] = "📊 *Ringkasan Kategori:*";
            foreach ($typeCounts as $typeName => $tCount) {
                $lines[] = "• {$typeName}: {$tCount} pengajuan";
            }
            $lines[] = "";
        }

        // Tampilkan daftar singkat (maksimal 5 item agar tidak menjadi spam/wall of text)
        $maxPreview = 5;
        $previewItems = array_slice($items, 0, $maxPreview);

        $lines[] = "📋 *Daftar Pengajuan" . ($count > $maxPreview ? " (5 Teratas)" : "") . ":*";
        foreach ($previewItems as $idx => $item) {
            $no = $idx + 1;
            $d = $item['doc'];
            $lines[] = "{$no}. {$d['applicant_name']} - {$d['type_label']} ({$d['number']})";
        }

        if ($count > $maxPreview) {
            $remaining = $count - $maxPreview;
            $lines[] = "... dan *{$remaining} pengajuan lainnya*.";
        }

        $lines[] = "";
        $lines[] = "Silakan buka tautan inbox berikut untuk memeriksa dan memproses seluruh pengajuan:";
        $lines[] = "👉 {$inboxLink}";
        $lines[] = "";
        $lines[] = "Terima kasih atas kerja samanya. 🙏";

        return implode("\n", $lines);
    }

    /**
     * Bangun pesan WhatsApp individual (per dokumen).
     */
    protected function buildIndividualMessage(EmpData $employee, array $doc, DocumentApproval $approval): string
    {
        $inboxLink = "https://hrd.fincontrol.my.id/approval-inbox";
        $levelText = "Level " . ($doc['level'] ?? 1) . " (" . ($doc['approver_jabatan'] ?? 'Atasan') . ")";

        return "⏰ *HRD NOTIFIKASI - PENGINGAT (REMINDER) PERSETUJUAN*\n\n"
            . "Halo Bapak/Ibu *{$employee->name}*,\n"
            . "Mohon kesediaannya untuk meninjau permohonan berikut yang masih menunggu persetujuan Anda:\n\n"
            . "📋 *Jenis:* {$doc['type_label']}\n"
            . "📄 *No. Pengajuan:* {$doc['number']}\n"
            . "👤 *Pemohon:* {$doc['applicant_name']} ({$doc['applicant_jabatan']})\n"
            . "📅 *Waktu/Tanggal:* {$doc['date_range']}\n"
            . "⏳ *Durasi:* {$doc['duration']}\n"
            . "📝 *Keperluan:* {$doc['reason']}\n"
            . "⚡ *Tahap Approval:* {$levelText}\n"
            . "⏳ *Menunggu Sejak:* {$doc['waiting_time']}\n\n"
            . "Silakan klik tautan berikut untuk membuka inbox persetujuan dan memproses pengajuan:\n\n"
            . "👉 {$inboxLink}\n\n"
            . "Terima kasih atas kerja samanya. 🙏";
    }

    /**
     * Kirimkan pesan atau cetak simulasi saat dry-run, lalu catat log.
     */
    protected function dispatchOrSimulate(bool $isDryRun, string $phone, EmpData $employee, string $message, array $items, array &$stats): void
    {
        if ($isDryRun) {
            $this->info("[SIMULASI PENGIRIMAN WA] Ke: {$employee->name} ({$phone})");
            $this->line(str_repeat('-', 45));
            $this->comment($message);
            $this->line(str_repeat('-', 45));
            $stats['sent']++;
            return;
        }

        // Kirim WhatsApp riil melalui KirimiService
        $result = KirimiService::sendTextMessage($phone, $message);

        if ($result['success']) {
            $this->info("✅ Notifikasi WhatsApp berhasil dikirim ke {$employee->name} ({$phone}).");
            $stats['sent']++;
        } else {
            $errMsg = $result['error'] ?? 'Gagal menghubungi gateway Kirimi.';
            $this->error("❌ Gagal mengirim notifikasi ke {$employee->name} ({$phone}): {$errMsg}");
            $stats['failed']++;
        }

        // Simpan log ke tabel ess_notification_logs
        if (Schema::hasTable('ess_notification_logs')) {
            foreach ($items as $item) {
                try {
                    $approval = $item['approval'];
                    $approvable = $approval->approvable;

                    EssNotificationLog::create([
                        'approvable_type'  => get_class($approvable),
                        'approvable_id'    => $approvable->id,
                        'event'            => 'reminder',
                        'receiver_name'    => $employee->name,
                        'receiver_phone'   => $phone,
                        'message'          => $message,
                        'status'           => $result['success'] ? 'success' : 'failed',
                        'response_payload' => json_encode([
                            'mode'         => count($items) > 1 ? 'digest' : 'individual',
                            'total_items'  => count($items),
                            'api_response' => $result['response'] ?? $result['error'] ?? null,
                        ]),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning("[SendPendingApprovalReminders] Gagal menyimpan log ESS: " . $e->getMessage());
                }
            }
        }
    }
}
