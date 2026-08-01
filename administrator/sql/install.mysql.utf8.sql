CREATE TABLE IF NOT EXISTS `#__freecaldav_profiles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `name` varchar(190) NOT NULL DEFAULT '',
  `enabled` tinyint unsigned NOT NULL DEFAULT 1,
  `created` datetime NOT NULL,
  `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_freecaldav_profile_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__freecaldav_profile_calendars` (
  `profile_id` int unsigned NOT NULL,
  `calendar_id` int unsigned NOT NULL,
  PRIMARY KEY (`profile_id`,`calendar_id`),
  KEY `idx_freecaldav_profile_calendar` (`calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__freecaldav_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int unsigned NOT NULL,
  `name` varchar(190) NOT NULL,
  `selector` varchar(32) DEFAULT NULL,
  `token_hash` char(64) NOT NULL,
  `created` datetime NOT NULL,
  `last_used` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_freecaldav_token_selector` (`selector`),
  KEY `idx_freecaldav_token_profile` (`profile_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__freecaldav_token_calendars` (
  `token_id` int unsigned NOT NULL,
  `calendar_id` int unsigned NOT NULL,
  `permission` varchar(2) NOT NULL DEFAULT 'ro',
  PRIMARY KEY (`token_id`,`calendar_id`),
  KEY `idx_freecaldav_token_calendar` (`calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__freecaldav_calendar_state` (
  `calendar_id` int unsigned NOT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  PRIMARY KEY (`calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
