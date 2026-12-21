<?php

namespace App\Http\Requests;

use App\Position;
use App\PositionLock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlayerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Every field is optional because the client sends only what changed. A
     * rating of null means "unrated"; 0 is a real rating.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $positions = array_map(fn (Position $position): string => $position->value, Position::cases());

        return [
            'modifier' => ['sometimes', 'nullable', Rule::enum(PositionLock::class)],
            'vip' => ['sometimes', 'boolean:strict'],
            'center_id' => ['sometimes', 'nullable', 'integer', Rule::exists('centers', 'id')],
            'ratings' => ['sometimes', 'array:'.implode(',', $positions)],
            'ratings.*' => ['nullable', 'numeric', 'min:0', 'max:99'],
        ];
    }
}
