<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SearchLfstatsPlayersRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * lfstats callsigns can be a single character, so any non-blank search is allowed.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['required', 'string', 'max:30'],
        ];
    }
}
