SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS votes;
DROP TABLE IF EXISTS candidates;
DROP TABLE IF EXISTS positions;
DROP TABLE IF EXISTS elections;
DROP TABLE IF EXISTS voters;
DROP TABLE IF EXISTS admins;
DROP TABLE IF EXISTS eligible_students;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS activation_attempts;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE eligible_students (
 id INT AUTO_INCREMENT PRIMARY KEY,
 student_id VARCHAR(30) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 email VARCHAR(150) NULL,
 imported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE admins (
 id INT AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(60) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 email VARCHAR(150) NULL,
 photo VARCHAR(255) NULL,
 password VARCHAR(255) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE voters (
 id INT AUTO_INCREMENT PRIMARY KEY,
 student_id VARCHAR(30) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 course VARCHAR(100) NULL,
 year_level VARCHAR(20) NULL,
 email VARCHAR(150) NULL,
 photo VARCHAR(255) NULL,
 password VARCHAR(255) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO admins(username,name,password) VALUES
('admin','Admin','$2y$10$RB0rsSdJvaQpP2JKl1P2ROJUiMM.xcBG05e9TZ46J1rmo0xs1yLOC');

INSERT INTO voters(student_id,name,email,password) VALUES
('2411015-2','Chamomile Kate Dinese','chamomile@gmail.com','$2y$10$RB0rsSdJvaQpP2JKl1P2ROJUiMM.xcBG05e9TZ46J1rmo0xs1yLOC');

INSERT INTO eligible_students(student_id,name,email) VALUES
('2411015-2','Chamomile Kate Dinese','chamomile@gmail.com');

CREATE TABLE activation_attempts (
 id INT AUTO_INCREMENT PRIMARY KEY,
 ip VARCHAR(45) NOT NULL,
 attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_ip_time (ip, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE elections (
 id INT AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(150) NOT NULL,
 description TEXT NULL,
 start_date DATETIME NOT NULL,
 end_date DATETIME NOT NULL,
 status ENUM('draft','upcoming','ongoing','completed') NOT NULL DEFAULT 'draft',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE positions (
 id INT AUTO_INCREMENT PRIMARY KEY,
 election_id INT NOT NULL,
 title VARCHAR(100) NOT NULL,
 max_winners INT NOT NULL DEFAULT 1,
 display_order INT NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE candidates (
 id INT AUTO_INCREMENT PRIMARY KEY,
 election_id INT NOT NULL,
 position_id INT NOT NULL,
 name VARCHAR(150) NOT NULL,
 partylist VARCHAR(100) NULL,
 platform TEXT NULL,
 photo VARCHAR(255) NULL,
 display_order INT NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
 FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE votes (
 id INT AUTO_INCREMENT PRIMARY KEY,
 election_id INT NOT NULL,
 voter_id INT NOT NULL,
 position_id INT NOT NULL,
 candidate_id INT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_vote_per_position (voter_id, position_id, election_id),
 FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
 FOREIGN KEY (voter_id) REFERENCES voters(id) ON DELETE CASCADE,
 FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE CASCADE,
 FOREIGN KEY (candidate_id) REFERENCES candidates(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE settings (
 setting_key VARCHAR(80) PRIMARY KEY,
 setting_value TEXT NULL
) ENGINE=InnoDB;

INSERT INTO settings(setting_key, setting_value) VALUES
('registration_open', '1'),
('site_name', 'DOEMS');

ALTER TABLE admins ADD COLUMN last_notif_seen_at TIMESTAMP NULL DEFAULT NULL AFTER password;