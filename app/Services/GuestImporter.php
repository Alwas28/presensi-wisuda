<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventField;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as SpreadsheetDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class GuestImporter
{
    /**
     * Column aliases for the core guest attributes.
     *
     * @var array<string, array<int, string>>
     */
    private const CoreColumns = [
        'name' => ['name', 'nama', 'nama_tamu'],
        'phone' => ['phone', 'telepon', 'no_hp', 'hp', 'whatsapp', 'wa'],
        'email' => ['email', 'e_mail'],
        'category' => ['category', 'kategori'],
        'attendees' => ['anggota', 'members', 'attendees', 'nama_anggota'],
        'count' => ['jumlah', 'jumlah_orang', 'kuota'],
        'notes' => ['notes', 'catatan', 'keterangan'],
    ];

    public function __construct(private GuestService $guests) {}

    /**
     * Read and validate a spreadsheet without saving anything.
     *
     * @return array{rows: array<int, array{line: int, data: array<string, mixed>, errors: array<int, string>}>, valid: int, invalid: int}
     */
    public function preview(Event $event, string $path): array
    {
        $records = $this->readRows($path);
        $fields = $event->fields()->get();
        $columnMap = $this->columnMap($records['headers'], $fields);

        $rows = [];

        foreach ($records['rows'] as $line => $cells) {
            $row = $this->mapRow($cells, $columnMap, $fields);

            if ($this->isEmptyRow($row)) {
                continue;
            }

            $rows[] = ['line' => $line, 'data' => $row, 'errors' => $this->validateRow($row, $fields, $event)];
        }

        $invalid = count(array_filter($rows, fn (array $row): bool => $row['errors'] !== []));

        return ['rows' => $rows, 'valid' => count($rows) - $invalid, 'invalid' => $invalid];
    }

    /**
     * Save all valid rows from a preview.
     *
     * @param  array<int, array{line: int, data: array<string, mixed>, errors: array<int, string>}>  $rows
     */
    public function import(Event $event, array $rows): int
    {
        $fields = $event->fields()->get();
        $categories = $event->categories()->get()->keyBy(fn ($category): string => Str::lower($category->name));
        $imported = 0;

        foreach ($rows as $row) {
            if ($row['errors'] !== []) {
                continue;
            }

            $data = $row['data'];
            $categoryId = null;

            if (filled($data['category'])) {
                $key = Str::lower($data['category']);
                $categories[$key] ??= $event->categories()->create(['name' => $data['category']]);
                $categoryId = $categories[$key]->id;
            }

            $fieldValues = [];

            foreach ($fields as $field) {
                $fieldValues[$field->id] = $data['fields'][$field->key] ?? null;
            }

            $this->guests->save(
                $event,
                null,
                [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'],
                    'guest_category_id' => $categoryId,
                    'notes' => $data['notes'],
                ],
                $fieldValues,
                $event->named_attendees
                    ? GuestService::parseAttendeeList($data['attendees'])
                    : GuestService::unnamedSeats(null, $data['name'], filled($data['count'] ?? null) ? (int) $data['count'] : $event->max_attendees_per_invitation),
            );

            $imported++;
        }

        AuditLogger::log('guest.imported', "{$imported} tamu diimpor ke event {$event->name}", $event);

        return $imported;
    }

    /**
     * Build an import template including the event's custom fields.
     */
    public function template(Event $event): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Tamu');

        $fields = $event->fields()->get();
        $people = $event->named_attendees ? 'anggota' : 'jumlah';
        $headers = ['nama', 'telepon', 'email', 'kategori', $people, ...$fields->pluck('key')->all(), 'catatan'];
        $sheet->fromArray($headers, null, 'A1');

        $sample = ['Bapak Andi', '081234567890', 'andi@example.com', 'VIP', $event->named_attendees ? 'Bapak Andi; Ibu Sari (istri)' : $event->max_attendees_per_invitation];
        foreach ($fields as $field) {
            $sample[] = $field->options[0] ?? '';
        }
        $sample[] = '';
        $sheet->fromArray($sample, null, 'A2');

        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
        }

        $help = $spreadsheet->createSheet();
        $help->setTitle('Petunjuk');
        $help->fromArray([
            ['Kolom', 'Keterangan'],
            ['nama', 'Wajib. Nama tamu / nama undangan.'],
            ['telepon', 'Opsional.'],
            ['email', 'Opsional.'],
            ['kategori', 'Opsional. Kategori baru dibuat otomatis.'],
            $event->named_attendees
                ? ['anggota', 'Nama setiap orang dalam undangan, pisahkan dengan titik koma (;). Hubungan boleh ditulis dalam kurung. Kosongkan untuk undangan 1 orang (memakai nama tamu).']
                : ['jumlah', "Jumlah orang dalam undangan, 1 sampai {$event->max_attendees_per_invitation}. Kosongkan untuk {$event->max_attendees_per_invitation} orang."],
            ...$fields->map(fn (EventField $field): array => [$field->key, $field->label.($field->is_required ? ' (wajib)' : '').($field->options ? ' Pilihan: '.implode(', ', $field->options) : '')])->all(),
            ['catatan', 'Opsional.'],
        ], null, 'A1');
        $help->getColumnDimension('A')->setAutoSize(true);
        $help->getColumnDimension('B')->setWidth(110);
        $help->getStyle('A1:B1')->getFont()->setBold(true);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private function readRows(string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $data = $sheet->toArray(null, true, false, false);

        $headers = array_map(fn ($header): string => Str::snake(Str::lower(trim((string) $header))), array_shift($data) ?? []);

        $rows = [];
        foreach ($data as $index => $cells) {
            $rows[$index + 2] = $cells;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * @param  array<int, string>  $headers
     * @param  Collection<int, EventField>  $fields
     * @return array<string, int>
     */
    private function columnMap(array $headers, $fields): array
    {
        $map = [];

        foreach (self::CoreColumns as $attribute => $aliases) {
            foreach ($headers as $index => $header) {
                if (in_array($header, $aliases, true)) {
                    $map[$attribute] = $index;
                    break;
                }
            }
        }

        foreach ($fields as $field) {
            foreach ($headers as $index => $header) {
                if ($header === $field->key || $header === Str::snake(Str::lower($field->label))) {
                    $map['field:'.$field->key] = $index;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<string, int>  $columnMap
     * @param  Collection<int, EventField>  $fields
     * @return array<string, mixed>
     */
    private function mapRow(array $cells, array $columnMap, $fields): array
    {
        $value = function (string $key) use ($cells, $columnMap): ?string {
            if (! isset($columnMap[$key])) {
                return null;
            }

            $cell = $cells[$columnMap[$key]] ?? null;

            return $cell === null ? null : trim((string) $cell);
        };

        $row = [];
        foreach (array_keys(self::CoreColumns) as $attribute) {
            $row[$attribute] = $value($attribute);
        }

        if ($row['phone'] !== null && preg_match('/^8\d{7,13}$/', $row['phone'])) {
            $row['phone'] = '0'.$row['phone'];
        }

        $row['fields'] = [];
        foreach ($fields as $field) {
            $fieldValue = $value('field:'.$field->key);

            if ($field->field_type->value === 'date' && is_numeric($fieldValue)) {
                $fieldValue = SpreadsheetDate::excelToDateTimeObject((float) $fieldValue)->format('Y-m-d');
            }

            $row['fields'][$field->key] = $fieldValue;
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isEmptyRow(array $row): bool
    {
        return collect($row)->except('fields')->filter(fn ($value): bool => filled($value))->isEmpty()
            && collect($row['fields'])->filter(fn ($value): bool => filled($value))->isEmpty();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, EventField>  $fields
     * @return array<int, string>
     */
    private function validateRow(array $row, $fields, Event $event): array
    {
        $maxAttendees = $event->max_attendees_per_invitation;

        $rules = [
            'name' => ['required', 'max:255'],
            'phone' => ['nullable', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'category' => ['nullable', 'max:100'],
        ];
        $attributes = ['name' => 'nama', 'phone' => 'telepon', 'email' => 'email', 'category' => 'kategori'];

        foreach ($fields as $field) {
            $rules['fields.'.$field->key] = $field->validationRules();
            $attributes['fields.'.$field->key] = $field->label;
        }

        $errors = Validator::make($row, $rules, [], $attributes)->errors()->all();

        if (! $event->named_attendees) {
            if (filled($row['count'] ?? null) && ! (ctype_digit((string) $row['count']) && (int) $row['count'] >= 1 && (int) $row['count'] <= $maxAttendees)) {
                $errors[] = "Jumlah orang harus 1 sampai {$maxAttendees}.";
            }
        } elseif (count(GuestService::parseAttendeeList($row['attendees'])) > $maxAttendees) {
            $errors[] = "Jumlah anggota maksimal {$maxAttendees} orang per undangan.";
        }

        return $errors;
    }
}
