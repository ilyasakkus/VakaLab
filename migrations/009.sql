CREATE TABLE IF NOT EXISTS case_resource_files (
    id VARCHAR(64) PRIMARY KEY,
    case_id VARCHAR(64) NOT NULL,
    filename VARCHAR(255) NOT NULL,
    mime VARCHAR(128) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    FOREIGN KEY(case_id) REFERENCES cases(id)
);
