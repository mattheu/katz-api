CREATE TABLE users (
    id TEXT PRIMARY KEY,
    username TEXT UNIQUE NOT NULL,
    key_hash TEXT UNIQUE NOT NULL,
    created_at TEXT NOT NULL
);

CREATE TABLE connect4_games (
    id TEXT PRIMARY KEY,
    starter_id TEXT NOT NULL REFERENCES users (id),
    opponent_id TEXT NOT NULL REFERENCES users (id),
    first_side TEXT NOT NULL CHECK (first_side IN ('cats', 'dogs')),
    moves TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'playing' CHECK (status IN ('playing', 'won', 'draw', 'abandoned')),
    winner TEXT NULL CHECK (winner IN ('cats', 'dogs')),
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
