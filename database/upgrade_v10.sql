CREATE TABLE submission_events (
 id INT PRIMARY KEY AUTO_INCREMENT,
 submission_id INT NOT NULL,
 actor_id INT NULL,
 event_kind VARCHAR(20) NOT NULL,
 score TINYINT UNSIGNED NULL,
 feedback TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_submission_events(submission_id,id),
 FOREIGN KEY(submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
 FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE SET NULL,
 CHECK(event_kind IN ('submitted','resubmitted','accepted','revision')),
 CHECK(score IS NULL OR score <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
