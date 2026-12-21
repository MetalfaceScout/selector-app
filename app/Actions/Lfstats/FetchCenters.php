<?php

namespace App\Actions\Lfstats;

use App\Models\Center;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class FetchCenters
{
    /**
     * Fewer centers than this means lfstats returned something implausible.
     */
    private const MINIMUM_CENTER_COUNT = 10;

    /**
     * Fetch every center from lfstats and upsert it on its Laserforce site code.
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    public function handle(): int
    {
        $payload = Http::lfstats()->get('/api/centers')->throw()->json();

        $validated = Validator::make($payload ?? [], [
            'data' => ['required', 'array', 'min:'.self::MINIMUM_CENTER_COUNT],
            'data.*.slug' => ['required', 'string', 'regex:/^\d+-\d+$/'],
            'data.*.name' => ['required', 'string'],
            'data.*.short_name' => ['present', 'nullable', 'string'],
        ])->validate();

        $centers = Arr::array($validated, 'data');

        $localShortNames = collect(File::json(resource_path('centers.json')))->pluck('short_name', 'slug');

        $rows = collect($centers)->map(fn (array $center): array => [
            'lf_center_id' => $center['slug'],
            'pretty_name' => $center['name'],
            'short_name' => $center['short_name'] ?? $localShortNames->get($center['slug']),
        ])->all();

        Center::upsert($rows, uniqueBy: ['lf_center_id'], update: ['pretty_name', 'short_name']);

        return count($rows);
    }
}
