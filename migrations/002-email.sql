-- Email as a second channel (personal-hub contract/notifications.md, "Channels"): the channels a
-- notification goes by (the owner's override already applied; what was kept before went by push),
-- the email's failed tries, the channel of each delivery (an email has no device), the address
-- notifications are emailed to, and the owner's channels per sender.
ALTER TABLE notifications ADD COLUMN channels TEXT NOT NULL DEFAULT 'push';
ALTER TABLE notifications ADD COLUMN email_attempts INTEGER NOT NULL DEFAULT 0;
ALTER TABLE deliveries ADD COLUMN channel TEXT NOT NULL DEFAULT 'push';
ALTER TABLE settings ADD COLUMN email_address TEXT;

CREATE TABLE channel_overrides (
    source TEXT PRIMARY KEY,
    channels TEXT NOT NULL
);
