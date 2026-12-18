/** Centralise les échanges JSON avec le backend PHP et la persistance du jeton de session. */
const BASE_URL = '/api';
export const TOKEN_KEY = 'crousfit.token';

/** Erreur renvoyée par l'API, avec le message français fourni par le backend. */
/**
 * Représente un échec HTTP ou réseau à afficher dans les vues.
 * Paramètres : message, status, code : message lisible, statut HTTP (0 si réseau), code métier facultatif.
 * Retour / erreurs : Instance Error enrichie ; aucune erreur supplémentaire attendue.
 */
export class ApiError extends Error {
  /**
   * Initialise les informations de diagnostic de l’erreur API.
   * Paramètres : message, status, code : texte et identifiants transmis par api().
   * Retour / erreurs : Instance initialisée ; aucune erreur métier levée.
   */
  constructor(message, status, code) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
  }
}

/**
 * Lit le jeton enregistré dans le navigateur.
 * Paramètres : Aucun.
 * Retour / erreurs : Chaîne ou null ; les erreurs de stockage sont absorbées.
 */
export function getStoredToken() {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null; // navigation privée ou stockage bloqué : l'utilisateur devra se reconnecter
  }
}

/**
 * Enregistre ou supprime le jeton persistant.
 * Paramètres : token : chaîne de session ou valeur vide pour supprimer.
 * Retour / erreurs : undefined ; les refus de localStorage sont absorbés.
 */
export function storeToken(token) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
  } catch {
    /* stockage indisponible : la session reste valable uniquement dans cet onglet */
  }
}

/**
 * Appelle un endpoint du backend avec authentification et corps JSON facultatif.
 * Paramètres : path : chemin API ; options : method (GET par défaut), body sérialisable facultatif.
 * Retour / erreurs : Promise de données JSON ou null ; ApiError pour réseau/HTTP, erreur de sérialisation propagée.
 */
export async function api(path, { method = 'GET', body } = {}) {
  const headers = { Accept: 'application/json' };
  const token = getStoredToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  let response;
  try {
    response = await fetch(`${BASE_URL}${path}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch {
    throw new ApiError('Impossible de joindre le serveur. Vérifiez votre connexion.', 0);
  }

  const data = response.status === 204 ? null : await response.json().catch(() => null);
  if (!response.ok) {
    const message = Array.isArray(data?.message) ? data.message.join(' ') : data?.message;
    throw new ApiError(message || 'Une erreur est survenue. Réessayez plus tard.', response.status, data?.code);
  }
  return data;
}
