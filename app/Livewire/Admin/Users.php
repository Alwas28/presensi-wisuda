<?php

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Pengguna')]
class Users extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'officer';

    public string $password = '';

    public bool $is_active = true;

    public function hydrate(): void
    {
        Gate::authorize('admin');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->resetForm();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role->value;
        $this->is_active = $user->is_active;
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'password' => [$this->editingId ? 'nullable' : 'required', Password::min(8)],
            'is_active' => ['boolean'],
        ], [], ['name' => 'nama', 'role' => 'peran']);

        if ($this->editingId === auth()->id() && ($data['role'] !== UserRole::Admin->value || ! $data['is_active'])) {
            $this->addError('role', 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.');

            return;
        }

        if ($data['password'] === '' || $data['password'] === null) {
            unset($data['password']);
        }

        $user = User::query()->updateOrCreate(['id' => $this->editingId], $data);

        AuditLogger::log($this->editingId ? 'user.updated' : 'user.created', "Akun {$user->name} ".($this->editingId ? 'diperbarui' : 'dibuat'), $user, properties: ['role' => $user->role->value, 'is_active' => $user->is_active]);

        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('notify', message: 'Pengguna disimpan.');
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'email', 'role', 'password', 'is_active']);
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.users', [
            'users' => User::query()
                ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%")))
                ->withCount('events')
                ->orderBy('name')
                ->paginate(20),
            'roles' => UserRole::cases(),
        ]);
    }
}
