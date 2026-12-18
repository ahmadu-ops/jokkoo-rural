import { useEffect, useRef, type ReactNode } from 'react';
import { X } from 'lucide-react';
import type { Statut } from '../api/types';
import { STATUTS } from '../i18n/libelles';
import { ErreurApiClient } from '../api/client';

const STYLE_STATUT: Record<Statut, string> = {
  RECU: 'bg-[var(--st-recu-bg)] text-[var(--st-recu)]',
  RAPPELE: 'bg-[var(--st-rappele-bg)] text-[var(--st-rappele)]',
  REMONTE: 'bg-[var(--st-remonte-bg)] text-[var(--st-remonte)]',
  REGLE: 'bg-[var(--st-regle-bg)] text-[var(--st-regle)]',
};

/** Pastille de statut d'un dossier */
export const Pastille = ({ statut }: { statut: Statut }) => (
  <span className={`inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ${STYLE_STATUT[statut]}`}>{STATUTS[statut]}</span>
);

export const Etiquette = ({ children, titre }: { children: ReactNode; titre?: string }) => (
  <span title={titre} className="inline-block rounded bg-sable-100 px-1.5 py-0.5 text-[11px] font-medium text-ink-600 border border-sable-200">{children}</span>
);

export const Squelette = ({ className = 'h-4 w-full' }: { className?: string }) => <div className={`squelette ${className}`} aria-hidden />;

export const Vide = ({ titre, texte }: { titre: string; texte?: string }) => (
  <div className="py-12 text-center">
    <p className="font-medium">{titre}</p>
    {texte && <p className="mt-1 text-sm text-ink-600">{texte}</p>}
  </div>
);

export function Erreur({ erreur, surReessayer }: { erreur: unknown; surReessayer?: () => void }) {
  const msg = erreur instanceof ErreurApiClient ? erreur.message : 'Une erreur est survenue';
  return (
    <div role="alert" className="py-10 text-center">
      <p className="font-medium text-[var(--st-remonte)]">{msg}</p>
      {surReessayer && <button className="btn-second mt-3" onClick={surReessayer}>Réessayer</button>}
    </div>
  );
}

/** Message d'erreur sous un champ de formulaire (erreurs 422 par champ) */
export const ErreurChamp = ({ e, champ }: { e: unknown; champ: string }) => {
  const msgs = e instanceof ErreurApiClient ? e.champs[champ] : undefined;
  return msgs?.length ? <p className="erreur-champ" role="alert">{msgs.join(' ')}</p> : null;
};

/** Message général d'une erreur de mutation (hors erreurs de champ) */
export const ErreurGenerale = ({ e }: { e: unknown }) =>
  e instanceof ErreurApiClient && e.statut !== 0 && !(e.corps.code === 'VALIDATION' && Object.keys(e.champs).length) ? (
    <p className="erreur-champ" role="alert">{e.message}</p>
  ) : null;

/** Fenêtre modale simple : Échap pour fermer, focus au premier champ */
export function Modal({ titre, ouvert, fermer, children }: { titre: string; ouvert: boolean; fermer: () => void; children: ReactNode }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!ouvert) return;
    const h = (e: KeyboardEvent) => e.key === 'Escape' && fermer();
    window.addEventListener('keydown', h);
    ref.current?.querySelector<HTMLElement>('input,select,textarea,button')?.focus();
    return () => window.removeEventListener('keydown', h);
  }, [ouvert, fermer]);
  if (!ouvert) return null;
  return (
    <div className="fixed inset-0 z-[2000] flex items-center justify-center bg-black/40 p-4" onMouseDown={(e) => e.target === e.currentTarget && fermer()}>
      <div ref={ref} role="dialog" aria-modal="true" aria-label={titre} className="carte w-full max-w-lg p-5">
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-lg">{titre}</h2>
          <button className="rounded p-1 hover:bg-brand-50" aria-label="Fermer" onClick={fermer}><X size={18} /></button>
        </div>
        {children}
      </div>
    </div>
  );
}
