import { createContext, useCallback, useContext, useEffect, type ReactNode } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { api, aUnToken, definirSurDeconnexion, definirSurTropDeRequetes, effacerToken, ErreurApiClient } from '../api/client';
import type { Moi } from '../api/types';

interface Ctx {
  moi: Moi | null;
  chargement: boolean;
  connexion: (email: string, mdp: string) => Promise<void>;
  deconnexion: () => Promise<void>;
}
const AuthCtx = createContext<Ctx>(null!);
export const useAuth = () => useContext(AuthCtx);

export function AuthProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient();
  const q = useQuery({
    queryKey: ['moi'],
    queryFn: api.moi,
    enabled: aUnToken(),
    retry: (n, e) => !(e instanceof ErreurApiClient && e.statut === 401) && n < 2,
    staleTime: 5 * 60_000,
  });

  const sortir = useCallback(() => { qc.clear(); qc.setQueryData(['moi'], null); }, [qc]);
  useEffect(() => {
    definirSurDeconnexion(sortir);
    definirSurTropDeRequetes(() => toast.error('Trop de requêtes, réessayez dans une minute', { id: 'trop' }));
  }, [sortir]);

  const connexion = async (email: string, mdp: string) => {
    await api.login(email, mdp);
    qc.clear();
    await qc.fetchQuery({ queryKey: ['moi'], queryFn: api.moi, staleTime: 0 });
  };
  const deconnexion = async () => { try { await api.logout(); } catch { effacerToken(); } sortir(); };

  const moi = aUnToken() ? (q.data ?? null) : null;
  return <AuthCtx.Provider value={{ moi, chargement: aUnToken() && q.isPending, connexion, deconnexion }}>{children}</AuthCtx.Provider>;
}
