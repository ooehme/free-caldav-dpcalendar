CREATE TABLE IF NOT EXISTS `#__freecaldav_calendar_state` (
  `calendar_id` int unsigned NOT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  PRIMARY KEY (`calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
