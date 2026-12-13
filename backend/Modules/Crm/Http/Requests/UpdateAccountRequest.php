<?php

namespace Modules\Crm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|string|max:255',
            'type' => 'sometimes|string|max:50',
            'owner_id' => 'nullable|exists:users,id',
            'website' => 'nullable|url|max:255',
            'industry' => 'nullable|string|max:100',
            // Business identity: logo lives on the CRM account only; projects,
            // contracts and licenses read it from here instead of copying it.
            'logo_url' => 'sometimes|nullable|string|max:1000',
        ];
    }
}
