CREATE TABLE IF NOT EXISTS forum_reactions (
    post_id VARCHAR(64) NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    favorite INT NOT NULL DEFAULT 0,
    vote VARCHAR(10) NOT NULL DEFAULT 'none',
    PRIMARY KEY(post_id,user_id),
    FOREIGN KEY(post_id) REFERENCES forum_posts(id),
    FOREIGN KEY(user_id) REFERENCES users(id),
    CHECK(favorite IN (0,1)),
    CHECK(vote IN ('none','like','dislike'))
);
CREATE TABLE IF NOT EXISTS forum_reaction_events (
    id VARCHAR(64) PRIMARY KEY,
    app_id VARCHAR(64) NOT NULL,
    post_id VARCHAR(64) NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    post_sequence INT NOT NULL,
    client_key VARCHAR(100) NOT NULL,
    reaction VARCHAR(10) NOT NULL,
    active INT NOT NULL,
    previous_value VARCHAR(10) NOT NULL,
    new_value VARCHAR(10) NOT NULL,
    created_at VARCHAR(32) NOT NULL,
    UNIQUE(app_id,client_key),
    UNIQUE(post_id,post_sequence),
    FOREIGN KEY(app_id) REFERENCES applications(id),
    FOREIGN KEY(post_id) REFERENCES forum_posts(id),
    FOREIGN KEY(user_id) REFERENCES users(id)
);
