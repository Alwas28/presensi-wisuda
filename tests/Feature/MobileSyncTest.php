<?php

namespace Tests\Feature;

use App\Enums\EventMemberRole;
use App\Enums\EventStatus;
use App\Enums\PresenceStatus;
use App\Enums\ScanResult;
use App\Livewire\Events\EventSettings;
use App\Livewire\Guests\GuestIndex;
use App\Livewire\Reports\AttendanceReport;
use App\Models\AttendanceMovement;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\ScanDevice;
use App\Models\ScanLog;
use App\Models\ServiceClaim;
use App\Models\User;
use App\Services\GuestService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class MobileSyncTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfDay()->addHours(12));
        $this->event = Event::factory()->active()->create();
        $this->officer = User::factory()->create();
        $this->event->members()->create(['user_id' => $this->officer->id, 'role' => EventMemberRole::Officer]);
    }

    private function login(?User $user = null): string
    {
        return $this->postJson(route('mobile.login'), [
            'email' => ($user ?? $this->officer)->email,
            'password' => 'password',
            'device_uuid' => (string) Str::uuid(),
            'device_name' => 'HP Uji',
        ])->assertOk()->json('token');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $token, string $method, string $route, array $data = [], ?Event $event = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($method, route($route, $event ?? $this->event), $data);
    }

    /**
     * @param  array<int, string>  $names
     */
    private function invitation(array $names = ['Budi', 'Siti']): Invitation
    {
        return app(GuestService::class)->save(
            $this->event, null, ['name' => $names[0], 'phone' => '08123', 'email' => 'rahasia@example.com'], [],
            array_map(fn (string $name): array => ['name' => $name], $names),
        )->invitation;
    }

    /**
     * @param  array<int, int>|null  $attendeeIds
     * @return array<string, mixed>
     */
    private function scan(Invitation $invitation, string $action, CarbonInterface $at, ?array $attendeeIds = null): array
    {
        return [
            'id' => (string) Str::uuid(),
            'action' => $action,
            'invitation_id' => $invitation->id,
            'attendee_ids' => $attendeeIds ?? $invitation->attendees()->pluck('id')->all(),
            'scanned_at' => $at->copy()->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $scans
     */
    private function sync(string $token, array $scans, ?CarbonInterface $sentAt = null): TestResponse
    {
        return $this->api($token, 'POST', 'mobile.events.sync', [
            'sent_at' => ($sentAt ?? now())->toIso8601String(),
            'scans' => $scans,
        ]);
    }

    public function test_login_rejects_wrong_password_and_inactive_account(): void
    {
        $inactive = User::factory()->inactive()->create();

        foreach ([[$this->officer, 'salah'], [$inactive, 'password']] as [$user, $password]) {
            $this->postJson(route('mobile.login'), [
                'email' => $user->email, 'password' => $password,
                'device_uuid' => (string) Str::uuid(), 'device_name' => 'HP',
            ])->assertUnprocessable();
        }
    }

    public function test_deactivated_officer_loses_access(): void
    {
        $token = $this->login();
        $this->officer->update(['is_active' => false]);

        $this->api($token, 'GET', 'mobile.events')->assertUnauthorized();
    }

    public function test_unassigned_officer_cannot_see_or_download_event(): void
    {
        $token = $this->login(User::factory()->create());

        $this->api($token, 'GET', 'mobile.events')->assertOk()->assertJsonCount(0, 'data');
        $this->api($token, 'GET', 'mobile.events.guests')->assertForbidden();
        $this->sync($token, [])->assertForbidden();
    }

    public function test_download_contains_only_data_needed_to_scan(): void
    {
        $invitation = $this->invitation();

        $response = $this->api($this->login(), 'GET', 'mobile.events.guests')
            ->assertOk()
            ->assertJsonPath('event.max_consumption_per_invitation', 2)
            ->assertJsonPath('event.named_attendees', false)
            ->assertJsonPath('data.0.token_hash', hash('sha256', $invitation->plainToken()))
            ->assertJsonPath('data.0.attendees.1.name', 'Siti')
            ->assertJsonPath('invitation_ids', [$invitation->id]);

        $this->assertStringNotContainsString('rahasia@example.com', $response->getContent());
        $this->assertStringNotContainsString('08123', $response->getContent());
        $this->assertStringNotContainsString($invitation->plainToken(), $response->getContent());
    }

    public function test_download_includes_nim_and_notices_when_only_the_nim_changes(): void
    {
        $field = $this->event->fields()->create(['key' => 'nim', 'label' => 'NIM', 'field_type' => 'text', 'sort_order' => 1]);
        $guest = $this->invitation(['Budi'])->guest;
        $token = $this->login();
        $this->travel(1)->hours();

        app(GuestService::class)->save($this->event->fresh(), $guest, ['name' => 'Budi'], [$field->id => '2101001'], [
            ['id' => $guest->invitation->attendees()->value('id'), 'name' => 'Budi'],
        ]);

        $this->api($token, 'GET', 'mobile.events.guests', ['since' => now()->subMinutes(30)->toIso8601String()])
            ->assertOk()
            ->assertJsonPath('data.0.nim', '2101001');
    }

    public function test_large_guest_list_is_downloaded_in_pages(): void
    {
        $template = $this->invitation(['Andi'])->getAttributes();
        unset($template['id']);
        Invitation::query()->insert(array_map(fn (int $number): array => [
            ...$template,
            'guest_id' => Guest::query()->insertGetId(['event_id' => $this->event->id, 'name' => "Tamu {$number}"]),
            'code' => sprintf('T%07d', $number),
            'token_hash' => hash('sha256', (string) $number),
        ], range(1, 500)));
        $token = $this->login();

        $first = $this->api($token, 'GET', 'mobile.events.guests')->assertJsonCount(500, 'data')->json();
        $this->assertNull($first['invitation_ids']);

        $this->api($token, 'GET', 'mobile.events.guests', ['after_id' => $first['next_after_id']])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('next_after_id', null)
            ->assertJsonCount(501, 'invitation_ids');
    }

    public function test_second_download_returns_only_changes_and_reveals_deletions(): void
    {
        $unchanged = $this->invitation(['Andi']);
        $scanned = $this->invitation(['Rina']);
        $deleted = $this->invitation(['Tono']);
        $token = $this->login();
        $this->travel(1)->minutes();
        $since = $this->api($token, 'GET', 'mobile.events.guests')->json('server_time');

        $this->travel(5)->minutes();
        $this->sync($token, [$this->scan($scanned, 'in', now())]);
        $deleted->guest->delete();

        $this->api($token, 'GET', 'mobile.events.guests', ['since' => $since])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $scanned->id)
            ->assertJsonPath('data.0.attendees.0.presence', 'inside')
            ->assertJsonPath('invitation_ids', [$unchanged->id, $scanned->id]);
    }

    public function test_offline_scans_keep_the_time_they_happened_even_after_event_closed(): void
    {
        $invitation = $this->invitation();
        $token = $this->login();
        $this->event->update(['status' => EventStatus::Closed]);

        $this->sync($token, [
            $this->scan($invitation, 'in', now()->subHours(3)),
            $this->scan($invitation, 'consumption', now()->subHours(2)),
        ])->assertOk()->assertJsonPath('results.0.status', 'accepted')->assertJsonPath('results.1.status', 'accepted');

        $attendee = $invitation->attendees()->first();
        $this->assertSame('09:00', $attendee->first_checked_in_at->format('H:i'));
        $this->assertSame('10:00', $attendee->consumption_taken_at->format('H:i'));
    }

    public function test_wrong_phone_clock_is_corrected(): void
    {
        $invitation = $this->invitation(['Budi']);
        $phoneNow = now()->addHours(2);

        $this->sync($this->login(), [$this->scan($invitation, 'in', $phoneNow->copy()->subMinutes(10))], $phoneNow);

        $this->assertSame('11:50', $invitation->attendees()->first()->first_checked_in_at->format('H:i'));
    }

    public function test_resending_the_same_scan_is_recorded_once(): void
    {
        $invitation = $this->invitation();
        $token = $this->login();
        $scan = $this->scan($invitation, 'consumption', now());

        $first = $this->sync($token, [$scan])->assertJsonPath('results.0.status', 'accepted')->json('results');
        $second = $this->sync($token, [$scan])->json('results');

        $this->assertEquals($first, $second);
        $this->assertSame(2, ServiceClaim::query()->count());
        $this->assertSame(1, ScanLog::query()->count());
    }

    public function test_consumption_is_allowed_before_arrival_and_once_per_person(): void
    {
        $invitation = $this->invitation();
        [$budi, $siti] = $invitation->attendees()->pluck('id')->all();
        $token = $this->login();

        $this->sync($token, [$this->scan($invitation, 'consumption', now(), [$budi])])->assertJsonPath('results.0.status', 'accepted');
        $this->sync($token, [$this->scan($invitation, 'consumption', now(), [$budi])])->assertJsonPath('results.0.status', 'duplicate');
        $this->sync($token, [$this->scan($invitation, 'consumption', now(), [$budi, $siti])])
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.duplicates', ['Budi']);

        $this->assertSame(2, ServiceClaim::query()->where('is_duplicate', false)->count());
        $this->assertSame(PresenceStatus::NotArrived, $invitation->attendees()->first()->presence_status);
    }

    public function test_consumption_is_limited_to_two_packages_per_invitation(): void
    {
        $invitation = $this->invitation(['Budi', 'Siti', 'Rina']);
        $this->event->refresh();

        $this->sync($this->login(), [$this->scan($invitation, 'consumption', now())])
            ->assertJsonPath('results.0.duplicates', ['Rina']);

        $this->assertSame(2, $invitation->attendees()->whereNotNull('consumption_taken_at')->count());
    }

    public function test_result_does_not_depend_on_which_phone_syncs_first(): void
    {
        $invitation = $this->invitation(['Budi']);
        $gateA = $this->login();
        $gateB = $this->login();

        $this->sync($gateB, [$this->scan($invitation, 'out', now()->subHour())]);
        $this->sync($gateB, [$this->scan($invitation, 'in', now()->subHours(2))]);
        $this->sync($gateA, [$this->scan($invitation, 'in', now()->subHours(3))]);

        $attendee = $invitation->attendees()->first();
        $this->assertSame('09:00', $attendee->first_checked_in_at->format('H:i'));
        $this->assertSame(PresenceStatus::Outside, $attendee->presence_status);
        $this->assertSame(1, AttendanceMovement::query()->where('is_duplicate', true)->count());
    }

    public function test_unknown_qr_is_logged_without_blocking_other_scans(): void
    {
        $invitation = $this->invitation();
        $unknown = ['id' => (string) Str::uuid(), 'action' => 'in', 'token_hash' => hash('sha256', 'x'), 'scanned_at' => now()->toIso8601String()];

        $this->sync($this->login(), [$unknown, $this->scan($invitation, 'in', now())])
            ->assertJsonPath('results.0.status', 'unknown')
            ->assertJsonPath('results.1.status', 'accepted');
    }

    public function test_invitation_of_another_event_is_not_recorded(): void
    {
        $invitation = $this->invitation();
        $other = Event::factory()->active()->create();
        $other->members()->create(['user_id' => $this->officer->id, 'role' => EventMemberRole::Officer]);

        $this->api($this->login(), 'POST', 'mobile.events.sync', [
            'sent_at' => now()->toIso8601String(),
            'scans' => [$this->scan($invitation, 'in', now())],
        ], $other)->assertJsonPath('results.0.status', 'unknown');

        $this->assertSame(0, AttendanceMovement::query()->count());
    }

    public function test_only_one_phone_can_serve_consumption_until_admin_releases_it(): void
    {
        $first = $this->login();
        $second = $this->login();

        $this->api($first, 'POST', 'mobile.events.device', ['task' => 'consumption'])->assertOk();
        $this->api($second, 'POST', 'mobile.events.device', ['task' => 'consumption'])->assertConflict();
        $this->api($second, 'POST', 'mobile.events.device', ['task' => 'arrival'])->assertOk();

        $this->actingAs(User::factory()->admin()->create(), 'web');
        Livewire::test(EventSettings::class, ['event' => $this->event])
            ->set('tab', 'devices')
            ->assertSee('HP Uji')
            ->call('releaseDevice', ScanDevice::query()->where('task', 'consumption')->value('id'));

        $this->assertNotNull(ScanDevice::query()->where('task', 'consumption')->value('released_at'));
        $this->app['auth']->guard('web')->logout();
        $this->sync($first, [])->assertJsonPath('assigned', false);
        $this->api($second, 'POST', 'mobile.events.device', ['task' => 'consumption'])->assertOk();
    }

    public function test_consumption_appears_on_dashboard_report_and_export(): void
    {
        $invitation = $this->invitation();
        $token = $this->login();
        $this->sync($token, [$this->scan($invitation, 'consumption', now()->subHour())]);
        $this->sync($token, [$this->scan($invitation, 'consumption', now())]);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs(User::factory()->admin()->create(), 'web');

        $this->get(route('events.show', $this->event))->assertOk()->assertSee('Konsumsi diambil')->assertSee('2 ganda');
        $this->get(route('events.reports', ['event' => $this->event, 'view' => 'consumption']))
            ->assertOk()->assertSee('Siti')->assertSee('Ganda / melebihi jatah');
        $this->get(route('events.reports.export', $this->event))->assertOk();
    }

    private function revertAsAdmin(ScanLog $log, string $reason = 'Salah pilih tamu'): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'web');
        Livewire::test(AttendanceReport::class, ['event' => $this->event])
            ->set('view', 'scans')
            ->assertSee('Batalkan')
            ->call('startRevert', $log->id)
            ->assertSee('Batalkan scan?')
            ->set('revertReason', $reason)
            ->call('revert')
            ->assertHasNoErrors()
            ->assertSet('revertingId', null)
            ->assertSee('Dibatalkan admin');
        $this->app['auth']->guard('web')->logout();
    }

    public function test_admin_reverts_a_synced_arrival_and_phones_receive_the_change(): void
    {
        $invitation = $this->invitation();
        $token = $this->login();
        $scan = $this->scan($invitation, 'in', now()->subMinutes(10));
        $this->sync($token, [$scan])->assertJsonPath('results.0.status', 'accepted');
        $this->travel(5)->minutes();
        $downloadedAt = now()->toIso8601String();
        $this->travel(1)->minutes();

        $this->revertAsAdmin(ScanLog::query()->where('idempotency_key', $scan['id'])->firstOrFail());

        $log = ScanLog::query()->where('idempotency_key', $scan['id'])->firstOrFail();
        $this->assertSame(ScanResult::Reverted, $log->result);
        $this->assertSame('Salah pilih tamu', $log->revert_reason);
        $this->assertSame(0, AttendanceMovement::query()->count());
        $this->assertSame([PresenceStatus::NotArrived], $invitation->attendees()->get()->pluck('presence_status')->unique()->values()->all());
        $this->assertNull($invitation->attendees()->value('first_checked_in_at'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'scan.reverted']);

        $this->api($token, 'GET', 'mobile.events.guests', ['since' => $downloadedAt])
            ->assertOk()
            ->assertJsonPath('data.0.id', $invitation->id)
            ->assertJsonPath('data.0.attendees.0.presence', 'not_arrived');

        // A phone that resends the same scan must not bring the attendance back.
        $this->sync($token, [$scan])->assertOk();
        $this->assertSame(0, AttendanceMovement::query()->count());

        // The guest can be scanned again, and the scan cannot be undone twice.
        $this->sync($token, [$this->scan($invitation, 'in', now())])->assertJsonPath('results.0.status', 'accepted');
        $this->assertFalse($log->canBeReverted());
    }

    public function test_reverting_an_arrival_also_corrects_later_exit_and_reentry(): void
    {
        $invitation = $this->invitation(['Budi']);
        $token = $this->login();
        $first = $this->scan($invitation, 'in', now()->subHours(2));
        $this->sync($token, [$first, $this->scan($invitation, 'out', now()->subHour())]);

        $this->revertAsAdmin(ScanLog::query()->where('idempotency_key', $first['id'])->firstOrFail());

        $attendee = $invitation->attendees()->first();
        $this->assertSame(PresenceStatus::NotArrived, $attendee->presence_status);
        $this->assertTrue(AttendanceMovement::query()->sole()->is_duplicate);
    }

    public function test_reverting_consumption_gives_the_package_back(): void
    {
        $invitation = $this->invitation(['Budi', 'Siti', 'Andi']);
        [$budi, $siti, $andi] = $invitation->attendees()->pluck('id')->all();
        $token = $this->login();
        $wrong = $this->scan($invitation, 'consumption', now()->subMinutes(5), [$budi, $siti]);
        $this->sync($token, [$wrong])->assertJsonPath('results.0.status', 'accepted');
        $this->sync($token, [$this->scan($invitation, 'consumption', now(), [$andi])])->assertJsonPath('results.0.status', 'duplicate');

        $this->revertAsAdmin(ScanLog::query()->where('idempotency_key', $wrong['id'])->firstOrFail());

        $this->assertSame([$andi], $invitation->attendees()->whereNotNull('consumption_taken_at')->pluck('id')->all());
        $this->assertSame(1, ServiceClaim::query()->where('is_duplicate', false)->count());
    }

    public function test_revert_needs_a_reason_and_only_successful_scans_can_be_reverted(): void
    {
        $invitation = $this->invitation(['Budi']);
        $token = $this->login();
        $this->sync($token, [$this->scan($invitation, 'in', now()->subMinute()), $this->scan($invitation, 'in', now())]);
        [$valid, $duplicate] = ScanLog::query()->orderBy('id')->get()->all();

        $this->actingAs(User::factory()->admin()->create(), 'web');
        Livewire::test(AttendanceReport::class, ['event' => $this->event])
            ->call('startRevert', $duplicate->id)
            ->assertSet('revertingId', null)
            ->call('startRevert', $valid->id)
            ->set('revertReason', '')
            ->call('revert')
            ->assertHasErrors('revertReason');

        $this->assertSame(ScanResult::Valid, $valid->fresh()->result);

        $this->actingAs($this->officer, 'web');
        $this->get(route('events.reports', $this->event))->assertForbidden();
    }

    public function test_guest_form_limits_people_per_invitation(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->event->update(['named_attendees' => true]);
        $row = fn (string $name): array => ['id' => null, 'name' => $name, 'relationship' => '', 'locked' => false];

        Livewire::test(GuestIndex::class, ['event' => $this->event->fresh()])
            ->call('create')
            ->set('form.name', 'Budi')
            ->set('attendees', [$row('Budi'), $row('Siti'), $row('Rina')])
            ->call('save')
            ->assertHasErrors('attendees')
            ->set('attendees', [$row('Budi'), $row('Siti'), $row('')])
            ->call('save')
            ->assertHasNoErrors();

        $this->event->update(['named_attendees' => false]);

        Livewire::test(GuestIndex::class, ['event' => $this->event->fresh()])
            ->call('create')
            ->set('form.name', 'Rina')
            ->set('attendeeCount', 3)
            ->call('save')
            ->assertHasErrors('attendeeCount');
    }
}
