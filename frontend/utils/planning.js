/** Expose les règles de durée et les libellés utilisés lors de la sélection des créneaux. */
export const DURATION_STEP_MINUTES = 30;
export const MAX_DURATION_MINUTES = 240;

/**
 * Durées réservables à partir d'un créneau libre : on ne propose que des durées
 * qui ne traversent ni une réservation, ni une fermeture, ni la fin des horaires.
 */
/**
 * Énumère les durées contiguës libres par pas de trente minutes, au plus quatre heures.
 * Paramètres : slots : créneaux avec status ; startIndex : indice du départ sélectionné.
 * Retour / erreurs : Tableau de minutes ; TypeError si un créneau attendu est absent.
 */
export function availableDurations(slots, startIndex) {
  const durations = [];
  for (let i = startIndex; i < slots.length; i += 1) {
    if (slots[i].status !== 'free') break;
    const minutes = (i - startIndex + 1) * DURATION_STEP_MINUTES;
    if (minutes > MAX_DURATION_MINUTES) break;
    durations.push(minutes);
  }
  return durations;
}

export const STATUS_LABELS = {
  free: 'Libre',
  reserved: 'Réservé',
  closed: 'Fermé',
  past: 'Passé',
};

export const WEEKDAY_LABELS = {
  1: 'Lundi',
  2: 'Mardi',
  3: 'Mercredi',
  4: 'Jeudi',
  5: 'Vendredi',
  6: 'Samedi',
  7: 'Dimanche',
};

/**
 * Rend une durée lisible en heures et minutes.
 * Paramètres : minutes : durée numérique en minutes.
 * Retour / erreurs : Chaîne française ; aucune validation explicite des entrées.
 */
export function formatDuration(minutes) {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  if (hours === 0) return `${rest} min`;
  if (rest === 0) return `${hours} h`;
  return `${hours} h ${rest}`;
}
