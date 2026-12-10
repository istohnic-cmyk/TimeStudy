-- Apply once to v16 after backup. Fresh installations use schema.sql.
ALTER TABLE custom_scenarios ADD COLUMN archived_at DATETIME NULL DEFAULT NULL;
