<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMainCenterRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Null means no main center: new players are rated across all centers.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'center_id' => ['present', 'nullable', 'integer', Rule::exists('centers', 'id')],
        ];
    }
}
