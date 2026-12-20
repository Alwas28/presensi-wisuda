<?php

namespace Database\Seeders;

use App\Models\EventType;
use Illuminate\Database\Seeder;

class EventTypeSeeder extends Seeder
{
    /**
     * Event type presets based on the product blueprint.
     */
    public function run(): void
    {
        $types = [
            [
                'code' => 'wisuda',
                'name' => 'Wisuda',
                'description' => 'Wisudawan beserta pendamping keluarga.',
                'category_template' => ['Wisudawan', 'Pendamping', 'Undangan VIP', 'Senat'],
                'field_template' => [
                    ['key' => 'nim', 'label' => 'NIM', 'field_type' => 'text', 'is_required' => true],
                    ['key' => 'fakultas', 'label' => 'Fakultas', 'field_type' => 'text', 'is_required' => false],
                    ['key' => 'program_studi', 'label' => 'Program Studi', 'field_type' => 'text', 'is_required' => false],
                    ['key' => 'nomor_kursi', 'label' => 'Nomor Kursi', 'field_type' => 'text', 'is_required' => false],
                ],
            ],
            [
                'code' => 'pernikahan',
                'name' => 'Pernikahan',
                'description' => 'Resepsi pernikahan dengan undangan keluarga.',
                'category_template' => ['Keluarga', 'Kerabat', 'Teman', 'VIP'],
                'field_template' => [
                    ['key' => 'pihak', 'label' => 'Tamu Pihak', 'field_type' => 'select', 'is_required' => false, 'options' => ['Mempelai Pria', 'Mempelai Wanita']],
                    ['key' => 'kelompok_meja', 'label' => 'Kelompok Meja', 'field_type' => 'text', 'is_required' => false],
                ],
            ],
            [
                'code' => 'seminar',
                'name' => 'Seminar / Workshop',
                'description' => 'Seminar, kuliah umum, pelatihan, dan workshop.',
                'category_template' => ['Peserta', 'Pemateri', 'Panitia'],
                'field_template' => [
                    ['key' => 'instansi', 'label' => 'Instansi', 'field_type' => 'text', 'is_required' => false],
                    ['key' => 'jabatan', 'label' => 'Jabatan', 'field_type' => 'text', 'is_required' => false],
                    ['key' => 'jenis_peserta', 'label' => 'Jenis Peserta', 'field_type' => 'select', 'is_required' => false, 'options' => ['Umum', 'Mahasiswa', 'Dosen']],
                ],
            ],
            [
                'code' => 'reuni',
                'name' => 'Reuni',
                'description' => 'Reuni alumni atau komunitas.',
                'category_template' => ['Alumni', 'Tamu'],
                'field_template' => [
                    ['key' => 'angkatan', 'label' => 'Angkatan', 'field_type' => 'number', 'is_required' => false],
                    ['key' => 'kelas', 'label' => 'Kelas', 'field_type' => 'text', 'is_required' => false],
                    ['key' => 'komunitas', 'label' => 'Komunitas', 'field_type' => 'text', 'is_required' => false],
                ],
            ],
            [
                'code' => 'rapat',
                'name' => 'Rapat / Sosialisasi',
                'description' => 'Rapat, sosialisasi, dan seremoni instansi.',
                'category_template' => ['Pimpinan', 'Peserta', 'Narasumber'],
                'field_template' => [
                    ['key' => 'instansi', 'label' => 'Instansi', 'field_type' => 'text', 'is_required' => false],
                    ['key' => 'jabatan', 'label' => 'Jabatan', 'field_type' => 'text', 'is_required' => false],
                    ['key' => 'unit_kerja', 'label' => 'Unit Kerja', 'field_type' => 'text', 'is_required' => false],
                ],
            ],
        ];

        foreach ($types as $type) {
            EventType::query()->updateOrCreate(['code' => $type['code']], $type);
        }
    }
}
