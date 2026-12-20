<?php

namespace App\Livewire\Invitations;

use App\Enums\InvitationStatus;
use App\Enums\MovementDirection;
use App\Models\Event;
use App\Models\Invitation;
use App\Services\AuditLogger;
use App\Services\CheckInService;
use App\Services\InvitationService;
use App\Services\QrCodeRenderer;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

class InvitationShow extends Component
{
    public Event $event;

    public Invitation $invitation;

    public string $expiresAt = '';

    public function mount(Event $event, Invitation $invitation): void
    {
        Gate::authorize('manage-event', $event);
        abort_unless($invitation->event_id === $event->id, 404);

        $this->event = $event->load('eventType');
        $this->invitation = $invitation;
        $this->expiresAt = $invitation->expires_at?->format('Y-m-d\TH:i') ?? '';
    }

    public function hydrate(): void
    {
        Gate::authorize('manage-event', $this->event);
    }

    public function regenerate(InvitationService $invitations): void
    {
        $invitations->regenerate($this->invitation);
        $this->dispatch('notify', message: 'QR baru diterbitkan. QR lama tidak berlaku lagi.');
    }

    public function toggleRevoke(): void
    {
        $revoke = $this->invitation->status === InvitationStatus::Active;
        $this->invitation->update(['status' => $revoke ? InvitationStatus::Revoked : InvitationStatus::Active]);

        AuditLogger::log($revoke ? 'invitation.revoked' : 'invitation.restored', 'Undangan '.$this->invitation->guest->name.($revoke ? ' dicabut' : ' diaktifkan kembali'), $this->invitation, $this->event);
        $this->dispatch('notify', message: $revoke ? 'Undangan dicabut.' : 'Undangan aktif kembali.');
    }

    public function saveExpiry(): void
    {
        $this->validate(['expiresAt' => ['nullable', 'date']], [], ['expiresAt' => 'masa berlaku']);

        $this->invitation->update(['expires_at' => $this->expiresAt !== '' ? $this->expiresAt : null]);
        $this->dispatch('notify', message: 'Masa berlaku disimpan.');
    }

    /**
     * Manual check-in or check-out by an event admin (e.g. when a guest lost the QR).
     */
    public function manualMovement(CheckInService $checkIns, int $attendeeId, string $direction): void
    {
        $result = $checkIns->process(
            officer: auth()->user(),
            event: $this->event,
            gate: null,
            credential: $this->invitation->code,
            direction: MovementDirection::from($direction),
            attendeeIds: [$attendeeId],
        );

        $this->dispatch('notify', message: $result['message'], type: $result['status'] === 'valid' ? 'success' : 'error');
    }

    public function render(QrCodeRenderer $qr): View
    {
        $this->invitation->refresh()->load(['guest.category', 'guest.fieldValues', 'attendees']);

        return view('livewire.invitations.invitation-show', [
            'qrSvg' => $qr->svg($this->invitation->publicUrl(), 260),
            'publicUrl' => $this->invitation->publicUrl(),
            'fields' => $this->event->fields()->get(),
            'values' => $this->invitation->guest->fieldValueMap(),
            'movements' => $this->invitation->movements()->with(['attendee', 'gate', 'officer'])->latest('occurred_at')->get(),
        ])->title('Undangan · '.$this->invitation->guest->name);
    }
}
