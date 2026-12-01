-- Foundation only. Not automatically applied; no seed records or production data.
-- crm_person_references is an identity anchor for existing CRM People keys, not a student roster.
-- Hydration must resolve an authorized existing People record; never substitute a Colleague ID.
CREATE TABLE crm_person_references (
    person_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employment_employers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    industry_list_key VARCHAR(64) NULL,
    industry_code VARCHAR(160) NULL,
    contact_email VARCHAR(254) NULL,
    contact_phone VARCHAR(40) NULL,
    location_text VARCHAR(255) NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    updated_by VARCHAR(64) NOT NULL,
    KEY employment_employer_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employment_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    person_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    employer_id BIGINT UNSIGNED NULL,
    job_title VARCHAR(200) NULL,
    status_list_key VARCHAR(64) NOT NULL,
    status_code VARCHAR(160) NOT NULL,
    type_list_key VARCHAR(64) NULL,
    type_code VARCHAR(160) NULL,
    verification_list_key VARCHAR(64) NULL,
    verification_code VARCHAR(160) NULL,
    related_to_program BOOLEAN NULL,
    academic_program_reference VARCHAR(160) NULL,
    academic_connection_key VARCHAR(64) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    collected_at DATETIME NOT NULL,
    data_source VARCHAR(100) NOT NULL,
    verified_at DATETIME NULL,
    verified_by VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    updated_by VARCHAR(64) NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT employment_record_person FOREIGN KEY (person_key) REFERENCES crm_person_references(person_key),
    CONSTRAINT employment_record_employer FOREIGN KEY (employer_id) REFERENCES employment_employers(id),
    CONSTRAINT employment_record_dates CHECK (end_date IS NULL OR start_date IS NULL OR end_date >= start_date),
    KEY employment_person_dates (person_key, start_date),
    KEY employment_collected (collected_at),
    KEY employment_status (status_list_key, status_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Restricted separately; deliberately absent from the reporting view below.
CREATE TABLE employment_compensation (
    employment_record_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    amount DECIMAL(14,2) NOT NULL,
    currency_code CHAR(3) NOT NULL,
    pay_basis VARCHAR(30) NOT NULL,
    collected_at DATETIME NOT NULL,
    created_by VARCHAR(64) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(64) NOT NULL,
    CONSTRAINT employment_pay_record FOREIGN KEY (employment_record_id) REFERENCES employment_records(id),
    CONSTRAINT employment_nonnegative_pay CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employment_reporting_programs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    description TEXT NULL,
    category_list_key VARCHAR(64) NULL,
    category_code VARCHAR(160) NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    updated_by VARCHAR(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employment_program_people (
    reporting_program_id BIGINT UNSIGNED NOT NULL,
    person_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    joined_on DATE NULL,
    ended_on DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    PRIMARY KEY (reporting_program_id,person_key),
    CONSTRAINT employment_program_person FOREIGN KEY (person_key) REFERENCES crm_person_references(person_key),
    CONSTRAINT employment_person_program FOREIGN KEY (reporting_program_id) REFERENCES employment_reporting_programs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employment_program_records (
    reporting_program_id BIGINT UNSIGNED NOT NULL,
    employment_record_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    PRIMARY KEY (reporting_program_id,employment_record_id),
    CONSTRAINT employment_record_program FOREIGN KEY (reporting_program_id) REFERENCES employment_reporting_programs(id),
    CONSTRAINT employment_program_record FOREIGN KEY (employment_record_id) REFERENCES employment_records(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employment_followups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    person_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reporting_program_id BIGINT UNSIGNED NULL,
    followup_type VARCHAR(100) NOT NULL,
    scheduled_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    status_list_key VARCHAR(64) NOT NULL,
    status_code VARCHAR(160) NOT NULL,
    assigned_staff_key VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    updated_by VARCHAR(64) NOT NULL,
    CONSTRAINT employment_followup_person FOREIGN KEY (person_key) REFERENCES crm_person_references(person_key),
    CONSTRAINT employment_followup_program FOREIGN KEY (reporting_program_id) REFERENCES employment_reporting_programs(id),
    KEY employment_followup_schedule (assigned_staff_key,scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- form_key/form_revision reference the shared builder contract. Its durable version table is pending.
CREATE TABLE employment_surveys (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reporting_program_id BIGINT UNSIGNED NOT NULL,
    form_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    form_revision INT UNSIGNED NOT NULL,
    name VARCHAR(200) NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    CONSTRAINT employment_survey_program FOREIGN KEY (reporting_program_id) REFERENCES employment_reporting_programs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employment_survey_submissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    survey_id BIGINT UNSIGNED NOT NULL,
    person_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    collected_at DATETIME NOT NULL,
    form_revision INT UNSIGNED NOT NULL,
    schema_snapshot LONGTEXT NOT NULL,
    answers_snapshot LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by VARCHAR(64) NOT NULL,
    CONSTRAINT employment_submission_survey FOREIGN KEY (survey_id) REFERENCES employment_surveys(id),
    CONSTRAINT employment_submission_person FOREIGN KEY (person_key) REFERENCES crm_person_references(person_key),
    KEY employment_submission_history (person_key,collected_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Append-only history contract; future write repositories must append within the same transaction.
CREATE TABLE employment_audit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entity_type VARCHAR(50) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(50) NOT NULL,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actor_key VARCHAR(64) NOT NULL,
    change_summary TEXT NOT NULL,
    KEY employment_audit_entity (entity_type,entity_id,occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per employment record; no compensation, contact details, answers or grant rate logic.
CREATE SQL SECURITY INVOKER VIEW rpt_employment_records AS
SELECT r.id AS employment_record_id, r.person_key, r.employer_id, e.name AS employer_name,
       r.job_title, r.status_list_key, r.status_code, r.type_code, r.verification_code,
       r.related_to_program, r.academic_program_reference, r.academic_connection_key,
       r.start_date, r.end_date, r.collected_at, r.data_source, r.verified_at,
       r.created_at, r.updated_at
FROM employment_records r LEFT JOIN employment_employers e ON e.id = r.employer_id;
