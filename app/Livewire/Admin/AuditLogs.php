<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Audit Log')]
class AuditLogs extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function hydrate(): void
    {
        Gate::authorize('admin');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        return view('livewire.admin.audit-logs', [
            'logs' => AuditLog::query()
                ->with(['user', 'event'])
                ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                    ->where('description', 'like', "%{$this->search}%")
                    ->orWhere('action', 'like', "%{$this->search}%")))
                ->latest('id')
                ->paginate(30),
        ]);
    }
}
