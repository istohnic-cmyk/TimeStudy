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
