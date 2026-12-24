-- Run after the base schema. Safe to rerun.
CREATE TABLE IF NOT EXISTS me_kalendar_lock (
  id TINYINT NOT NULL PRIMARY KEY
) ENGINE=InnoDB;
INSERT IGNORE INTO me_kalendar_lock (id) VALUES (1);

CREATE TABLE IF NOT EXISTS me_kalendar_dite (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kurier_id INT NOT NULL,
  data DATE NOT NULL,
  gjendja ENUM('planifikuar','lire') NOT NULL DEFAULT 'planifikuar',
  ndryshuar TINYINT NOT NULL DEFAULT 0,
  arsyeja VARCHAR(500) DEFAULT NULL,
  ndryshuar_nga INT DEFAULT NULL,
  nga_data DATE DEFAULT NULL,
  ne_data DATE DEFAULT NULL,
  ndryshuar_me DATETIME DEFAULT NULL,
  UNIQUE KEY uq_kalendar_kurier_date (kurier_id, data),
  CONSTRAINT fk_kalendar_kurier FOREIGN KEY (kurier_id) REFERENCES me_perdoruesit(id) ON DELETE RESTRICT,
  CONSTRAINT fk_kalendar_ndryshues FOREIGN KEY (ndryshuar_nga) REFERENCES me_perdoruesit(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS me_kalendar_porosi (
  porosia_id INT NOT NULL PRIMARY KEY,
  dita_id INT NOT NULL,
  KEY idx_kalendar_dita (dita_id),
  CONSTRAINT fk_kalendar_porosi FOREIGN KEY (porosia_id) REFERENCES me_porosite_online(id) ON DELETE CASCADE,
  CONSTRAINT fk_kalendar_dita FOREIGN KEY (dita_id) REFERENCES me_kalendar_dite(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
