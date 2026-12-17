<?php

namespace Tests\Feature\Policies;

use App\Models\Lineup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LineupPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_allows_the_owner_to_delete(): void
    {
        $lineup = Lineup::factory()->create();

        $isAllowed = $lineup->user->can('delete', $lineup);

        $this->assertTrue($isAllowed);
    }

    public function test_forbids_another_user_to_delete(): void
    {
        $lineup = Lineup::factory()->create();
        $otherUser = User::factory()->create();

        $isAllowed = $otherUser->can('delete', $lineup);

        $this->assertFalse($isAllowed);
    }
}
