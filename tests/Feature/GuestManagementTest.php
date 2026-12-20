<?php

namespace Tests\Feature;

use App\Enums\EventMemberRole;
use App\Enums\MovementDirection;
use App\Livewire\Guests\GuestIndex;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use App\Services\CheckInService;
use App\Services\EventService;
use App\Services\GuestImporter;
use App\Services\GuestService;
use Database\Seeders\EventTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class GuestManagementTest extends TestCase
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
            'starts_at' => now(),
            'ends_at' => now()->addHours(3),
            'status' => 'active',
            'allow_reentry' => true,
            'max_attendees_per_invitation' => 5,
            'named_attendees' => true,
        ], $this->admin);
    }

    public function test_graduation_without_names_records_only_the_number_of_people(): void
    {
        $this->event->update(['named_attendees' => false, 'max_attendees_per_invitation' => 2]);
        $nim = $this->event->fields()->where('key', 'nim')->first();

        Livewire::test(GuestIndex::class, ['event' => $this->event])
            ->call('create')
            ->assertSet('attendeeCount', 2)
            ->set('form.name', 'Andi Saputra')
            ->set('fieldValues.'.$nim->id, '2101001')
            ->call('save')
            ->assertHasNoErrors();

        $guest = $this->event->guests()->with('invitation.attendees')->first();
        $seats = $guest->invitation->attendees;
        $this->assertSame(['Andi Saputra', 'Andi Saputra'], $seats->pluck('name')->all());
        $this->assertSame(['Orang ke-1', 'Orang ke-2'], $seats->pluck('relationship')->all());

        app(CheckInService::class)->process(
            $this->admin, $this->event, null, $guest->invitation->code,
            MovementDirection::In, [$seats[0]->id, $seats[1]->id],
        );

        Livewire::test(GuestIndex::class, ['event' => $this->event])
            ->call('edit', $guest->id)
            ->set('form.name', 'Andi Saputra, S.Kom.')
            ->set('attendeeCount', 1)
            ->call('save')
            ->assertHasErrors('attendeeCount')
            ->set('attendeeCount', 2)
            ->call('save')
            ->assertHasNoErrors();

        $renamed = $guest->invitation->attendees()->get();
        $this->assertSame($seats->pluck('id')->all(), $renamed->pluck('id')->all());
        $this->assertSame(['Andi Saputra, S.Kom.', 'Andi Saputra, S.Kom.'], $renamed->pluck('name')->all());
        $this->assertNotNull($renamed[1]->first_checked_in_at);
    }

    public function test_graduation_import_reads_the_number_of_people(): void
    {
        $this->event->update(['named_attendees' => false, 'max_attendees_per_invitation' => 2]);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['nama', 'jumlah', 'nim'],
            ['Andi', '1', '111'],
            ['Budi', '', '222'],
            ['Cici', '3', '333'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $importer = app(GuestImporter::class);
        $preview = $importer->preview($this->event, $path);

        $this->assertSame([4], collect($preview['rows'])->filter(fn ($row) => $row['errors'] !== [])->pluck('line')->values()->all());
        $this->assertSame(2, $importer->import($this->event, $preview['rows']));

        $counts = $this->event->guests()->with('invitation.attendees')->get()->mapWithKeys(fn ($guest) => [$guest->name => $guest->invitation->attendees->count()]);
        $this->assertSame(['Andi' => 1, 'Budi' => 2], $counts->sortKeys()->all());

        @unlink($path);
    }

    public function test_guest_form_creates_guest_with_family_members_and_custom_fields(): void
    {
        $nim = $this->event->fields()->where('key', 'nim')->first();

        Livewire::test(GuestIndex::class, ['event' => $this->event])
            ->call('create')
            ->set('form.name', 'Andi Saputra')
            ->set('fieldValues.'.$nim->id, '2101001')
            ->set('attendees', [
                ['id' => null, 'name' => 'Andi Saputra', 'relationship' => 'Wisudawan', 'locked' => false],
                ['id' => null, 'name' => 'Ibu Rahma', 'relationship' => 'Ibu', 'locked' => false],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $guest = $this->event->guests()->with('invitation.attendees', 'fieldValues')->first();
        $this->assertSame('Andi Saputra', $guest->name);
        $this->assertSame('2101001', $guest->fieldValueMap()[$nim->id]);
        $this->assertSame(['Andi Saputra', 'Ibu Rahma'], $guest->invitation->attendees->pluck('name')->all());
    }

    public function test_required_custom_field_is_validated(): void
    {
        $nim = $this->event->fields()->where('key', 'nim')->first();

        Livewire::test(GuestIndex::class, ['event' => $this->event])
            ->call('create')
            ->set('form.name', 'Tanpa NIM')
            ->call('save')
            ->assertHasErrors('fieldValues.'.$nim->id);
    }

    public function test_attendee_with_attendance_history_cannot_be_removed(): void
    {
        $guest = app(GuestService::class)->save($this->event, null, ['name' => 'Budi'], [], [['name' => 'Budi'], ['name' => 'Siti']]);
        $invitation = $guest->invitation;
        $attendees = $invitation->attendees;

        app(CheckInService::class)->process(
            $this->admin, $this->event, null, $invitation->code,
            MovementDirection::In, [$attendees[0]->id],
        );

        $this->expectException(ValidationException::class);

        app(GuestService::class)->save($this->event, $guest->fresh(), ['name' => 'Budi'], [], [['id' => $attendees[1]->id, 'name' => 'Siti']]);
    }

    public function test_excel_import_previews_errors_and_imports_valid_rows(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['nama', 'telepon', 'email', 'kategori', 'anggota', 'nim', 'program_studi'],
            ['Bapak Andi', '081234567890', 'andi@example.com', 'VIP', 'Bapak Andi; Ibu Sari (istri)', '111', 'Informatika'],
            ['', '0812', '', '', '', '222', ''],
            ['Rina', '', 'bukan-email', '', '', '333', ''],
            ['Keluarga Budi', '81234567892', '', 'Keluarga', 'Budi; Wati; Doni; Tono; Ani', '444', ''],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $importer = app(GuestImporter::class);
        $preview = $importer->preview($this->event, $path);

        $this->assertSame(2, $preview['valid']);
        $this->assertSame(2, $preview['invalid']);
        $this->assertSame([3, 4], collect($preview['rows'])->filter(fn ($row) => $row['errors'] !== [])->pluck('line')->values()->all());

        $this->assertSame(2, $importer->import($this->event, $preview['rows']));

        $family = $this->event->guests()->where('name', 'Keluarga Budi')->with('invitation.attendees', 'category')->first();
        $this->assertSame(5, $family->invitation->attendees->count());
        $this->assertSame('Keluarga', $family->category->name);
        $this->assertSame('081234567892', $family->phone);

        $andi = $this->event->guests()->where('name', 'Bapak Andi')->with('invitation.attendees')->first();
        $this->assertSame('istri', $andi->invitation->attendees[1]->relationship);

        @unlink($path);
    }

    public function test_officer_cannot_call_guest_component_actions(): void
    {
        $officer = User::factory()->create();
        $this->event->members()->create(['user_id' => $officer->id, 'role' => EventMemberRole::Officer]);

        $this->actingAs($officer);

        Livewire::test(GuestIndex::class, ['event' => $this->event])->assertForbidden();
    }
}
