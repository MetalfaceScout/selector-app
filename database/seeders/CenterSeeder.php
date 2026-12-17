<?php

namespace Database\Seeders;

use App\Actions\Lfstats\FetchCenters;
use App\Models\Center;
use Illuminate\Database\Seeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

class CenterSeeder extends Seeder
{
    /**
     * Seed the centers from lfstats, falling back to the committed list in resources/centers.json.
     *
     * Both paths upsert on the Laserforce site code, so seeding again updates
     * existing centers instead of duplicating them.
     */
    public function run(FetchCenters $fetchCenters): void
    {
        if (config('services.lfstats.seed_remote')) {
            try {
                $fetchCenters->handle();

                return;
            } catch (ConnectionException|RequestException|ValidationException $exception) {
                $this->command?->warn("Could not fetch centers from lfstats ({$exception->getMessage()}). Seeding from resources/centers.json instead.");
            }
        }

        $this->seedFromLocalList();
    }

    /**
     * Upsert every center in the committed list.
     */
    private function seedFromLocalList(): void
    {
        $centers = collect(File::json(resource_path('centers.json')))
            ->map(fn (array $center): array => [
                'lf_center_id' => $center['slug'],
                'pretty_name' => $center['name'],
                'short_name' => $center['short_name'],
            ])
            ->all();

        Center::upsert($centers, uniqueBy: ['lf_center_id'], update: ['pretty_name', 'short_name']);
    }
}
