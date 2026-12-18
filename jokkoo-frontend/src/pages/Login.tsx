import { useState, type FormEvent } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import { ErreurApiClient } from '../api/client';
import { ErreurChamp } from '../components/ui';

const COMPTES = [
  ['Admin', 'admin'], ['Secrétaire', 'secretaire'], ['Agent technique', 'technique'], ['Agent état civil', 'etatcivil'], ['Responsable forage', 'forage'],
] as const;
const MDP_DEMO = 'jokkoo-demo-2026';

export default function Login() {
  const { moi, connexion } = useAuth();
  const nav = useNavigate();
  const [email, setEmail] = useState('');
  const [mdp, setMdp] = useState('');
  const [erreur, setErreur] = useState<unknown>(null);
  const [occupe, setOccupe] = useState(false);
  if (moi) return <Navigate to="/" replace />;

  const envoyer = async (e: string, m: string) => {
    setOccupe(true); setErreur(null);
    try { await connexion(e, m); nav('/', { replace: true }); }
    catch (err) { setErreur(err); }
    finally { setOccupe(false); }
  };
  const soumettre = (ev: FormEvent) => { ev.preventDefault(); void envoyer(email, mdp); };
  const generale = erreur instanceof ErreurApiClient && !erreur.champs.email ? (erreur.reseau ? 'Serveur injoignable. Vérifiez l’adresse de l’API.' : erreur.message) : null;

  return (
    <div className="flex min-h-full items-center justify-center bg-sable-50 p-4">
      <div className="w-full max-w-md">
        <div className="mb-6 rounded-xl bg-brand-900 p-6 text-center text-white">
          <h1 className="text-2xl">Jokkoo Rural</h1>
          <p className="mt-1 text-sm text-white/75">Tableau de bord · Commune de Ndiédieng</p>
        </div>
        <form onSubmit={soumettre} className="carte space-y-4 p-6" noValidate>
          <div>
            <label className="etiquette" htmlFor="email">Adresse e-mail</label>
            <input id="email" type="email" autoComplete="username" className="champ" value={email} onChange={(e) => setEmail(e.target.value)} required />
            <ErreurChamp e={erreur} champ="email" />
          </div>
          <div>
            <label className="etiquette" htmlFor="mdp">Mot de passe</label>
            <input id="mdp" type="password" autoComplete="current-password" className="champ" value={mdp} onChange={(e) => setMdp(e.target.value)} required />
            <ErreurChamp e={erreur} champ="password" />
          </div>
          {generale && <p className="erreur-champ" role="alert">{generale}</p>}
          <button className="btn-primaire w-full" disabled={occupe}>{occupe ? 'Connexion…' : 'Se connecter'}</button>
        </form>
        {import.meta.env.DEV && (
          <div className="mt-4 rounded-xl border border-dashed border-line p-3">
            <p className="mb-2 text-xs text-ink-600">Mode développement : se connecter comme…</p>
            <div className="flex flex-wrap gap-2">
              {COMPTES.map(([nom, id]) => (
                <button key={id} type="button" className="btn-second px-3 py-1.5 text-xs" disabled={occupe} onClick={() => envoyer(`${id}@jokkoo.test`, MDP_DEMO)}>{nom}</button>
              ))}
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
