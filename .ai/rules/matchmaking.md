---
paths:
  - app/Enums/**
  - app/Position.php
  - resources/js/domain/**
  - resources/js/predictor/**
  - resources/js/pages/selector*
  - resources/sm5-formats.json
---

# Matchmaking

## The bench never participates

Matchmaking and shuffling operate on the player pool and the teams only. Players in the
`bench` zone are deliberately excluded — that is how an operator sits someone out.

## Slot is not position

- **Position** is a role. Five values, modelled by the `Position` enum. It is what lfstats
  rates and what `player_positions` is keyed by.
- **Slot** is an index into a gametype's lineup, `0..N-1`. It is what the board is keyed by.
- A gametype maps slot to position, and **two slots can share a position**: 6v6 has Scout at
  both slot 2 and slot 3.

That mapping belongs to the gametype format table, never to the enum or the model. The
original `Player::getMVPFromIndex()` hardcoded the 6v6 layout inside the model; do not
recreate that.

## Positions are strings end to end

`Position` is string-backed (`commander`, `heavy`, `scout`, `ammo`, `medic`). The lfstats API
uses those same names, both as `{position}_avg_mvp` prefixes in `/api/players/averages` and as
`by_position[].position` in `/api/players/{iplId}`, so `Position::from($name)` is the whole
mapping. The old integer `byPosition[1..5]` keys belonged to the scraped page payload and are
gone. Do not reintroduce integer position keys anywhere: not in the schema, the client or the
enum.

## matchmake() takes a mode

- `social` — seeds an empty slot pair with a **random** pool player. This is the current
  and default behaviour, and the variety is wanted for social nights.
- `competitive` — seeds from the **positional median** instead.

Give the function the `mode` parameter even while only `social` ships, so the signature
never has to change.

## Unrated players pair with each other by intent

When filling a slot, partition candidates on whether they have a rating for that position
and pair within each partition. Clustering unknowns together is a deliberate goal, not a
side effect — the old code achieved it accidentally by defaulting every MVP to `4`, an
outlier below 96% of real ratings, which broke for imported players (who got `0` instead).

Within the unrated group, order by overall `avg_mvp`: a regular who has never commanded is
not the same as a first-timer, and at St George 34% of position-slots are unrated.

## Shrink low-sample ratings toward the positional prior

```
estimate = (n * avg_mvp + k * globalAvg) / (n + k)
```

`n` is `player_positions.games`, `globalAvg` is the population mean for that position
(Commander 16.81, Heavy 14.86, Scout 13.59, Ammo 14.51, Medic 16.21; the game-weighted mean of
`/api/players/averages` reproduced these within 0.25 on 2026-11-21, so recompute from it when needed),
`k` ≈ 5 pseudo-games. At `n = 0` the formula returns the prior, so manual estimates need no
special case.

## The matchmaker is a pure TypeScript function

It takes players, gametype, mode and a seeded RNG, and returns placements. No database
access, no side effects, fully unit-testable over many seeded runs. Do not reimplement it
in PHP — the server never computes placements.

## The win predictor

`app:predictor-update` trains it in Node (`resources/js/predictor/train.ts`) so that training and
the board rate players with the same `ratings.ts`. The model is one weight per position, saved to
`storage/app/private/predictor/model.json` and not committed, because the server retrains itself.

- Rate players only from games before the one being predicted.
- There is no side advantage: lfstats' team colours do not map to our red and blue.
- A new model replaces the old one only if it beats the summed MVP on the newest 15% of games.
- Node runs these files directly: value imports need their `.ts` extension and no `@/` alias.
