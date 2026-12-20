<?php

namespace App\Livewire\Admin;

use App\Enums\FieldType;
use App\Models\EventType;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Jenis Event')]
class EventTypes extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $code = '';

    public string $description = '';

    public string $categories = '';

    /** @var array<int, array{key: string, label: string, field_type: string, is_required: bool, options: string}> */
    public array $fields = [];

    public function hydrate(): void
    {
        Gate::authorize('admin');
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $typeId): void
    {
        $type = EventType::query()->findOrFail($typeId);

        $this->resetForm();
        $this->editingId = $type->id;
        $this->name = $type->name;
        $this->code = $type->code;
        $this->description = (string) $type->description;
        $this->categories = implode(', ', $type->category_template ?? []);
        $this->fields = collect($type->field_template ?? [])->map(fn (array $field): array => [
            'key' => $field['key'],
            'label' => $field['label'],
            'field_type' => $field['field_type'] ?? 'text',
            'is_required' => (bool) ($field['is_required'] ?? false),
            'options' => implode(', ', $field['options'] ?? []),
        ])->all();
        $this->showForm = true;
    }

    public function addField(): void
    {
        $this->fields[] = ['key' => '', 'label' => '', 'field_type' => 'text', 'is_required' => false, 'options' => ''];
    }

    public function removeField(int $index): void
    {
        unset($this->fields[$index]);
        $this->fields = array_values($this->fields);
    }

    public function save(): void
    {
        $this->code = Str::slug($this->code ?: $this->name, '_');

        foreach ($this->fields as $index => $field) {
            if (trim($field['key']) === '' && trim($field['label']) !== '') {
                $this->fields[$index]['key'] = Str::snake(Str::ascii(Str::lower(trim($field['label']))));
            }
        }

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'max:50', Rule::unique('event_types', 'code')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:500'],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.key' => ['required', 'regex:/^[a-z][a-z0-9_]*$/', 'max:60', 'distinct'],
            'fields.*.field_type' => ['required', Rule::enum(FieldType::class)],
        ], [], ['name' => 'nama', 'code' => 'kode', 'fields.*.label' => 'label field', 'fields.*.key' => 'kunci field']);

        $data = [
            'name' => trim($this->name),
            'code' => $this->code,
            'description' => $this->description ?: null,
            'category_template' => collect(explode(',', $this->categories))->map(fn (string $item): string => trim($item))->filter()->unique()->values()->all(),
            'field_template' => collect($this->fields)->map(fn (array $field): array => [
                'key' => $field['key'],
                'label' => trim($field['label']),
                'field_type' => $field['field_type'],
                'is_required' => (bool) $field['is_required'],
                'options' => $field['field_type'] === 'select'
                    ? collect(explode(',', $field['options']))->map(fn (string $item): string => trim($item))->filter()->values()->all()
                    : null,
            ])->all(),
        ];

        $type = EventType::query()->updateOrCreate(['id' => $this->editingId], $data);
        AuditLogger::log('event_type.saved', "Jenis event {$type->name} disimpan", $type);

        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('notify', message: 'Jenis event disimpan. Perubahan template berlaku untuk event baru.');
    }

    public function delete(int $typeId): void
    {
        $type = EventType::query()->withCount('events')->findOrFail($typeId);

        if ($type->events_count > 0) {
            $this->dispatch('notify', message: 'Jenis event masih dipakai oleh event lain.', type: 'error');

            return;
        }

        $type->delete();
        $this->dispatch('notify', message: 'Jenis event dihapus.');
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'code', 'description', 'categories', 'fields']);
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.event-types', [
            'types' => EventType::query()->withCount('events')->orderBy('name')->get(),
            'fieldTypes' => FieldType::cases(),
        ]);
    }
}
