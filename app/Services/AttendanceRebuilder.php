<?php

namespace App\Services;

use App\Enums\MovementDirection;
use App\Enums\PresenceStatus;
use App\Enums\ScanTask;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\InvitationAttendee;
use App\Models\ServiceClaim;
use Illuminate\Support\Collection;

/**
 * Recomputes attendance from the stored movements and claims, so the result does not depend
 * on the order scans arrived in, and stays correct after an admin removes a wrong scan.
 */
class AttendanceRebuilder
{
    /**
     * Replay all movements of one person by time.
     */
    public function rebuildPresence(InvitationAttendee $attendee): void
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
     * Replay the consumption claims of one invitation by time: one package per person, at most the event limit.
     *
     * @return Collection<int, ServiceClaim> The claims with their duplicate flag updated.
     */
    public function rebuildConsumption(Event $event, Invitation $invitation): Collection
    {
        $claims = $event->serviceClaims()
            ->where('invitation_id', $invitation->id)
            ->where('service', ScanTask::Consumption)
            ->orderBy('claimed_at')
            ->orderBy('id')
            ->get();

        $takenAt = [];

        foreach ($claims as $claim) {
            $isDuplicate = isset($takenAt[$claim->invitation_attendee_id])
                || count($takenAt) >= $event->max_attendees_per_invitation;

            if (! $isDuplicate) {
                $takenAt[$claim->invitation_attendee_id] = $claim->claimed_at;
            }

            $claim->update(['is_duplicate' => $isDuplicate]);
        }

        foreach ($invitation->attendees()->get() as $attendee) {
            $attendee->update(['consumption_taken_at' => $takenAt[$attendee->id] ?? null]);
        }

        return $claims;
    }
}
