<?php

namespace App\Http\Requests;

use App\Models\Player;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLfstatsPlayerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The same lfstats player cannot be on one user's board twice. Other
     * users, and players this user has deleted, do not count.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ipl_id' => [
                'required',
                'string',
                'regex:'.Player::IPL_ID_PATTERN,
                Rule::unique('players', 'ipl_id')->where('user_id', $this->user()?->id)->withoutTrashed(),
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ipl_id.unique' => 'That player is already on your board.',
            'ipl_id.regex' => 'That is not an lfstats IPL id.',
        ];
    }
}
