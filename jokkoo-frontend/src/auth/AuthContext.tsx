import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { api, aUnToken, definirSurDeconnexion, definirSurTropDeRequetes, effacerToken } from '../api/client';
import type { Moi } from '../api/types';

interface Ctx {
  moi: Moi | null;
  chargement: boolean;
  connexion: (email: string, mdp: string) => Promise<void>;
  deconnexion: () => Promise<void>;
}
const AuthCtx = createContext<Ctx>(null!);
export const useAuth = () => useContext(AuthCtx);

/**
 * État de connexion RÉACTIF (useState) : le token vit dans localStorage, mais c'est `moi` qui pilote l'écran.
 * (Avant : un booléen de module lu au rendu + qc.clear() => l'écran ne changeait qu'au rechargement.)
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient();
  const [moi, setMoi] = useState<Moi | null>(null);
  const [chargement, setChargement] = useState<boolean>(aUnToken());

  // Sortie propre : token effacé, cache vidé (arrête aussi les rafraîchissements automatiques), utilisateur à null
  const sortir = useCallback(() => {
    effacerToken();
    qc.clear();
    setMoi(null);
    setChargement(false);
  }, [qc]);

  useEffect(() => {
    definirSurDeconnexion(sortir);   // appelé par le client sur une réponse 401
    definirSurTropDeRequetes(() => toast.error('Trop de requêtes, réessayez dans une minute', { id: 'trop' }));
  }, [sortir]);

  // Session existante (token en mémoire du navigateur) : relire le profil au démarrage
  useEffect(() => {
    if (!aUnToken()) { setChargement(false); return; }
    let actif = true;
    api.moi()
      .then((m) => { if (actif) setMoi(m); })
      .catch(() => { /* 401 : déjà géré par le client (sortir) ; réseau coupé : retour à la connexion */ })
      .finally(() => { if (actif) setChargement(false); });
    return () => { actif = false; };
  }, []);

  const connexion = async (email: string, mdp: string) => {
    await api.login(email, mdp);
    qc.clear();
    try {
      setMoi(await api.moi());
    } catch (e) {
      effacerToken();
      throw e;
    }
  };

  const deconnexion = async () => {
    try { await api.logout(); } catch { /* token déjà invalide ou réseau coupé : on sort quand même */ }
    sortir();
  };

  return <AuthCtx.Provider value={{ moi, chargement, connexion, deconnexion }}>{children}</AuthCtx.Provider>;
}
