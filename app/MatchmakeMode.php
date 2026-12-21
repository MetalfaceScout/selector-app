<?php

namespace App;

/**
 * Which matchmaker picks the teams, saved per user in `users.matchmake_mode`.
 *
 * The matchmaking itself runs in the browser; these values must match the
 * `MatchmakeMode` type in `resources/js/domain/matchmaker.ts`.
 */
enum MatchmakeMode: string
{
    /** Players of similar strength face each other; each pair gets a random position. */
    case HeadToHead = 'head-to-head';

    /** Random positions, with the teams balanced on their totals alone. */
    case TeamTotals = 'team-totals';
}
