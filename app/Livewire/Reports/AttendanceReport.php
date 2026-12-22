<?php

namespace App\Livewire\Reports;

use App\Enums\MovementDirection;
use App\Enums\PresenceStatus;
use App\Enums\ScanResult;
use App\Models\AttendanceMovement;
use App\Models\Event;
use App\Models\InvitationAttendee;
use App\Models\ScanLog;
use App\Models\ServiceClaim;
use App\Services\EventStatistics;
use App\Services\ScanReverter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AttendanceReport extends Component
{
    use WithPagination;

    public Event $event;

    #[Url]
    public string $view = 'present';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $result = '';

    public ?int $revertingId = null;

    public string $revertReason = '';

    public function mount(Event $event): void
    {
        Gate::authorize('manage-event', $event);

        $this->event = $event->load('eventType');
    }

    public function hydrate(): void
    {
        Gate::authorize('manage-event', $this->event);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['view', 'category', 'search', 'result'], true)) {
            $this->resetPage();
        }
    }

    public function startRevert(int $logId): void
    {
        $this->revertingId = $this->findRevertable($logId)?->id;
        $this->revertReason = '';
        $this->resetErrorBag();
    }

    public function revert(ScanReverter $reverter): void
    {
        $this->validate(['revertReason' => ['required', 'string', 'min:5', 'max:255']], [], ['revertReason' => 'alasan']);

        $log = $this->findRevertable((int) $this->revertingId);

        if ($log === null) {
            $this->revertingId = null;
            $this->dispatch('notify', message: 'Scan ini sudah dibatalkan atau tidak dapat dibatalkan.', type: 'error');

            return;
        }

        $reverter->revert($log, auth()->user(), $this->revertReason);

        $this->revertingId = null;
        $this->revertReason = '';
        $this->dispatch('notify', message: 'Scan dibatalkan. Kehadiran dan konsumsi sudah dihitung ulang.');
    }

    private function findRevertable(int $logId): ?ScanLog
    {
        $log = ScanLog::query()->where('event_id', $this->event->id)->find($logId);

        return $log?->canBeReverted() ? $log : null;
    }

    /**
     * @return Builder<InvitationAttendee>
     */
    private function attendeeQuery(): Builder
    {
        return InvitationAttendee::query()
            ->whereHas('invitation', fn (Builder $invitation) => $invitation->where('event_id', $this->event->id))
            ->when($this->category !== '', fn (Builder $query) => $query->whereHas('invitation.guest', fn (Builder $guest) => $guest->where('guest_category_id', $this->category)))
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$this->search}%")
                ->orWhereHas('invitation.guest', fn (Builder $guest) => $guest->where('name', 'like', "%{$this->search}%"))))
            ->with(['invitation.guest.category']);
    }

    public function render(EventStatistics $statistics): View
    {
        $rows = match ($this->view) {
            'present' => $this->attendeeQuery()->whereNotNull('first_checked_in_at')->orderBy('first_checked_in_at')->paginate(30),
            'absent' => $this->attendeeQuery()->where('presence_status', PresenceStatus::NotArrived)->orderBy('name')->paginate(30),
            'outside' => $this->attendeeQuery()->where('presence_status', PresenceStatus::Outside)->orderByDesc('last_movement_at')->paginate(30),
            'movements' => AttendanceMovement::query()
                ->where('event_id', $this->event->id)
                ->when($this->search !== '', fn (Builder $query) => $query->whereHas('attendee', fn (Builder $attendee) => $attendee->where('name', 'like', "%{$this->search}%")))
                ->with(['attendee', 'invitation.guest', 'gate', 'officer'])
                ->latest('occurred_at')
                ->paginate(30),
            'consumption' => ServiceClaim::query()
                ->where('event_id', $this->event->id)
                ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->whereHas('attendee', fn (Builder $attendee) => $attendee->where('name', 'like', "%{$this->search}%"))
                    ->orWhereHas('invitation.guest', fn (Builder $guest) => $guest->where('name', 'like', "%{$this->search}%"))))
                ->with(['attendee', 'invitation.guest', 'officer'])
                ->latest('claimed_at')
                ->paginate(30),
            'scans' => ScanLog::query()
                ->where('event_id', $this->event->id)
                ->when($this->result !== '', fn (Builder $query) => $this->result === 'failed' ? $query->where('result', '!=', ScanResult::Valid) : $query->where('result', $this->result))
                ->with(['invitation.guest', 'gate', 'user', 'revertedBy'])
                ->latest('id')
                ->paginate(30),
            default => null,
        };

        return view('livewire.reports.attendance-report', [
            'rows' => $rows,
            'summary' => $statistics->summary($this->event),
            'byCategory' => $statistics->byCategory($this->event),
            'byOfficer' => $statistics->byOfficer($this->event),
            'categories' => $this->event->categories()->get(),
            'results' => ScanResult::cases(),
            'reverting' => $this->revertingId ? ScanLog::query()->with(['invitation.guest', 'user'])->find($this->revertingId) : null,
            'firstGates' => $this->view === 'present' ? $this->firstGateMap($rows?->getCollection()->pluck('id')->all() ?? []) : [],
        ])->title('Laporan · '.$this->event->name);
    }

    /**
     * Gate and officer of each attendee's first entry.
     *
     * @param  array<int, int>  $attendeeIds
     * @return array<int, AttendanceMovement>
     */
    private function firstGateMap(array $attendeeIds): array
    {
        return AttendanceMovement::query()
            ->whereIn('invitation_attendee_id', $attendeeIds)
            ->where('direction', MovementDirection::In)
            ->where('is_duplicate', false)
            ->with(['gate', 'officer'])
            ->orderBy('occurred_at')
            ->get()
            ->unique('invitation_attendee_id')
            ->keyBy('invitation_attendee_id')
            ->all();
    }
}
