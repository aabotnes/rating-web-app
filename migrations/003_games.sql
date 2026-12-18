-- Rating games: a group rates a set of items (beers, cakes, films …) and gets a leaderboard.

CREATE TABLE games (
    id              INTEGER PRIMARY KEY,
    owner_id        INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name            TEXT    NOT NULL,
    description     TEXT,
    template        TEXT    NOT NULL DEFAULT 'blank',
    -- physical: everyone rates on the host's screen. online: everyone rates on their own device.
    mode            TEXT    NOT NULL DEFAULT 'physical' CHECK (mode IN ('physical', 'online')),
    status          TEXT    NOT NULL DEFAULT 'setup' CHECK (status IN ('setup', 'playing', 'finished')),
    item_noun       TEXT,                                -- what the items are called ("brus"), NULL = "item"
    scale           TEXT    NOT NULL,                    -- JSON, see App\Scale
    -- fixed: in the listed order. random: shuffled at the start. free: the host picks the next one.
    item_order      TEXT    NOT NULL DEFAULT 'fixed' CHECK (item_order IN ('fixed', 'random', 'free')),
    -- free: tap your own name. fixed: in the listed order. random: a new random order for every item.
    turn_order      TEXT    NOT NULL DEFAULT 'free' CHECK (turn_order IN ('free', 'fixed', 'random')),
    -- each: the result is shown after every item. end: nothing is shown until the finale.
    reveal          TEXT    NOT NULL DEFAULT 'end' CHECK (reveal IN ('each', 'end')),
    blind           INTEGER NOT NULL DEFAULT 0,          -- items go by a code (A, B, C …) until the finale
    result_method   TEXT    NOT NULL DEFAULT 'average' CHECK (result_method IN ('average', 'median', 'total')),
    current_item_id INTEGER,
    show_item_result INTEGER NOT NULL DEFAULT 0,         -- the current item's result is on screen
    created_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    started_at      TEXT,
    finished_at     TEXT,
    updated_at      TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX games_owner ON games(owner_id);

CREATE TABLE criteria (
    id        INTEGER PRIMARY KEY,
    game_id   INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    name      TEXT    NOT NULL,
    weight    REAL    NOT NULL DEFAULT 1,
    sort      INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX criteria_game ON criteria(game_id, sort);

CREATE TABLE items (
    id        INTEGER PRIMARY KEY,
    game_id   INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    name      TEXT    NOT NULL,
    details   TEXT,
    code      TEXT,                                      -- blind label, given at the start
    sort      INTEGER NOT NULL DEFAULT 0,                -- order in the list
    play_pos  INTEGER,                                   -- order in play, given at the start
    done      INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX items_game ON items(game_id, sort);

CREATE TABLE participants (
    id        INTEGER PRIMARY KEY,
    game_id   INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    user_id   INTEGER REFERENCES users(id) ON DELETE SET NULL,   -- NULL = a guest at the table
    name      TEXT    NOT NULL,
    color     TEXT    NOT NULL DEFAULT 'rose',
    sort      INTEGER NOT NULL DEFAULT 0,
    joined_at TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX participants_game ON participants(game_id, sort);
CREATE UNIQUE INDEX participants_user ON participants(game_id, user_id) WHERE user_id IS NOT NULL;

CREATE TABLE ratings (
    item_id         INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    participant_id  INTEGER NOT NULL REFERENCES participants(id) ON DELETE CASCADE,
    criterion_id    INTEGER NOT NULL REFERENCES criteria(id) ON DELETE CASCADE,
    value           REAL    NOT NULL,
    updated_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (item_id, participant_id, criterion_id)
);

-- Someone sat this item out (does not count against the item).
CREATE TABLE passes (
    item_id         INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
    participant_id  INTEGER NOT NULL REFERENCES participants(id) ON DELETE CASCADE,
    PRIMARY KEY (item_id, participant_id)
);

-- Invite link for online games: approved accounts join as participants.
CREATE TABLE join_links (
    id          INTEGER PRIMARY KEY,
    game_id     INTEGER NOT NULL UNIQUE REFERENCES games(id) ON DELETE CASCADE,
    token       TEXT    NOT NULL UNIQUE,
    created_by  INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- A pending account that came through a link: which game to put it in once approved.
CREATE TABLE join_requests (
    user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    game_id     INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    invited_by  INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at  TEXT    NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (user_id, game_id)
);
