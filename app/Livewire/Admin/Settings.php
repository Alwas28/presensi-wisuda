<?php

namespace App\Livewire\Admin;

use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Pengaturan')]
class Settings extends Component
{
    public string $organization_name = '';

    public string $organization_short_name = '';

    public string $organization_address = '';

    public function mount(): void
    {
        foreach (array_keys(Setting::Defaults) as $key) {
            $this->{$key} = (string) Setting::get($key);
        }
    }

    public function hydrate(): void
    {
        Gate::authorize('admin');
    }

    public function save(): void
    {
        $data = $this->validate([
            'organization_name' => ['required', 'string', 'max:255'],
            'organization_short_name' => ['required', 'string', 'max:60'],
            'organization_address' => ['nullable', 'string', 'max:500'],
        ], [], ['organization_name' => 'nama organisasi', 'organization_short_name' => 'nama singkat']);

        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }

        AuditLogger::log('settings.updated', 'Pengaturan organisasi diperbarui');
        $this->dispatch('notify', message: 'Pengaturan disimpan.');
    }

    public function render(): View
    {
        return view('livewire.admin.settings');
    }
}
