-- HerbaBloom professor review: accounts, stock audit, order picking, invoices and tracking limits.
SET NAMES utf8mb4;

ALTER TABLE me_klientet
  ADD COLUMN email_verifikuar tinyint(1) NOT NULL DEFAULT 1 AFTER statusi;

CREATE TABLE me_klient_linket_sigurise (
  id bigint NOT NULL AUTO_INCREMENT,
  klient_id int NOT NULL,
  purpose enum('verify_email','reset_password') NOT NULL,
  token_hash char(64) NOT NULL,
  expires_at datetime NOT NULL,
  used_at datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_security_token (token_hash),
  KEY idx_customer_security_active (klient_id,purpose,used_at,expires_at),
  CONSTRAINT fk_customer_security_customer FOREIGN KEY (klient_id) REFERENCES me_klientet(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE me_stoku_levizjet ADD COLUMN shenim varchar(500) DEFAULT NULL AFTER nga_user_id;

ALTER TABLE me_supply_orders MODIFY status enum('draft','partially_received','received','cancelled') NOT NULL DEFAULT 'draft';
ALTER TABLE me_supply_order_items ADD COLUMN received_quantity int NOT NULL DEFAULT 0 AFTER quantity;

CREATE TABLE me_porosi_batch_konfirmimet (
  porosia_id int NOT NULL,
  movement_id int NOT NULL,
  batch_id int NOT NULL,
  sasia int NOT NULL,
  konfirmuar_nga int DEFAULT NULL,
  konfirmuar_me datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (movement_id),
  KEY idx_order_batch_confirmation (porosia_id,konfirmuar_me),
  CONSTRAINT fk_obk_order FOREIGN KEY (porosia_id) REFERENCES me_porosite_online(id) ON DELETE CASCADE,
  CONSTRAINT fk_obk_batch FOREIGN KEY (batch_id) REFERENCES me_stoku_batch(id) ON DELETE RESTRICT,
  CONSTRAINT fk_obk_user FOREIGN KEY (konfirmuar_nga) REFERENCES me_perdoruesit(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE me_porosite_online
  ADD COLUMN statusi_pageses enum('Papaguar','Pjesërisht paguar','Paguar','Rimbursuar') NOT NULL DEFAULT 'Papaguar' AFTER pagesa,
  ADD COLUMN fatura_nr varchar(40) DEFAULT NULL AFTER statusi_pageses,
  ADD UNIQUE KEY uq_order_invoice (fatura_nr);
UPDATE me_porosite_online SET statusi_pageses='Paguar' WHERE statusi='Dorëzuar';

CREATE TABLE me_pagesa_regjistri (
  id bigint NOT NULL AUTO_INCREMENT,
  porosia_id int NOT NULL,
  shuma decimal(10,2) NOT NULL,
  lloji enum('mbledhje','rimbursim') NOT NULL DEFAULT 'mbledhje',
  menyra varchar(40) NOT NULL,
  referenca varchar(100) DEFAULT NULL,
  regjistruar_nga int DEFAULT NULL,
  data_pageses datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  shenim varchar(500) DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_payment_order_time (porosia_id,data_pageses),
  CONSTRAINT fk_payment_order FOREIGN KEY (porosia_id) REFERENCES me_porosite_online(id) ON DELETE CASCADE,
  CONSTRAINT fk_payment_user FOREIGN KEY (regjistruar_nga) REFERENCES me_perdoruesit(id) ON DELETE SET NULL,
  CONSTRAINT chk_payment_amount CHECK (shuma >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE me_tracking_rate_limits (
  bucket_hash char(64) NOT NULL,
  window_started datetime NOT NULL,
  request_count int NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket_hash),
  KEY idx_tracking_rate_window (window_started)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE me_customer_recall_notices (
  recall_id int NOT NULL,
  porosia_id int NOT NULL,
  klient_id int DEFAULT NULL,
  email varchar(100) DEFAULT NULL,
  notified_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  channel enum('email','manual') NOT NULL DEFAULT 'manual',
  PRIMARY KEY (recall_id,porosia_id),
  CONSTRAINT fk_crn_recall FOREIGN KEY (recall_id) REFERENCES me_batch_recalls(id) ON DELETE CASCADE,
  CONSTRAINT fk_crn_order FOREIGN KEY (porosia_id) REFERENCES me_porosite_online(id) ON DELETE CASCADE,
  CONSTRAINT fk_crn_customer FOREIGN KEY (klient_id) REFERENCES me_klientet(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
