---
paths:
  - resources/js/**
  - app/Http/Controllers/**
  - app/Http/Requests/**
  - routes/**
---

# Board state and sync

## The client owns arrangement; the server owns durable facts

Board arrangement (a player's `zone` and `slot`) is client state. Drags, matchmaking,
shuffling and return-to-pool all mutate a local store and render immediately, with no
network round trip. The server stores durable facts: player identity, ratings, ownership.

## Never make a request per move

The previous version sent a Livewire round trip for every single drag, and each one
re-queried and re-rendered the whole board. That lag is the reason this rebuild exists.
Reintroducing per-move requests undoes the entire point.

## Arrangement syncs as one idempotent whole-board PUT

One operator on one device is a settled constraint, so sync is a debounced `PUT` of the
entire board, last-write-wins. No deltas, no conflict resolution, no CRDT, no retry queue —
the payload is twelve rows. Flush on `pagehide` with `sendBeacon` so closing the tab does
not lose the last change.

Player record changes (add, delete, edit ratings) are rare and immediate: optimistic local
write plus a request, rolled back on failure.

## Every player mutation is scoped to its owner

Read and write players through `$user->players()`, never a bare `Player::find($id)`. The
original code did the latter in `handleSlotDrop`, `removePlayer`, `updateMvp`,
`updateModifier` and `updateCenter`, which let any authenticated user move or delete another
user's players by guessing IDs. Authorization belongs on the policy, and there is a test
asserting a 403 across users.

## Guest sessions are a supported path

`/guest` mints a throwaway user with `temp = true` and logs them in — nobody at a laser tag
counter wants to create an account. It must not sit behind email verification, which a guest
can never satisfy.
