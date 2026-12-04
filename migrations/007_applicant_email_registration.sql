ALTER TABLE applicant_accounts
    MODIFY google_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL;

CREATE TABLE applicant_email_verifications (
    token_hash BINARY(32) NOT NULL PRIMARY KEY,
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX applicant_verification_expiry (expires_at)
) ENGINE=InnoDB;

CREATE TABLE applicant_rate_limits (
    bucket_key BINARY(32) NOT NULL PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    INDEX applicant_rate_limit_expiry (expires_at)
) ENGINE=InnoDB;
