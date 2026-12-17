<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Center;
use App\Models\Player;
use App\Models\PlayerPosition;
use App\Models\User;
use App\Position;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LfstatsPlayerControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string UNAVAILABLE = "lfstats can't be reached right now. Add the player by name and type their ratings instead.";

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_unauthenticated_search_returns_401(): void
    {
        $response = $this->getJson(route('lfstats.players.index', ['search' => 'mirage']));

        $response->assertUnauthorized();
    }

    public function test_lists_exact_matches_then_prefixes_then_the_rest_with_regulars_first(): void
    {
        $this->fakeAverages();

        $response = $this->actingAs(User::factory()->create())
            ->getJson(route('lfstats.players.index', ['search' => 'mIrAgE']));

        $response->assertOk();
        $this->assertSame(
            ['#M1rageB', '#M1rageA', '#M1rageC', '#D3aler1', '#Z3roHit'],
            array_column($response->json(), 'ipl_id'),
        );
        $response->assertJsonPath('0', [
            'ipl_id' => '#M1rageB',
            'codename' => 'MIRAGE',
            'avg_mvp' => 14.556246031746033,
            'games_played' => 126,
            'same_name_count' => 3,
        ]);
        $response->assertJsonPath('3.same_name_count', 1);
    }

    public function test_finds_a_two_character_callsign(): void
    {
        $this->fakeAverages();

        $response = $this->actingAs(User::factory()->create())
            ->getJson(route('lfstats.players.index', ['search' => 'dk']));

        $response->assertOk()->assertJsonPath('0.codename', 'DK');
    }

    public function test_returns_at_most_eight_matches(): void
    {
        $this->fakeAverages();

        $response = $this->actingAs(User::factory()->create())
            ->getJson(route('lfstats.players.index', ['search' => 'filler']));

        $response->assertOk()->assertJsonCount(8);
    }

    public function test_downloads_the_player_list_once_and_searches_the_cached_copy(): void
    {
        $this->fakeAverages();
        $user = User::factory()->create();

        $this->actingAs($user)->getJson(route('lfstats.players.index', ['search' => 'mirage']))->assertOk();
        $response = $this->actingAs($user)->getJson(route('lfstats.players.index', ['search' => 'wyvern']));

        $response->assertOk()->assertJsonPath('0.ipl_id', '#Wyv3rn1');
        Http::assertSentCount(1);
    }

    public function test_returns_503_when_lfstats_is_down_and_waits_before_asking_again(): void
    {
        Http::fake(['lfstats.com/api/players/averages*' => Http::response(['error' => 'Internal error'], 500)]);
        $user = User::factory()->create();

        $first = $this->actingAs($user)->getJson(route('lfstats.players.index', ['search' => 'mirage']));
        $second = $this->actingAs($user)->getJson(route('lfstats.players.index', ['search' => 'mirage']));
        Http::assertSentCount(1);
        $this->travel(6)->minutes();
        $this->actingAs($user)->getJson(route('lfstats.players.index', ['search' => 'mirage']));

        $first->assertServiceUnavailable()->assertJsonPath('message', self::UNAVAILABLE);
        $second->assertServiceUnavailable();
        Http::assertSentCount(2);
    }

    public function test_rejects_a_blank_search_with_422(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->getJson(route('lfstats.players.index', ['search' => '']));

        $response->assertUnprocessable()->assertJsonValidationErrors(['search']);
        Http::assertNothingSent();
    }

    public function test_shows_where_a_player_plays_and_when_they_last_played(): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response($this->profile())]);

        $response = $this->actingAs(User::factory()->create())
            ->getJson(route('lfstats.players.show', 'Wyv3rn1'));

        $response->assertOk()->assertExactJson([
            'ipl_id' => '#Wyv3rn1',
            'codename' => 'Wyvern',
            'home_center' => 'Brisbane',
            'last_played' => '2026-12-14',
        ]);
    }

    public function test_show_returns_404_for_a_player_lfstats_does_not_know(): void
    {
        Http::fake(['lfstats.com/api/players/Nobody1*' => Http::response(['error' => 'No player matches'], 404)]);

        $response = $this->actingAs(User::factory()->create())
            ->getJson(route('lfstats.players.show', 'Nobody1'));

        $response->assertNotFound();
    }

    public function test_adds_an_lfstats_player_with_their_current_ratings_and_returns_201(): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response($this->profile())]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $player = Player::sole();
        $response->assertCreated()
            ->assertJsonPath('id', $player->id)
            ->assertJsonPath('codename', 'Wyvern')
            ->assertJsonPath('zone', 'player-pool')
            ->assertJsonCount(5, 'positions');
        $this->assertTrue($player->user->is($user));
        $this->assertSame('#Wyv3rn1', $player->ipl_id);
        $this->assertSame(1780, $player->games_played);
        $this->assertEqualsWithDelta(18.662, $player->avg_mvp, 0.001);
        $scout = $player->positions()->where('position', Position::Scout)->sole();
        $this->assertSame(614, $scout->games);
        $this->assertEqualsWithDelta(19.276, $scout->avg_mvp, 0.001);
        $this->assertEqualsWithDelta(0.765, $scout->avg_accuracy, 0.001);
    }

    public function test_an_added_lfstats_player_gets_the_users_main_center(): void
    {
        $this->fakeProfiles($this->profile(), $this->profileAtCenter());
        $center = Center::factory()->create(['lf_center_id' => '4-19']);
        $user = User::factory()->create(['center_id' => $center->id]);

        $response = $this->actingAs($user)->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertCreated()->assertJsonPath('center_id', $center->id);
    }

    public function test_rates_each_position_from_the_main_center_once_the_player_has_five_games_there(): void
    {
        $this->fakeProfiles($this->profile(), $this->profileAtCenter());
        $center = Center::factory()->create(['lf_center_id' => '4-19']);
        $user = User::factory()->create(['center_id' => $center->id]);

        $response = $this->actingAs($user)->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertCreated()->assertJsonCount(5, 'positions');
        $player = Player::sole();
        $this->assertEqualsWithDelta(20.41, $player->avg_mvp, 0.001);
        $this->assertSame(412, $player->games_played);
        $this->assertDatabaseHas('player_positions', ['position' => 'commander', 'avg_mvp' => 21.5, 'games' => 120, 'center_id' => $center->id]);
        $this->assertDatabaseHas('player_positions', ['position' => 'medic', 'avg_mvp' => 22.2, 'games' => 5, 'center_id' => $center->id]);
        $this->assertDatabaseHas('player_positions', ['position' => 'heavy', 'games' => 291, 'center_id' => null]);
        $this->assertDatabaseHas('player_positions', ['position' => 'ammo', 'games' => 361, 'center_id' => null]);
    }

    public function test_rates_a_visitor_with_a_few_games_at_the_center_from_all_centers(): void
    {
        $this->fakeProfiles($this->profile(), $this->profileAtCenter([
            'overall' => ['games' => 3, 'avg_mvp' => 9.5, 'avg_accuracy' => 0.6],
            'by_position' => [['position' => 'scout', 'games' => 3, 'avg_mvp' => 9.5, 'avg_accuracy' => 0.6]],
        ]));
        $center = Center::factory()->create(['lf_center_id' => '4-19']);

        $this->actingAs(User::factory()->create(['center_id' => $center->id]))
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1'])
            ->assertCreated();

        $player = Player::sole();
        $this->assertSame(1780, $player->games_played);
        $this->assertEqualsWithDelta(18.662, $player->avg_mvp, 0.001);
        $this->assertDatabaseHas('player_positions', ['position' => 'scout', 'games' => 614, 'center_id' => null]);
    }

    public function test_rates_a_player_who_never_played_at_the_center_from_all_centers(): void
    {
        $this->fakeProfiles($this->profile(), $this->profileAtCenter([
            'overall' => ['games' => 0, 'avg_mvp' => null, 'avg_accuracy' => null],
            'by_position' => [],
        ]));
        $center = Center::factory()->create(['lf_center_id' => '4-19']);

        $this->actingAs(User::factory()->create(['center_id' => $center->id]))
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1'])
            ->assertCreated()
            ->assertJsonCount(5, 'positions');

        $this->assertSame(1780, Player::sole()->games_played);
        $this->assertDatabaseMissing('player_positions', ['center_id' => $center->id]);
    }

    public function test_rates_a_player_without_a_center_from_all_centers_in_one_request(): void
    {
        $this->fakeProfiles($this->profile(), $this->profileAtCenter());

        $this->actingAs(User::factory()->create())
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1'])
            ->assertCreated();

        Http::assertSentCount(1);
        $this->assertDatabaseMissing('player_positions', ['games' => 120]);
    }

    public function test_rates_from_all_centers_when_lfstats_does_not_know_the_center(): void
    {
        $this->fakeProfiles($this->profile(), null);
        $center = Center::factory()->create(['lf_center_id' => '4-19']);

        $response = $this->actingAs(User::factory()->create(['center_id' => $center->id]))
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertCreated()->assertJsonCount(5, 'positions');
        $this->assertDatabaseMissing('player_positions', ['center_id' => $center->id]);
    }

    public function test_returns_503_and_saves_nothing_when_lfstats_ignores_the_center(): void
    {
        $this->fakeProfiles($this->profile(), $this->profileAtCenter(['center' => null]));
        $center = Center::factory()->create(['lf_center_id' => '4-19']);

        $response = $this->actingAs(User::factory()->create(['center_id' => $center->id]))
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertServiceUnavailable();
        $this->assertDatabaseEmpty('players');
    }

    public function test_counts_only_sm5_games(): void
    {
        $this->fakeProfiles($this->profile(['games_played' => 2050]), null);

        $this->actingAs(User::factory()->create())
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1'])
            ->assertCreated();

        $this->assertSame(1780, Player::sole()->games_played);
    }

    public function test_leaves_out_positions_never_played_and_keeps_a_zero_mvp(): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response($this->profile([
            'by_position' => [
                ['position' => 'commander', 'games' => 3, 'avg_mvp' => 0, 'avg_accuracy' => 0],
                ['position' => 'medic', 'games' => 0, 'avg_mvp' => null, 'avg_accuracy' => null],
            ],
        ]))]);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertCreated()->assertJsonCount(1, 'positions');
        $this->assertDatabaseHas('player_positions', ['position' => 'commander', 'avg_mvp' => 0, 'games' => 3]);
        $this->assertDatabaseMissing('player_positions', ['position' => 'medic']);
    }

    public function test_rejects_a_player_already_on_the_board_with_422(): void
    {
        $user = User::factory()->create();
        Player::factory()->for($user)->create(['ipl_id' => '#Wyv3rn1']);

        $response = $this->actingAs($user)->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['ipl_id' => 'That player is already on your board.']);
        Http::assertNothingSent();
    }

    public function test_adds_a_player_another_user_has_or_this_user_deleted(): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response($this->profile())]);
        $user = User::factory()->create();
        Player::factory()->create(['ipl_id' => '#Wyv3rn1']);
        Player::factory()->for($user)->create(['ipl_id' => '#Wyv3rn1'])->delete();

        $response = $this->actingAs($user)->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertCreated();
    }

    public function test_rejects_a_malformed_ipl_id_with_422(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('lfstats.players.store'), ['ipl_id' => 'Wyv3rn1']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['ipl_id' => 'That is not an lfstats IPL id.']);
        Http::assertNothingSent();
    }

    /**
     * @param  Closure(): void  $fakeLfstats
     */
    #[DataProvider('unknownPlayers')]
    public function test_rejects_a_player_lfstats_does_not_have_with_422(Closure $fakeLfstats): void
    {
        $fakeLfstats();

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['ipl_id' => 'lfstats has no player with that IPL id.']);
        $this->assertDatabaseEmpty('players');
    }

    /**
     * @return array<string, array{Closure(): void}>
     */
    public static function unknownPlayers(): array
    {
        return [
            'lfstats answers 404' => [
                fn () => Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response(['error' => 'No player matches'], 404)]),
            ],
            'lfstats answers with somebody else' => [
                fn () => Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response(
                    [...File::json(base_path('tests/Fixtures/lfstats/player-profile.json')), 'ipl_id' => '#Someone'],
                )]),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('brokenProfiles')]
    public function test_returns_503_and_saves_nothing_when_lfstats_fails(array $changes, int $status): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response($this->profile($changes), $status)]);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('lfstats.players.store'), ['ipl_id' => '#Wyv3rn1']);

        $response->assertServiceUnavailable()->assertJsonPath('message', self::UNAVAILABLE);
        $this->assertDatabaseEmpty('players');
        $this->assertDatabaseEmpty('player_positions');
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function brokenProfiles(): array
    {
        $scout = ['position' => 'scout', 'games' => 614, 'avg_mvp' => 19.3, 'avg_accuracy' => 0.76];

        return [
            'server error' => [[], 500],
            'accuracy on the 0-100 scale' => [['by_position' => [[...$scout, 'avg_accuracy' => 76.4]]], 200],
            'unknown position' => [['by_position' => [[...$scout, 'position' => 'sniper']]], 200],
            'no callsign' => [['callsign' => null], 200],
        ];
    }

    public function test_refresh_updates_the_name_and_ratings_and_keeps_typed_ratings_lfstats_cannot_replace(): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response($this->profile([
            'callsign' => 'Wyvern',
            'by_position' => [
                ['position' => 'commander', 'games' => 258, 'avg_mvp' => 17.8, 'avg_accuracy' => 0.79],
                ['position' => 'scout', 'games' => 614, 'avg_mvp' => 19.3, 'avg_accuracy' => 0.76],
            ],
        ]))]);
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create(['codename' => 'Drake', 'ipl_id' => '#Wyv3rn1']);
        PlayerPosition::factory()->for($player)->create(['position' => Position::Commander, 'avg_mvp' => 12, 'games' => 40]);
        PlayerPosition::factory()->for($player)->manualEstimate()->create(['position' => Position::Scout, 'avg_mvp' => 25]);
        PlayerPosition::factory()->for($player)->manualEstimate()->create(['position' => Position::Medic, 'avg_mvp' => 20]);

        $response = $this->actingAs($user)->postJson(route('players.refresh', $player));

        $response->assertOk()->assertJsonPath('codename', 'Wyvern')->assertJsonCount(3, 'positions');
        $this->assertDatabaseHas('player_positions', ['player_id' => $player->id, 'position' => 'commander', 'avg_mvp' => 17.8, 'games' => 258]);
        $this->assertDatabaseHas('player_positions', ['player_id' => $player->id, 'position' => 'scout', 'avg_mvp' => 19.3, 'games' => 614]);
        $this->assertDatabaseHas('player_positions', ['player_id' => $player->id, 'position' => 'medic', 'avg_mvp' => 20, 'games' => 0]);
    }

    public function test_refresh_rates_the_player_from_their_own_center(): void
    {
        $this->fakeProfiles($this->profile(), $this->profileAtCenter());
        $center = Center::factory()->create(['lf_center_id' => '4-19']);
        $user = User::factory()->create(['center_id' => null]);
        $player = Player::factory()->for($user)->create(['ipl_id' => '#Wyv3rn1', 'center_id' => $center->id]);

        $this->actingAs($user)->postJson(route('players.refresh', $player))->assertOk();

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'center=4-19'));
        $this->assertDatabaseHas('player_positions', ['player_id' => $player->id, 'position' => 'scout', 'games' => 283, 'center_id' => $center->id]);
    }

    public function test_refresh_forbids_another_users_player_with_403(): void
    {
        $otherUsersPlayer = Player::factory()->fromLfstats()->create();

        $response = $this->actingAs(User::factory()->create())->postJson(route('players.refresh', $otherUsersPlayer));

        $response->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_refresh_rejects_a_player_not_from_lfstats_with_422(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();

        $response = $this->actingAs($user)->postJson(route('players.refresh', $player));

        $response->assertUnprocessable()->assertJsonPath('message', 'This player is not from lfstats.');
        Http::assertNothingSent();
    }

    public function test_refresh_returns_503_and_changes_nothing_when_lfstats_is_down(): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response(['error' => 'Internal error'], 500)]);
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create(['codename' => 'Drake', 'ipl_id' => '#Wyv3rn1']);

        $response = $this->actingAs($user)->postJson(route('players.refresh', $player));

        $response->assertServiceUnavailable();
        $this->assertSame('Drake', $player->fresh()?->codename);
    }

    public function test_limits_lfstats_requests_to_30_a_minute_without_counting_searches(): void
    {
        $this->fakeAverages();
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => Http::response($this->profile())]);
        $user = User::factory()->create();

        foreach (range(1, 40) as $search) {
            $this->actingAs($user)->getJson(route('lfstats.players.index', ['search' => 'mirage']))->assertOk();
        }

        foreach (range(1, 30) as $lookup) {
            $this->actingAs($user)->getJson(route('lfstats.players.show', 'Wyv3rn1'))->assertOk();
        }

        $response = $this->actingAs($user)->getJson(route('lfstats.players.show', 'Wyv3rn1'));

        $response->assertTooManyRequests();
    }

    private function fakeAverages(): void
    {
        $payload = File::json(base_path('tests/Fixtures/lfstats/player-averages.json'));
        $template = $payload['data'][0];

        foreach (range(1, 100) as $number) {
            $payload['data'][] = [
                ...$template,
                'player_IPL_ID' => sprintf('#Fill%03d', $number),
                'player_name' => sprintf('Filler %03d', $number),
            ];
        }

        Http::fake(['lfstats.com/api/players/averages*' => Http::response($payload)]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function profile(array $changes = []): array
    {
        return [...File::json(base_path('tests/Fixtures/lfstats/player-profile.json')), ...$changes];
    }

    /**
     * The same player's profile limited to games at center `4-19`.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function profileAtCenter(array $changes = []): array
    {
        return [...File::json(base_path('tests/Fixtures/lfstats/player-profile-at-center.json')), ...$changes];
    }

    /**
     * Answer the profile route with the all-centers profile, or with the at-center one when
     * the request names a center. A null at-center profile answers that request with lfstats'
     * 404 for a center it does not know.
     *
     * @param  array<string, mixed>  $career
     * @param  array<string, mixed>|null  $atCenter
     */
    private function fakeProfiles(array $career, ?array $atCenter): void
    {
        Http::fake(['lfstats.com/api/players/Wyv3rn1*' => function (Request $request) use ($career, $atCenter) {
            if (! str_contains($request->url(), 'center=')) {
                return Http::response($career);
            }

            return $atCenter === null
                ? Http::response(['error' => "Unknown center slug '4-19'"], 404)
                : Http::response($atCenter);
        }]);
    }
}
