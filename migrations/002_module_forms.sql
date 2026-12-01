-- Future PDO persistence; the current local preview remains session-backed.
CREATE TABLE module_forms (
    module_code VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    form_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL,
    schema_json LONGTEXT NOT NULL,
    PRIMARY KEY (module_code, form_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historical form snapshots must never be resolved against live validation lists.
ALTER TABLE recruitment_inquiries
    ADD COLUMN form_schema LONGTEXT NULL,
    ADD COLUMN form_values LONGTEXT NULL;
