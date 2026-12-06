-- HerbaBloom Intelligence Center
-- Safe to re-run: tables use IF NOT EXISTS and the view is replaced deterministically.
-- Back up the target database before applying this migration.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `me_batch_recalls` (
  `id` int NOT NULL AUTO_INCREMENT,
  `batch_id` int NOT NULL,
  `status` enum('active','released') NOT NULL DEFAULT 'active',
  `reason` varchar(500) NOT NULL,
  `recalled_by` int DEFAULT NULL,
  `recalled_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `released_by` int DEFAULT NULL,
  `released_at` datetime DEFAULT NULL,
  `active_batch_id` int GENERATED ALWAYS AS (CASE WHEN `status` = 'active' THEN `batch_id` ELSE NULL END) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_batch_active_recall` (`active_batch_id`),
  KEY `idx_recall_batch_time` (`batch_id`,`recalled_at`),
  KEY `idx_recall_status_time` (`status`,`recalled_at`),
  CONSTRAINT `fk_recall_batch` FOREIGN KEY (`batch_id`) REFERENCES `me_stoku_batch` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_recall_user` FOREIGN KEY (`recalled_by`) REFERENCES `me_perdoruesit` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_recall_release_user` FOREIGN KEY (`released_by`) REFERENCES `me_perdoruesit` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `me_simulation_scenarios` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `product_id` int DEFAULT NULL,
  `parameters_json` json NOT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_scenario_user_date` (`created_by`,`updated_at`),
  KEY `idx_scenario_product` (`product_id`),
  CONSTRAINT `fk_scenario_product` FOREIGN KEY (`product_id`) REFERENCES `me_produktet` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_scenario_user` FOREIGN KEY (`created_by`) REFERENCES `me_perdoruesit` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `me_suppliers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `notes` text,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_active_name` (`active`,`name`),
  CONSTRAINT `fk_supplier_created_by` FOREIGN KEY (`created_by`) REFERENCES `me_perdoruesit` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `me_supply_orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `supplier_id` int NOT NULL,
  `status` enum('draft','received','cancelled') NOT NULL DEFAULT 'draft',
  `expected_at` datetime DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_supply_supplier_date` (`supplier_id`,`created_at`),
  KEY `idx_supply_status_expected` (`status`,`expected_at`),
  KEY `idx_supply_received` (`received_at`),
  CONSTRAINT `fk_supply_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `me_suppliers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_supply_created_by` FOREIGN KEY (`created_by`) REFERENCES `me_perdoruesit` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `me_supply_order_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `supply_order_id` int NOT NULL,
  `product_id` int NOT NULL,
  `batch_number` varchar(50) NOT NULL,
  `quantity` int NOT NULL,
  `unit_cost` decimal(10,2) NOT NULL,
  `expiry_date` date DEFAULT NULL,
  `received_batch_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_supply_item_order` (`supply_order_id`),
  KEY `idx_supply_item_product_cost` (`product_id`,`unit_cost`),
  KEY `idx_supply_item_batch` (`received_batch_id`),
  CONSTRAINT `fk_supply_item_order` FOREIGN KEY (`supply_order_id`) REFERENCES `me_supply_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_supply_item_product` FOREIGN KEY (`product_id`) REFERENCES `me_produktet` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_supply_item_batch` FOREIGN KEY (`received_batch_id`) REFERENCES `me_stoku_batch` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_supply_item_quantity` CHECK (`quantity` > 0),
  CONSTRAINT `chk_supply_item_cost` CHECK (`unit_cost` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `me_activity_replay` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `action` text NOT NULL,
  `module` varchar(50) DEFAULT NULL,
  `object_type` varchar(60) DEFAULT NULL,
  `object_id` int DEFAULT NULL,
  `before_json` json DEFAULT NULL,
  `after_json` json DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_time` (`created_at`),
  KEY `idx_activity_user_time` (`user_id`,`created_at`),
  KEY `idx_activity_module_time` (`module`,`created_at`),
  KEY `idx_activity_object_time` (`object_type`,`object_id`,`created_at`),
  CONSTRAINT `fk_activity_user` FOREIGN KEY (`user_id`) REFERENCES `me_perdoruesit` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE OR REPLACE VIEW `me_produktet_stoku` AS
SELECT
    `p`.`id` AS `id`, `p`.`sku` AS `sku`, `p`.`slug` AS `slug`, `p`.`emri` AS `emri`,
    `p`.`marka` AS `marka`, `p`.`kategoria_id` AS `kategoria_id`, `p`.`pershkrimi` AS `pershkrimi`,
    `p`.`cmimi` AS `cmimi`, `p`.`stoku_minimal` AS `stoku_minimal`, `p`.`imazhi` AS `imazhi`,
    `p`.`aktiv` AS `aktiv`, `p`.`i_dukshem_ne_web` AS `i_dukshem_ne_web`, `p`.`data_krijimit` AS `data_krijimit`,
    COALESCE(SUM(CASE WHEN (`b`.`data_skadence` IS NULL OR `b`.`data_skadence` >= CURDATE())
      AND `r`.`id` IS NULL
      THEN `b`.`sasia` END),0) AS `stoku_aktual`,
    MIN(CASE WHEN `b`.`sasia` > 0 AND `b`.`data_skadence` >= CURDATE()
      AND `r`.`id` IS NULL
      THEN `b`.`data_skadence` END) AS `skadenca_me_e_afert`,
    CASE
      WHEN COALESCE(SUM(CASE WHEN (`b`.`data_skadence` IS NULL OR `b`.`data_skadence` >= CURDATE())
        AND `r`.`id` IS NULL
        THEN `b`.`sasia` END),0)=0 THEN 'Pa stok'
      WHEN COALESCE(SUM(CASE WHEN (`b`.`data_skadence` IS NULL OR `b`.`data_skadence` >= CURDATE())
        AND `r`.`id` IS NULL
        THEN `b`.`sasia` END),0) <= `p`.`stoku_minimal` THEN 'Stok i ulët'
      ELSE 'Në stok'
    END AS `statusi_stokut`
FROM `me_produktet` `p`
LEFT JOIN `me_stoku_batch` `b` ON `b`.`produkt_id`=`p`.`id`
LEFT JOIN `me_batch_recalls` `r` ON `r`.`batch_id`=`b`.`id` AND `r`.`status`='active'
GROUP BY `p`.`id`;
