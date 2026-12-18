-- Script SQL db/migrations/002_experience_wallet_reminders.sql : fait évoluer le schéma MySQL, appliqué dans l’ordre des noms par le migrateur Python.
-- Enrichit les lieux, ajoute le portefeuille de crédits fictifs et les rappels e-mail.
-- Évolution préalable du schéma : les instructions suivantes supposent les migrations antérieures appliquées.
ALTER TABLE facilities
  ADD COLUMN image_url VARCHAR(500) NULL AFTER description,
  ADD COLUMN amenities TEXT NULL AFTER location,
  ADD COLUMN credit_cost SMALLINT UNSIGNED NOT NULL DEFAULT 2 AFTER capacity;

-- Solde fictif unique par utilisateur ; la contrainte non signée interdit les soldes négatifs.
CREATE TABLE wallets (
  user_id INT UNSIGNED PRIMARY KEY,
  credits INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des débits et crédits ; la suppression d’une réservation conserve la trace sans son lien.
CREATE TABLE credit_transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  amount INT NOT NULL,
  kind ENUM('topup', 'booking', 'refund') NOT NULL,
  label VARCHAR(255) NOT NULL,
  reservation_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_credit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_credit_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
  INDEX idx_credit_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trace des rappels envoyés ; unicité réservation/type pour limiter les doublons.
CREATE TABLE notification_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL,
  kind VARCHAR(50) NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_notification_reservation_kind (reservation_id, kind),
  CONSTRAINT fk_notification_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO wallets (user_id, credits)
SELECT id, 20 FROM users
ON DUPLICATE KEY UPDATE user_id = VALUES(user_id);

UPDATE facilities SET
 image_url = CASE id
   WHEN 1 THEN 'https://images.unsplash.com/photo-1575361204480-aadea25e6e68?auto=format&fit=crop&w=1200&q=80'
   WHEN 2 THEN 'https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=1200&q=80'
   WHEN 3 THEN 'https://images.unsplash.com/photo-1622279457486-62dcc4a431d6?auto=format&fit=crop&w=1200&q=80'
   WHEN 4 THEN 'https://images.unsplash.com/photo-1552109878-7b549f5c7f14?auto=format&fit=crop&w=1200&q=80'
 END,
 amenities = CASE id
   WHEN 1 THEN 'Vestiaires · Éclairage · Parking vélos'
   WHEN 2 THEN 'Cardio · Douches · Casiers'
   WHEN 3 THEN 'Prêt de raquettes · Fontaine · Bancs'
   WHEN 4 THEN 'Vestiaires · Filets fournis · Accès PMR'
 END,
 credit_cost = CASE id WHEN 2 THEN 3 ELSE 2 END
WHERE id IN (1,2,3,4);

INSERT INTO facilities (name, description, image_url, location, amenities, sport, capacity, credit_cost) VALUES
 ('Gymnase basket', 'Terrain intérieur parquet pour le 3x3, les entraînements et les matchs entre amis.', 'https://images.unsplash.com/photo-1546519638-68e109498ffc?auto=format&fit=crop&w=1200&q=80', 'Campus Nord – gymnase, niveau 1', 'Paniers réglables · Vestiaires · Gradins', 'Basketball', 10, 3),
 ('Piscine universitaire', 'Bassin couvert de 25 mètres, parfait pour nager, récupérer ou travailler son endurance.', 'https://images.unsplash.com/photo-1530549387789-4c1017266635?auto=format&fit=crop&w=1200&q=80', 'Centre sportif – bâtiment Aquatique', '25 m · Douches · Casiers · Maîtres-nageurs', 'Natation', 24, 4),
 ('Mur d''escalade', 'Bloc et voies accessibles du débutant au confirmé, avec tapis de réception.', 'https://images.unsplash.com/photo-1522163182402-834f871fd851?auto=format&fit=crop&w=1200&q=80', 'Campus Sud – halle des sports', 'Location chaussons · Casiers · Zone échauffement', 'Escalade', 12, 3),
 ('Studio yoga', 'Salle calme et lumineuse pour le yoga, le pilates et les séances de mobilité.', 'https://images.unsplash.com/photo-1544367567-0f2fcb009e0b?auto=format&fit=crop&w=1200&q=80', 'Bâtiment C – salle 204', 'Tapis · Briques · Vestiaire · Sonorisation', 'Yoga', 16, 2),
 ('Terrain de padel', 'Terrain extérieur dernière génération, couvert et éclairé en soirée.', 'https://images.unsplash.com/photo-1626224583764-f87db24ac4ea?auto=format&fit=crop&w=1200&q=80', 'Campus Est – entrée sports', 'Raquettes · Éclairage · Bancs · Parking vélos', 'Padel', 4, 3)
ON DUPLICATE KEY UPDATE description=VALUES(description), image_url=VALUES(image_url), location=VALUES(location), amenities=VALUES(amenities), credit_cost=VALUES(credit_cost);

INSERT INTO opening_hours (facility_id, weekday, start_time, end_time)
SELECT f.id, d.weekday, d.start_time, d.end_time FROM facilities f JOIN (
 SELECT 1 weekday, '08:00:00' start_time, '22:00:00' end_time UNION ALL SELECT 2,'08:00:00','22:00:00' UNION ALL SELECT 3,'08:00:00','22:00:00' UNION ALL SELECT 4,'08:00:00','22:00:00' UNION ALL SELECT 5,'08:00:00','22:00:00' UNION ALL SELECT 6,'09:00:00','19:00:00' UNION ALL SELECT 7,'09:00:00','19:00:00'
) d WHERE f.id >= 5 AND NOT EXISTS (SELECT 1 FROM opening_hours oh WHERE oh.facility_id=f.id);
