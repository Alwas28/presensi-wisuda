<?php

namespace App\Livewire\Guests;

use App\Models\Event;
use App\Services\GuestImporter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

class GuestImport extends Component
{
    use WithFileUploads;

    public Event $event;

    /** @var TemporaryUploadedFile|UploadedFile|null */
    public $file = null;

    /** @var array{rows: array<int, array{line: int, data: array<string, mixed>, errors: array<int, string>}>, valid: int, invalid: int}|null */
    public ?array $preview = null;

    public bool $onlyErrors = false;

    public function mount(Event $event): void
    {
        Gate::authorize('manage-event', $event);

        $this->event = $event->load('eventType');
    }

    public function hydrate(): void
    {
        Gate::authorize('manage-event', $this->event);
    }

    public function updatedFile(GuestImporter $importer): void
    {
        $this->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ], [], ['file' => 'file Excel']);

        try {
            $this->preview = $importer->preview($this->event, $this->file->getRealPath());
        } catch (Throwable $exception) {
            report($exception);
            $this->preview = null;
            $this->addError('file', 'File tidak dapat dibaca. Pastikan memakai template yang disediakan.');
        }
    }

    public function import(GuestImporter $importer): void
    {
        if ($this->file === null) {
            return;
        }

        $preview = $importer->preview($this->event, $this->file->getRealPath());

        if ($preview['valid'] === 0) {
            $this->preview = $preview;

            return;
        }

        $count = $importer->import($this->event, $preview['rows']);

        session()->flash('status', "{$count} tamu berhasil diimpor dan QR undangannya sudah dibuat.");
        $this->redirectRoute('events.guests', $this->event, navigate: true);
    }

    public function resetImport(): void
    {
        $this->reset(['file', 'preview', 'onlyErrors']);
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.guests.guest-import', [
            'fields' => $this->event->fields()->get(),
        ])->title('Impor Tamu · '.$this->event->name);
    }
}
