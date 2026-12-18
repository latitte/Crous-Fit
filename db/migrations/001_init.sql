-- Script SQL db/migrations/001_init.sql : fait évoluer le schéma MySQL, appliqué dans l’ordre des noms par le migrateur Python.
-- Schéma initial de Crous-Fit (cahier des charges, section 10).
-- Les dates de réservation et de fermeture sont stockées en UTC ; l'affichage se fait en Europe/Paris.

-- Identités et rôles ; unicité de l’e-mail utilisée lors de la connexion.
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(150)  NOT NULL,
  email         VARCHAR(255)  NOT NULL,
  password_hash VARCHAR(255)  NOT NULL,
  role          ENUM('student', 'staff', 'admin') NOT NULL DEFAULT 'student',
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Catalogue des équipements référencés par les horaires et réservations.
CREATE TABLE facilities (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(150)  NOT NULL,
  description TEXT          NULL,
  location    VARCHAR(255)  NOT NULL,
  sport       VARCHAR(100)  NOT NULL,
  capacity    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_facilities_sport (sport)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Horaires d'ouverture hebdomadaires. weekday : 1 = lundi … 7 = dimanche (ISO).
-- Plages hebdomadaires locales ; les contraintes rejettent jours et intervalles invalides.
CREATE TABLE opening_hours (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  facility_id  INT UNSIGNED NOT NULL,
  weekday      TINYINT UNSIGNED NOT NULL,
  start_time   TIME        NOT NULL,
  end_time     TIME        NOT NULL,
  CONSTRAINT chk_opening_weekday CHECK (weekday BETWEEN 1 AND 7),
  CONSTRAINT chk_opening_range CHECK (end_time > start_time),
  CONSTRAINT fk_opening_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE CASCADE,
  INDEX idx_opening_facility_weekday (facility_id, weekday)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Fermetures exceptionnelles (maintenance, cours, événement…).
-- Indisponibilités exceptionnelles d’une installation, distinctes des horaires habituels.
CREATE TABLE closures (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  facility_id  INT UNSIGNED NOT NULL,
  start_at     DATETIME     NOT NULL,
  end_at       DATETIME     NOT NULL,
  reason       VARCHAR(255) NOT NULL,
  CONSTRAINT chk_closure_range CHECK (end_at > start_at),
  CONSTRAINT fk_closure_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE CASCADE,
  INDEX idx_closures_facility_start (facility_id, start_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Une réservation appartient à un étudiant et concerne une seule installation (RG01).
-- Les contrôles de chevauchement sont faits par le backend dans une transaction qui verrouille
-- la ligne de l'installation (SELECT … FOR UPDATE) : deux demandes simultanées sont sérialisées (RG10).
-- Historique des réservations ; les clés étrangères maintiennent les liens utilisateur/installation.
CREATE TABLE reservations (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  facility_id  INT UNSIGNED NOT NULL,
  start_at     DATETIME     NOT NULL,
  end_at       DATETIME     NOT NULL,
  status       ENUM('confirmed', 'cancelled') NOT NULL DEFAULT 'confirmed',
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancelled_at DATETIME     NULL,
  CONSTRAINT chk_reservation_range CHECK (end_at > start_at),
  CONSTRAINT fk_reservation_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_reservation_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE CASCADE,
  INDEX idx_reservations_facility_start (facility_id, start_at),
  INDEX idx_reservations_user_start (user_id, start_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
