// Client d'API unique : token Bearer, erreurs uniformes {message, code, erreurs}, 401 → déconnexion.
import type {
  AVerifierItem, CommuneFeature, ErreurApi, FiltresSignalements, LoginReponse, Moi, Page, Relais, RelaisEntree,
  Responsable, ResponsableEntree, SignalementDetail, SignalementResume, StatsMensuel, Statut, Types,
  ValiderEntree, Village, VillagesGeoJSON,
} from './types';

export const BASE: string = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api';

export class ErreurApiClient extends Error {
  constructor(public statut: number, public corps: ErreurApi) {
    super(corps.message);
  }
  /** Erreurs de validation par champ, prêtes à afficher sous les champs. */
  get champs(): Record<string, string[]> {
    return this.corps.erreurs ?? {};
  }
  get reseau(): boolean { return this.statut === 0; }
}

let token: string | null = localStorage.getItem('jokkoo_token');
let surDeconnexion: () => void = () => {};
let surTropDeRequetes: () => void = () => {};

export const definirSurDeconnexion = (fn: () => void) => { surDeconnexion = fn; };
export const definirSurTropDeRequetes = (fn: () => void) => { surTropDeRequetes = fn; };
export const aUnToken = () => token !== null;
export const effacerToken = () => { token = null; localStorage.removeItem('jokkoo_token'); };

type Params = Record<string, unknown>;

async function appel<T>(methode: string, chemin: string, corps?: unknown, params?: Params): Promise<T> {
  const url = new URL(BASE + chemin);
  Object.entries(params ?? {}).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '') url.searchParams.set(k, String(v));
  });

  let reponse: Response;
  try {
    reponse = await fetch(url, {
      method: methode,
      headers: {
        Accept: 'application/json',
        ...(corps !== undefined ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: corps !== undefined ? JSON.stringify(corps) : undefined,
    });
  } catch {
    // Serveur injoignable : statut 0, géré par le bandeau « connexion perdue »
    throw new ErreurApiClient(0, { message: 'Connexion au serveur perdue', code: 'ERREUR_SERVEUR' });
  }

  if (reponse.status === 204) return undefined as T;
  const json = await reponse.json().catch(() => ({ message: 'Réponse invalide', code: 'ERREUR_SERVEUR' }));

  if (!reponse.ok) {
    if (reponse.status === 401 && chemin !== '/auth/login') { effacer(); surDeconnexion(); }
    if (reponse.status === 429) surTropDeRequetes();
    throw new ErreurApiClient(reponse.status, json as ErreurApi);
  }
  return json as T;
}
const effacer = effacerToken;

export const api = {
  health: () => appel<{ status: string; villages?: number }>('GET', '/health'),
  async login(email: string, password: string) {
    const r = await appel<LoginReponse>('POST', '/auth/login', { email, password });
    token = r.token;
    localStorage.setItem('jokkoo_token', r.token);
    return r.utilisateur;
  },
  async logout() {
    try { await appel('POST', '/auth/logout'); } finally { effacerToken(); }
  },
  moi: () => appel<Moi>('GET', '/me'),

  carteVillages: () => appel<VillagesGeoJSON>('GET', '/map/villages'),
  carteCommune: () => appel<CommuneFeature>('GET', '/map/commune'),

  signalements: (f: FiltresSignalements = {}) => appel<Page<SignalementResume>>('GET', '/signalements', undefined, { ...f }),
  signalement: (code: string) => appel<SignalementDetail>('GET', `/signalements/${encodeURIComponent(code)}`),
  marquerRegle: (code: string, commentaire?: string) =>
    appel<SignalementDetail>('PATCH', `/signalements/${encodeURIComponent(code)}/statut`, { statut: 'REGLE' satisfies Statut, ...(commentaire ? { commentaire } : {}) }),
  affecter: (code: string, id_responsable: string) =>
    appel<SignalementDetail>('POST', `/signalements/${encodeURIComponent(code)}/affecter`, { id_responsable }),
  lier: (code: string, code_parent: string) =>
    appel<SignalementDetail>('POST', `/signalements/${encodeURIComponent(code)}/lier`, { code_parent }),
  delier: (code: string) => appel<SignalementDetail>('POST', `/signalements/${encodeURIComponent(code)}/delier`),

  aVerifier: (page = 1) => appel<Page<AVerifierItem>>('GET', '/a-verifier', undefined, { page, par_page: 25 }),
  valider: (id: number, corps: ValiderEntree) => appel<SignalementDetail>('POST', `/a-verifier/${id}/valider`, corps),
  rejeter: (id: number, commentaire?: string) => appel<void>('POST', `/a-verifier/${id}/rejeter`, commentaire ? { commentaire } : {}),

  statsMensuel: (mois: string) => appel<StatsMensuel>('GET', '/stats/mensuel', undefined, { mois }),

  villages: () => appel<{ data: Village[] }>('GET', '/villages'),
  types: () => appel<Types>('GET', '/types'),
  responsables: () => appel<{ data: Responsable[] }>('GET', '/responsables'),
  creerResponsable: (c: ResponsableEntree) => appel<Responsable>('POST', '/responsables', c),
  modifierResponsable: (id: string, c: Partial<ResponsableEntree>) => appel<Responsable>('PATCH', `/responsables/${id}`, c),
  relais: (village?: string) => appel<{ data: Relais[] }>('GET', '/relais', undefined, { village }),
  creerRelais: (c: RelaisEntree) => appel<Relais>('POST', '/relais', c),
  modifierRelais: (id: string, c: Partial<RelaisEntree>) => appel<Relais>('PATCH', `/relais/${id}`, c),
  supprimerRelais: (id: string) => appel<void>('DELETE', `/relais/${id}`),
};
