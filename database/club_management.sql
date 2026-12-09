-- =====================================================================
-- Club & Society Management System
-- Database structure + sample data (MySQL 8 / MariaDB 10.4+)
-- PK = Primary Key, FK = Foreign Key
-- Passwords are stored with PHP password_hash() (bcrypt)
-- =====================================================================

DROP DATABASE IF EXISTS club_management;
CREATE DATABASE club_management
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management;

-- ---------------------------------------------------------------------
-- USERS
-- ---------------------------------------------------------------------
CREATE TABLE users (
  UserID        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  Name          VARCHAR(100) NOT NULL,
  Email         VARCHAR(150) NOT NULL,
  PasswordHash  VARCHAR(255) NOT NULL,
  StudentID     VARCHAR(12)  NULL,
  Phone         VARCHAR(20)  NULL,
  Role          ENUM('student', 'club_admin', 'system_admin') NOT NULL DEFAULT 'student',
  Status        ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  CreatedAt     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (UserID),
  UNIQUE KEY uq_users_email (Email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CLUBS
-- ---------------------------------------------------------------------
CREATE TABLE clubs (
  ClubID       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ManagerID    INT UNSIGNED NULL,
  ClubName     VARCHAR(120) NOT NULL,
  Description  TEXT NOT NULL,
  Location     VARCHAR(150) NULL,
  Logo         VARCHAR(255) NULL,
  Status       ENUM('pending', 'active', 'inactive') NOT NULL DEFAULT 'pending',
  CreatedAt    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ClubID),
  UNIQUE KEY uq_clubs_name (ClubName),
  KEY idx_clubs_manager (ManagerID),
  CONSTRAINT fk_clubs_manager
    FOREIGN KEY (ManagerID) REFERENCES users (UserID)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- MEMBERSHIPS
-- ---------------------------------------------------------------------
CREATE TABLE memberships (
  MembershipID  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  UserID        INT UNSIGNED NOT NULL,
  ClubID        INT UNSIGNED NOT NULL,
  JoinDate      DATE NOT NULL,
  Status        ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  PRIMARY KEY (MembershipID),
  UNIQUE KEY uq_membership_user_club (UserID, ClubID),
  KEY idx_memberships_club (ClubID),
  CONSTRAINT fk_memberships_user
    FOREIGN KEY (UserID) REFERENCES users (UserID)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_memberships_club
    FOREIGN KEY (ClubID) REFERENCES clubs (ClubID)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- ANNOUNCEMENTS (activity updates are posted as announcements)
-- ---------------------------------------------------------------------
CREATE TABLE announcements (
  AnnouncementID  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ClubID          INT UNSIGNED NOT NULL,
  AuthorID        INT UNSIGNED NULL,
  Title           VARCHAR(150) NOT NULL,
  Content         TEXT NOT NULL,
  PublishDate     DATE NOT NULL,
  Status          ENUM('published', 'draft', 'archived') NOT NULL DEFAULT 'published',
  PRIMARY KEY (AnnouncementID),
  KEY idx_announcements_club (ClubID),
  KEY idx_announcements_author (AuthorID),
  CONSTRAINT fk_announcements_club
    FOREIGN KEY (ClubID) REFERENCES clubs (ClubID)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_announcements_author
    FOREIGN KEY (AuthorID) REFERENCES users (UserID)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- EVENTS
-- ---------------------------------------------------------------------
CREATE TABLE events (
  EventID      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ClubID       INT UNSIGNED NOT NULL,
  EventName    VARCHAR(150) NOT NULL,
  Description  TEXT NULL,
  EventDate    DATETIME NOT NULL,
  Location     VARCHAR(150) NOT NULL,
  Capacity     INT UNSIGNED NULL,
  Status       ENUM('upcoming', 'ongoing', 'completed', 'cancelled') NOT NULL DEFAULT 'upcoming',
  CreatedAt    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (EventID),
  KEY idx_events_club (ClubID),
  CONSTRAINT fk_events_club
    FOREIGN KEY (ClubID) REFERENCES clubs (ClubID)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PARTICIPATIONS (event registration + attendance)
-- ---------------------------------------------------------------------
CREATE TABLE participations (
  ParticipationID   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  EventID           INT UNSIGNED NOT NULL,
  UserID            INT UNSIGNED NOT NULL,
  RegistrationDate  DATE NOT NULL,
  AttendanceStatus  ENUM('registered', 'attended', 'absent') NOT NULL DEFAULT 'registered',
  PRIMARY KEY (ParticipationID),
  UNIQUE KEY uq_participation_event_user (EventID, UserID),
  KEY idx_participations_user (UserID),
  CONSTRAINT fk_participations_event
    FOREIGN KEY (EventID) REFERENCES events (EventID)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_participations_user
    FOREIGN KEY (UserID) REFERENCES users (UserID)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SUPPORT TABLES: system settings + activity log (System Admin pages)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  SettingKey    VARCHAR(50)  NOT NULL,
  SettingValue  VARCHAR(255) NOT NULL,
  PRIMARY KEY (SettingKey)
) ENGINE=InnoDB;

CREATE TABLE activity_log (
  ActivityID   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  UserID       INT UNSIGNED NULL,
  Description  VARCHAR(255) NOT NULL,
  CreatedAt    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ActivityID),
  KEY idx_activity_created (CreatedAt),
  CONSTRAINT fk_activity_user
    FOREIGN KEY (UserID) REFERENCES users (UserID)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- SAMPLE DATA
-- Login accounts:
--   System Admin : admin@example.com   / Admin@123
--   Club Admin   : rahaf@example.com   / Club@123
--   Club Admin   : rania@example.com   / Club@123
--   Student      : jomanah@example.com / Student@123
--   Student      : sara@example.com    / Student@123
--   Club Admin   : huda@example.com    / Club@123
--   Other students (lama, noura, reem, ... @example.com) / Student@123
-- =====================================================================

INSERT INTO users (UserID, Name, Email, PasswordHash, StudentID, Phone, Role, Status) VALUES
(1,  'System Administrator', 'admin@example.com',   '$2y$10$avshFtavthcPoYtsUGmrE.9AX4znOpXet7WkaXbNsxiQtgt6RUlK.', NULL,        NULL,         'system_admin', 'active'),
(2,  'Rahaf Club Admin',     'rahaf@example.com',   '$2y$10$ixO8teboqi908EfolxOc5O9IRw4vym3GTBQGaayt/FRjKxpCiAZE6', NULL,        '0500000002', 'club_admin',   'active'),
(3,  'Rania Club Admin',     'rania@example.com',   '$2y$10$ixO8teboqi908EfolxOc5O9IRw4vym3GTBQGaayt/FRjKxpCiAZE6', NULL,        '0500000003', 'club_admin',   'active'),
(4,  'Jomanah Student',      'jomanah@example.com', '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500089', '0500000004', 'student',      'active'),
(5,  'Sara Student',         'sara@example.com',    '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500120', '0500000005', 'student',      'active'),
(6,  'Huda Club Admin',      'huda@example.com',    '$2y$10$ixO8teboqi908EfolxOc5O9IRw4vym3GTBQGaayt/FRjKxpCiAZE6', NULL,        '0500000006', 'club_admin',   'active'),
(7,  'Lama Alharbi',         'lama@example.com',    '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500131', '0500000007', 'student',      'active'),
(8,  'Noura Aljohani',       'noura@example.com',   '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500142', '0500000008', 'student',      'active'),
(9,  'Reem Alzahrani',       'reem@example.com',    '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500153', '0500000009', 'student',      'active'),
(10, 'Maha Alsulami',        'maha@example.com',    '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500164', '0500000010', 'student',      'active'),
(11, 'Shahad Alotaibi',      'shahad@example.com',  '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500186', '0500000011', 'student',      'active'),
(12, 'Ghada Almalki',        'ghada@example.com',   '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500197', '0500000012', 'student',      'active'),
(13, 'Afnan Alqahtani',      'afnan@example.com',   '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500208', '0500000013', 'student',      'active'),
(14, 'Dana Alshehri',        'dana@example.com',    '$2y$10$MBk4G2TICdIbO7UuMh03iOLVpWLnvuEBpm0Eb4MlG8m08ycEEDl4i', '441500219', '0500000014', 'student',      'inactive');

INSERT INTO clubs (ClubID, ManagerID, ClubName, Description, Location, Logo, Status) VALUES
(1,  2,    'Computer Science Club',    'Programming workshops, hackathons and tech talks for all students.', 'Building A - Room 101',  NULL, 'active'),
(2,  2,    'Photography Club',         'Learn photography skills and join campus photo walks.',               'Building C - Studio 2',  NULL, 'active'),
(3,  3,    'Volunteering Society',     'Community service and volunteering opportunities.',                    'Student Center',         NULL, 'active'),
(4,  NULL, 'Chess Club',               'Weekly chess sessions and friendly tournaments.',                      'Library - Hall 3',       NULL, 'pending'),
(5,  6,    'Robotics Club',            'Build and program robots for college competitions.',                   'Engineering Lab 4',      NULL, 'active'),
(6,  6,    'Debate Society',           'Practise public speaking and weekly debates on current topics.',       'Building B - Room 210',  NULL, 'active'),
(7,  3,    'Arabic Calligraphy Club',  'Learn Naskh and Thuluth scripts with weekly practice sessions.',        'Art Room 1',             NULL, 'active'),
(8,  6,    'Entrepreneurship Club',    'Turn ideas into small projects with mentors and pitch days.',          'Innovation Center',      NULL, 'active'),
(9,  2,    'Cybersecurity Club',       'Capture-the-flag challenges and talks on safe computing.',             'Building A - Lab 5',     NULL, 'active'),
(10, 3,    'Environmental Club',       'Recycling campaigns, tree planting and green campus ideas.',           'Student Center',         NULL, 'active'),
(11, NULL, 'Drama Club',               'Acting workshops and a theatre show at the end of the semester.',      'Main Theatre',           NULL, 'pending'),
(12, 6,    'Fitness Club',             'Group workouts, walking challenges and healthy-living talks.',         'Sports Hall',            NULL, 'inactive');

INSERT INTO memberships (UserID, ClubID, JoinDate, Status) VALUES
(4,  1,  CURDATE(), 'approved'),
(4,  3,  CURDATE(), 'pending'),
(5,  1,  CURDATE(), 'pending'),
(5,  2,  CURDATE(), 'approved'),
(7,  1,  DATE_SUB(CURDATE(), INTERVAL 20 DAY), 'approved'),
(7,  5,  DATE_SUB(CURDATE(), INTERVAL 15 DAY), 'approved'),
(8,  6,  DATE_SUB(CURDATE(), INTERVAL 12 DAY), 'approved'),
(8,  3,  DATE_SUB(CURDATE(), INTERVAL 3 DAY),  'pending'),
(9,  7,  DATE_SUB(CURDATE(), INTERVAL 18 DAY), 'approved'),
(9,  9,  DATE_SUB(CURDATE(), INTERVAL 2 DAY),  'pending'),
(10, 10, DATE_SUB(CURDATE(), INTERVAL 9 DAY),  'approved'),
(11, 8,  DATE_SUB(CURDATE(), INTERVAL 7 DAY),  'rejected'),
(12, 2,  DATE_SUB(CURDATE(), INTERVAL 6 DAY),  'approved'),
(13, 1,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  'pending');

INSERT INTO events (EventID, ClubID, EventName, Description, EventDate, Location, Capacity, Status) VALUES
(1,  1,  'Intro to Web Development', 'Hands-on HTML, CSS and JavaScript workshop.',     DATE_ADD(CURDATE(), INTERVAL 7 DAY)  + INTERVAL 10 HOUR, 'Lab 3',             30,   'upcoming'),
(2,  1,  'Mini Hackathon',           'Build a small project in teams of three.',        DATE_ADD(CURDATE(), INTERVAL 14 DAY) + INTERVAL 9 HOUR,  'Building A Hall',   60,   'upcoming'),
(3,  2,  'Campus Photo Walk',        'Explore the campus and practise composition.',    DATE_ADD(CURDATE(), INTERVAL 5 DAY)  + INTERVAL 16 HOUR, 'Main Gate',         NULL, 'upcoming'),
(4,  3,  'Beach Clean-up',           'Volunteer clean-up day.',                         DATE_SUB(CURDATE(), INTERVAL 10 DAY) + INTERVAL 8 HOUR,  'City Beach',        40,   'completed'),
(5,  5,  'Line Follower Workshop',   'Build a small robot that follows a black line.',  DATE_ADD(CURDATE(), INTERVAL 9 DAY)  + INTERVAL 11 HOUR, 'Engineering Lab 4', 20,   'upcoming'),
(6,  6,  'Open Debate Night',        'Two teams debate the use of AI in education.',    DATE_ADD(CURDATE(), INTERVAL 4 DAY)  + INTERVAL 18 HOUR, 'Building B - Room 210', 50, 'upcoming'),
(7,  7,  'Calligraphy Basics',       'First lesson in the Naskh script; tools provided.', DATE_SUB(CURDATE(), INTERVAL 6 DAY) + INTERVAL 13 HOUR, 'Art Room 1',       15,   'completed'),
(8,  8,  'Pitch Day',                'Present a business idea in three minutes.',       DATE_ADD(CURDATE(), INTERVAL 21 DAY) + INTERVAL 10 HOUR, 'Innovation Center', 40,   'upcoming'),
(9,  9,  'Capture the Flag',         'Solve security puzzles in small teams.',          DATE_ADD(CURDATE(), INTERVAL 12 DAY) + INTERVAL 14 HOUR, 'Building A - Lab 5', 2,   'upcoming'),
(10, 10, 'Tree Planting Day',        'Plant trees around the student center.',          DATE_SUB(CURDATE(), INTERVAL 3 DAY)  + INTERVAL 7 HOUR,  'Student Center',    30,   'completed'),
(11, 2,  'Night Photography',        'Long-exposure photos of the campus at night.',    DATE_ADD(CURDATE(), INTERVAL 10 DAY) + INTERVAL 19 HOUR, 'Main Gate',         25,   'cancelled'),
(12, 3,  'Charity Bazaar',           'Help run the stalls; profits go to charity.',     DATE_ADD(CURDATE(), INTERVAL 16 DAY) + INTERVAL 15 HOUR, 'Student Center',    35,   'upcoming');

INSERT INTO participations (EventID, UserID, RegistrationDate, AttendanceStatus) VALUES
(1,  4,  CURDATE(), 'registered'),
(3,  5,  CURDATE(), 'registered'),
(4,  4,  DATE_SUB(CURDATE(), INTERVAL 12 DAY), 'attended'),
(1,  7,  DATE_SUB(CURDATE(), INTERVAL 2 DAY),  'registered'),
(5,  7,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  'registered'),
(6,  8,  DATE_SUB(CURDATE(), INTERVAL 2 DAY),  'registered'),
(7,  9,  DATE_SUB(CURDATE(), INTERVAL 8 DAY),  'attended'),
(4,  10, DATE_SUB(CURDATE(), INTERVAL 13 DAY), 'absent'),
(10, 10, DATE_SUB(CURDATE(), INTERVAL 5 DAY),  'attended'),
(9,  9,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  'registered'),
(9,  7,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  'registered'),
(3,  12, DATE_SUB(CURDATE(), INTERVAL 1 DAY),  'registered');

INSERT INTO announcements (ClubID, AuthorID, Title, Content, PublishDate, Status) VALUES
(1,  2, 'Welcome to the new semester', 'Join our first meeting next week and meet the team!', CURDATE(), 'published'),
(2,  2, 'Photo contest',               'Submit your best campus photo before the end of the month.', CURDATE(), 'published'),
(3,  3, 'Volunteers needed',           'We need volunteers for the upcoming charity event.', CURDATE(), 'published'),
(5,  6, 'Robot kits arrived',          'New robot kits are ready in Engineering Lab 4; members can borrow them.', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'published'),
(6,  6, 'Debate topic announced',      'This week we debate: should AI tools be used in exams?', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'published'),
(7,  3, 'Bring your pens',             'Please bring a calligraphy pen to the next session.', DATE_SUB(CURDATE(), INTERVAL 7 DAY), 'archived'),
(8,  6, 'Pitch day registration open', 'Register your team for Pitch Day before the deadline.', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'published'),
(9,  2, 'CTF practice room',           'Practice challenges are open every Tuesday after classes.', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'published'),
(10, 3, 'Thank you, volunteers',       'Thank you to everyone who joined Tree Planting Day.', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'published'),
(1,  2, 'Hackathon teams',             'Team list for the Mini Hackathon will be posted soon.', CURDATE(), 'draft'),
(2,  2, 'Night photography cancelled', 'The night photography event is cancelled because of the weather.', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'published'),
(3,  3, 'Charity bazaar plan',         'Draft plan of the stalls for the charity bazaar.', CURDATE(), 'draft');

-- settings: event_registration is changed on the Reports & Settings page;
-- the other rows document the configuration the system uses.
INSERT INTO settings (SettingKey, SettingValue) VALUES
('event_registration',     '1'),
('site_name',              'YIC Club & Society Portal'),
('contact_email',          'clubs@yic.edu.sa'),
('session_timeout_min',    '30'),
('remember_me_days',       '30'),
('max_logo_size_mb',       '2'),
('allowed_logo_types',     'jpg,png,gif,webp'),
('student_id_digits',      '6-12'),
('default_event_capacity', 'unlimited'),
('academic_year',          '2026-2027');

INSERT INTO activity_log (UserID, Description) VALUES
(1, 'Database initialised with sample data'),
(1, 'Created club: Robotics Club'),
(1, 'Assigned Huda Club Admin to Debate Society'),
(2, 'Approved Lama Alharbi in Computer Science Club'),
(6, 'Created event: Line Follower Workshop'),
(3, 'Published announcement: Thank you, volunteers'),
(7, 'Registered for event: Line Follower Workshop'),
(9, 'Requested to join Cybersecurity Club'),
(6, 'Rejected Shahad Alotaibi from Entrepreneurship Club'),
(1, 'Deactivated user: Dana Alshehri');
