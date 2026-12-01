-- Schema foundation only: the current preview uses private PHP sessions.
-- No account or application is created by an inquiry.
CREATE TABLE prospects (
    id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    date_of_birth DATE NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(40) NOT NULL DEFAULT '',
    program_interest VARCHAR(160) NOT NULL DEFAULT '',
    school VARCHAR(160) NOT NULL DEFAULT '',
    -- Add the account FK when production identity storage is defined.
    account_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NULL,
    linked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY prospects_account (account_id),
    KEY prospects_match (email, date_of_birth)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recruitment_inquiries (
    id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    prospect_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subject VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    contact_preference VARCHAR(10) NOT NULL DEFAULT 'Email',
    status VARCHAR(20) NOT NULL DEFAULT 'New',
    assigned_to VARCHAR(100) NOT NULL DEFAULT '',
    notes TEXT NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY inquiries_queue (status, created_at),
    KEY inquiries_prospect (prospect_id),
    CONSTRAINT inquiries_prospect_fk FOREIGN KEY (prospect_id) REFERENCES prospects (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
