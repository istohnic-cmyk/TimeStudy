-- Apply once to v10 after backing up.
CREATE TABLE trainer_attempts (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 case_version INT NOT NULL,
 case_id INT NOT NULL,
 choice INT NOT NULL,
 is_correct INT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_trainer_user_version(user_id,case_version,id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CHECK (choice BETWEEN 0 AND 2),
 CHECK (is_correct IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
