CREATE TABLE IF NOT EXISTS workspace_ai_models (
    owner_id VARCHAR(64) NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    model VARCHAR(100) NOT NULL,
    PRIMARY KEY(owner_id,endpoint_hash),
    FOREIGN KEY(owner_id) REFERENCES users(id)
);
