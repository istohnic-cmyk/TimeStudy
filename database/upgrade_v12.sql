-- Apply once to v11 after backing up.
CREATE TABLE assessment_attempts (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 assessment_version INT NOT NULL,
 answers_json TEXT NOT NULL,
 score INT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_assessment_user_version(user_id,assessment_version,id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CHECK (score BETWEEN 0 AND 8)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
