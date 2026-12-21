<?php

namespace Tests\Feature\Database\Seeders;

use Closure;
use Database\Seeders\CenterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CenterSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_every_center_from_the_committed_list(): void
    {
        $this->seed(CenterSeeder::class);

        $this->assertDatabaseCount('centers', 23);
        $this->assertDatabaseHas('centers', ['lf_center_id' => '4-2', 'pretty_name' => 'St George', 'short_name' => 'STG']);
    }

    public function test_seeding_again_does_not_duplicate_centers(): void
    {
        $this->seed(CenterSeeder::class);

        $this->seed(CenterSeeder::class);

        $this->assertDatabaseCount('centers', 23);
    }

    public function test_seeds_from_lfstats_when_remote_seeding_is_enabled(): void
    {
        $payload = File::json(base_path('tests/Fixtures/lfstats/centers.json'));
        $payload['data'] = collect($payload['data'])
            ->map(fn (array $center): array => $center['slug'] === '4-2' ? [...$center, 'name' => 'St George Laser Tag'] : $center)
            ->all();
        config(['services.lfstats.seed_remote' => true]);
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/centers' => Http::response($payload)]);

        $this->seed(CenterSeeder::class);

        $this->assertDatabaseCount('centers', 23);
        $this->assertDatabaseHas('centers', ['lf_center_id' => '4-2', 'pretty_name' => 'St George Laser Tag']);
    }

    /**
     * @param  Closure(): mixed  $lfstatsFailure
     */
    #[DataProvider('lfstatsFailures')]
    public function test_falls_back_to_the_committed_list_when_lfstats_fails(Closure $lfstatsFailure): void
    {
        config(['services.lfstats.seed_remote' => true]);
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/centers' => $lfstatsFailure()]);

        $this->seed(CenterSeeder::class);

        $this->assertDatabaseCount('centers', 23);
        $this->assertDatabaseHas('centers', ['lf_center_id' => '7-20', 'pretty_name' => 'Leeds', 'short_name' => 'LDS']);
    }

    /**
     * @return array<string, array{Closure(): mixed}>
     */
    public static function lfstatsFailures(): array
    {
        return [
            'connection failure' => [fn () => Http::failedConnection()],
            'server error' => [fn () => Http::response(['error' => 'Internal error'], 500)],
            'implausible payload' => [fn () => Http::response(['data' => []])],
        ];
    }
}
