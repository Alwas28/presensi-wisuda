<?php

namespace Tests\Feature;

use App\Enums\EventMemberRole;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestService;
use Database\Seeders\EventTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesAndAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(EventTypeSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);

        $this->event = app(EventService::class)->create([
            'event_type_id' => EventType::query()->where('code', 'wisuda')->value('id'),
            'name' => 'Wisuda Uji',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(3),
            'status' => 'active',
            'allow_reentry' => true,
        ], $this->admin);

        app(GuestService::class)->save($this->event, null, ['name' => 'Andi'], [], [['name' => 'Andi'], ['name' => 'Ibu Andi']]);
    }

    public function test_login_page_and_authentication(): void
    {
        auth()->logout();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Masuk');

        $this->post(route('login.store'), ['email' => $this->admin->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_inactive_user_cannot_login(): void
    {
        auth()->logout();
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_event_creation_applies_type_template(): void
    {
        $this->assertSame(['nim', 'fakultas', 'program_studi', 'nomor_kursi'], $this->event->fields()->pluck('key')->all());
        $this->assertContains('Wisudawan', $this->event->categories()->pluck('name')->all());
        $this->assertSame(1, $this->event->gates()->count());
    }

    public function test_admin_pages_render(): void
    {
        $invitation = $this->event->invitations()->first();

        $urls = [
            route('dashboard'),
            route('events.index'),
            route('events.create'),
            route('events.show', $this->event),
            route('events.edit', $this->event),
            route('events.settings', $this->event),
            route('events.settings', ['event' => $this->event, 'tab' => 'members']),
            route('events.guests', $this->event),
            route('events.guests.import', $this->event),
            route('events.invitations.show', [$this->event, $invitation]),
            route('events.invitations.print', $this->event),
            route('events.invitations.labels', $this->event),
            route('events.reports', $this->event),
            route('events.reports', ['event' => $this->event, 'view' => 'scans']),
            route('events.reports', ['event' => $this->event, 'view' => 'recap']),
            route('scanner.index'),
            route('scanner.show', $this->event),
            route('admin.users'),
            route('admin.event-types'),
            route('admin.settings'),
            route('admin.audit-logs'),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_invitation_labels_show_name_nim_and_study_program(): void
    {
        $fields = $this->event->fields()->pluck('id', 'key');
        $budi = app(GuestService::class)->save($this->event, null, ['name' => 'Budi Santoso'], [
            $fields['nim'] => 'G2A121007',
            $fields['program_studi'] => 'Teknik Informatika',
        ], [['name' => 'Budi Santoso']]);

        $this->get(route('events.invitations.labels', ['event' => $this->event, 'ids' => $budi->invitation->id]))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('G2A121007')
            ->assertSee('Teknik Informatika')
            ->assertSee("Orang Tua/Wali\nWisudawan/Wisudawati", false)
            ->assertDontSee($budi->invitation->code)
            ->assertSee('width: 75mm; height: 38mm;', false)
            ->assertSee('size: 154mm 200mm', false)
            ->assertDontSee('Andi');

        $this->get(route('events.invitations.labels', ['event' => $this->event, 'kertas' => 'a4', 'lebar' => 80, 'tinggi' => 40]))
            ->assertOk()
            ->assertSee('Andi')
            ->assertSee('width: 80mm; height: 40mm;', false)
            ->assertSee('size: 210mm 297mm', false);
    }

    public function test_sticker_menu_lists_only_manageable_events(): void
    {
        $other = Event::factory()->create(['name' => 'Seminar Lain']);

        $this->get(route('dashboard'))->assertSee(route('labels.index'));
        $this->get(route('labels.index'))->assertOk()->assertSee('Wisuda Uji')->assertSee('Seminar Lain');

        $member = User::factory()->eventAdmin()->create();
        $this->event->members()->create(['user_id' => $member->id, 'role' => EventMemberRole::Admin]);
        $other->members()->create(['user_id' => $member->id, 'role' => EventMemberRole::Officer]);
        $this->actingAs($member);

        $this->get(route('labels.index'))
            ->assertOk()
            ->assertSee(route('events.invitations.labels', $this->event))
            ->assertDontSee('Seminar Lain');

        $officer = User::factory()->create();
        $this->event->members()->create(['user_id' => $officer->id, 'role' => EventMemberRole::Officer]);
        $this->actingAs($officer);

        $this->get(route('dashboard'))->assertDontSee(route('labels.index'));
        $this->get(route('labels.index'))->assertForbidden();
    }

    public function test_vip_card_shows_only_qr_name_and_category(): void
    {
        $vip = $this->event->categories()->firstOrCreate(['name' => 'Undangan VIP']);
        $governor = app(GuestService::class)->save($this->event, null, ['name' => 'Gubernur Sulawesi Tenggara', 'guest_category_id' => $vip->id], [], []);
        $this->event->update(['venue' => 'Hotel Azizah']);

        $this->get(route('events.invitations.print', ['event' => $this->event, 'ids' => $governor->invitation->id]))
            ->assertOk()
            ->assertSee('Gubernur Sulawesi Tenggara')
            ->assertSee('Undangan VIP')
            ->assertSee('<svg', false)
            ->assertDontSee('Hotel Azizah')
            ->assertDontSee($governor->invitation->code)
            ->assertDontSee('Tunjukkan QR ini');

        $this->get(route('events.invitations.print', ['event' => $this->event, 'ids' => $this->event->invitations()->first()->id]))
            ->assertOk()
            ->assertSee('Hotel Azizah')
            ->assertSee('Tunjukkan QR ini');
    }

    public function test_downloads_work(): void
    {
        $invitation = $this->event->invitations()->first();

        $this->get(route('events.invitations.qr', [$this->event, $invitation, 'png']))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('events.invitations.qr', [$this->event, $invitation, 'svg']))->assertOk();
        $this->get(route('events.guests.template', $this->event))->assertOk()->assertDownload();
        $this->get(route('events.reports.export', $this->event))->assertOk()->assertDownload();
    }

    public function test_public_invitation_page_uses_token(): void
    {
        auth()->logout();
        $invitation = $this->event->invitations()->first();

        $this->get($invitation->publicUrl())->assertOk()->assertSee('Andi')->assertSee($invitation->code);
        $this->get('/i/tokensalah123')->assertNotFound();
    }

    public function test_public_page_shows_alumni_information_only_to_visitors_not_logged_in(): void
    {
        $fields = $this->event->fields()->pluck('id', 'key');
        $budi = app(GuestService::class)->save($this->event, null, ['name' => 'Budi Santoso', 'phone' => '081234567890'], [
            $fields['nim'] => 'G2A121007',
            $fields['fakultas'] => 'Teknik',
            $fields['program_studi'] => 'Teknik Informatika',
            $fields['nomor_kursi'] => 'KURSI-77',
        ], [['name' => 'Budi Santoso']]);
        $url = $budi->invitation->publicUrl();

        $this->get($url)->assertOk()->assertDontSee('Informasi Alumni');

        $this->getJson(route('api.invitations.search', ['event' => $this->event, 'q' => 'G2A121007']))
            ->assertOk()->assertJsonPath('data.0.name', 'Budi Santoso');

        auth()->logout();

        $this->get($url)->assertOk()
            ->assertSee('Informasi Alumni')
            ->assertSee('Budi Santoso')
            ->assertSee('G2A121007')
            ->assertSee('Teknik Informatika')
            ->assertDontSee('081234567890')
            ->assertDontSee('KURSI-77')
            ->assertSee($url.'/pdf');
    }

    public function test_visitor_can_save_the_invitation_as_pdf(): void
    {
        $invitation = $this->event->invitations()->first();
        $invitation->guest->update(['name' => 'Andi (Putra) '.str_repeat('Nurhidayatullah ', 12)]);
        auth()->logout();

        $response = $this->get($invitation->publicUrl().'/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload();
        $this->assertStringStartsWith('%PDF-1.4', $response->getContent());

        $this->get('/i/tokensalah123/pdf')->assertNotFound();

        $invitation->update(['status' => 'revoked']);
        $this->get($invitation->publicUrl().'/pdf')->assertNotFound();
        $this->get($invitation->publicUrl())->assertOk()->assertDontSee('Simpan sebagai PDF');
    }

    public function test_officer_can_scan_but_not_manage(): void
    {
        $officer = User::factory()->create();
        $this->event->members()->create(['user_id' => $officer->id, 'role' => EventMemberRole::Officer]);
        $this->actingAs($officer);

        $this->get(route('scanner.show', $this->event))->assertOk();
        $this->get(route('events.show', $this->event))->assertOk();
        $this->get(route('events.guests', $this->event))->assertForbidden();
        $this->get(route('events.settings', $this->event))->assertForbidden();
        $this->get(route('events.invitations.labels', $this->event))->assertForbidden();
        $this->get(route('events.reports.export', $this->event))->assertForbidden();
        $this->get(route('admin.users'))->assertForbidden();
        $this->get(route('events.create'))->assertForbidden();
    }

    public function test_event_admin_manages_only_assigned_events(): void
    {
        $eventAdmin = User::factory()->eventAdmin()->create();
        $other = Event::factory()->create();
        $this->event->members()->create(['user_id' => $eventAdmin->id, 'role' => EventMemberRole::Admin]);
        $this->actingAs($eventAdmin);

        $this->get(route('events.guests', $this->event))->assertOk();
        $this->get(route('events.show', $other))->assertForbidden();
        $this->get(route('scanner.show', $other))->assertForbidden();
        $this->get(route('events.index'))->assertOk()->assertSee($this->event->name)->assertDontSee($other->name);
    }
}
