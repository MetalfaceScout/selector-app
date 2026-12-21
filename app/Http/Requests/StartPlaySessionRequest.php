<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartPlaySessionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The browser's time zone decides when the session's day ends. `all_with_bc` also
     * accepts older names such as `Asia/Calcutta`, which some browsers still report.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'timezone' => ['required', 'string', 'timezone:all_with_bc'],
        ];
    }
}
