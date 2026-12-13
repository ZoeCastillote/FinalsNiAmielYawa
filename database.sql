-- Library Management System. Import this file in phpMyAdmin (Import tab) or: mysql -u root < database.sql
-- WARNING: re-importing deletes all existing library data.
CREATE DATABASE IF NOT EXISTS library_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE library_db;

DROP TABLE IF EXISTS activity_log, announcements, settings, appointments, fines, reservations, borrowings, books, users;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  role ENUM('admin','student') NOT NULL DEFAULT 'student',
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  student_no VARCHAR(30) NULL UNIQUE,
  course VARCHAR(100) NOT NULL DEFAULT '',
  contact VARCHAR(30) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE books (
  id INT AUTO_INCREMENT PRIMARY KEY,
  isbn VARCHAR(20) NULL UNIQUE,
  title VARCHAR(200) NOT NULL,
  author VARCHAR(150) NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'General',
  publisher VARCHAR(150) NOT NULL DEFAULT '',
  year_published SMALLINT NULL,
  shelf VARCHAR(30) NOT NULL DEFAULT '',
  total_copies INT NOT NULL DEFAULT 1,
  description TEXT NULL,
  is_archived TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- pending -> approved (ready for pickup) -> borrowed -> returned; or rejected / cancelled
CREATE TABLE borrowings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  book_id INT NOT NULL,
  status ENUM('pending','approved','borrowed','returned','rejected','cancelled') NOT NULL DEFAULT 'pending',
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  borrowed_at DATETIME NULL,
  due_date DATE NULL,
  returned_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (book_id) REFERENCES books(id)
) ENGINE=InnoDB;

CREATE TABLE reservations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  book_id INT NOT NULL,
  status ENUM('waiting','ready','fulfilled','cancelled','expired') NOT NULL DEFAULT 'waiting',
  reserved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATE NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (book_id) REFERENCES books(id)
) ENGINE=InnoDB;

CREATE TABLE fines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  borrowing_id INT NULL,
  amount DECIMAL(10,2) NOT NULL,
  reason VARCHAR(200) NOT NULL,
  status ENUM('unpaid','paid','waived') NOT NULL DEFAULT 'unpaid',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  settled_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (borrowing_id) REFERENCES borrowings(id)
) ENGINE=InnoDB;

CREATE TABLE appointments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  scheduled_at DATETIME NOT NULL,
  purpose VARCHAR(200) NOT NULL,
  status ENUM('pending','approved','completed','rejected','cancelled') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE settings (name VARCHAR(50) PRIMARY KEY, value TEXT NOT NULL) ENGINE=InnoDB;

CREATE TABLE announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  body TEXT NOT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE activity_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT INTO users (role, full_name, email, student_no, course, password_hash) VALUES
('admin','Head Librarian','admin@library.test',NULL,'','$2y$10$T3klDjp6cqF0Py4NVLTt0eD2jiHNvGGfivULw.KCL.6Nuc85Ux2mm'),
('student','Juan Dela Cruz','student@library.test','2026-0001','BS Information Technology','$2y$10$CGN0dHj8VCWrB2lgzD5vweWUhuJDw5kK21Eq0RM8f3.cpJZGmXb6G');

INSERT INTO books (isbn,title,author,category,publisher,year_published,shelf,total_copies,description) VALUES
('9780132350884','Clean Code','Robert C. Martin','Computer Science','Prentice Hall',2008,'CS-01',3,'A handbook of agile software craftsmanship.'),
('9780262033848','Introduction to Algorithms','Cormen, Leiserson, Rivest, Stein','Computer Science','MIT Press',2009,'CS-02',2,'Comprehensive text on algorithms.'),
('9780073523323','Database System Concepts','Silberschatz, Korth, Sudarshan','Computer Science','McGraw-Hill',2010,'CS-03',2,'Foundations of database systems.'),
(NULL,'Noli Me Tangere','Jose Rizal','Filipiniana','',1887,'FIL-01',5,'A novel of Philippine society under Spanish rule.'),
(NULL,'El Filibusterismo','Jose Rizal','Filipiniana','',1891,'FIL-02',4,'Sequel to Noli Me Tangere.'),
('9780141439518','Pride and Prejudice','Jane Austen','Literature','Penguin',2002,'LIT-01',1,'A classic novel of manners.');

INSERT INTO settings (name,value) VALUES
('library_name','City College Library'),
('tagline','Search, reserve and borrow books online.'),
('about','Our library supports students with books, references and a quiet place to study.'),
('address','Ground Floor, Main Building'),
('contact_email','library@library.test'),
('loan_days','7'),('max_books','3'),('fine_per_day','5'),('reservation_days','3'),
('open_time','08:00'),('close_time','17:00');

INSERT INTO announcements (title,body) VALUES ('Welcome','Online borrowing and reservations are now available.');
