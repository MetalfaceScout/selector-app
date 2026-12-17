# Plan

Where the rebuild stands and what comes next. The rebuild lives on the `new-app` branch; the old
Livewire app is on `main`.

## Done (as of 2026-12-16, not yet committed)

1. Players on the server: models, factories, policies.
2. `/selector` page, guest sessions, landing page.
3. The board: drag and drop, whole-board saves.
4. Player management: add, edit ratings and position locks, delete.
5. Matchmake, Shuffle, "Run this team" and "Undo last run", with sit-outs tracked per night.
6. lfstats lookup: search, add by IPL id, refresh, telling apart players who share a callsign.
7. Main center: a per-user setting that every newly added player gets.
8. Two matchmakers, saved per user: close matchups (the default: similar players face each
   other, within 2 MVP where possible) and even team totals (the Phase 5 one).
9. Google sign-in (Socialite) at the top of the login and register pages, with email and password
   below. A verified Google email links to an existing verified account with the same email;
   accounts made with Google have no password (`password` NULL).
10. Settings for Google accounts: Profile is name and email; the Account page (was Security) has
    Google (connect), the password (set a first one, or update it), two-factor, passkeys and
    Delete account. Changing the password, connecting Google and deleting the account need a
    recent "confirm it's you", which accepts Google as well as a password or passkey.
11. Ratings from one arena: lfstats added a `center` filter to its player routes. A player with
    a center is rated from their games there at each position where they have 5 or more, and
    from all centers elsewhere. The player editor says which, per position.
12. Sessions and history: each run joins the user's current session (`play_sessions`), which
    ends by itself at 4 a.m. in the browser's time zone, or from the Session menu next to "Run
    this team" (Start new session, End session). Player cards show games played this session,
    and sit-outs follow the session. The History page lists every session's games and teams.
13. Navigation: the sidebar is just Selector and History. The Dashboard page, the Laravel logo,
    the starter kit's links and its unused header layout are gone; signing in lands on the
    Selector, and the app is named "Team Selector" (`APP_NAME`).
14. Positions played: the player info dialog counts the player's saved games at each position,
    across every session (`history.positions_played`). Matchmaking does not use it.
15. VIPs: a "VIP: plays every game" box in the player info dialog (`players.vip`) seats the
    player in every Matchmake and Shuffle unless they are benched; their card has a star.
16. Match locks: "Matched with" and "Position for both" in the player info dialog lock two
    players to face each other in every Matchmake and Shuffle (`players.match_partner_id`,
    `match_modifier`). The pair plays or sits out together, and their cards share a lettered
    link badge. A benched partner frees the other player.

## Open items

- **Search shows career numbers:** the "Add from lfstats" matches show each player's all-centers
  games and MVP, because search uses the all-centers list (the center list leaves out players who
  never played there). Showing arena numbers would need a second cached download per center.
- **Changing a player's center** does not re-rate them until they are refreshed; the editor says
  so. Refreshing automatically after the change is possible.

- **Mid-size screens:** since everything was scaled up by 25% for touchscreens, the three-column
  board needs about 1,440px for itself. With the sidebar closed (the default at sign-in) a 1600px
  screen has that; with it open, only a 1920px screen does. Narrower screens get the stacked
  layout, where the teams sit below the fold. Waiting on which screen the app runs on before
  designing a layout for that size.
- **Browser check:** Phases 5 and 6 and the main center have only been tested by the test suites,
  not clicked through in a browser.
- **Guests:** guest users can reach the verify-email screen from Settings, which they can never
  complete.
- **Guest pruning:** temporary guest users, with their players and lineups, are never deleted.
- **Deploying Google sign-in:** production is `selector.metalface.me` (self-hosted, nginx on
  Ubuntu). Google only accepts redirect URIs on `localhost` or over https, so the site needs a
  certificate before Google sign-in works there, and the URI to register is
  `https://selector.metalface.me/auth/google/callback`. Signing in with Google from the LAN IP
  (`http://10.7.0.22:8000`) will not work; email and password still do.
- **Confirming with Google** is only as strong as the Google session in that browser: on a shared
  touchscreen where the operator stays signed in to Google, it passes without a password. Asking
  Google to re-prompt (`prompt`/`max_age`) is a possible follow-up.
- **Moving fully to Google:** if email and password sign-up is to go, turn off
  `Features::registration()` in `config/fortify.php` and drop the email form from the register page.
- **Competitive matchmaking:** `matchmake()` takes a mode, but only `head-to-head` and `team-totals` exist. lfstats'
  `/api/rankings` global rating is a possible input.
- **From the README, not started:** Queen Bee, the predictor model.
- **Housekeeping:** `npm run check` reports format problems in 9 files: the five `.ai/rules`
  files (kept in their own style on purpose), `README.md` and the three lfstats JSON fixtures.
  Excluding those from the formatter would make the check pass. The main JS bundle is 580 kB and
  triggers Vite's chunk-size warning.

## Values worth revisiting

| Value                                       | Where                                                                 | Now                                 |
| ------------------------------------------- | --------------------------------------------------------------------- | ----------------------------------- |
| Team totals count as even                   | `matchmakerSettings.evenTeams` in `resources/js/domain/matchmaker.ts` | within 1 MVP                        |
| A head-to-head counts as close              | `matchmakerSettings.closeMatchup`                                     | within 2 MVP                        |
| Random nudge to strength before pairing     | `matchmakerSettings.strengthJitter`                                   | up to 1 MVP                         |
| Deals tried before keeping the closest      | `matchmakerSettings.maxDeals`                                         | 200                                 |
| When a session ends by itself               | `PlaySession::DAY_STARTS_AT_HOUR`                                     | 4 a.m. (browser time zone)          |
| Sessions per History page                   | `HistoryController::SESSIONS_PER_PAGE`                                | 5                                   |
| lfstats player list cache                   | `FetchPlayerAverages`                                                 | 24 hours                            |
| Wait after a failed lfstats download        | same                                                                  | 5 minutes                           |
| lfstats lookups per user                    | `lfstats` rate limiter in `AppServiceProvider`                        | 30 a minute                         |
| Size of everything                          | `html` font size in `resources/css/app.css`                           | 125%                                |
| Room the three-column board needs           | `@6xl:` on the grid in `resources/js/pages/selector.tsx`              | 72rem (1,440px at 125%)             |
| Press before a touch starts a drag          | `TouchSensor` delay in `resources/js/pages/selector.tsx`              | 100 ms (8px of movement cancels it) |
