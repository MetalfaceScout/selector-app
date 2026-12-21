<?php

namespace App\Http\Requests;

use App\MatchmakeMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMatchmakeModeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'matchmake_mode' => ['required', Rule::enum(MatchmakeMode::class)],
        ];
    }
}
