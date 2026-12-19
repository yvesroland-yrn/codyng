<?php

namespace App\Http\Requests\Crm;

use App\Enums\ReminderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'prospect_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer', 'exists:prospects,id'],
            'due_at' => [$required, 'date', $this->isMethod('POST') ? 'after:now' : 'nullable'],
            'type' => ['sometimes', Rule::enum(ReminderType::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
