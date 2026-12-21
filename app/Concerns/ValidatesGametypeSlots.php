<?php

namespace App\Concerns;

use Illuminate\Support\Facades\File;
use Illuminate\Validation\Validator;

/**
 * Shared by form requests that place players into gametype slots.
 */
trait ValidatesGametypeSlots
{
    /**
     * The gametype format table shared with the frontend, keyed by gametype.
     *
     * @return array<string, array{label: string, teams: list<string>, slots: list<string>}>
     */
    protected function gametypeFormats(): array
    {
        return File::json(resource_path('sm5-formats.json'));
    }

    /**
     * The format for the request's gametype, or an empty one if it is unknown,
     * so rules can be built before the gametype itself has been validated.
     *
     * @return array{label: string, teams: list<string>, slots: list<string>}
     */
    protected function requestedFormat(): array
    {
        return $this->gametypeFormats()[$this->string('gametype')->value()]
            ?? ['label' => '', 'teams' => [], 'slots' => []];
    }

    /**
     * Reject a `players` list that puts two players in the same team slot.
     *
     * Only runs once every other rule has passed, so each placement is known to be well formed.
     */
    protected function rejectSharedSlots(Validator $validator, string $teamField): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $occupiedSlots = [];

        /** @var array<int, array<string, int|string|null>> $placements */
        $placements = $this->array('players');

        foreach ($placements as $index => $placement) {
            if ($placement['slot'] === null) {
                continue;
            }

            $slotKey = $placement[$teamField].':'.$placement['slot'];

            if (isset($occupiedSlots[$slotKey])) {
                $validator->errors()->add("players.{$index}.slot", 'Two players cannot share a team slot.');
            }

            $occupiedSlots[$slotKey] = true;
        }
    }
}
