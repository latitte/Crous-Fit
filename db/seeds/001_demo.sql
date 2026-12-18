-- Script SQL db/seeds/001_demo.sql : initialise les comptes et installations de démonstration, exécuté seulement avec SEED_DEMO=true.
-- Données de démonstration (comptes et installations initiales).
-- Idempotent : peut être rejoué sans créer de doublons.
-- Mots de passe de démo : etudiant@demo.test / etudiant123 , personnel@demo.test / personnel123
-- À ne jamais utiliser en production.

INSERT INTO users (name, email, password_hash, role) VALUES
  ('Étudiant Démo', 'etudiant@demo.test',
   '$2b$10$jj01q1qfQx8XrqS2FI2S0eBLIM2Bh2QHzXmCAUxgivqjYJnFXtOHO', 'student'),
  ('Personnel Démo', 'personnel@demo.test',
   '$2b$10$xuooc0FsmbeQMuBPKccr8eTpWNM9yt8GSxK3rwrALkhNIhiKz3OmC', 'staff')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO facilities (id, name, description, location, sport, capacity) VALUES
  (1, 'Terrain de football synthétique', 'Terrain extérieur éclairé, idéal pour les matchs à 5 ou 7.', 'Campus Nord – derrière le gymnase', 'Football', 14),
  (2, 'Salle de musculation', 'Plateau de musculation et cardio, accès avec carte étudiant.', 'Bâtiment B – rez-de-chaussée', 'Musculation', 20),
  (3, 'Courts de tennis', 'Deux courts extérieurs en terre battue.', 'Campus Sud – allée des sports', 'Tennis', 4),
  (4, 'Salle de badminton', 'Gymnase avec quatre terrains délimités.', 'Gymnase principal', 'Badminton', 8)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), location = VALUES(location), sport = VALUES(sport), capacity = VALUES(capacity);

-- Horaires : lundi à vendredi 08:00-22:00, week-end 09:00-19:00 pour toutes les installations.
-- Les insertions ne sont faites que si l'installation n'a encore aucun horaire (évite les doublons au rejeu).
INSERT INTO opening_hours (facility_id, weekday, start_time, end_time)
SELECT f.id, d.weekday, d.start_time, d.end_time
FROM facilities f
JOIN (
  SELECT 1 AS weekday, '08:00:00' AS start_time, '22:00:00' AS end_time UNION ALL
  SELECT 2, '08:00:00', '22:00:00' UNION ALL
  SELECT 3, '08:00:00', '22:00:00' UNION ALL
  SELECT 4, '08:00:00', '22:00:00' UNION ALL
  SELECT 5, '08:00:00', '22:00:00' UNION ALL
  SELECT 6, '09:00:00', '19:00:00' UNION ALL
  SELECT 7, '09:00:00', '19:00:00'
) d
WHERE NOT EXISTS (SELECT 1 FROM opening_hours oh WHERE oh.facility_id = f.id);
