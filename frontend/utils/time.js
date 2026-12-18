/** Convertit les saisies et les dates du frontend entre le calendrier de Paris et UTC. */
/** Fuseau d'affichage et de saisie (RG11). */
export const TZ = 'Europe/Paris';

const dateTimeFormat = new Intl.DateTimeFormat('fr-FR', {
  timeZone: TZ,
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});

const timeFormat = new Intl.DateTimeFormat('fr-FR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' });

const longDateFormat = new Intl.DateTimeFormat('fr-FR', {
  timeZone: TZ,
  weekday: 'long',
  day: 'numeric',
  month: 'long',
  year: 'numeric',
});

/**
 * Formate un instant en date et heure françaises à Paris.
 * Paramètres : iso : instant interprétable par Date.
 * Retour / erreurs : Chaîne localisée ; RangeError si la date est invalide.
 */
export const formatDateTime = (iso) => dateTimeFormat.format(new Date(iso));
/**
 * Formate uniquement l’heure de Paris.
 * Paramètres : iso : instant interprétable par Date.
 * Retour / erreurs : Chaîne HH:mm ; RangeError si la date est invalide.
 */
export const formatTime = (iso) => timeFormat.format(new Date(iso));
/**
 * Produit la date longue française à Paris.
 * Paramètres : iso : instant interprétable par Date.
 * Retour / erreurs : Chaîne avec jour et mois ; RangeError si la date est invalide.
 */
export const formatLongDate = (iso) => longDateFormat.format(new Date(iso));

/** Jour courant à Paris, au format AAAA-MM-JJ. */
/**
 * Détermine la date civile courante à Paris.
 * Paramètres : Aucun.
 * Retour / erreurs : Chaîne AAAA-MM-JJ ; erreur Intl propagée si le fuseau est indisponible.
 */
export function todayInParis() {
  return new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(
    new Date(),
  );
}

/** Ajoute un nombre de jours à une date AAAA-MM-JJ (calcul sur le calendrier, sans heure). */
/**
 * Décale une date civile sans dépendre du fuseau de la machine.
 * Paramètres : day : AAAA-MM-JJ ; delta : nombre de jours signé.
 * Retour / erreurs : Date AAAA-MM-JJ ; RangeError si la date ne peut être convertie en ISO.
 */
export function addDays(day, delta) {
  const [y, m, d] = day.split('-').map(Number);
  const date = new Date(Date.UTC(y, m - 1, d + delta));
  return date.toISOString().slice(0, 10);
}

/** Décalage de Paris (en minutes par rapport à UTC) à un instant donné. */
/**
 * Calcule le décalage UTC du fuseau Paris à un instant donné.
 * Paramètres : ms : timestamp en millisecondes.
 * Retour / erreurs : Nombre de minutes ; erreurs Date/Intl propagées pour une entrée invalide.
 */
function parisOffsetMinutes(ms) {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: TZ,
    hourCycle: 'h23',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  }).formatToParts(new Date(ms));
  /** Lit une partie Intl par son type ; retourne un nombre, TypeError si absente. */
  const get = (type) => Number(parts.find((part) => part.type === type).value);
  const asUtc = Date.UTC(get('year'), get('month') - 1, get('day'), get('hour'), get('minute'), get('second'));
  return Math.round((asUtc - ms) / 60000);
}

/** Convertit une date et une heure saisies à Paris (AAAA-MM-JJ, HH:MM) en ISO UTC. */
/**
 * Convertit une saisie locale parisienne en instant UTC.
 * Paramètres : day : AAAA-MM-JJ ; hhmm : HH:MM.
 * Retour / erreurs : Chaîne ISO UTC ; RangeError en cas de date invalide. Ne valide pas les heures ambiguës du changement saisonnier.
 */
export function parisToIso(day, hhmm) {
  const [y, m, d] = day.split('-').map(Number);
  const [hh, mm] = hhmm.split(':').map(Number);
  // Cette première approximation traite la saisie comme UTC avant d’appliquer le décalage saisonnier de Paris.
  const naive = Date.UTC(y, m - 1, d, hh, mm);
  const offset = parisOffsetMinutes(naive);
  return new Date(naive - offset * 60000).toISOString();
}
