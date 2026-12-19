<?php

namespace App\Http\Requests\Prospect;

use App\Enums\InteractionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInteractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(InteractionType::class)->except([InteractionType::StageChange])],
            'summary' => ['nullable', 'string', 'max:500'],
            'outcome' => ['nullable', 'string', 'max:120'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }
}
