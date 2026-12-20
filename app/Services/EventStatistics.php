<?php

namespace App\Services;

use App\Enums\MovementDirection;
use App\Enums\PresenceStatus;
use App\Enums\ScanResult;
use App\Models\AttendanceMovement;
use App\Models\Event;
use App\Models\InvitationAttendee;
use App\Models\ScanLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EventStatistics
{
    /**
     * Headline numbers for an event dashboard.
     *
     * @return array{invitations: int, quota: int, present: int, inside: int, outside: int, absent: int, percentage: float, scans_success: int, scans_failed: int, consumption_taken: int, consumption_quota: int, consumption_duplicates: int}
     */
    public function summary(Event $event): array
    {
        $statusCounts = InvitationAttendee::query()
            ->join('invitations', 'invitations.id', '=', 'invitation_attendees.invitation_id')
            ->where('invitations.event_id', $event->id)
            ->selectRaw('invitation_attendees.presence_status as status, count(*) as total')
            ->groupBy('invitation_attendees.presence_status')
            ->pluck('total', 'status');

        $present = InvitationAttendee::query()
            ->join('invitations', 'invitations.id', '=', 'invitation_attendees.invitation_id')
            ->where('invitations.event_id', $event->id)
            ->whereNotNull('invitation_attendees.first_checked_in_at')
            ->count();

        $quota = (int) $statusCounts->sum();

        $scanCounts = ScanLog::query()
            ->where('event_id', $event->id)
            ->selectRaw("sum(case when result = 'valid' then 1 else 0 end) as success, sum(case when result <> 'valid' then 1 else 0 end) as failed")
            ->first();

        return [
            'invitations' => $event->invitations()->count(),
            'quota' => $quota,
            'present' => $present,
            'inside' => (int) ($statusCounts[PresenceStatus::Inside->value] ?? 0),
            'outside' => (int) ($statusCounts[PresenceStatus::Outside->value] ?? 0),
            'absent' => $quota - $present,
            'percentage' => $quota > 0 ? round($present / $quota * 100, 1) : 0.0,
            'scans_success' => (int) ($scanCounts->success ?? 0),
            'scans_failed' => (int) ($scanCounts->failed ?? 0),
            'consumption_taken' => $event->attendees()->whereNotNull('consumption_taken_at')->count(),
            'consumption_quota' => $this->consumptionQuota($event),
            'consumption_duplicates' => $event->serviceClaims()->where('is_duplicate', true)->count(),
        ];
    }

    /**
     * Packages to prepare: one per person, capped per invitation.
     */
    private function consumptionQuota(Event $event): int
    {
        return (int) $event->invitations()
            ->withCount('attendees')
            ->get(['id'])
            ->sum(fn ($invitation): int => min($invitation->attendees_count, $event->max_attendees_per_invitation));
    }

    /**
     * First arrivals grouped into time buckets.
     *
     * @return array<int, array{label: string, total: int}>
     */
    public function arrivalTimeline(Event $event, int $bucketMinutes = 15): array
    {
        $times = InvitationAttendee::query()
            ->join('invitations', 'invitations.id', '=', 'invitation_attendees.invitation_id')
            ->where('invitations.event_id', $event->id)
            ->whereNotNull('invitation_attendees.first_checked_in_at')
            ->orderBy('invitation_attendees.first_checked_in_at')
            ->pluck('invitation_attendees.first_checked_in_at');

        $buckets = [];

        foreach ($times as $time) {
            $moment = Carbon::parse($time);
            $minute = intdiv((int) $moment->format('i'), $bucketMinutes) * $bucketMinutes;
            $key = $moment->format('Y-m-d H:').str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
            $buckets[$key] = ($buckets[$key] ?? 0) + 1;
        }

        return collect($buckets)
            ->map(fn (int $total, string $key): array => ['label' => substr($key, 11), 'total' => $total])
            ->values()
            ->all();
    }

    /**
     * Attendance per guest category.
     *
     * @return array<int, array{name: string, quota: int, present: int, percentage: float}>
     */
    public function byCategory(Event $event): array
    {
        return DB::table('invitation_attendees')
            ->join('invitations', 'invitations.id', '=', 'invitation_attendees.invitation_id')
            ->join('guests', 'guests.id', '=', 'invitations.guest_id')
            ->leftJoin('guest_categories', 'guest_categories.id', '=', 'guests.guest_category_id')
            ->where('invitations.event_id', $event->id)
            ->selectRaw('coalesce(guest_categories.name, ?) as name, count(*) as quota, sum(case when invitation_attendees.first_checked_in_at is not null then 1 else 0 end) as present', ['Tanpa kategori'])
            ->groupBy('guest_categories.name')
            ->orderBy('name')
            ->get()
            ->map(fn ($row): array => [
                'name' => $row->name,
                'quota' => (int) $row->quota,
                'present' => (int) $row->present,
                'percentage' => $row->quota > 0 ? round($row->present / $row->quota * 100, 1) : 0.0,
            ])
            ->all();
    }

    /**
     * Entry movements per gate.
     *
     * @return array<int, array{name: string, total: int}>
     */
    public function byGate(Event $event): array
    {
        return AttendanceMovement::query()
            ->leftJoin('event_gates', 'event_gates.id', '=', 'attendance_movements.event_gate_id')
            ->where('attendance_movements.event_id', $event->id)
            ->where('attendance_movements.direction', MovementDirection::In->value)
            ->where('attendance_movements.is_duplicate', false)
            ->selectRaw('coalesce(event_gates.name, ?) as name, count(*) as total', ['Tanpa gate'])
            ->groupBy('event_gates.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => ['name' => $row->name, 'total' => (int) $row->total])
            ->all();
    }

    /**
     * Scan activity per officer.
     *
     * @return array<int, array{name: string, success: int, failed: int, people: int, packages: int, first_at: string|null, last_at: string|null}>
     */
    public function byOfficer(Event $event): array
    {
        return ScanLog::query()
            ->leftJoin('users', 'users.id', '=', 'scan_logs.user_id')
            ->where('scan_logs.event_id', $event->id)
            ->selectRaw('coalesce(users.name, ?) as name', ['(dihapus)'])
            ->selectRaw('sum(case when scan_logs.result = ? then 1 else 0 end) as success', [ScanResult::Valid->value])
            ->selectRaw('sum(case when scan_logs.result <> ? then 1 else 0 end) as failed', [ScanResult::Valid->value])
            ->selectRaw("sum(case when scan_logs.task = 'arrival' then scan_logs.attendee_count else 0 end) as people, sum(case when scan_logs.task = 'consumption' then scan_logs.attendee_count else 0 end) as packages, min(scan_logs.created_at) as first_at, max(scan_logs.created_at) as last_at")
            ->groupBy('users.name')
            ->orderByDesc('success')
            ->get()
            ->map(fn ($row): array => [
                'name' => $row->name,
                'success' => (int) $row->success,
                'failed' => (int) $row->failed,
                'people' => (int) $row->people,
                'packages' => (int) $row->packages,
                'first_at' => $row->first_at,
                'last_at' => $row->last_at,
            ])
            ->all();
    }
}
