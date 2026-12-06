-- Store hashed web sessions for staff and customer activity monitoring.
-- HeidiSQL: select herbabloom_db and run this migration once (safe to rerun).
CREATE TABLE IF NOT EXISTS `me_user_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `account_type` enum('staff','customer') NOT NULL,
  `account_id` int NOT NULL,
  `account_label` varchar(120) NOT NULL,
  `role_label` varchar(40) NOT NULL,
  `session_hash` char(64) NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `login_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_seen_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `logout_at` datetime DEFAULT NULL,
  `ended_reason` enum('logout','timeout','revoked') DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_sessions_hash` (`session_hash`),
  KEY `idx_user_sessions_account` (`account_type`,`account_id`,`login_at`),
  KEY `idx_user_sessions_active` (`logout_at`,`last_seen_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
