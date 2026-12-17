<?php

namespace App\Http\Requests;

use App\Concerns\ValidatesGametypeSlots;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateBoardRequest extends FormRequest
{
    use ValidatesGametypeSlots;

    /**
     * Get the validation rules that apply to the request.
     *
     * Player ids must belong to the signed-in user, so one user can never move another's players.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $format = $this->requestedFormat();
        $teams = $format['teams'];

        return [
            'gametype' => ['required', 'string', Rule::in(array_keys($this->gametypeFormats()))],
            'players' => ['present', 'array'],
            'players.*' => ['required', 'array:id,zone,slot'],
            'players.*.id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('players', 'id')->where('user_id', $this->user()?->id),
            ],
            'players.*.zone' => ['required', 'string', Rule::in(['player-pool', 'bench', ...$teams])],
            'players.*.slot' => [
                'present',
                'nullable',
                'integer',
                'min:0',
                'max:'.(count($format['slots']) - 1),
                'required_if:players.*.zone,'.implode(',', $teams),
                'prohibited_if:players.*.zone,player-pool,bench',
            ],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->rejectSharedSlots($validator, 'zone'),
        ];
    }
}
