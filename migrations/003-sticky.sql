-- Grouped, sticky notifications with action buttons (personal-hub contract/notifications.md): the
-- group the sender asked for (without the source prefix), whether it is sticky and silent, and its
-- buttons as a JSON list of { title, link }. Notifications kept before have none.
ALTER TABLE notifications ADD COLUMN group_name TEXT;
ALTER TABLE notifications ADD COLUMN sticky BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE notifications ADD COLUMN silent BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE notifications ADD COLUMN actions JSONB NOT NULL DEFAULT '[]';
