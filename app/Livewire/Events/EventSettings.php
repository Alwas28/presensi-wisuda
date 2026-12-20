<?php

namespace App\Livewire\Events;

use App\Enums\EventMemberRole;
use App\Enums\FieldType;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventField;
use App\Models\EventGate;
use App\Models\EventMember;
use App\Models\GuestCategory;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class EventSettings extends Component
{
    public Event $event;

    #[Url]
    public string $tab = 'fields';

    /** Custom field form */
    public ?int $editingFieldId = null;

    public string $fieldLabel = '';

    public string $fieldKey = '';

    public string $fieldType = 'text';

    public bool $fieldRequired = false;

    public string $fieldOptions = '';

    /** Category form */
    public string $categoryName = '';

    public string $categoryColor = '#2f5f93';

    /** Gate form */
    public string $gateName = '';

    /** Member form */
    public ?int $memberUserId = null;

    public string $memberRole = 'officer';

    public function mount(Event $event): void
    {
        Gate::authorize('manage-event', $event);

        $this->event = $event->load('eventType');
    }

    public function hydrate(): void
    {
        Gate::authorize('manage-event', $this->event);
    }

    public function updatedFieldLabel(string $value): void
    {
        if ($this->editingFieldId === null) {
            $this->fieldKey = Str::snake(Str::ascii(Str::lower(trim($value))));
        }
    }

    public function editField(int $fieldId): void
    {
        $field = $this->event->fields()->findOrFail($fieldId);

        $this->editingFieldId = $field->id;
        $this->fieldLabel = $field->label;
        $this->fieldKey = $field->key;
        $this->fieldType = $field->field_type->value;
        $this->fieldRequired = $field->is_required;
        $this->fieldOptions = implode("\n", $field->options ?? []);
    }

    public function cancelField(): void
    {
        $this->reset(['editingFieldId', 'fieldLabel', 'fieldKey', 'fieldType', 'fieldRequired', 'fieldOptions']);
        $this->resetValidation();
    }

    public function saveField(): void
    {
        Gate::authorize('manage-event', $this->event);

        $this->fieldKey = Str::snake(Str::ascii(Str::lower(trim($this->fieldKey))));

        $this->validate([
            'fieldLabel' => ['required', 'string', 'max:100'],
            'fieldKey' => [
                'required', 'regex:/^[a-z][a-z0-9_]*$/', 'max:60',
                Rule::notIn(['nama', 'name', 'telepon', 'phone', 'email', 'kategori', 'category', 'anggota', 'catatan', 'notes']),
                Rule::unique('event_fields', 'key')->where('event_id', $this->event->id)->ignore($this->editingFieldId),
            ],
            'fieldType' => ['required', Rule::enum(FieldType::class)],
            'fieldOptions' => [Rule::requiredIf($this->fieldType === FieldType::Select->value), 'string', 'max:2000'],
        ], [], ['fieldLabel' => 'label', 'fieldKey' => 'kunci', 'fieldOptions' => 'pilihan']);

        $options = $this->fieldType === FieldType::Select->value
            ? collect(preg_split('/[\n,]+/', $this->fieldOptions) ?: [])->map(fn (string $option): string => trim($option))->filter()->unique()->values()->all()
            : null;

        $attributes = [
            'label' => trim($this->fieldLabel),
            'key' => $this->fieldKey,
            'field_type' => $this->fieldType,
            'is_required' => $this->fieldRequired,
            'options' => $options,
        ];

        if ($this->editingFieldId) {
            $this->event->fields()->findOrFail($this->editingFieldId)->update($attributes);
        } else {
            $this->event->fields()->create([...$attributes, 'sort_order' => (int) $this->event->fields()->max('sort_order') + 1]);
        }

        AuditLogger::log('event.field_saved', "Field {$attributes['label']} disimpan", $this->event);

        $this->cancelField();
        $this->dispatch('notify', message: 'Field disimpan.');
    }

    public function moveField(int $fieldId, int $direction): void
    {
        $fields = $this->event->fields()->get()->values();
        $index = $fields->search(fn (EventField $field): bool => $field->id === $fieldId);
        $target = $index + $direction;

        if ($index === false || $target < 0 || $target >= $fields->count()) {
            return;
        }

        $ordered = $fields->all();
        [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

        foreach ($ordered as $position => $field) {
            $field->update(['sort_order' => $position]);
        }
    }

    public function deleteField(int $fieldId): void
    {
        Gate::authorize('manage-event', $this->event);

        $field = $this->event->fields()->findOrFail($fieldId);
        AuditLogger::log('event.field_deleted', "Field {$field->label} dihapus", $this->event);
        $field->delete();

        $this->dispatch('notify', message: 'Field dihapus beserta nilainya.');
    }

    public function addCategory(): void
    {
        $this->validate([
            'categoryName' => ['required', 'string', 'max:100', Rule::unique('guest_categories', 'name')->where('event_id', $this->event->id)],
            'categoryColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [], ['categoryName' => 'nama kategori']);

        $this->event->categories()->create(['name' => trim($this->categoryName), 'color' => $this->categoryColor]);
        $this->reset('categoryName');
        $this->dispatch('notify', message: 'Kategori ditambahkan.');
    }

    public function renameCategory(int $categoryId, string $name): void
    {
        $name = trim($name);

        if ($name === '' || GuestCategory::query()->where('event_id', $this->event->id)->where('name', $name)->whereKeyNot($categoryId)->exists()) {
            $this->dispatch('notify', message: 'Nama kategori tidak valid atau sudah dipakai.', type: 'error');

            return;
        }

        $this->event->categories()->findOrFail($categoryId)->update(['name' => mb_substr($name, 0, 100)]);
    }

    public function deleteCategory(int $categoryId): void
    {
        $this->event->categories()->findOrFail($categoryId)->delete();
        $this->dispatch('notify', message: 'Kategori dihapus. Tamu di kategori ini menjadi tanpa kategori.');
    }

    public function addGate(): void
    {
        $this->validate(['gateName' => ['required', 'string', 'max:100']], [], ['gateName' => 'nama gate']);

        $this->event->gates()->create(['name' => trim($this->gateName)]);
        $this->reset('gateName');
        $this->dispatch('notify', message: 'Gate ditambahkan.');
    }

    public function toggleGate(int $gateId): void
    {
        $gate = EventGate::query()->where('event_id', $this->event->id)->findOrFail($gateId);
        $gate->update(['is_active' => ! $gate->is_active]);
    }

    public function deleteGate(int $gateId): void
    {
        EventGate::query()->where('event_id', $this->event->id)->findOrFail($gateId)->delete();
        $this->dispatch('notify', message: 'Gate dihapus.');
    }

    public function addMember(): void
    {
        $this->validate([
            'memberUserId' => ['required', Rule::exists('users', 'id')->where('is_active', true), Rule::unique('event_members', 'user_id')->where('event_id', $this->event->id)],
            'memberRole' => ['required', Rule::enum(EventMemberRole::class)],
        ], ['memberUserId.unique' => 'Pengguna ini sudah ditugaskan.'], ['memberUserId' => 'pengguna']);

        $user = User::query()->findOrFail($this->memberUserId);

        if ($this->memberRole === EventMemberRole::Admin->value && $user->role === UserRole::Officer) {
            $this->addError('memberRole', 'Akun petugas hanya dapat ditugaskan sebagai petugas.');

            return;
        }

        $this->event->members()->create(['user_id' => $user->id, 'role' => $this->memberRole]);
        AuditLogger::log('event.member_added', "{$user->name} ditugaskan ke {$this->event->name}", $this->event, properties: ['role' => $this->memberRole]);

        $this->reset(['memberUserId']);
        $this->dispatch('notify', message: 'Anggota tim ditambahkan.');
    }

    public function removeMember(int $memberId): void
    {
        $member = EventMember::query()->where('event_id', $this->event->id)->with('user')->findOrFail($memberId);
        AuditLogger::log('event.member_removed', "{$member->user->name} dilepas dari {$this->event->name}", $this->event);
        $member->delete();
    }

    public function releaseDevice(int $deviceId): void
    {
        $device = $this->event->scanDevices()->findOrFail($deviceId);
        $device->update(['released_at' => now()]);

        AuditLogger::log('mobile.device_released', "HP {$device->name} dilepas dari tugas", $device, $this->event);
        $this->dispatch('notify', message: 'HP dilepas. HP pengganti sekarang bisa mengambil tugas ini.');
    }

    public function render(): View
    {
        $memberIds = $this->event->members()->pluck('user_id');

        return view('livewire.events.event-settings', [
            'fields' => $this->event->fields()->get(),
            'fieldTypes' => FieldType::cases(),
            'categories' => $this->event->categories()->withCount('guests')->get(),
            'gates' => $this->event->gates()->get(),
            'members' => $this->event->members()->with('user')->get(),
            'availableUsers' => User::query()
                ->where('is_active', true)
                ->where('role', '!=', UserRole::Admin)
                ->whereNotIn('id', $memberIds)
                ->orderBy('name')
                ->get(),
            'devices' => $this->event->scanDevices()->with(['user', 'gate'])->orderBy('name')->get(),
            'memberRoles' => EventMemberRole::cases(),
        ])->title('Pengaturan · '.$this->event->name);
    }
}
