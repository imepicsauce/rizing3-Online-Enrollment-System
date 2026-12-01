-- Enrollment applications. Applicants apply first; a student account can only be created after the registrar accepts them.
-- Safe to import into an existing enrollment database and to rerun.
CREATE TABLE IF NOT EXISTS applications (
    ID INT NOT NULL AUTO_INCREMENT,
    reference VARCHAR(20) NOT NULL,
    fname VARCHAR(100) NOT NULL,
    lname VARCHAR(100) NOT NULL,
    birthdate VARCHAR(10) NOT NULL,
    email VARCHAR(100) NOT NULL DEFAULT '',
    course VARCHAR(20) NOT NULL,
    details TEXT NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'pending',
    studnum VARCHAR(20) NULL,
    decision_note VARCHAR(255) NOT NULL DEFAULT '',
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (ID),
    UNIQUE KEY uq_application_reference (reference),
    KEY idx_application_status (status, submitted_at),
    KEY idx_application_person (lname, fname, birthdate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
