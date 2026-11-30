CREATE TABLE IF NOT EXISTS password_resets (
  user_id INT PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  requested_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES credentials(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
