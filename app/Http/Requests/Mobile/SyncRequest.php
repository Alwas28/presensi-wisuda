<?php

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'sent_at' => ['required', 'date'],
            'pending_count' => ['nullable', 'integer', 'min:0'],
            'scans' => ['present', 'array', 'max:200'],
            'scans.*.id' => ['required', 'uuid', 'distinct'],
            'scans.*.action' => ['required', Rule::in(['in', 'out', 'consumption'])],
            'scans.*.invitation_id' => ['nullable', 'integer'],
            'scans.*.token_hash' => ['nullable', 'string', 'size:64'],
            'scans.*.attendee_ids' => ['nullable', 'array', 'max:50'],
            'scans.*.attendee_ids.*' => ['integer'],
            'scans.*.scanned_at' => ['required', 'date'],
        ];
    }
}
