-- Accounts, admin approval, login protection (the same system as the planner app)

CREATE TABLE users (
    id               INTEGER PRIMARY KEY,
    username         TEXT    NOT NULL COLLATE NOCASE UNIQUE,
    email            TEXT    NOT NULL COLLATE NOCASE UNIQUE,
    password_hash    TEXT    NOT NULL,
    display_name     TEXT    NOT NULL,
    preferred_color  TEXT    NOT NULL DEFAULT 'rose',
    language         TEXT    NOT NULL DEFAULT 'en',
    theme            TEXT    NOT NULL DEFAULT 'system',   -- system | light | dark
    avatar           TEXT,                                 -- stored picture file name, NULL = none
    is_admin         INTEGER NOT NULL DEFAULT 0,           -- appointed by the main admin
    status           TEXT    NOT NULL DEFAULT 'pending'
                     CHECK (status IN ('pending', 'active', 'rejected', 'disabled')),
    created_at       TEXT    NOT NULL DEFAULT (datetime('now')),
    approved_at      TEXT,
    approved_by      INTEGER REFERENCES users(id),
    rejected_at      TEXT,
    rejected_by      INTEGER REFERENCES users(id),
    reject_reason    TEXT,
    last_login_at    TEXT
);
CREATE INDEX users_status ON users(status);

CREATE TABLE remember_tokens (
    id          INTEGER PRIMARY KEY,
    user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash  TEXT    NOT NULL UNIQUE,
    expires_at  TEXT    NOT NULL,
    created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE password_resets (
    id          INTEGER PRIMARY KEY,
    user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash  TEXT    NOT NULL UNIQUE,
    expires_at  TEXT    NOT NULL,
    used_at     TEXT,
    created_by  INTEGER REFERENCES users(id),
    created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- Used for rate limiting login, registration and password reset.
CREATE TABLE login_attempts (
    id            INTEGER PRIMARY KEY,
    kind          TEXT    NOT NULL,
    ip            TEXT    NOT NULL,
    identifier    TEXT,
    success       INTEGER NOT NULL DEFAULT 0,
    attempted_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX login_attempts_ip ON login_attempts(kind, ip, attempted_at);
CREATE INDEX login_attempts_identifier ON login_attempts(kind, identifier, attempted_at);
