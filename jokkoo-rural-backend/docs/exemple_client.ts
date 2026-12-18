// Client d'API minimal pour le tableau de bord (fetch, sans dépendance).
// Fait : token Bearer, erreurs uniformes {message, code, erreurs}, retour à la connexion sur 401.
import type {
  ErreurApi, FiltresSignalements, LoginReponse, Moi, Page, SignalementDetail, SignalementResume,
  StatsMensuel, Statut, AVerifierItem, ValiderEntree, VillagesGeoJSON,
} from './types';

const BASE = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'; // CRA : process.env.REACT_APP_API_URL

export class ErreurApiClient extends Error {
  constructor(public statut: number, public corps: ErreurApi) {
    super(corps.message);
  }
  /** Erreurs de validation par champ, prêtes à afficher sous les champs. */
  get champs(): Record<string, string[]> {
    return this.corps.erreurs ?? {};
  }
}

let token: string | null = localStorage.getItem('jokkoo_token');
let surDeconnexion: () => void = () => {};

export const definirSurDeconnexion = (fn: () => void) => { surDeconnexion = fn; };

async function appel<T>(methode: string, chemin: string, corps?: unknown, params?: Record<string, unknown>): Promise<T> {
  const url = new URL(BASE + chemin);
  Object.entries(params ?? {}).forEach(([k, v]) => v !== undefined && v !== '' && url.searchParams.set(k, String(v)));

  const reponse = await fetch(url, {
    method: methode,
    headers: {
      Accept: 'application/json',
      ...(corps ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: corps ? JSON.stringify(corps) : undefined,
  });

  if (reponse.status === 204) return undefined as T;
  const json = await reponse.json().catch(() => ({ message: 'Réponse invalide', code: 'ERREUR_SERVEUR' }));

  if (!reponse.ok) {
    if (reponse.status === 401 && chemin !== '/auth/login') { // token expiré (12 h) ou révoqué
      token = null;
      localStorage.removeItem('jokkoo_token');
      surDeconnexion();
    }
    throw new ErreurApiClient(reponse.status, json as ErreurApi);
  }
  return json as T;
}

export const api = {
  async login(email: string, password: string) {
    const r = await appel<LoginReponse>('POST', '/auth/login', { email, password });
    token = r.token;
    localStorage.setItem('jokkoo_token', r.token);
    return r.utilisateur;
  },
  async logout() {
    await appel('POST', '/auth/logout');
    token = null;
    localStorage.removeItem('jokkoo_token');
  },
  moi: () => appel<Moi>('GET', '/me'),

  carteVillages: () => appel<VillagesGeoJSON>('GET', '/map/villages'),

  signalements: (f: FiltresSignalements = {}) => appel<Page<SignalementResume>>('GET', '/signalements', undefined, { ...f }),
  signalement: (code: string) => appel<SignalementDetail>('GET', `/signalements/${code}`),
  marquerRegle: (code: string, commentaire?: string) =>
    appel<SignalementDetail>('PATCH', `/signalements/${code}/statut`, { statut: 'REGLE' satisfies Statut, commentaire }),
  affecter: (code: string, id_responsable: string) => appel<SignalementDetail>('POST', `/signalements/${code}/affecter`, { id_responsable }),
  lier: (code: string, code_parent: string) => appel<SignalementDetail>('POST', `/signalements/${code}/lier`, { code_parent }),
  delier: (code: string) => appel<SignalementDetail>('POST', `/signalements/${code}/delier`),

  aVerifier: (page = 1) => appel<Page<AVerifierItem>>('GET', '/a-verifier', undefined, { page }),
  valider: (id: number, corps: ValiderEntree) => appel<SignalementDetail>('POST', `/a-verifier/${id}/valider`, corps),
  rejeter: (id: number, commentaire?: string) => appel<void>('POST', `/a-verifier/${id}/rejeter`, { commentaire }),

  statsMensuel: (mois: string) => appel<StatsMensuel>('GET', '/stats/mensuel', undefined, { mois }),
};

// Exemple d'usage :
//   const page = await api.signalements({ statut: 'RECU', par_page: 25 });
//   try { await api.marquerRegle('P-0001'); }
//   catch (e) { if (e instanceof ErreurApiClient && e.corps.code === 'TRANSITION_INVALIDE') alert(e.message); }
