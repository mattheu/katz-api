CREATE TABLE users (
    id CHAR(36) NOT NULL PRIMARY KEY,
    username VARCHAR(32) NOT NULL UNIQUE,
    key_hash CHAR(64) NOT NULL UNIQUE,
    created_at CHAR(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE connect4_games (
    id CHAR(16) NOT NULL PRIMARY KEY,
    seq BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE,
    starter_id CHAR(36) NOT NULL,
    opponent_id CHAR(36) NOT NULL,
    first_side VARCHAR(4) NOT NULL CHECK (first_side IN ('cats', 'dogs')),
    moves VARCHAR(42) NOT NULL DEFAULT '',
    status VARCHAR(9) NOT NULL DEFAULT 'playing' CHECK (status IN ('playing', 'won', 'draw', 'abandoned')),
    winner VARCHAR(4) NULL CHECK (winner IN ('cats', 'dogs')),
    created_at CHAR(20) NOT NULL,
    updated_at CHAR(20) NOT NULL,
    FOREIGN KEY (starter_id) REFERENCES users (id),
    FOREIGN KEY (opponent_id) REFERENCES users (id),
    KEY starter_created (starter_id, created_at),
    KEY opponent_created (opponent_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
