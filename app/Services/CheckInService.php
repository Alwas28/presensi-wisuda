<?php

namespace App\Services;

use App\Enums\InvitationStatus;
use App\Enums\MovementDirection;
use App\Enums\PresenceStatus;
use App\Enums\ScanResult;
use App\Models\Event;
use App\Models\EventGate;
use App\Models\Invitation;
use App\Models\InvitationAttendee;
use App\Models\ScanLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CheckInService
{
    /**
     * Validate a scanned credential and record attendance atomically.
     *
     * @param  array<int, int>|null  $attendeeIds  Selected family members. Null lets the server decide when unambiguous.
     * @return array<string, mixed>
     */
    public function process(
        User $officer,
        Event $event,
        ?EventGate $gate,
        string $credential,
        MovementDirection $direction,
        ?array $attendeeIds = null,
        ?string $idempotencyKey = null,
        ?CarbonInterface $clientScannedAt = null,
    ): array {
        if ($idempotencyKey !== null && ($previous = $this->previousResponse($idempotencyKey)) !== null) {
            return $previous;
        }

        $invitation = $this->resolveInvitation($credential);

        $context = compact('officer', 'event', 'gate', 'direction', 'idempotencyKey', 'clientScannedAt');

        if ($invitation === null) {
            return $this->reject($context, null, ScanResult::InvalidToken, 'QR tidak dikenal. Periksa kembali QR atau hubungi admin.');
        }

        if ($invitation->event_id !== $event->id) {
            return $this->reject($context, null, ScanResult::WrongEvent, 'QR ini bukan untuk event yang sedang dipindai.');
        }

        if (! $event->isActive()) {
            return $this->reject($context, $invitation, ScanResult::EventInactive, 'Event belum aktif atau sudah ditutup.');
        }

        if ($invitation->status === InvitationStatus::Revoked) {
            return $this->reject($context, $invitation, ScanResult::Revoked, 'Undangan ini sudah dicabut.');
        }

        if ($invitation->isExpired()) {
            return $this->reject($context, $invitation, ScanResult::Expired, 'Undangan sudah kedaluwarsa. Minta verifikasi admin.');
        }

        try {
            return DB::transaction(function () use ($context, $invitation, $attendeeIds, $idempotencyKey): array {
                $invitation = Invitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();

                if ($idempotencyKey !== null && ($previous = $this->previousResponse($idempotencyKey)) !== null) {
                    return $previous;
                }

                return $this->processLocked($context, $invitation, $attendeeIds);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->previousResponse((string) $idempotencyKey) ?? $this->failurePayload(ScanResult::AlreadyInside, 'Scan ini sudah diproses.', $invitation);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<int, int>|null  $attendeeIds
     * @return array<string, mixed>
     */
    private function processLocked(array $context, Invitation $invitation, ?array $attendeeIds): array
    {
        /** @var Event $event */
        $event = $context['event'];
        /** @var MovementDirection $direction */
        $direction = $context['direction'];

        $attendees = $invitation->attendees()->get();
        $eligible = $this->eligibleAttendees($attendees, $direction, $event->allow_reentry);

        if ($eligible->isEmpty()) {
            [$result, $message] = $this->noEligibleReason($attendees, $direction, $event->allow_reentry);

            return $this->reject($context, $invitation, $result, $message, $attendees);
        }

        if ($attendeeIds === null) {
            if ($eligible->count() > 1) {
                return $this->failurePayload(
                    ScanResult::SelectAttendees,
                    $direction === MovementDirection::In ? 'Pilih anggota undangan yang hadir.' : 'Pilih anggota yang izin keluar.',
                    $invitation,
                    $attendees,
                    $eligible,
                );
            }

            $selected = $eligible;
        } else {
            $requested = collect($attendeeIds)->map(fn ($id): int => (int) $id)->unique();
            $selected = $eligible->whereIn('id', $requested->all());

            if ($requested->isEmpty() || $selected->count() !== $requested->count()) {
                return $this->reject(
                    $context,
                    $invitation,
                    ScanResult::QuotaExceeded,
                    'Sebagian anggota yang dipilih tidak sesuai undangan atau sudah tercatat. Sisa kuota: '.$eligible->count().' orang.',
                    $attendees,
                );
            }
        }

        $now = now();
        $newStatus = $direction === MovementDirection::In ? PresenceStatus::Inside : PresenceStatus::Outside;

        $scanLog = $this->createLog($context, $invitation, ScanResult::Valid, $direction === MovementDirection::In ? 'Check-in berhasil.' : 'Izin keluar tercatat.', $selected->count());

        foreach ($selected as $attendee) {
            $attendee->presence_status = $newStatus;
            $attendee->last_movement_at = $now;

            if ($direction === MovementDirection::In && $attendee->first_checked_in_at === null) {
                $attendee->first_checked_in_at = $now;
            }

            $attendee->save();

            $attendee->movements()->create([
                'event_id' => $event->id,
                'invitation_id' => $invitation->id,
                'event_gate_id' => $context['gate']?->id,
                'scan_log_id' => $scanLog->id,
                'scanned_by' => $context['officer']->id,
                'direction' => $direction,
                'occurred_at' => $now,
            ]);
        }

        $payload = $this->successPayload($invitation, $attendees->fresh(), $selected, $direction, $now);

        $scanLog->update(['response_payload' => $payload]);

        return $payload;
    }

    /**
     * Find an invitation from a raw QR value, a check-in URL, or a short invitation code.
     */
    public function resolveInvitation(string $credential): ?Invitation
    {
        $credential = trim($credential);

        if ($credential === '') {
            return null;
        }

        if (preg_match('#/i/([A-Za-z0-9]+)#', $credential, $matches)) {
            $credential = $matches[1];
        }

        $invitation = Invitation::query()->where('token_hash', Invitation::hashToken($credential))->first();

        if ($invitation === null && preg_match('/^[A-Za-z0-9]{8}$/', $credential)) {
            $invitation = Invitation::query()->where('code', strtoupper($credential))->first();
        }

        return $invitation;
    }

    /**
     * @param  Collection<int, InvitationAttendee>  $attendees
     * @return Collection<int, InvitationAttendee>
     */
    private function eligibleAttendees(Collection $attendees, MovementDirection $direction, bool $allowReentry): Collection
    {
        return $attendees->filter(function (InvitationAttendee $attendee) use ($direction, $allowReentry): bool {
            if ($direction === MovementDirection::Out) {
                return $attendee->presence_status === PresenceStatus::Inside;
            }

            return $attendee->presence_status === PresenceStatus::NotArrived
                || ($allowReentry && $attendee->presence_status === PresenceStatus::Outside);
        })->values();
    }

    /**
     * @param  Collection<int, InvitationAttendee>  $attendees
     * @return array{0: ScanResult, 1: string}
     */
    private function noEligibleReason(Collection $attendees, MovementDirection $direction, bool $allowReentry): array
    {
        if ($direction === MovementDirection::Out) {
            return [ScanResult::NotInside, 'Tidak ada anggota undangan yang sedang berada di dalam.'];
        }

        if (! $allowReentry && $attendees->contains('presence_status', PresenceStatus::Outside)) {
            return [ScanResult::ReentryNotAllowed, 'Event ini tidak mengizinkan masuk ulang.'];
        }

        return [ScanResult::AlreadyInside, 'Undangan sudah digunakan. Semua anggota sudah berada di dalam.'];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previousResponse(string $idempotencyKey): ?array
    {
        $log = ScanLog::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($log === null || $log->response_payload === null) {
            return null;
        }

        return [...$log->response_payload, 'replayed' => true];
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Collection<int, InvitationAttendee>|null  $attendees
     * @return array<string, mixed>
     */
    private function reject(array $context, ?Invitation $invitation, ScanResult $result, string $message, ?Collection $attendees = null): array
    {
        $payload = $this->failurePayload($result, $message, $invitation, $attendees);

        $this->createLog($context, $invitation, $result, $message, 0, $payload);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>|null  $payload
     */
    private function createLog(array $context, ?Invitation $invitation, ScanResult $result, string $message, int $count, ?array $payload = null): ScanLog
    {
        return ScanLog::query()->create([
            'event_id' => $context['event']->id,
            'event_gate_id' => $context['gate']?->id,
            'user_id' => $context['officer']->id,
            'invitation_id' => $invitation?->id,
            'direction' => $context['direction'],
            'result' => $result,
            'message' => $message,
            'attendee_count' => $count,
            'idempotency_key' => $context['idempotencyKey'],
            'response_payload' => $payload,
            'client_scanned_at' => $context['clientScannedAt'],
        ]);
    }

    /**
     * @param  Collection<int, InvitationAttendee>  $attendees
     * @param  Collection<int, InvitationAttendee>  $selected
     * @return array<string, mixed>
     */
    private function successPayload(Invitation $invitation, Collection $attendees, Collection $selected, MovementDirection $direction, CarbonInterface $at): array
    {
        return [
            ...$this->invitationSummary($invitation, $attendees),
            'status' => ScanResult::Valid->value,
            'label' => $direction === MovementDirection::In ? 'Check-in berhasil' : 'Izin keluar tercatat',
            'message' => $direction === MovementDirection::In
                ? 'Silakan masuk: '.$selected->pluck('name')->implode(', ')
                : 'Tercatat keluar: '.$selected->pluck('name')->implode(', '),
            'direction' => $direction->value,
            'attendee_count' => $selected->count(),
            'processed' => $selected->pluck('name')->values()->all(),
            'checked_at' => $at->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, InvitationAttendee>|null  $attendees
     * @param  Collection<int, InvitationAttendee>|null  $eligible
     * @return array<string, mixed>
     */
    private function failurePayload(ScanResult $result, string $message, ?Invitation $invitation, ?Collection $attendees = null, ?Collection $eligible = null): array
    {
        $payload = [
            'status' => $result->value,
            'label' => $result->label(),
            'message' => $message,
        ];

        if ($invitation !== null && ! in_array($result, [ScanResult::InvalidToken, ScanResult::WrongEvent], true)) {
            $payload = [...$this->invitationSummary($invitation, $attendees ?? $invitation->attendees()->get()), ...$payload];
        }

        if ($eligible !== null) {
            $payload['eligible_ids'] = $eligible->pluck('id')->values()->all();
        }

        return $payload;
    }

    /**
     * Minimal guest information shown on the scanner screen.
     *
     * @param  Collection<int, InvitationAttendee>  $attendees
     * @return array<string, mixed>
     */
    private function invitationSummary(Invitation $invitation, Collection $attendees): array
    {
        $guest = $invitation->guest()->with('category')->first();

        return [
            'invitation' => [
                'code' => $invitation->code,
                'quota' => $attendees->count(),
            ],
            'guest' => [
                'name' => $guest?->name,
                'category' => $guest?->category?->name,
            ],
            'attendees' => $attendees->map(fn (InvitationAttendee $attendee): array => [
                'id' => $attendee->id,
                'name' => $attendee->name,
                'relationship' => $attendee->relationship,
                'status' => $attendee->presence_status->value,
                'status_label' => $attendee->presence_status->label(),
            ])->values()->all(),
        ];
    }
}
