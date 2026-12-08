---
paths:
  - database/migrations/**
  - database/seeders/**
  - app/Models/**
---

# Schema

## Never encode absence as an in-band value

NULL means "no data". Do not reintroduce `-1`, `0`, or `''` as placeholders — the
original schema used all three (`slot` -1, `lfstats_id` -1, `modifier` ''), and they
made queries lie (`where('lfstats_id', '!=', -1)`), poisoned averages, and foreclosed
unique constraints.

Before adding a `default()`, ask: could a user legitimately have chosen this value? If
yes it is a real default (`zone` 'player-pool', `gametype` 'sm5-6v6', `temp` false). If
no, it is a sentinel — use `nullable()` and no default.

## 0 is a real value in MVP and accuracy data

Never treat `0` as missing in anything derived from lfstats. A St George player
(Kthunder98) has a genuine scout record of `avgMvp: 0, avgAccuracy: 0, totalGames: 1` —
one game, scored nothing, hit nothing. Collapsing 0 into "unrated" erases real players.

Position MVP values range roughly 0.6–28 with a population median near 11.8.

## player_positions invariant

A row exists **iff** we have an MVP rating for that position.

- `avg_mvp` is `NOT NULL` — it is the reason the row exists.
- `games > 0` means the rating came from observed play; `games = 0` means it is a manual
  estimate entered by an operator.
- `avg_accuracy` is nullable because only lfstats supplies it; manual entry has no source
  for it and must not invent one.

An unrated position is an **absent row**, never a row of NULLs. Do not add nullability
that duplicates row absence.

## Players are soft-deleted on purpose

`SoftDeletes` exists so a possible future match-history feature can still name who played.
A hard delete makes past lineups unreadable and is unrecoverable. Note that
`users.id` cascades at the database level, which bypasses soft deletes — that is intended,
so pruned guest accounts do not leave orphaned players.

## A player's lfstats identity is the IPL id, a string

lfstats keys players by IPL id, e.g. `#kzWkJy`. It is alphanumeric, not an integer. Store it in
a nullable, indexed `string` column named `ipl_id`, including the leading `#`. The current
`players.lfstats_id` `unsignedBigInteger` column cannot hold it and should be replaced. NULL
means a manual or guest player with no lfstats record. Never store a callsign as an identifier,
because callsigns change and collide.

## Center identifiers

- `lf_center_id` (e.g. `4-2`) is the **Laserforce** site code. lfstats calls it the center
  `slug` (`/api/centers`, `?center=4-2` on `/api/games`), and it is the one to look up by.
- `short_name` (STG, LLT, …) now comes from lfstats' `short_name` when that is non-null. The
  committed center list still supplies it for centers where lfstats has none, so the list stays
  a permanent source, not just a network fallback.
- lfstats' internal center UUID is no longer exposed by the API. Do not add a column for it.

The pre-rewrite integer center IDs (17, 10, 8, 5, 7) are dead and have no mapping to the
current site codes.

## "All Centers" is a UI option, not a row

`center_id` NULL means no particular center. Do not seed an "All Centers" record — the old
schema used `center_id = 0` for this and it collided with a real foreign key.
