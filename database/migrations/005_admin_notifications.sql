CREATE TABLE IF NOT EXISTS `me_admin_njoftimet` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lloji` varchar(30) NOT NULL DEFAULT 'info',
  `titulli` varchar(120) NOT NULL,
  `mesazhi` text NOT NULL,
  `roli_target` enum('admin','farmacist','kurier','te_gjithe') NOT NULL DEFAULT 'te_gjithe',
  `perdorues_id` int DEFAULT NULL,
  `ref_tipi` varchar(30) DEFAULT NULL,
  `ref_id` int DEFAULT NULL,
  `data_krijimit` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_njoft_target` (`roli_target`,`perdorues_id`,`id`),
  KEY `idx_admin_njoft_ref` (`ref_tipi`,`ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `me_admin_njoftimet_lexuara` (
  `njoftim_id` int NOT NULL,
  `perdorues_id` int NOT NULL,
  `pare_at` datetime DEFAULT NULL,
  `mbyllur_at` datetime DEFAULT NULL,
  PRIMARY KEY (`njoftim_id`,`perdorues_id`),
  KEY `idx_admin_njoft_lexuara_user` (`perdorues_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
