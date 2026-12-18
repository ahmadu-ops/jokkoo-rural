import { Link } from 'react-router-dom';

export function PageIntrouvable({ titre = 'Page introuvable', texte = 'Cette page n’existe pas ou vous n’y avez pas accès.' }: { titre?: string; texte?: string }) {
  return (
    <div className="py-24 text-center">
      <p className="text-5xl font-semibold text-brand-900">404</p>
      <h1 className="mt-2 text-xl">{titre}</h1>
      <p className="mt-1 text-ink-600">{texte}</p>
      <Link to="/" className="btn-primaire mt-5">Retour à la carte</Link>
    </div>
  );
}
export function PageInterdite() {
  return (
    <div className="py-24 text-center">
      <p className="text-5xl font-semibold text-brand-900">403</p>
      <h1 className="mt-2 text-xl">Accès non autorisé</h1>
      <p className="mt-1 text-ink-600">Votre rôle ne permet pas d’ouvrir cette page.</p>
      <Link to="/" className="btn-primaire mt-5">Retour à la carte</Link>
    </div>
  );
}
