SET NAMES utf8mb4;
CREATE TABLE roles (
 id INT PRIMARY KEY AUTO_INCREMENT,
 code VARCHAR(30) NOT NULL UNIQUE,
 name VARCHAR(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE users (
 id INT PRIMARY KEY AUTO_INCREMENT,
 role_id INT NOT NULL,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE categories (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 name VARCHAR(100) NOT NULL,
 UNIQUE(user_id,name),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE goals (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 title VARCHAR(180) NOT NULL,
 target_date DATE NOT NULL,
 achieved TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tasks (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 category_id INT NULL,
 goal_id INT NULL,
 title VARCHAR(180) NOT NULL,
 due_date DATE NOT NULL,
 estimate INT NOT NULL,
 importance TINYINT NOT NULL,
 urgency TINYINT NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'open',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 completed_at DATETIME NULL,
 INDEX idx_tasks_owner_date(user_id,due_date),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL,
 FOREIGN KEY(goal_id) REFERENCES goals(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE focus_sessions (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 task_id INT NULL,
 planned_minutes INT NOT NULL,
 started_at DATETIME NOT NULL,
 ended_at DATETIME NULL,
 actual_seconds INT NOT NULL DEFAULT 0,
 state VARCHAR(20) NOT NULL DEFAULT 'running',
 INDEX idx_focus_owner_start(user_id,started_at),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE lessons (
 id INT PRIMARY KEY AUTO_INCREMENT,
 slug VARCHAR(80) NOT NULL UNIQUE,
 title VARCHAR(150) NOT NULL,
 body TEXT NOT NULL,
 exercise TEXT NOT NULL,
 published TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE lesson_progress (
 user_id INT NOT NULL,
 lesson_id INT NOT NULL,
 completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,lesson_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE quiz_questions (
 id INT PRIMARY KEY AUTO_INCREMENT,
 lesson_id INT NOT NULL,
 question VARCHAR(250) NOT NULL,
 option_a VARCHAR(200) NOT NULL,
 option_b VARCHAR(200) NOT NULL,
 option_c VARCHAR(200) NOT NULL,
 correct CHAR(1) NOT NULL,
 explanation VARCHAR(250) NOT NULL,
 FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE quiz_attempts (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 question_id INT NOT NULL,
 answer CHAR(1) NOT NULL,
 is_correct TINYINT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE feedback (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NULL,
 email VARCHAR(190) NOT NULL,
 message TEXT NOT NULL,
 response TEXT NULL,
 status VARCHAR(20) DEFAULT 'new',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE attachments (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 original_name VARCHAR(180) NOT NULL,
 mime VARCHAR(100) NOT NULL,
 size_bytes INT NOT NULL,
 content MEDIUMBLOB NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE audit_log (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NULL,
 action VARCHAR(80) NOT NULL,
 detail VARCHAR(250) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO roles(code,name) VALUES ('student','Студент'),('teacher','Преподаватель'),('admin','Администратор');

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
CREATE TABLE task_steps (
 id INT PRIMARY KEY AUTO_INCREMENT,
 task_id INT NOT NULL,
 title VARCHAR(180) NOT NULL,
 minutes SMALLINT UNSIGNED NOT NULL,
 done TINYINT NOT NULL DEFAULT 0,
 position INT NOT NULL DEFAULT 0,
 completed_at DATETIME NULL,
 INDEX idx_steps_task(task_id,position,id),
 FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE CASCADE,
 CHECK(minutes BETWEEN 1 AND 720)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE habits (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 title VARCHAR(150) NOT NULL,
 weekdays TINYINT UNSIGNED NOT NULL,
 start_date DATE NOT NULL,
 archived TINYINT NOT NULL DEFAULT 0,
 INDEX idx_habits_user(user_id,archived),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CHECK(weekdays BETWEEN 1 AND 127)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE habit_checks (
 habit_id INT NOT NULL,
 day DATE NOT NULL,
 PRIMARY KEY(habit_id,day),
 FOREIGN KEY(habit_id) REFERENCES habits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE weekly_reviews (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 week_start DATE NOT NULL,
 planning TINYINT UNSIGNED NOT NULL,
 priorities TINYINT UNSIGNED NOT NULL,
 focus TINYINT UNSIGNED NOT NULL,
 recovery TINYINT UNSIGNED NOT NULL,
 reflection TEXT NOT NULL,
 next_goal VARCHAR(500) NOT NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE(user_id,week_start),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CHECK(planning BETWEEN 1 AND 5 AND priorities BETWEEN 1 AND 5 AND focus BETWEEN 1 AND 5 AND recovery BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE learning_notes (
 id INT PRIMARY KEY AUTO_INCREMENT,
 user_id INT NOT NULL,
 lesson_id INT NOT NULL,
 title VARCHAR(180) NOT NULL,
 body TEXT NOT NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_notes_owner(user_id,lesson_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE request_limits (
 bucket CHAR(64) PRIMARY KEY,
 window_start BIGINT UNSIGNED NOT NULL,
 hits INT UNSIGNED NOT NULL,
 INDEX idx_limits_window(window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Apply once after upgrade_v3.sql. Back up the database first.
CREATE INDEX idx_attempt_user_question ON quiz_attempts(user_id,question_id,id);
CREATE INDEX idx_feedback_user_date ON feedback(user_id,created_at);
CREATE INDEX idx_schedule_task_day ON schedule_blocks(task_id,user_id,day,end_minute);
CREATE INDEX idx_audit_user_date ON audit_log(user_id,created_at);
-- Apply once to v4-v6 after taking a database backup.
CREATE TABLE notification_reads (
 user_id INT NOT NULL,
 source_kind VARCHAR(24) NOT NULL,
 source_id INT NOT NULL,
 fingerprint CHAR(64) NOT NULL,
 read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,source_kind,source_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Apply once after v7/v8 schema. Back up first.
CREATE TABLE study_groups (
 id INT PRIMARY KEY AUTO_INCREMENT,
 name VARCHAR(100) NOT NULL UNIQUE,
 teacher_id INT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_group_teacher(teacher_id),
 FOREIGN KEY(teacher_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE group_members (
 student_id INT PRIMARY KEY,
 group_id INT NOT NULL,
 joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_members_group(group_id),
 FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(group_id) REFERENCES study_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE group_assignments (
 id INT PRIMARY KEY AUTO_INCREMENT,
 group_id INT NOT NULL,
 lesson_id INT NOT NULL,
 due_date DATE NOT NULL,
 instructions VARCHAR(2000) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(group_id,lesson_id),
 INDEX idx_group_assignment_due(group_id,due_date),
 FOREIGN KEY(group_id) REFERENCES study_groups(id) ON DELETE CASCADE,
 FOREIGN KEY(lesson_id) REFERENCES lessons(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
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
-- Apply once to v14 after backup. Fresh installation uses schema.sql only.
CREATE TABLE custom_scenarios (
 id INT PRIMARY KEY AUTO_INCREMENT,
 group_id INT NOT NULL,
 author_id INT NOT NULL,
 title VARCHAR(120) NOT NULL,
 context TEXT NOT NULL,
 budget INT NOT NULL,
 reserve INT NOT NULL,
 tasks_json TEXT NOT NULL,
 optimum_score INT NOT NULL,
 due_date DATE NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 archived_at DATETIME NULL DEFAULT NULL,
 INDEX idx_custom_group_due(group_id,due_date,id),
 FOREIGN KEY(group_id) REFERENCES study_groups(id) ON DELETE CASCADE,
 FOREIGN KEY(author_id) REFERENCES users(id),
 CHECK (budget BETWEEN 30 AND 480),
 CHECK (reserve BETWEEN 0 AND budget-1),
 CHECK (optimum_score BETWEEN 1 AND 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE custom_scenario_attempts (
 id INT PRIMARY KEY AUTO_INCREMENT,
 scenario_id INT NOT NULL,
 user_id INT NOT NULL,
 order_json TEXT NOT NULL,
 score INT NOT NULL,
 used_minutes INT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_custom_attempt_user(scenario_id,user_id,id),
 FOREIGN KEY(scenario_id) REFERENCES custom_scenarios(id) ON DELETE CASCADE,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CHECK (score BETWEEN 0 AND 60),
 CHECK (used_minutes BETWEEN 0 AND 480)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
