// Types des réponses de l'API Jokkoo Rural (contrat docs/openapi.yaml v1.1.0).
// À copier dans le projet React. Clés = TEXTES (jamais des nombres). Dates = chaînes ISO 8601.

export type Role = 'admin' | 'secretaire' | 'agent_etat_civil' | 'responsable' | 'agent_technique';
export type TypeSignalement = 'NAI' | 'DEC' | 'PAN';
export type Statut = 'RECU' | 'RAPPELE' | 'REMONTE' | 'REGLE';
export type Canal = 'SMS' | 'USSD' | 'APPEL';
export type Equipement = 'forage' | 'lampadaire' | 'ecole' | 'poste_sante' | 'autre';
export type LuPar = 'menu' | 'IA' | 'MOTS_CLES' | 'AGENT';
export type Couleur = 'gris' | 'rouge' | 'orange' | 'vert';

// ----- Erreurs -----
export type CodeErreur =
  | 'NON_AUTHENTIFIE' | 'INTERDIT' | 'INTROUVABLE' | 'VALIDATION'
  | 'TRANSITION_INVALIDE' | 'TROP_DE_REQUETES' | 'ERREUR_SERVEUR';
export interface ErreurApi {
  message: string;
  code: CodeErreur;
  erreurs?: Record<string, string[]>; // par champ, avec le code VALIDATION
}

// ----- Auth -----
export interface Utilisateur { id: number; nom: string; email: string; role: Role; id_responsable: string | null }
export interface LoginReponse { token: string; token_type: 'Bearer'; utilisateur: Utilisateur }
export interface Droits {
  voir_detail_etat_civil: boolean;
  changer_statut: boolean;
  affecter: boolean;
  gerer_referentiels: boolean;
  voir_a_verifier: boolean;
  gerer_doublons: boolean;
}
export interface Moi extends Utilisateur { droits: Droits }

// ----- Pagination -----
export interface Meta { page: number; par_page: number; total: number; derniere_page: number }
export interface Page<T> { data: T[]; meta: Meta }

// ----- Carte (GeoJSON : coordonnées = [longitude, latitude]) -----
export interface VillageProperties {
  code: string; numero_ussd: number; nom: string; couleur: Couleur;
  pannes_en_cours: number; etat_civil_a_traiter: number; dossiers_ouverts: number;
}
export interface VillageFeature {
  type: 'Feature';
  geometry: { type: 'Point'; coordinates: [number, number] };
  properties: VillageProperties;
}
export interface VillagesGeoJSON { type: 'FeatureCollection'; features: VillageFeature[] }
export interface CommuneFeature {
  type: 'Feature';
  properties: { nom: string };
  geometry: { type: 'MultiPolygon'; coordinates: number[][][][] };
}

// ----- Signalements -----
export interface SignalementResume {
  code: string;                    // P-0001, N-0001, D-0001
  type: TypeSignalement;
  type_libelle: string;
  equipement: Equipement | null;
  code_village: string;
  village: string;
  canal: Canal;
  statut: Statut;
  nb_signalements: number;         // 1 + doublons rattachés
  date_reception: string;
  date_rappel: string | null;
  date_remontee: string | null;
  date_reglement: string | null;
  id_responsable: string | null;
  responsable_fonction: string | null;
  lu_par: LuPar;
  detail_masque: boolean;          // true = naissance/décès : afficher village, date, statut seulement
  message_vocal: boolean;
}
export interface HistoriqueEntree {
  acteur: string;                  // email de l'agent, 'systeme' ou 'relais'
  action: string;
  ancien_statut: Statut | null;
  nouveau_statut: Statut | null;
  commentaire: string | null;
  created_at: string;
}
export interface MessageSms { id: number; date: string; sens: 'entrant' | 'sortant'; texte: string }
export interface LienDoublon { code: string; methode: 'regle' | 'ia'; confirme_par: string | null; created_at: string }
export interface SignalementDetail extends SignalementResume {
  texte: string | null;
  relais_verifie: boolean;         // false = numéro inconnu, village déclaré par l'expéditeur
  message_vocal_ref: string | null;
  relais: { id_relais: string; nom_relais: string; role: string; telephone: string | null } | null;
  historique: HistoriqueEntree[];
  messages: MessageSms[];
  liens: { parent: LienDoublon | null; enfants: LienDoublon[] };
}

export interface FiltresSignalements {
  village?: string; type?: TypeSignalement; statut?: Statut; canal?: Canal; responsable?: string;
  du?: string; au?: string;        // YYYY-MM-DD
  q?: string;
  tri?: 'date_reception' | 'statut' | 'code_village' | 'type'; ordre?: 'asc' | 'desc';
  page?: number; par_page?: number; // par_page <= 100
}

// ----- À vérifier -----
export type RaisonAVerifier = 'CONFIANCE_FAIBLE' | 'INTENTION_AMBIGUE' | 'NUMERO_INCONNU' | 'VILLAGE_DOUBTEUX' | 'ERREUR_IA';
export interface AVerifierItem {
  id: number;
  date: string;
  telephone: string;
  code_village: string | null;     // null = numéro inconnu : le village sera à choisir
  village: string | null;
  texte: string;
  raison: RaisonAVerifier;
  analyse: {
    intention: 'PANNE' | 'NAISSANCE' | 'DECES' | 'AUTRE';
    equipement: Equipement | null;
    confiance: number;
    resume_fr: string | null;
    village_cite: string | null;
  } | null;
}
export interface ValiderEntree {
  type: TypeSignalement;
  equipement?: Equipement;         // obligatoire si type = 'PAN'
  code_village?: string;           // obligatoire si item.code_village est null
  commentaire?: string;
}

// ----- Statistiques -----
export interface StatsMensuel {
  mois: string;                    // '2026-11'
  total_signalements: number;
  dossiers_regles: number;
  pannes_par_village: { code_village: string; village: string; pannes: number }[];
  delais_moyens: { type: TypeSignalement; equipement: Equipement | null; recus: number; regles: number; delai_moyen_jours: number | null }[];
  pre_declarations_transmises: { naissances: number; deces: number };
}

// ----- Référentiels -----
export interface Village { code: string; numero_ussd: number; nom: string; latitude: number; longitude: number; distance_chef_lieu_km: number | null }
export interface Relais { id_relais: string; nom_relais: string; role: 'chef_de_village' | 'relais_sante'; priorite: number | null; code_village: string; telephone: string | null; actif: boolean }
export interface RelaisEntree { nom_relais: string; role: 'chef_de_village' | 'relais_sante'; priorite?: number; code_village: string; telephone: string; actif?: boolean }
export interface Responsable { id_responsable: string; recoit: string; fonction: string; structure: string; nom: string; telephone: string }
export interface ResponsableEntree { recoit: string; fonction: string; structure: string; nom: string; telephone: string }
export interface Types {
  types_signalement: { code: TypeSignalement; libelle: string; touche_ussd: number }[];
  types_panne: { type_equipement: Equipement; libelle: string; touche_ussd: number; id_responsable: string }[];
  statuts: { code: Statut; libelle: string }[];
  canaux: { code: Canal; libelle: string }[];
}
