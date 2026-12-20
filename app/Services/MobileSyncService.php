<?php

namespace App\Services;

use App\Enums\InvitationStatus;
use App\Enums\MovementDirection;
use App\Enums\PresenceStatus;
use App\Enums\ScanResult;
use App\Enums\ScanTask;
use App\Models\Event;
use App\Models\EventGate;
use App\Models\Invitation;
use App\Models\InvitationAttendee;
use App\Models\ScanDevice;
use App\Models\ScanLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Receives scans that already happened on a phone, possibly hours ago and in any order.
 *
 * Unlike CheckInService, nothing is refused because of timing: the guest has already
 * entered or eaten, so conflicting scans are stored and flagged as duplicates instead.
 */
class MobileSyncService
{
    private const ClockToleranceSeconds = 30;

    /**
     * @param  array<int, array{id: string, action: string, invitation_id?: int|null, token_hash?: string|null, attendee_ids?: array<int, int>, scanned_at: string}>  $scans
     * @return array<int, array<string, mixed>>
     */
    public function sync(User $officer, ScanDevice $device, Event $event, array $scans, CarbonInterface $sentAt): array
    {
        $clockOffset = (int) round($sentAt->diffInSeconds(now(), false));

        if (abs($clockOffset) <= self::ClockToleranceSeconds) {
            $clockOffset = 0;
        }

        return array_map(function (array $scan) use ($officer, $device, $event, $clockOffset): array {
            $scannedAt = Carbon::parse($scan['scanned_at'])
                ->setTimezone(config('app.timezone'))
                ->addSeconds($clockOffset);

            return $this->process($officer, $device, $event, $scan, $scannedAt->isFuture() ? now() : $scannedAt);
        }, array_values($scans));
    }

