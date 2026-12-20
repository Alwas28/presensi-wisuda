<?php

namespace Database\Seeders;

use App\Enums\EventMemberRole;
use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestService;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    /**
     * Demo graduation event with an officer account for trying the scanner.
     */
    public function run(EventService $events, GuestService $guests): void
    {
        if (Event::query()->where('name', 'Wisuda Demo Periode I 2026')->exists()) {
            return;
        }

        $admin = User::query()->where('role', UserRole::Admin)->firstOrFail();

        $officer = User::query()->firstOrCreate(
            ['email' => 'petugas@presensi.test'],
            ['name' => 'Petugas Gerbang', 'password' => 'password', 'role' => UserRole::Officer],
        );

        $event = $events->create([
            'event_type_id' => EventType::query()->where('code', 'wisuda')->value('id'),
            'name' => 'Wisuda Demo Periode I 2026',
            'venue' => 'Auditorium UM Kendari',
            'description' => "Mohon hadir 30 menit sebelum acara dimulai.\nPakaian: toga untuk wisudawan, batik untuk pendamping.",
            'starts_at' => now()->addDays(3)->setTime(8, 0),
            'ends_at' => now()->addDays(3)->setTime(12, 0),
            'status' => EventStatus::Active,
            'allow_reentry' => true,
        ], $admin);

        $event->gates()->create(['name' => 'Pintu Samping']);
        $event->members()->create(['user_id' => $officer->id, 'role' => EventMemberRole::Officer]);

        $fields = $event->fields()->get()->keyBy('key');
        $categories = $event->categories()->get()->keyBy('name');

        $graduates = [
            ['Andi Saputra', '2101001', 'Teknik', 'Informatika', ['Ibu Rahma (ibu)']],
            ['Siti Nurhaliza', '2101002', 'Ekonomi', 'Manajemen', ['Bapak Halim (ayah)']],
            ['Muhammad Rizki', '2101003', 'Teknik', 'Teknik Sipil', ['Ibu Wati (ibu)']],
            ['Dewi Lestari', '2101004', 'Keguruan', 'PGSD', []],
            ['Fajar Ramadhan', '2101005', 'Pertanian', 'Agribisnis', ['Bapak Ramli (ayah)']],
        ];

        foreach ($graduates as $index => [$name, $nim, $faculty, $program, $family]) {
            $guests->save(
                $event,
                null,
                ['name' => $name, 'phone' => '0812345678'.str_pad((string) $index, 2, '0', STR_PAD_LEFT), 'guest_category_id' => $categories['Wisudawan']->id ?? null],
                [
                    $fields['nim']->id => $nim,
                    $fields['fakultas']->id => $faculty,
                    $fields['program_studi']->id => $program,
                    $fields['nomor_kursi']->id => 'A-'.($index + 1),
                ],
                [
                    ['name' => $name, 'relationship' => 'Wisudawan'],
                    ...array_map(fn (string $member): array => GuestService::parseAttendeeList($member)[0], $family),
                ],
            );
        }

        $guests->save($event, null, ['name' => 'Prof. Dr. Rektor', 'guest_category_id' => $categories['Undangan VIP']->id ?? null], [$fields['nim']->id => '-'], []);
    }
}
