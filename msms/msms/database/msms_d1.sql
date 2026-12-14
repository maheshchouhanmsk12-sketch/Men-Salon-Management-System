-- Cloudflare D1 (SQLite) Schema & Seed Data for Men's Salon Management System
-- Converted from database/msms_db.sql

DROP TABLE IF EXISTS `appointment_service`;
DROP TABLE IF EXISTS `appointment_list`;
DROP TABLE IF EXISTS `service_list`;
DROP TABLE IF EXISTS `system_info`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `appointment_list` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `fullname` TEXT NOT NULL,
  `contact` TEXT NOT NULL,
  `email` TEXT NOT NULL,
  `schedule` TEXT NOT NULL,
  `status` INTEGER NOT NULL DEFAULT 0,
  `total` REAL NOT NULL DEFAULT 0,
  `date_created` TEXT NOT NULL DEFAULT (datetime('now')),
  `date_updated` TEXT DEFAULT NULL
);

INSERT INTO `appointment_list` (`id`, `fullname`, `contact`, `email`, `schedule`, `status`, `total`, `date_created`, `date_updated`) VALUES
(1, 'John Smith', '09123456789', 'jsmith@sample.com', '2021-12-03', 1, 830, '2021-12-01 14:42:19', NULL),
(2, 'George Wilson', '0945698865', 'gwilson@sample.com', '2021-12-04', 1, 580, '2021-12-01 14:45:09', NULL);

CREATE TABLE `service_list` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `name` TEXT NOT NULL,
  `description` TEXT NOT NULL,
  `cost` REAL NOT NULL DEFAULT 0,
  `status` INTEGER NOT NULL DEFAULT 1,
  `date_created` TEXT NOT NULL DEFAULT (datetime('now')),
  `date_updated` TEXT DEFAULT NULL
);

INSERT INTO `service_list` (`id`, `name`, `description`, `cost`, `status`, `date_created`, `date_updated`) VALUES
(1, 'Hair Style', 'Hair Style', 80, 1, '2021-12-01 11:04:17', NULL),
(2, 'Hair Color', 'Hair Color', 150, 1, '2021-12-01 11:04:31', NULL),
(3, 'Hair Style with Half Body Massage', 'Hair Style with Half Body Massage', 250, 1, '2021-12-01 11:04:56', NULL),
(4, 'Hair Style With Whole Body Massage', 'Morbi egestas pellentesque ultricies. Proin tortor leo, dapibus ac accumsan et, tempor id tellus. Etiam in risus eget turpis malesuada rutrum nec non ligula. Nullam nisi augue, malesuada vitae venenatis eget, laoreet quis risus. Ut eros felis, tristique at turpis quis, volutpat ornare tellus. Phasellus eget sem nisl. Nunc laoreet, dolor ac pretium iaculis, erat tortor sodales neque, pretium ultrices lectus magna vitae sem. Maecenas sagittis fringilla dictum. Nam placerat erat dui, et elementum nulla rhoncus interdum. Suspendisse potenti. Sed turpis mi, accumsan vitae facilisis sed, rhoncus a sapien. Morbi semper in tortor ut pellentesque. Quisque vitae luctus erat. Interdum et malesuada fames ac ante ipsum primis in faucibus. Aliquam pellentesque nunc non urna sagittis, id interdum sapien gravida. Vivamus sed velit eu urna dignissim commodo vel quis lectus.', 300, 1, '2021-12-01 11:05:25', '2021-12-01 15:32:22'),
(5, 'Scalp Massage & Conditioning Treatment', 'Scalp Massage & Conditioning Treatment', 300, 1, '2021-12-01 11:07:25', '2021-12-01 11:07:33'),
(6, 'Beard Sculpting', 'Beard Sculpting', 200, 1, '2021-12-01 11:07:48', NULL);

CREATE TABLE `appointment_service` (
  `appointment_id` INTEGER NOT NULL,
  `service_id` INTEGER NOT NULL,
  `cost` REAL NOT NULL DEFAULT 0,
  PRIMARY KEY (`appointment_id`, `service_id`),
  FOREIGN KEY (`service_id`) REFERENCES `service_list` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`appointment_id`) REFERENCES `appointment_list` (`id`) ON DELETE CASCADE
);

INSERT INTO `appointment_service` (`appointment_id`, `service_id`, `cost`) VALUES
(1, 6, 200),
(1, 1, 80),
(1, 3, 250),
(1, 5, 300),
(2, 6, 200),
(2, 1, 80),
(2, 5, 300);

CREATE TABLE `system_info` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `meta_field` TEXT NOT NULL,
  `meta_value` TEXT NOT NULL
);

INSERT INTO `system_info` (`id`, `meta_field`, `meta_value`) VALUES
(1, 'name', 'Men&apos;s Salon Management System - PHP'),
(6, 'short_name', 'MSMS - PHP'),
(11, 'logo', 'uploads/logo-1638326146.png'),
(13, 'user_avatar', 'uploads/user_avatar.jpg'),
(14, 'cover', 'uploads/cover-1638326239.png'),
(15, 'content', 'Array'),
(16, 'email', 'info@barbers.com'),
(17, 'contact', '09123456789 / 456-4568-7899'),
(18, 'from_time', '09:00'),
(19, 'to_time', '19:00'),
(20, 'address', 'Under the Tree, Here Street, There City, Anywhere 2306');

CREATE TABLE `users` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `firstname` TEXT NOT NULL,
  `middlename` TEXT DEFAULT NULL,
  `lastname` TEXT NOT NULL,
  `username` TEXT NOT NULL,
  `password` TEXT NOT NULL,
  `avatar` TEXT DEFAULT NULL,
  `last_login` TEXT DEFAULT NULL,
  `type` INTEGER NOT NULL DEFAULT 0,
  `status` INTEGER NOT NULL DEFAULT 1,
  `date_added` TEXT NOT NULL DEFAULT (datetime('now')),
  `date_updated` TEXT DEFAULT NULL
);

INSERT INTO `users` (`id`, `firstname`, `middlename`, `lastname`, `username`, `password`, `avatar`, `last_login`, `type`, `status`, `date_added`, `date_updated`) VALUES
(1, 'Adminstrator', NULL, 'Admin', 'admin', '0192023a7bbd73250516f069df18b500', 'uploads/avatar-1.png?v=1635556826', NULL, 1, 1, '2021-01-20 14:02:37', '2021-11-27 13:39:11'),
(3, 'John', NULL, 'Smith', 'jsmith', '1254737c076cf867dc53d60a0364f38e', 'uploads/avatar-3.png?v=1638343842', NULL, 2, 1, '2021-12-01 15:30:41', '2021-12-01 15:30:42');
