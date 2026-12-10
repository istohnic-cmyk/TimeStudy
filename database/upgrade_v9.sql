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
