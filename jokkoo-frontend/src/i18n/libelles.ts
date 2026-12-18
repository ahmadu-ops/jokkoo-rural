// Tous les libellés français de l'interface, au même endroit.
import type { Canal, Equipement, LuPar, RaisonAVerifier, Statut, TypeSignalement } from '../api/types';

export const STATUTS: Record<Statut, string> = { RECU: 'Reçu', RAPPELE: 'Rappelé', REMONTE: 'Remonté au secrétaire', REGLE: 'Réglé' };
export const TYPES: Record<TypeSignalement, string> = { PAN: 'Panne', NAI: 'Naissance', DEC: 'Décès' };
/** Pour NAI/DEC on parle de « pré-déclaration » */
export const TYPES_COURT: Record<TypeSignalement, string> = { PAN: 'Panne', NAI: 'Pré-déclaration de naissance', DEC: 'Pré-déclaration de décès' };
export const EQUIPEMENTS: Record<Equipement, string> = { forage: 'Forage', lampadaire: 'Lampadaire', ecole: 'École', poste_sante: 'Poste de santé', autre: 'Autre' };
export const CANAUX: Record<Canal, string> = { SMS: 'SMS', USSD: 'USSD', APPEL: 'Appel' };
export const LU_PAR: Record<LuPar, string> = { menu: 'Menu', IA: 'IA', MOTS_CLES: 'Mots-clés (repli)', AGENT: 'Agent' };
export const RAISONS: Record<RaisonAVerifier, string> = {
  CONFIANCE_FAIBLE: 'Message peu clair', INTENTION_AMBIGUE: 'Intention ambiguë', NUMERO_INCONNU: 'Numéro inconnu',
  VILLAGE_DOUBTEUX: 'Village douteux', ERREUR_IA: 'Analyse automatique indisponible',
};
export const INTENTIONS = { PANNE: 'Panne', NAISSANCE: 'Naissance', DECES: 'Décès', AUTRE: 'Autre' } as const;
export const MASQUE = 'Pré-déclaration — détail réservé à l’agent d’état civil';
export const ROLES: Record<string, string> = {
  admin: 'Administrateur', secretaire: 'Secrétaire', agent_technique: 'Agent technique', agent_etat_civil: 'Agent d’état civil', responsable: 'Responsable',
};
export const MOIS_COURTS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/** Libellé court d'un dossier : « Forage en panne », « Pré-déclaration de naissance »… */
export function intitule(type: TypeSignalement, equipement: Equipement | null): string {
  if (type !== 'PAN') return TYPES_COURT[type];
  return equipement ? `${EQUIPEMENTS[equipement]} en panne` : 'Panne';
}
