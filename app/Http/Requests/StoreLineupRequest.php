<?php

namespace App\Http\Requests;

use App\Concerns\ValidatesGametypeSlots;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLineupRequest extends FormRequest
{
    use ValidatesGametypeSlots;

    /**
     * Get the validation rules that apply to the request.
     *
     * A lineup must fill every slot on every team with a different one of the
     * user's current players; with the shared-slot check, that means each
     * slot is filled exactly once. The browser's time zone decides when the
     * session ends, if this run starts one (see StartPlaySessionRequest).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $format = $this->requestedFormat();

        return [
            'gametype' => ['required', 'string', Rule::in(array_keys($this->gametypeFormats()))],
            'players' => ['required', 'array', 'size:'.(count($format['teams']) * count($format['slots']))],
            'players.*' => ['required', 'array:id,team,slot'],
            'players.*.id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('players', 'id')->where('user_id', $this->user()?->id)->withoutTrashed(),
            ],
            'players.*.team' => ['required', 'string', Rule::in($format['teams'])],
            'players.*.slot' => ['required', 'integer', 'min:0', 'max:'.(count($format['slots']) - 1)],
            'timezone' => ['required', 'string', 'timezone:all_with_bc'],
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
            fn (Validator $validator) => $this->rejectSharedSlots($validator, 'team'),
        ];
    }

    /**
     * The validated seats, keyed by player id, ready to attach to the lineup.
     *
     * @return array<int, array{team: string, slot: int, position: string}>
     */
    public function seats(): array
    {
        $positions = $this->requestedFormat()['slots'];
        $seats = [];

        /** @var list<array{id: int, team: string, slot: int}> $players */
        $players = $this->validated('players');

        foreach ($players as $player) {
            $seats[$player['id']] = [
                'team' => $player['team'],
                'slot' => $player['slot'],
                'position' => $positions[$player['slot']],
            ];
        }

        return $seats;
    }
}
