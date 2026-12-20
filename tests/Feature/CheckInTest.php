<?php

namespace Tests\Feature;

use App\Enums\EventMemberRole;
use App\Enums\InvitationStatus;
use App\Enums\PresenceStatus;
use App\Models\Event;
use App\Models\EventGate;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\ScanLog;
use App\Models\User;
use App\Services\GuestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CheckInTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private Event $event;

    private EventGate $gate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->event = Event::factory()->active()->create();
        $this->gate = $this->event->gates()->create(['name' => 'Pintu Utama']);
        $this->officer = User::factory()->create();
        $this->event->members()->create(['user_id' => $this->officer->id, 'role' => EventMemberRole::Officer]);
    }

    /**
     * @param  array<int, string>  $members
     * @return array{0: Invitation, 1: string}
     */
    private function invitation(array $members = [], ?Event $event = null): array
    {
        $event ??= $this->event;
        $guest = app(GuestService::class)->save(
            $event,
            null,
            ['name' => 'Keluarga Budi'],
            [],
            array_map(fn (string $name): array => ['name' => $name, 'relationship' => null], $members),
        );

        $invitation = $guest->invitation()->first();

        return [$invitation, Crypt::decryptString($invitation->token_encrypted)];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function scan(string $token, array $extra = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->officer)->postJson(route('api.check-ins.scan'), [
            'event_id' => $this->event->id,
            'gate_id' => $this->gate->id,
            'token' => $token,
            ...$extra,
        ]);
    }

    public function test_valid_individual_invitation_checks_in_once(): void
    {
        [$invitation, $token] = $this->invitation();

        $this->scan($token)->assertOk()->assertJson(['status' => 'valid', 'attendee_count' => 1, 'guest' => ['name' => 'Keluarga Budi']]);

        $attendee = $invitation->attendees()->first();
        $this->assertSame(PresenceStatus::Inside, $attendee->presence_status);
        $this->assertNotNull($attendee->first_checked_in_at);
        $this->assertDatabaseCount('attendance_movements', 1);

        $this->scan($token)->assertOk()->assertJson(['status' => 'already_inside']);
        $this->assertDatabaseCount('attendance_movements', 1);
        $this->assertSame(2, ScanLog::query()->count());
    }

    public function test_qr_url_and_short_code_are_both_accepted(): void
    {
        [$invitation, $token] = $this->invitation();

        $this->scan(url('/i/'.$token))->assertJson(['status' => 'valid']);

        [$second] = $this->invitation();
        $this->scan(strtolower($second->code))->assertJson(['status' => 'valid']);
    }

    public function test_unknown_token_is_rejected_without_guest_data(): void
    {
        $this->scan('tidak-ada-token-seperti-ini')
            ->assertOk()
            ->assertJson(['status' => 'invalid_token'])
            ->assertJsonMissingPath('guest');

        $this->assertDatabaseHas('scan_logs', ['result' => 'invalid_token', 'invitation_id' => null]);
    }

    public function test_invitation_from_another_event_is_rejected(): void
    {
        $otherEvent = Event::factory()->active()->create();
        [, $token] = $this->invitation([], $otherEvent);

        $this->scan($token)->assertJson(['status' => 'wrong_event'])->assertJsonMissingPath('guest');
        $this->assertDatabaseCount('attendance_movements', 0);
    }

    public function test_inactive_event_rejects_check_in(): void
    {
        [, $token] = $this->invitation();
        $this->event->update(['status' => 'closed']);

        $this->scan($token)->assertJson(['status' => 'event_inactive']);
    }

    public function test_revoked_and_expired_invitations_are_rejected(): void
    {
        [$revoked, $revokedToken] = $this->invitation();
        $revoked->update(['status' => InvitationStatus::Revoked]);
        $this->scan($revokedToken)->assertJson(['status' => 'revoked']);

        [$expired, $expiredToken] = $this->invitation();
        $expired->update(['expires_at' => now()->subMinute()]);
        $this->scan($expiredToken)->assertJson(['status' => 'expired']);
    }

    public function test_family_invitation_requires_attendee_selection_and_respects_quota(): void
    {
        [$invitation, $token] = $this->invitation(['Budi', 'Siti', 'Rina', 'Doni']);
        $ids = $invitation->attendees()->pluck('id')->all();

        $this->scan($token)->assertJson(['status' => 'select_attendees', 'eligible_ids' => $ids]);
        $this->assertDatabaseCount('attendance_movements', 0);

        $this->scan($token, ['attendee_ids' => [$ids[0], $ids[1]]])
            ->assertJson(['status' => 'valid', 'attendee_count' => 2]);

        $this->scan($token)->assertJson(['status' => 'select_attendees', 'eligible_ids' => [$ids[2], $ids[3]]]);

        $this->scan($token, ['attendee_ids' => [$ids[0], $ids[2]]])->assertJson(['status' => 'quota_exceeded']);
        $this->assertDatabaseCount('attendance_movements', 2);

        $this->scan($token, ['attendee_ids' => [999999]])->assertJson(['status' => 'quota_exceeded']);
    }

    public function test_last_remaining_family_member_is_checked_in_without_selection(): void
    {
        [$invitation, $token] = $this->invitation(['Budi', 'Siti']);
        $ids = $invitation->attendees()->pluck('id')->all();

        $this->scan($token, ['attendee_ids' => [$ids[0]]])->assertJson(['status' => 'valid']);
        $this->scan($token)->assertJson(['status' => 'valid', 'processed' => ['Siti']]);
        $this->scan($token)->assertJson(['status' => 'already_inside']);
    }

    public function test_guest_can_leave_and_re_enter(): void
    {
        [$invitation, $token] = $this->invitation();

        $this->scan($token, ['direction' => 'out'])->assertJson(['status' => 'not_inside']);
        $this->scan($token)->assertJson(['status' => 'valid']);

        $firstCheckIn = $invitation->attendees()->first()->first_checked_in_at;

        $this->travel(30)->minutes();

        $this->scan($token, ['direction' => 'out'])->assertJson(['status' => 'valid', 'direction' => 'out']);
        $this->assertSame(PresenceStatus::Outside, $invitation->attendees()->first()->presence_status);

        $this->scan($token)->assertJson(['status' => 'valid', 'direction' => 'in']);

        $attendee = $invitation->attendees()->first();
        $this->assertSame(PresenceStatus::Inside, $attendee->presence_status);
        $this->assertEquals($firstCheckIn, $attendee->first_checked_in_at, 'First arrival time must not change on re-entry.');
        $this->assertDatabaseCount('attendance_movements', 3);
    }

    public function test_re_entry_can_be_disabled_per_event(): void
    {
        $this->event->update(['allow_reentry' => false]);
        [, $token] = $this->invitation();

        $this->scan($token)->assertJson(['status' => 'valid']);
        $this->scan($token, ['direction' => 'out'])->assertJson(['status' => 'valid']);
        $this->scan($token)->assertJson(['status' => 'reentry_not_allowed']);
    }

    public function test_retry_with_same_idempotency_key_does_not_record_twice(): void
    {
        [, $token] = $this->invitation();

        $first = $this->scan($token, ['idempotency_key' => 'abc-123'])->assertJson(['status' => 'valid'])->json();
        $retry = $this->scan($token, ['idempotency_key' => 'abc-123'])->assertJson(['status' => 'valid', 'replayed' => true])->json();

        $this->assertSame($first['checked_at'], $retry['checked_at']);
        $this->assertDatabaseCount('attendance_movements', 1);
        $this->assertSame(1, ScanLog::query()->count());
    }

    public function test_officer_not_assigned_to_event_is_forbidden(): void
    {
        [, $token] = $this->invitation();
        $stranger = User::factory()->create();

        $this->scan($token, [], $stranger)->assertForbidden();
        $this->assertDatabaseCount('attendance_movements', 0);
    }

    public function test_gate_must_belong_to_event(): void
    {
        [, $token] = $this->invitation();
        $foreignGate = Event::factory()->create()->gates()->create(['name' => 'Lain']);

        $this->scan($token, ['gate_id' => $foreignGate->id])->assertUnprocessable()->assertJsonValidationErrors('gate_id');
    }

    public function test_guest_cannot_use_scan_api(): void
    {
        $this->postJson(route('api.check-ins.scan'), ['event_id' => $this->event->id, 'token' => 'x'])->assertUnauthorized();
    }

    public function test_manual_search_finds_invitation_by_attendee_name(): void
    {
        [$invitation] = $this->invitation(['Budi', 'Siti Aminah']);

        $this->actingAs($this->officer)
            ->getJson(route('api.invitations.search', ['event' => $this->event, 'q' => 'aminah']))
            ->assertOk()
            ->assertJsonPath('data.0.code', $invitation->code)
            ->assertJsonPath('data.0.quota', 2);
    }

    public function test_token_is_stored_hashed_not_plain(): void
    {
        [$invitation, $token] = $this->invitation();

        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertDatabaseMissing('invitations', ['token_hash' => $token]);
        $this->assertGreaterThanOrEqual(40, strlen($token));
        $this->assertSame(1, Guest::query()->count());
    }
}
