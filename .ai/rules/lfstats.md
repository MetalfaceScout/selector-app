---
paths:
  - app/Actions/Lfstats/**
  - app/Console/Commands/Lfstats*
  - config/services.php
  - database/seeders/CenterSeeder.php
---

# lfstats integration

Reference: https://github.com/zmaniacz/lfstats/blob/main/docs/API.md. Verified against the live
API on 2026-11-21. Where this file and that doc disagree, the live API is what's described here.

## HTTP only — the database connection was removed deliberately

There was once a read-only `lfstats` Postgres connection in `config/database.php` with four
`Lfstats*` Eloquent models. All of it was dead code, and the credentials are discarded.
Do not reintroduce a direct database connection to lfstats.

## Use the public JSON API under `/api/` — never scrape pages

lfstats now has a documented public API at `https://lfstats.com/api/`. Every `GET` route is
unauthenticated, returns plain JSON, and uses `snake_case`. Call it through `Http::lfstats()`
(base URL, timeouts and User-Agent come from `config('services.lfstats')`), with paths like
`/api/centers`.

Do not parse the Next.js RSC payload (`self.__next_f.push(...)`) from page routes such as
`/players?center=…` or `/centers`. That was the stopgap before the API existed. Do not use the
old CakePHP `.json` endpoints either; they are gone.

Do not use `/api/query/v1/*` or `/mcp`. They need an API key with `query:read` and are built for
LLM clients. Everything this app needs is on the public routes.

## The routes this app uses

| Need | Route | Notes |
| --- | --- | --- |
| Center list | `GET /api/centers` | `{data: [{slug, name, short_name, city, country, sm5_games, laserball_games, legacy_sm5_games, last_played}]}`, busiest first, 23 rows |
| Player lookup (bulk) | `GET /api/players/averages` | Every player in lfstats, about 1,300 rows and 880 KB. **It has no center filter**: `?center=` is silently ignored |
| One player's profile | `GET /api/players/{iplId}` | IPL id with or without `#`. Never a callsign. `404` if unknown |
| SM5 game list | `GET /api/games` | Pass explicit dates: without them it covers only the last 10 days. No paging; every game since 2019 is one 2.8 MB response. Excluded games are left out |
| One game's results | `GET /api/games/{slug}/stats` | **Teams are listed winner first**, so never use team order as a feature. Guests have a null `ipl_id` |
| Global rating (optional) | `GET /api/rankings?limit=&offset=` | SM5 only, about 175 ranked players. Possible input for `competitive` mode |

Always pass `game_type=sm5` explicitly. Laserball (`lb`) has no positions, MVP or rating, and is
out of scope for this app.

## `/api/players/averages` field mapping

The doc only summarises this response. These are the live field names:

| lfstats field | Ours |
| --- | --- |
| `player_IPL_ID` (`#xxxxxxx`, note the casing) | `players.ipl_id` |
| `player_name` | `codename` |
| `avg_avg_mvp` | `players.avg_mvp` |
| `games_played` | `players.games_played` |
| `{position}_avg_mvp` | `player_positions.avg_mvp` |
| `{position}_avg_acc` | `player_positions.avg_accuracy` (see scale note below) |
| `{position}_games_played` | `player_positions.games` |

`{position}` is `commander`, `heavy`, `scout`, `ammo` or `medic`, which are exactly the
`Position` enum's backing values. `total_mvp`, `hit_diff`, `games_won` and `{position}_games_won`
are also returned. They are unused for now.

## Accuracy has two scales

- `/api/players/averages`: **0–100** (`avg_avg_acc: 88.7`).
- `/api/players/{iplId}`: **0–1** (`avg_accuracy: 0.776`).

Store accuracy as 0–1. Divide the averages value by 100 at the boundary and nowhere else.

## Unrated is JSON `null` now

A position the player has never played comes back as `{position}_avg_mvp: null` with
`{position}_games_played: 0`. The old `"$undefined"` string marker is gone. Map a `null` MVP to an
absent `player_positions` row.

`0` is still a real value: there are live rows with `avg_mvp: 0` and `games_played > 0`. Test for
`null`, never for falsiness (see schema.md).

## Players are identified by IPL id; callsigns are not unique

The stable key is the IPL id, a **string** like `#kzWkJy`. Callsigns change (the profile route
returns `previous_callsigns`) and can collide. So:

- Match a typed callsign case-insensitively against the cached averages list. If more than one
  player matches, show the candidates and let the operator pick. Never pick one silently.
  Use `GET /api/players/{iplId}` to show `home_center` and `last_played` when they need help
  choosing.
- Store the IPL id on the player and use it for every later refresh, never the callsign.
- Guests have no IPL id and are not in lfstats at all. A guest is a manual-entry player.

## Fetching, caching and failure

The API is official, but it is still someone else's server:

- Fetch only on explicit user action, through the artisan sync command or the seeder. Do not
  fetch per request or on a tight schedule. The one scheduled job is the weekly
  `app:predictor-update`.
- Download games in bulk only through `app:lfstats-download-games`: one request a second, and
  only games not already saved in `storage/app/private/lfstats`.
- Cache `/api/players/averages` in Laravel's cache (for example `Cache::remember`, around 24h).
  lfstats sends no cache headers, so the cache is entirely ours. Search the cached copy locally.
  Never re-download the whole list to look up one name.
- Use explicit timeouts and a real identifying User-Agent (already set on `Http::lfstats()`).
- **Validate the shape before trusting a response.** The doc's description of averages is loose,
  and fields can change. Require a non-empty `data` array, a plausible minimum count, the
  expected keys on each row, IPL ids that start with `#`, and center slugs that match
  `/^\d+-\d+$/`. Treat "parsed but implausible" as a failure.
- Errors are `{ "error": "..." }` with `400` or `404`. Treat any non-2xx response as a soft failure.
- Fail soft. If lookup breaks, the app falls back to manual MVP entry, which is a supported
  path, not an error state.

## The center seeder tries remote, then falls back

`GET /api/centers` supplies `slug` (→ `lf_center_id`), `name` (→ `pretty_name`) and
`short_name`. lfstats' `short_name` can be `null` (Leeds, Lost Worlds, and others), and it can
disagree with ours: it gives Syracuse `SYR` where the old list used `SYC`.

Use the remote `short_name` when it is non-null. Fill the nulls from the committed local list.
That local list is also the whole seed when the remote call fails or returns implausible data.
The API no longer exposes lfstats' internal center UUID, so there is no `lfstats_uuid` to store.

Skip the remote attempt when `config('services.lfstats.seed_remote')` is false or when
`app()->runningUnitTests()`, so CI and the test suite never touch the network. Fake it with
`Http::fake()` in tests.

Both paths write through the same `upsert` on `lf_center_id`, so re-seeding is idempotent
whichever path ran.
