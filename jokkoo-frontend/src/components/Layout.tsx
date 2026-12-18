import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { BarChart3, ClipboardList, LogOut, Map as MapIcon, Settings, ShieldAlert, WifiOff } from 'lucide-react';
import { useAuth } from '../auth/AuthContext';
import { api } from '../api/client';
import { ROLES } from '../i18n/libelles';

/** Nombre de messages « à vérifier » : sert au badge et se rafraîchit toutes les 20 s */
export function useNbAVerifier() {
  const { moi } = useAuth();
  return useQuery({
    queryKey: ['a-verifier', 'compteur'],
    queryFn: async () => (await api.aVerifier(1)).meta.total,
    enabled: !!moi?.droits.voir_a_verifier,
    refetchInterval: 20_000,
  });
}

export default function Layout() {
  const { moi, deconnexion } = useAuth();
  const nav = useNavigate();
  const { data: nbAVerifier } = useNbAVerifier();
  // Détecte une panne réseau : /health est sans effet sur les droits, léger, relancé toutes les 15 s
  const sante = useQuery({ queryKey: ['health'], queryFn: api.health, refetchInterval: 15_000, retry: false });
  if (!moi) return null;
  const d = moi.droits;

  const lien = ({ isActive }: { isActive: boolean }) =>
    `flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium border-l-4 ${isActive ? 'bg-white/10 text-white border-ocre-500' : 'text-white/80 border-transparent hover:bg-white/5'}`;

  return (
    <div className="flex h-full flex-col">
      <header className="no-print flex items-center justify-between bg-brand-900 px-5 py-3 text-white">
        <div>
          <div className="text-lg font-semibold leading-tight">Jokkoo Rural</div>
          <div className="text-xs text-white/75">Commune de Ndiédieng</div>
        </div>
        <div className="flex items-center gap-4">
          <div className="text-right text-sm leading-tight">
            <div className="font-medium">{moi.nom}</div>
            <div className="text-xs text-white/75">{ROLES[moi.role] ?? moi.role}</div>
          </div>
          <button className="btn bg-white/10 text-white hover:bg-white/20" onClick={async () => { await deconnexion(); nav('/connexion'); }}>
            <LogOut size={16} aria-hidden /> Déconnexion
          </button>
        </div>
      </header>
      {sante.isError && (
        <div role="status" className="no-print flex items-center justify-center gap-2 bg-[var(--st-rappele-bg)] px-4 py-1.5 text-sm text-[var(--st-rappele)]">
          <WifiOff size={15} aria-hidden /> Connexion au serveur perdue, nouvelle tentative…
        </div>
      )}
      <div className="flex min-h-0 flex-1">
        <nav aria-label="Navigation principale" className="no-print flex w-56 shrink-0 flex-col gap-1 bg-brand-800 p-3">
          <NavLink to="/" end className={lien}><MapIcon size={18} aria-hidden /> Carte</NavLink>
          <NavLink to="/dossiers" className={lien}><ClipboardList size={18} aria-hidden /> Dossiers</NavLink>
          {d.voir_a_verifier && (
            <NavLink to="/a-verifier" className={lien}>
              <ShieldAlert size={18} aria-hidden /> À vérifier
              {!!nbAVerifier && <span className="ml-auto rounded-full bg-ocre-500 px-2 text-xs font-semibold text-white" aria-label={`${nbAVerifier} à vérifier`}>{nbAVerifier}</span>}
            </NavLink>
          )}
          <NavLink to="/bilan" className={lien}><BarChart3 size={18} aria-hidden /> Bilan mensuel</NavLink>
          {d.gerer_referentiels && <NavLink to="/administration" className={lien}><Settings size={18} aria-hidden /> Administration</NavLink>}
        </nav>
        <main className="min-w-0 flex-1 overflow-y-auto p-6"><Outlet /></main>
      </div>
    </div>
  );
}
