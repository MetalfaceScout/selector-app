<?php

namespace Tests\Feature\Actions\Lfstats;

use App\Actions\Lfstats\FetchCenters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FetchCentersTest extends TestCase
{
    use RefreshDatabase;

    public function test_saves_every_center_lfstats_returns(): void
    {
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/centers' => Http::response($this->livePayload())]);

        $count = app(FetchCenters::class)->handle();

        $this->assertSame(23, $count);
        $this->assertDatabaseCount('centers', 23);
        $this->assertDatabaseHas('centers', ['lf_center_id' => '4-2', 'pretty_name' => 'St George', 'short_name' => 'STG']);
    }

    public function test_fills_a_missing_short_name_from_the_local_list(): void
    {
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/centers' => Http::response($this->livePayload())]);

        app(FetchCenters::class)->handle();

        $this->assertDatabaseHas('centers', ['lf_center_id' => '7-20', 'short_name' => 'LDS']);
    }

    public function test_running_again_updates_centers_instead_of_duplicating_them(): void
    {
        $original = $this->livePayload();
        $renamed = ['data' => collect($original['data'])
            ->map(fn (array $center): array => $center['slug'] === '4-2' ? [...$center, 'name' => 'St George Laser Tag'] : $center)
            ->all()];
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/centers' => Http::sequence()->push($original)->push($renamed)]);

        app(FetchCenters::class)->handle();
        app(FetchCenters::class)->handle();

        $this->assertDatabaseCount('centers', 23);
        $this->assertDatabaseHas('centers', ['lf_center_id' => '4-2', 'pretty_name' => 'St George Laser Tag']);
    }

    #[DataProvider('implausiblePayloads')]
    public function test_rejects_an_implausible_response_and_saves_nothing(array $payload): void
    {
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/centers' => Http::response($payload)]);

        $this->assertThrows(fn () => app(FetchCenters::class)->handle(), ValidationException::class);

        $this->assertDatabaseEmpty('centers');
    }

    public function test_throws_and_saves_nothing_when_lfstats_returns_500(): void
    {
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/centers' => Http::response(['error' => 'Internal error'], 500)]);

        $this->assertThrows(fn () => app(FetchCenters::class)->handle(), RequestException::class);

        $this->assertDatabaseEmpty('centers');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function implausiblePayloads(): array
    {
        $center = ['slug' => '4-2', 'name' => 'St George', 'short_name' => 'STG'];

        return [
            'no data key' => [['centers' => [$center]]],
            'empty data' => [['data' => []]],
            'fewer than ten centers' => [['data' => array_fill(0, 3, $center)]],
            'slug is not a site code' => [['data' => array_fill(0, 10, [...$center, 'slug' => 'st-george'])]],
            'short_name key missing' => [['data' => array_fill(0, 10, ['slug' => '4-2', 'name' => 'St George'])]],
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    private function livePayload(): array
    {
        return File::json(base_path('tests/Fixtures/lfstats/centers.json'));
    }
}
