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
