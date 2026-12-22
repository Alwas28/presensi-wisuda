<?php

namespace App\Services;

use App\Enums\ScanResult;
use App\Models\AttendanceMovement;
use App\Models\Invitation;
use App\Models\InvitationAttendee;
use App\Models\ScanLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Undoes a scan an officer made by mistake. Only scans already on the server can be undone,
 * which for phones means scans that have been synchronised.
 */
class ScanReverter
{
    public function __construct(private AttendanceRebuilder $rebuilder) {}

    public function revert(ScanLog $log, User $admin, string $reason): void
    {
        if (! $log->canBeReverted()) {
            throw new InvalidArgumentException('Hanya scan berhasil yang belum dibatalkan yang dapat dibatalkan.');
        }

        DB::transaction(function () use ($log, $admin, $reason): void {
            $invitation = Invitation::query()->whereKey($log->invitation_id)->lockForUpdate()->first();
            $log = ScanLog::query()->whereKey($log->id)->lockForUpdate()->firstOrFail();

            if (! $log->canBeReverted()) {
                throw new InvalidArgumentException('Scan ini sudah dibatalkan.');
            }

            $attendeeIds = AttendanceMovement::query()->where('scan_log_id', $log->id)->pluck('invitation_attendee_id');
            $removedClaims = $log->event->serviceClaims()->where('scan_log_id', $log->id)->delete();
            AttendanceMovement::query()->where('scan_log_id', $log->id)->delete();

            foreach (InvitationAttendee::query()->whereKey($attendeeIds->unique())->get() as $attendee) {
                $this->rebuilder->rebuildPresence($attendee);
            }

            if ($removedClaims > 0 && $invitation !== null) {
                $this->rebuilder->rebuildConsumption($log->event, $invitation);
            }

            // Phones only download invitations that changed, so make sure this one counts as changed.
            $invitation?->touch();

            $log->update([
                'result' => ScanResult::Reverted,
                'reverted_at' => now(),
                'reverted_by' => $admin->id,
                'revert_reason' => mb_substr(trim($reason), 0, 255),
            ]);

            AuditLogger::log(
                'scan.reverted',
                'Scan '.$log->modeLabel().' '.($invitation?->guest?->name ?? '#'.$log->id).' dibatalkan: '.trim($reason),
                $log,
                $log->event,
            );
        });
    }
}
