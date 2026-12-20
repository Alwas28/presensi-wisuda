<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Enums\EventStatus;
use App\Enums\ScanTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\SyncRequest;
use App\Http\Resources\MobileEventResource;
use App\Http\Resources\MobileInvitationResource;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\ScanDevice;
use App\Services\AuditLogger;
use App\Services\MobileSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ScanEventController extends Controller
{
    private const PageSize = 500;

    /**
     * Overlap between downloads, so a change committed during the previous one is not missed.
     */
    private const DownloadOverlapSeconds = 30;

    public function index(Request $request): AnonymousResourceCollection
    {
        $events = $request->user()->accessibleEvents()
            ->where('status', '!=', EventStatus::Closed)
            ->with(['gates' => fn ($gates) => $gates->where('is_active', true)])
            ->withCount('invitations')
            ->orderBy('starts_at')
            ->get();

        return MobileEventResource::collection($events);
    }

    /**
     * Assign this phone to a task. Only one phone may serve consumption per event,
     * which is what prevents double pickups while phones are offline.
     */
    public function assign(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('scan-event', $event);

        $data = $request->validate([
            'task' => ['required', Rule::enum(ScanTask::class)],
            'gate_id' => ['nullable', 'integer', Rule::exists('event_gates', 'id')->where('event_id', $event->id)],
        ]);

        $device = $this->device($request);

        return DB::transaction(function () use ($event, $device, $data): JsonResponse {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();

            $holder = $data['task'] === ScanTask::Consumption->value
                ? ScanDevice::query()
                    ->where('event_id', $event->id)
                    ->where('task', ScanTask::Consumption)
                    ->whereNull('released_at')
                    ->whereKeyNot($device->id)
                    ->first()
                : null;

            if ($holder !== null) {
                return response()->json([
                    'message' => "Meja konsumsi sudah dipegang {$holder->name}. Minta admin melepasnya di Pengaturan event bila HP itu diganti.",
                ], 409);
            }

            $device->update([
                'event_id' => $event->id,
                'event_gate_id' => $data['gate_id'] ?? null,
                'task' => $data['task'],
                'released_at' => null,
            ]);

            AuditLogger::log('mobile.device_assigned', "HP {$device->name} bertugas: {$device->task->label()}", $device, $event);

            return response()->json(['task' => $device->task->value, 'gate_id' => $device->event_gate_id]);
        });
    }

    /**
     * Download guests page by page. With "since", only changes are returned.
     */
    public function guests(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('scan-event', $event);

        $data = $request->validate([
            'since' => ['nullable', 'date'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $startedAt = now();
        $since = isset($data['since'])
            ? Carbon::parse($data['since'])->setTimezone(config('app.timezone'))->subSeconds(self::DownloadOverlapSeconds)
            : null;

        $invitations = Invitation::query()
            ->where('event_id', $event->id)
            ->where('id', '>', $data['after_id'] ?? 0)
            ->when($since, fn (Builder $query) => $query->where(fn (Builder $changed) => $changed
                ->where('updated_at', '>=', $since)
                ->orWhereHas('guest', fn (Builder $guest) => $guest->where('updated_at', '>=', $since))
                ->orWhereHas('guest.category', fn (Builder $category) => $category->where('updated_at', '>=', $since))))
            ->with(['event.fields', 'guest.category', 'guest.fieldValues', 'attendees'])
            ->orderBy('id')
            ->limit(self::PageSize + 1)
            ->get();

        $hasMore = $invitations->count() > self::PageSize;
        $page = $invitations->take(self::PageSize);

        if (! $hasMore) {
            $this->device($request)->update(['last_downloaded_at' => $startedAt]);
        }

        $event->load(['gates' => fn ($gates) => $gates->where('is_active', true)])->loadCount('invitations');

        return response()->json([
            'event' => new MobileEventResource($event),
            'data' => MobileInvitationResource::collection($page),
            'next_after_id' => $hasMore ? $page->last()->id : null,
            'server_time' => $startedAt->toIso8601String(),
            'invitation_ids' => $hasMore ? null : Invitation::query()->where('event_id', $event->id)->orderBy('id')->pluck('id'),
        ]);
    }

    public function sync(SyncRequest $request, Event $event, MobileSyncService $synchronizer): JsonResponse
    {
        Gate::authorize('scan-event', $event);

        $device = $this->device($request);

        $results = $synchronizer->sync(
            $request->user(),
            $device,
            $event,
            $request->validated('scans'),
            Carbon::parse($request->validated('sent_at')),
        );

        $device->update(['last_synced_at' => now(), 'pending_count' => $request->validated('pending_count') ?? 0]);

        return response()->json([
            'results' => $results,
            'server_time' => now()->toIso8601String(),
            'assigned' => $device->released_at === null && $device->event_id === $event->id,
        ]);
    }

    private function device(Request $request): ScanDevice
    {
        return ScanDevice::query()
            ->where('uuid', $request->user()->currentAccessToken()->name)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }
}
