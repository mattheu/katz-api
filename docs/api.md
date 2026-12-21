# KATZ API, v1

Base URL: `https://katz-api.on-forge.com/v1`. Locally: `http://localhost:8080/v1`.

JSON in, JSON out. Every endpoint needs `Authorization: Bearer <key>`.

## Errors

Any non-2xx response has this body:

```json
{ "error": { "code": "not_your_turn", "message": "It isn't your move." } }
```

| Status | `code` | When |
|---|---|---|
| 401 | `unauthorised` | Key missing, malformed or unknown |
| 404 | `not_found` | No such route, a malformed game id, or a game you aren't playing in |
| 409 | `stale` | `moveCount` doesn't match the game; the body also carries `game` |
| 409 | `not_your_turn` | Body also carries `game` |
| 409 | `game_over` | The game is won, drawn or abandoned; body also carries `game` |
| 413 | `too_large` | Body over 1KB |
| 422 | `bad_request` | Malformed body or out-of-range values |
| 422 | `column_full` | |
| 422 | `no_opponent` | Fewer or more than one other user exists |
| 500 | `server_error` | |

## Keys

Keys look like `katz_` plus 43 base64url characters (32 random bytes). The
server stores only the key's SHA-256 hash. Keys are issued with
`php bin/katz user:add`. They don't expire; `user:rotate` replaces one.

## `GET /me`

Checks the key. 200:

```json
{ "id": "7e29ee7e-ec8c-4abf-a102-3fc214d7354c", "username": "matt" }
```

User ids are the same UUIDs the app already writes onto posts.

## Connect 4

A game object:

```json
{
  "id": "b3c1…",
  "moves": "4435",
  "firstSide": "dogs",
  "you": "cats",
  "status": "playing",
  "winner": null,
  "updatedAt": "2026-12-16T10:04:11Z"
}
```

- `moves`: columns 1–7, oldest first, as a string. Empty for a new game.
- `firstSide`: the side that moved first, which is the starter's side.
- `you`: the caller's side.
- `status`: `playing`, `won`, `draw` or `abandoned`. `winner` is `cats` or `dogs` when `won`, otherwise null.
- Whose turn it is follows from `moves.length` and `firstSide`. The client works out the winning four itself.

### `GET /connect4/game`

The caller's most recent game, in any state. 200 `{ "game": Game }`, or `{ "game": null }` if they have none.

### `POST /connect4/game`

Body: `{ "side": "cats" | "dogs" }`. Starts a game against the only other
user. The caller plays `side` and moves first. Any unfinished game between
the two is marked `abandoned`. Returns 201 `{ "game": Game }`.

### `POST /connect4/game/{id}/moves`

Body: `{ "column": 1–7, "moveCount": n }`. `moveCount` is how many moves the
client has seen, which stops a move being played on top of one it didn't
know about. The server replays the game, checks the move is the caller's
and legal, appends it and settles `status` and `winner`. Returns 200
`{ "game": Game }`.

## CORS

Origins come from `ALLOWED_ORIGINS` (comma-separated). An `OPTIONS` preflight
returns 204 with `Access-Control-Allow-Origin` echoing an allowed origin,
`Access-Control-Allow-Headers: Authorization, Content-Type`,
`Access-Control-Allow-Methods: GET, POST, OPTIONS`,
`Access-Control-Max-Age: 86400` and `Vary: Origin`. Responses to other
origins carry no CORS headers.
