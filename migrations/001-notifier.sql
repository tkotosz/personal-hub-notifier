-- The notifier's tables (personal-hub contract/notifications.md): the devices, the notifications
-- (the history, removed after 90 days) with their deliveries, the owner's settings, and the tables
-- of the event outbox (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent, and the
-- events the consumer handled (for deduplication).
CREATE TABLE push_devices (
    id uuid PRIMARY KEY,
    name TEXT NOT NULL,
    -- a capability URL: never shown in the API
    endpoint TEXT NOT NULL UNIQUE,
    p256dh TEXT NOT NULL,
    auth TEXT NOT NULL,
    registered_at TIMESTAMPTZ NOT NULL,
    last_sent_at TIMESTAMPTZ,
    last_failed_at TIMESTAMPTZ
);

CREATE TABLE notifications (
    id uuid PRIMARY KEY,
    source TEXT NOT NULL,
    dedupe_key TEXT NOT NULL,
    title TEXT NOT NULL,
    text TEXT,
    link TEXT,
    urgency TEXT NOT NULL,
    status TEXT NOT NULL,
    requested_at TIMESTAMPTZ NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    sent_at TIMESTAMPTZ,
    reason TEXT,
    attempts INTEGER NOT NULL DEFAULT 0,
    next_attempt_at TIMESTAMPTZ,
    -- a test notification's one device (no foreign key: a removed device ends it as NO_DEVICE)
    device_id uuid
);

-- Delivered once per source and key: duplicates and rejected requests don't take the key.
CREATE UNIQUE INDEX notifications_once ON notifications (source, dedupe_key)
    WHERE status NOT IN ('DUPLICATE', 'REJECTED');
CREATE INDEX notifications_waiting ON notifications (requested_at) WHERE status IN ('QUEUED', 'HELD');

CREATE TABLE deliveries (
    notification_id uuid NOT NULL REFERENCES notifications (id) ON DELETE CASCADE,
    device_id uuid REFERENCES push_devices (id) ON DELETE SET NULL,
    status TEXT NOT NULL,
    at TIMESTAMPTZ NOT NULL,
    error TEXT
);
CREATE INDEX deliveries_of_notification ON deliveries (notification_id, at);

CREATE TABLE settings (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    quiet_hours_start TEXT,
    quiet_hours_end TEXT,
    time_zone TEXT NOT NULL
);

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);

CREATE TABLE processed_events (
    consumer VARCHAR(255) NOT NULL,
    event_id VARCHAR(255) NOT NULL,
    processed_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (consumer, event_id)
);
