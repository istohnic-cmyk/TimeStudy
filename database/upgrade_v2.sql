CREATE TABLE schedule_blocks (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 task_id INT NULL,
 title VARCHAR(180) NOT NULL,
 day DATE NOT NULL,
 start_minute SMALLINT UNSIGNED NOT NULL,
 end_minute SMALLINT UNSIGNED NOT NULL,
 kind VARCHAR(20) NOT NULL,
 INDEX idx_schedule_day(user_id,day,start_minute),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE SET NULL,
 CHECK(start_minute < end_minute AND end_minute <= 1440)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE reflections (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 day DATE NOT NULL,
 planned_minutes SMALLINT UNSIGNED NOT NULL,
 actual_minutes SMALLINT UNSIGNED NOT NULL,
 distraction VARCHAR(500) NOT NULL,
 next_step VARCHAR(500) NOT NULL,
 UNIQUE(user_id,day),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE submissions (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 lesson_id INT NOT NULL,
 answer TEXT NOT NULL,
 state VARCHAR(20) NOT NULL DEFAULT 'pending',
 score TINYINT UNSIGNED NULL,
 reviewer_id INT NULL,
 review TEXT NULL,
 submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME NULL,
 UNIQUE(user_id,lesson_id),
 INDEX idx_submission_state(state,submitted_at),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
 FOREIGN KEY(reviewer_id) REFERENCES users(id) ON DELETE SET NULL,
 CHECK(score IS NULL OR score <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
