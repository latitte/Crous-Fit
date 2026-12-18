/** Fournit aux calendriers Vue les calculs de grilles et libellés, sans requête réseau. */
import { addDays, todayInParis } from './time.js';

/** Les ISO renvoyés par l'API portent le décalage de Paris : jour et heure se lisent directement. */
/**
 * Extrait le jour civil de l’ISO renvoyé avec décalage par le backend.
 * Paramètres : iso : chaîne ISO déjà exprimée à Paris.
 * Retour / erreurs : Chaîne AAAA-MM-JJ ; TypeError si iso ne fournit pas slice.
 */
export const dayOf = (iso) => iso.slice(0, 10);
/**
 * Extrait l’heure locale en minutes depuis minuit.
 * Paramètres : iso : chaîne ISO contenant HH:mm.
 * Retour / erreurs : Nombre de minutes (NaN si mal formé) ; TypeError si iso ne fournit pas slice.
 */
export const minutesOf = (iso) => Number(iso.slice(11, 13)) * 60 + Number(iso.slice(14, 16));

export const WEEKDAYS_SHORT = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/** 1 = lundi … 7 = dimanche pour un jour AAAA-MM-JJ. */
/**
 * Numérote les jours de lundi à dimanche.
 * Paramètres : day : date AAAA-MM-JJ.
 * Retour / erreurs : Entier 1 à 7, ou NaN si la date est invalide ; entrée non textuelle susceptible de lever TypeError.
 */
export function isoWeekday(day) {
  const [y, m, d] = day.split('-').map(Number);
  return ((new Date(Date.UTC(y, m - 1, d)).getUTCDay() + 6) % 7) + 1;
}

/**
 * Retrouve le lundi de la semaine contenant la date.
 * Paramètres : day : date AAAA-MM-JJ.
 * Retour / erreurs : Date AAAA-MM-JJ ; propage les erreurs de addDays.
 */
export const startOfWeek = (day) => addDays(day, 1 - isoWeekday(day));
/**
 * Remplace le jour par le premier du mois.
 * Paramètres : day : date AAAA-MM-JJ.
 * Retour / erreurs : Chaîne AAAA-MM-01 ; TypeError si day ne fournit pas slice.
 */
export const startOfMonth = (day) => `${day.slice(0, 7)}-01`;

/**
 * Avance ou recule jusqu’au premier jour d’un autre mois.
 * Paramètres : day : AAAA-MM-JJ ; delta : nombre de mois signé.
 * Retour / erreurs : Date AAAA-MM-01 ; RangeError pour une date invalide.
 */
export function addMonths(day, delta) {
  const [y, m] = day.split('-').map(Number);
  const date = new Date(Date.UTC(y, m - 1 + delta, 1));
  return date.toISOString().slice(0, 10);
}

/** Grille de 6 semaines couvrant le mois du jour donné. */
/**
 * Construit six semaines complètes pour le calendrier mensuel.
 * Paramètres : day : date du mois à afficher.
 * Retour / erreurs : 42 objets day/inMonth/isToday/dayNumber ; propage les erreurs de conversion de date.
 */
export function monthGrid(day) {
  const first = startOfWeek(startOfMonth(day));
  const month = day.slice(0, 7);
  const today = todayInParis();
  // Six semaines stabilisent la hauteur du calendrier, même quand le mois déborde sur cinq lignes.
  /** Callback de grille : index i et élément inutilisé ; retourne les métadonnées du jour, erreurs addDays propagées. */
  return Array.from({ length: 42 }, (_, i) => {
    const d = addDays(first, i);
    return { day: d, inMonth: d.slice(0, 7) === month, isToday: d === today, dayNumber: Number(d.slice(8)) };
  });
}

/**
 * Énumère les sept jours depuis le lundi de la semaine.
 * Paramètres : day : date AAAA-MM-JJ.
 * Retour / erreurs : Tableau de sept dates ; propage les erreurs de addDays.
 */
export const weekDays = (day) => Array.from({ length: 7 }, (_, i) => addDays(startOfWeek(day), i));

/**
 * Produit le titre français du mois.
 * Paramètres : day : AAAA-MM-JJ.
 * Retour / erreurs : Chaîne mois et année ; une entrée mal formée n’est pas validée.
 */
export function monthLabel(day) {
  const [y, m] = day.split('-').map(Number);
  return `${MONTHS[m - 1]} ${y}`;
}

const MONTHS_SHORT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/**
 * Produit l’intervalle lisible de la semaine.
 * Paramètres : day : date AAAA-MM-JJ.
 * Retour / erreurs : Chaîne du lundi au dimanche ; propage les erreurs de calcul des dates.
 */
export function weekLabel(day) {
  const days = weekDays(day);
  const [a, b] = [days[0], days[6]];
  /** Abrège une date AAAA-MM-JJ en jour et mois ; retourne une chaîne, TypeError si entrée non textuelle. */
  const fmt = (d) => `${Number(d.slice(8))} ${MONTHS_SHORT[Number(d.slice(5, 7)) - 1]}`;
  return `${fmt(a)} – ${fmt(b)} ${b.slice(0, 4)}`;
}

const PALETTE = ['#FF6B6B', '#5FE3C0', '#7794F5', '#FF4FB3', '#C58BF2', '#FFC94D', '#6E3FF5', '#FF2020'];
/**
 * Associe un identifiant d’installation à une couleur stable de la palette.
 * Paramètres : id : identifiant numérique positif.
 * Retour / erreurs : Couleur CSS, ou undefined si l’identifiant ne désigne pas un indice valide.
 */
export const facilityColor = (id) => PALETTE[(Number(id) - 1 + PALETTE.length) % PALETTE.length];

/**
 * Transforme une durée en minutes en heure à deux chiffres.
 * Paramètres : minutes : nombre entier de minutes attendu.
 * Retour / erreurs : Chaîne HH:mm ; aucune validation explicite des bornes.
 */
export const hm = (minutes) => `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
