<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePlayerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Codenames are not unique: two different players can share one.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'codename' => ['required', 'string', 'min:3', 'max:15'],
        ];
    }
}
