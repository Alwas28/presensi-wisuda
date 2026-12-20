<?php

namespace App\Services;

use App\Enums\PresenceStatus;
use App\Models\AttendanceMovement;
use App\Models\Event;
use App\Models\Guest;
use App\Models\ScanLog;
use App\Models\ServiceClaim;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AttendanceReportExporter
{
    public function __construct(private EventStatistics $statistics) {}

    public function build(Event $event): Spreadsheet
    {
        $event->load(['fields', 'eventType']);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setTitle('Laporan Kehadiran '.$event->name);

        $this->summarySheet($spreadsheet->getActiveSheet(), $event);
        $this->invitationSheet($spreadsheet->createSheet(), $event);
        $this->presentSheet($spreadsheet->createSheet(), $event);
        $this->absentSheet($spreadsheet->createSheet(), $event);
        $this->consumptionSheet($spreadsheet->createSheet(), $event);
        $this->scanHistorySheet($spreadsheet->createSheet(), $event);
        $this->categorySheet($spreadsheet->createSheet(), $event);
        $this->officerSheet($spreadsheet->createSheet(), $event);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function summarySheet(Worksheet $sheet, Event $event): void
    {
        $summary = $this->statistics->summary($event);

        $this->fill($sheet, 'Ringkasan', ['Indikator', 'Nilai'], [
            ['Event', $event->name],
            ['Jenis', $event->eventType->name],
            ['Lokasi', $event->venue],
            ['Waktu', $event->starts_at->format('d/m/Y H:i').' - '.$event->ends_at->format('d/m/Y H:i')],
            ['Total undangan (QR)', $summary['invitations']],
            ['Total kuota orang', $summary['quota']],
            ['Hadir (orang)', $summary['present']],
            ['Belum hadir (orang)', $summary['absent']],
            ['Persentase kehadiran', $summary['percentage'].'%'],
            ['Sedang di dalam', $summary['inside']],
            ['Sedang izin keluar', $summary['outside']],
            ['Konsumsi diambil (paket)', $summary['consumption_taken']],
            ['Jatah konsumsi (paket)', $summary['consumption_quota']],
            ['Pengambilan konsumsi ganda', $summary['consumption_duplicates']],
            ['Scan berhasil', $summary['scans_success']],
            ['Scan gagal', $summary['scans_failed']],
            ['Dicetak pada', now()->format('d/m/Y H:i')],
        ]);
    }

    private function invitationSheet(Worksheet $sheet, Event $event): void
    {
        $guests = Guest::query()
            ->where('event_id', $event->id)
            ->with(['category', 'invitation.attendees', 'fieldValues'])
            ->orderBy('name')
            ->get();

        $headers = ['Kode', 'Nama', 'Kategori', 'Telepon', 'Email', ...$event->fields->pluck('label')->all(), 'Kuota', 'Hadir', 'Status undangan', 'Anggota'];

        $rows = $guests->map(function (Guest $guest) use ($event): array {
            $values = $guest->fieldValueMap();
            $attendees = $guest->invitation?->attendees ?? collect();

            return [
                $guest->invitation?->code,
                $guest->name,
                $guest->category?->name,
                $guest->phone,
                $guest->email,
                ...$event->fields->map(fn ($field) => $values[$field->id] ?? null)->all(),
                $attendees->count(),
                $attendees->whereNotNull('first_checked_in_at')->count(),
                $guest->invitation?->status->label(),
                $attendees->map(fn ($attendee): string => $attendee->name.' ['.$attendee->presence_status->label().']')->implode('; '),
            ];
        })->all();

        $this->fill($sheet, 'Daftar Undangan', $headers, $rows);
    }

    private function presentSheet(Worksheet $sheet, Event $event): void
    {
        $movements = AttendanceMovement::query()
            ->where('event_id', $event->id)
            ->with(['attendee', 'invitation.guest.category', 'gate', 'officer'])
            ->orderBy('occurred_at')
            ->get();

        $rows = $movements->map(fn (AttendanceMovement $movement): array => [
            $movement->occurred_at->format('d/m/Y H:i:s'),
            $movement->direction->label().($movement->is_duplicate ? ' (ganda)' : ''),
            $movement->attendee?->name,
            $movement->attendee?->relationship,
            $movement->invitation?->guest?->name,
            $movement->invitation?->code,
            $movement->invitation?->guest?->category?->name,
            $movement->gate?->name,
            $movement->officer?->name,
        ])->all();

        $this->fill($sheet, 'Hadir & Pergerakan', ['Waktu', 'Arah', 'Nama', 'Hubungan', 'Undangan', 'Kode', 'Kategori', 'Gate', 'Petugas'], $rows);
    }

    private function absentSheet(Worksheet $sheet, Event $event): void
    {
        $guests = Guest::query()
            ->where('event_id', $event->id)
            ->with(['category', 'invitation.attendees'])
            ->orderBy('name')
            ->get();

        $rows = [];

        foreach ($guests as $guest) {
            foreach ($guest->invitation?->attendees ?? [] as $attendee) {
                if ($attendee->presence_status !== PresenceStatus::NotArrived) {
                    continue;
                }

                $rows[] = [$attendee->name, $attendee->relationship, $guest->name, $guest->invitation->code, $guest->category?->name, $guest->phone];
            }
        }

        $this->fill($sheet, 'Belum Hadir', ['Nama', 'Hubungan', 'Undangan', 'Kode', 'Kategori', 'Telepon'], $rows);
    }

    private function consumptionSheet(Worksheet $sheet, Event $event): void
    {
        $rows = $event->serviceClaims()
            ->with(['attendee', 'invitation.guest.category', 'officer'])
            ->orderBy('claimed_at')
            ->get()
            ->map(fn (ServiceClaim $claim): array => [
                $claim->claimed_at->format('d/m/Y H:i:s'),
                $claim->attendee?->name,
                $claim->invitation?->guest?->name,
                $claim->invitation?->code,
                $claim->invitation?->guest?->category?->name,
                $claim->is_duplicate ? 'Ganda / melebihi jatah' : 'Diambil',
                $claim->officer?->name,
            ])->all();

        $this->fill($sheet, 'Konsumsi', ['Waktu', 'Nama', 'Undangan', 'Kode', 'Kategori', 'Status', 'Petugas'], $rows);
    }

    private function scanHistorySheet(Worksheet $sheet, Event $event): void
    {
        $logs = ScanLog::query()
            ->where('event_id', $event->id)
            ->with(['gate', 'user', 'invitation.guest'])
            ->orderBy('created_at')
            ->get();

        $rows = $logs->map(fn (ScanLog $log): array => [
            $log->happenedAt()->format('d/m/Y H:i:s'),
            $log->modeLabel(),
            $log->result->label(),
            $log->message,
            $log->invitation?->guest?->name,
            $log->attendee_count,
            $log->gate?->name,
            $log->user?->name,
        ])->all();

        $this->fill($sheet, 'Riwayat Scan', ['Waktu', 'Mode', 'Hasil', 'Keterangan', 'Undangan', 'Jumlah orang', 'Gate', 'Petugas'], $rows);
    }

    private function categorySheet(Worksheet $sheet, Event $event): void
    {
        $rows = array_map(fn (array $row): array => [$row['name'], $row['quota'], $row['present'], $row['percentage'].'%'], $this->statistics->byCategory($event));

        $this->fill($sheet, 'Rekap Kategori', ['Kategori', 'Total orang', 'Hadir', 'Persentase'], $rows);
    }

    private function officerSheet(Worksheet $sheet, Event $event): void
    {
        $rows = array_map(fn (array $row): array => [$row['name'], $row['success'], $row['failed'], $row['people'], $row['packages'], $row['first_at'], $row['last_at']], $this->statistics->byOfficer($event));

        $this->fill($sheet, 'Rekap Petugas', ['Petugas', 'Scan sukses', 'Scan gagal', 'Orang dicatat', 'Paket konsumsi', 'Aktivitas pertama', 'Aktivitas terakhir'], $rows);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function fill(Worksheet $sheet, string $title, array $headers, array $rows): void
    {
        $sheet->setTitle(mb_substr($title, 0, 31));
        $sheet->fromArray($headers, null, 'A1');

        if ($rows !== []) {
            $sheet->fromArray($rows, null, 'A2', true);
        }

        $lastColumn = $sheet->getHighestColumn();
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType('solid')->getStartColor()->setRGB('DBEAFE');
        $sheet->freezePane('A2');

        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
        }
    }
}
