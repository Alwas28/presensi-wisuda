<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\AttendanceReportExporter;
use App\Services\AuditLogger;
use App\Services\GuestImporter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SpreadsheetController extends Controller
{
    public function guestTemplate(Event $event, GuestImporter $importer): StreamedResponse
    {
        Gate::authorize('manage-event', $event);

        return $this->download($importer->template($event), 'template-impor-tamu-'.$event->slug.'.xlsx');
    }

    public function attendanceReport(Event $event, AttendanceReportExporter $exporter): StreamedResponse
    {
        Gate::authorize('manage-event', $event);

        AuditLogger::log('report.exported', "Laporan kehadiran {$event->name} diekspor", $event);

        return $this->download($exporter->build($event), 'laporan-kehadiran-'.$event->slug.'-'.now()->format('Ymd-His').'.xlsx');
    }

    private function download(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, Str::ascii($filename), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
