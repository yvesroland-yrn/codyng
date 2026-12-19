<?php

namespace App\Http\Requests\Prospect;

use App\Enums\ProspectStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::enum(ProspectStage::class)],
            'lost_reason' => ['nullable', 'required_if:stage,lost', 'string', 'max:255'],
        ];
    }
}
