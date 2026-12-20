<?php

namespace App\Http\Requests;

use App\Enums\MovementDirection;
use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'integer', Rule::exists(Event::class, 'id')],
            'gate_id' => ['nullable', 'integer', Rule::exists('event_gates', 'id')->where('event_id', $this->integer('event_id'))],
            'token' => ['required', 'string', 'max:500'],
            'direction' => ['nullable', Rule::enum(MovementDirection::class)],
            'attendee_ids' => ['nullable', 'array', 'max:100'],
            'attendee_ids.*' => ['integer'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'scanned_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'gate_id' => 'gate',
            'token' => 'QR / kode undangan',
        ];
    }
}
