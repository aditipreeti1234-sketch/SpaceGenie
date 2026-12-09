-- Run once against an existing SpaceGenie database. New installations get this
-- column from database.sql. Existing accounts stay regular users by default.
ALTER TABLE users ADD COLUMN role ENUM('user','admin') NOT NULL DEFAULT 'user';
-- After the migration, explicitly grant administrator access:
-- UPDATE users SET role='admin' WHERE email='your-admin-email@example.com';