    /**
     * @param  array<string, mixed>  $scan
     * @return array<string, mixed>
     */
    private function process(User $officer, ScanDevice $device, Event $event, array $scan, CarbonInterface $scannedAt): array
    {
        try {
            return DB::transaction(function () use ($officer, $device, $event, $scan, $scannedAt): array {
                $invitation = $this->lockInvitation($event, $scan);

                if (($previous = $this->previousResponse($scan['id'])) !== null) {
                    return $previous;
                }

                $log = ScanLog::query()->create([
                    'event_id' => $event->id,
                    'event_gate_id' => $this->gateId($device, $event),
                    'user_id' => $officer->id,
                    'scan_device_id' => $device->id,
                    'invitation_id' => $invitation?->id,
                    'direction' => MovementDirection::tryFrom($scan['action']) ?? MovementDirection::In,
                    'task' => $scan['action'] === ScanTask::Consumption->value ? ScanTask::Consumption : ScanTask::Arrival,
                    'result' => ScanResult::InvalidToken,
                    'idempotency_key' => $scan['id'],
                    'client_scanned_at' => $scannedAt,
                ]);

                return $this->record($log, $invitation, $event, $scan, $scannedAt);
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->previousResponse($scan['id']) ?? throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $scan
     * @return array<string, mixed>
     */
    private function record(ScanLog $log, ?Invitation $invitation, Event $event, array $scan, CarbonInterface $scannedAt): array
    {
        if ($invitation === null) {
            return $this->finish($log, $scan['id'], 'unknown', ScanResult::InvalidToken, 'QR tidak terdaftar di event ini.');
        }

        $attendees = $invitation->attendees()->whereKey($scan['attendee_ids'] ?? [])->get();

        if ($attendees->isEmpty()) {
            return $this->finish($log, $scan['id'], 'unknown', ScanResult::InvalidToken, 'Anggota tidak ditemukan di undangan ini.', $invitation);
        }

        $duplicateNames = $log->task === ScanTask::Consumption
            ? $this->recordConsumption($log, $invitation, $event, $attendees, $scannedAt)
            : $this->recordMovement($log, $invitation, $attendees, $scannedAt);

        $accepted = $attendees->count() - count($duplicateNames);
        $log->attendee_count = $accepted;

        if ($accepted === 0) {
            return $this->finish($log, $scan['id'], 'duplicate', ScanResult::Duplicate, 'Sudah tercatat sebelumnya: '.implode(', ', $duplicateNames), $invitation, $duplicateNames);
        }

        $message = $duplicateNames === [] ? 'Tercatat.' : 'Tercatat sebagian. Ganda: '.implode(', ', $duplicateNames);

        if ($invitation->status === InvitationStatus::Revoked) {
            $message .= ' Perhatian: undangan ini sudah dicabut.';
        }

        return $this->finish($log, $scan['id'], 'accepted', ScanResult::Valid, $message, $invitation, $duplicateNames);
    }

    /**
     * @param  Collection<int, InvitationAttendee>  $attendees
     * @return array<int, string> Names whose movement conflicts with another one.
     */
    private function recordMovement(ScanLog $log, Invitation $invitation, Collection $attendees, CarbonInterface $scannedAt): array
    {
        $duplicates = [];

        foreach ($attendees as $attendee) {
            $movement = $attendee->movements()->create([
                'event_id' => $log->event_id,
                'invitation_id' => $invitation->id,
                'event_gate_id' => $log->event_gate_id,
                'scan_log_id' => $log->id,
                'scanned_by' => $log->user_id,
                'direction' => $log->direction,
                'occurred_at' => $scannedAt,
            ]);

            $this->rebuildPresence($attendee);

            if ($movement->refresh()->is_duplicate) {
                $duplicates[] = $attendee->name;
            }
        }

        return $duplicates;
    }

    /**
     * Replay all movements by time so the result does not depend on which phone synced first.
     */
    private function rebuildPresence(InvitationAttendee $attendee): void
    {
        $status = PresenceStatus::NotArrived;
        $firstCheckIn = null;
        $lastMovement = null;

        foreach ($attendee->movements()->orderBy('occurred_at')->orderBy('id')->get() as $movement) {
            $isDuplicate = $movement->direction === MovementDirection::In
                ? $status === PresenceStatus::Inside
                : $status !== PresenceStatus::Inside;

            if (! $isDuplicate) {
                $status = $movement->direction === MovementDirection::In ? PresenceStatus::Inside : PresenceStatus::Outside;
                $firstCheckIn ??= $movement->occurred_at;
                $lastMovement = $movement->occurred_at;
            }

            $movement->update(['is_duplicate' => $isDuplicate]);
        }

        $attendee->update([
            'presence_status' => $status,
            'first_checked_in_at' => $firstCheckIn,
            'last_movement_at' => $lastMovement,
        ]);
    }

    /**
     * @param  Collection<int, InvitationAttendee>  $attendees
     * @return array<int, string> Names that already received a package, or exceed the invitation quota.
     */
    private function recordConsumption(ScanLog $log, Invitation $invitation, Event $event, Collection $attendees, CarbonInterface $scannedAt): array
    {
        foreach ($attendees as $attendee) {
            $event->serviceClaims()->create([
                'invitation_id' => $invitation->id,
                'invitation_attendee_id' => $attendee->id,
                'scan_log_id' => $log->id,
                'scanned_by' => $log->user_id,
                'service' => ScanTask::Consumption,
                'claimed_at' => $scannedAt,
            ]);
        }

        $claims = $event->serviceClaims()
            ->where('invitation_id', $invitation->id)
            ->where('service', ScanTask::Consumption)
            ->orderBy('claimed_at')
            ->orderBy('id')
            ->get();

        $takenAt = [];
        $duplicateAttendeeIds = [];

        foreach ($claims as $claim) {
            $isDuplicate = isset($takenAt[$claim->invitation_attendee_id])
                || count($takenAt) >= $event->max_attendees_per_invitation;

            if (! $isDuplicate) {
                $takenAt[$claim->invitation_attendee_id] = $claim->claimed_at;
            } elseif ($claim->scan_log_id === $log->id) {
                $duplicateAttendeeIds[] = $claim->invitation_attendee_id;
            }

            $claim->update(['is_duplicate' => $isDuplicate]);
        }

        foreach ($invitation->attendees()->get() as $attendee) {
            $attendee->update(['consumption_taken_at' => $takenAt[$attendee->id] ?? null]);
        }

        return $attendees->whereIn('id', $duplicateAttendeeIds)->pluck('name')->values()->all();
    }

    /**
     * @param  array<string, mixed>  $scan
     */
    private function lockInvitation(Event $event, array $scan): ?Invitation
    {
        $query = Invitation::query()->where('event_id', $event->id)->lockForUpdate();

        if (filled($scan['invitation_id'] ?? null)) {
            return $query->whereKey($scan['invitation_id'])->first();
        }

        return filled($scan['token_hash'] ?? null)
            ? $query->where('token_hash', $scan['token_hash'])->first()
            : null;
    }

    private function gateId(ScanDevice $device, Event $event): ?int
    {
        return EventGate::query()->where('event_id', $event->id)->whereKey($device->event_gate_id)->value('id');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previousResponse(string $scanId): ?array
    {
        return ScanLog::query()->where('idempotency_key', $scanId)->first()?->response_payload;
    }

    /**
     * @param  array<int, string>  $duplicateNames
     * @return array<string, mixed>
     */
    private function finish(ScanLog $log, string $scanId, string $status, ScanResult $result, string $message, ?Invitation $invitation = null, array $duplicateNames = []): array
    {
        $payload = [
            'id' => $scanId,
            'status' => $status,
            'message' => $message,
            'invitation_id' => $invitation?->id,
            'duplicates' => $duplicateNames,
        ];

        $log->fill(['result' => $result, 'message' => mb_substr($message, 0, 255), 'response_payload' => $payload])->save();

        return $payload;
    }
}
