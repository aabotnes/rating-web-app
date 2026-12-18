-- Push notifications: the phones and computers an admin turned notifications on for.
CREATE TABLE push_subscriptions (
    id            INTEGER PRIMARY KEY,
    user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    endpoint      TEXT    NOT NULL UNIQUE,   -- the browser's push service address for this device
    p256dh        TEXT    NOT NULL,          -- the device's public key (base64url)
    auth          TEXT    NOT NULL,          -- the device's auth secret (base64url)
    device        TEXT,                      -- a short name from the browser, for the list
    created_at    TEXT    NOT NULL DEFAULT (datetime('now')),
    last_sent_at  TEXT,
    last_error    TEXT
);
CREATE INDEX push_subscriptions_user ON push_subscriptions(user_id);
