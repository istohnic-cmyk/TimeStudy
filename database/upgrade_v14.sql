-- Apply once to v13 after backup. Not needed for a fresh install.
CREATE TABLE simulator_attempts (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 simulator_version INT NOT NULL,
 case_id INT NOT NULL,
 order_json TEXT NOT NULL,
 score INT NOT NULL,
 used_minutes INT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_simulator_user_case(user_id,simulator_version,case_id,id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CHECK (score BETWEEN 0 AND 30),
 CHECK (used_minutes BETWEEN 0 AND 180)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
