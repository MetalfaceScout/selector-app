<?php

namespace App\Http\Requests;

use App\Models\Player;
use App\PositionLock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMatchLockRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The partner must be another of the user's players. `modifier` is the position lock
     * for the pair, and null lets them face each other at any position.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'partner_id' => [
                'required',
                'integer',
                Rule::notIn([$this->player()->id]),
                Rule::exists('players', 'id')->where('user_id', $this->user()?->id)->withoutTrashed(),
            ],
            'modifier' => ['present', 'nullable', Rule::enum(PositionLock::class)],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * A player faces one partner at a time, so a partner already locked with someone
     * else has to be unlocked first.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $partner = Player::query()->with('matchPartner')->findOrFail($this->integer('partner_id'));
                $takenBy = $partner->matchPartner;

                if ($takenBy !== null && $takenBy->isNot($this->player())) {
                    $validator->errors()->add(
                        'partner_id',
                        "{$partner->codename} is already matched with {$takenBy->codename}. Unlock them first.",
                    );
                }
            },
        ];
    }

    /**
     * The player whose match lock this is, from the route.
     */
    private function player(): Player
    {
        /** @var Player */
        return $this->route('player');
    }
}
