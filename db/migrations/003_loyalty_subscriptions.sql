-- Script SQL db/migrations/003_loyalty_subscriptions.sql : fait évoluer le schéma MySQL, appliqué dans l’ordre des noms par le migrateur Python.
-- Fidélité et abonnements de démonstration : aucune transaction réelle.
-- Évolution préalable du schéma : les instructions suivantes supposent les migrations antérieures appliquées.
ALTER TABLE credit_transactions MODIFY kind ENUM('topup', 'booking', 'refund', 'subscription') NOT NULL;

-- Total de points par utilisateur, lié au compte avec suppression en cascade.
CREATE TABLE loyalty_accounts (
  user_id INT UNSIGNED PRIMARY KEY,
  points INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_loyalty_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des variations de points, conservant une référence facultative à la réservation.
CREATE TABLE loyalty_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  points SMALLINT NOT NULL,
  label VARCHAR(255) NOT NULL,
  reservation_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_loyalty_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_loyalty_event_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
  INDEX idx_loyalty_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Périodes d’abonnement fictif ; index utilisateur/date pour la recherche de validité.
CREATE TABLE subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  plan_code ENUM('essentiel', 'liberte', 'illimite') NOT NULL,
  starts_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ends_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_subscription_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_subscription_user_end (user_id, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO loyalty_accounts (user_id, points)
SELECT id, 0 FROM users
ON DUPLICATE KEY UPDATE user_id = VALUES(user_id);
