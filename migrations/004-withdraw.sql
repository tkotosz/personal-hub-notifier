-- Withdrawing a group (personal-hub contract/notifications.md, "Withdrawing"): a withdrawal is kept
-- as a row of its own in the history, next to the notifications asked for (kind NOTIFICATION, as all
-- rows kept before). A request and a withdrawal may share a dedupe key: each kind is delivered once
-- per source and key.
ALTER TABLE notifications ADD COLUMN kind TEXT NOT NULL DEFAULT 'NOTIFICATION';

DROP INDEX notifications_once;
CREATE UNIQUE INDEX notifications_once ON notifications (source, kind, dedupe_key)
    WHERE status NOT IN ('DUPLICATE', 'REJECTED');

-- the newest row of a group: what decides whether a withdrawal is pushed
CREATE INDEX notifications_of_group ON notifications (source, group_name, requested_at)
    WHERE group_name IS NOT NULL;
