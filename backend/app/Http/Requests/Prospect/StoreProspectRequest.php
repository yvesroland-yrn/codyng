<?php

namespace App\Http\Requests\Prospect;

use App\Enums\ConsentStatus;
use App\Enums\InterestLevel;
use App\Enums\ProspectStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProspectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Contrôlé par la policy dans le contrôleur.
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'first_name' => [$required, 'string', 'max:100'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32', 'required_without:email'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country' => ['sometimes', 'string', 'size:2'],
            'profession' => ['sometimes', 'nullable', 'string', 'max:120'],
            'interests' => ['sometimes', 'nullable', 'array', 'max:20'],
            'interests.*' => ['string', 'max:60'],
            'needs' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'prospect_source_id' => ['sometimes', 'nullable', 'exists:prospect_sources,id'],
            'referred_by_customer_id' => ['sometimes', 'nullable', 'exists:customers,id'],
            'stage' => ['sometimes', Rule::enum(ProspectStage::class)],
            'interest_level' => ['sometimes', 'nullable', Rule::enum(InterestLevel::class)],
            'interest_reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'consent_status' => ['sometimes', Rule::enum(ConsentStatus::class)],
            'next_follow_up_at' => ['sometimes', 'nullable', 'date'],
            'lost_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('country')) {
            $this->merge(['country' => strtoupper((string) $this->input('country'))]);
        }
    }
}
