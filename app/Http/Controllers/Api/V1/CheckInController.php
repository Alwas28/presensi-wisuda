<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MovementDirection;
use App\Http\Controllers\Controller;
use App\Http\Requests\ScanRequest;
use App\Models\Event;
use App\Models\EventGate;
use App\Models\Invitation;
use App\Models\ScanLog;
use App\Services\CheckInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class CheckInController extends Controller
{
    public function scan(ScanRequest $request, CheckInService $checkIns): JsonResponse
    {
        $event = Event::query()->findOrFail($request->integer('event_id'));

        Gate::authorize('scan-event', $event);

        $gate = $request->filled('gate_id') ? EventGate::query()->findOrFail($request->integer('gate_id')) : null;

        $result = $checkIns->process(
            officer: $request->user(),
            event: $event,
            gate: $gate,
            credential: $request->string('token')->toString(),
            direction: MovementDirection::tryFrom((string) $request->input('direction')) ?? MovementDirection::In,
            attendeeIds: $request->has('attendee_ids') ? array_map('intval', (array) $request->input('attendee_ids')) : null,
            idempotencyKey: $request->input('idempotency_key'),
            clientScannedAt: $request->filled('scanned_at') ? Carbon::parse($request->input('scanned_at'))->setTimezone(config('app.timezone')) : null,
        );

        return response()->json($result);
    }

    /**
     * Manual lookup when the camera cannot read a QR code.
     */
    public function search(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('scan-event', $event);

        $term = trim((string) $request->query('q'));

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $invitations = Invitation::query()
            ->where('event_id', $event->id)
            ->where(function ($query) use ($term): void {
                $query->where('code', strtoupper($term))
                    ->orWhereHas('guest', fn ($guest) => $guest->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('attendees', fn ($attendees) => $attendees->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('guest.fieldValues', fn ($values) => $values
                        ->where('value', 'like', "{$term}%")
                        ->whereHas('field', fn ($field) => $field->whereIn('key', ['nim', 'npm', 'nomor_induk'])));
            })
            ->with(['guest.category', 'attendees'])
            ->limit(15)
            ->get();

        return response()->json([
            'data' => $invitations->map(fn (Invitation $invitation): array => [
                'code' => $invitation->code,
                'name' => $invitation->guest->name,
                'category' => $invitation->guest->category?->name,
                'quota' => $invitation->attendees->count(),
                'present' => $invitation->attendees->whereNotNull('first_checked_in_at')->count(),
                'attendees' => $invitation->attendees->pluck('name')->all(),
            ])->values(),
        ]);
    }

    /**
     * The officer's most recent scans for this event.
     */
    public function recent(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('scan-event', $event);

        $logs = ScanLog::query()
            ->where('event_id', $event->id)
            ->where('user_id', $request->user()->id)
            ->with('invitation.guest')
            ->latest('id')
            ->limit(20)
            ->get();

        return response()->json([
            'data' => $logs->map(fn (ScanLog $log): array => [
                'id' => $log->id,
                'time' => $log->created_at->format('H:i:s'),
                'status' => $log->result->value,
                'label' => $log->result->label(),
                'direction' => $log->direction->value,
                'name' => $log->invitation?->guest?->name,
                'count' => $log->attendee_count,
            ])->values(),
        ]);
    }
}
