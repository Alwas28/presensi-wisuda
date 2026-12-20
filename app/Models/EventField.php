<?php

namespace App\Models;

use App\Enums\FieldType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/**
 * @property array<int, string>|null $options
 */
#[Fillable(['event_id', 'key', 'label', 'field_type', 'is_required', 'options', 'sort_order'])]
class EventField extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field_type' => FieldType::class,
            'is_required' => 'boolean',
            'options' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Validation rules for a value of this field.
     *
     * @return array<int, mixed>
     */
    public function validationRules(): array
    {
        $rules = [$this->is_required ? 'required' : 'nullable'];

        $rules[] = match ($this->field_type) {
            FieldType::Number => 'numeric',
            FieldType::Date => 'date',
            FieldType::Select => Rule::in($this->options ?? []),
            FieldType::Textarea => 'max:2000',
            FieldType::Text => 'max:255',
        };

        return $rules;
    }
}
