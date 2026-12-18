const TZ = 'Africa/Dakar';
const fmtDate = new Intl.DateTimeFormat('fr-FR', { timeZone: TZ, day: '2-digit', month: 'short', year: 'numeric' });
const fmtDateHeure = new Intl.DateTimeFormat('fr-FR', { timeZone: TZ, day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

export const dateCourte = (iso: string | null) => (iso ? fmtDate.format(new Date(iso)) : '—');
export const dateHeure = (iso: string | null) => (iso ? fmtDateHeure.format(new Date(iso)) : '—');

/** « il y a 3 min » pour les dates récentes, sinon date courte. */
export function ilYa(iso: string | null): string {
  if (!iso) return '—';
  const s = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
  if (s < 0 || s < 45) return 'à l’instant';
  if (s < 3600) return `il y a ${Math.max(1, Math.round(s / 60))} min`;
  if (s < 86400) return `il y a ${Math.round(s / 3600)} h`;
  if (s < 86400 * 7) return `il y a ${Math.round(s / 86400)} j`;
  return fmtDate.format(new Date(iso));
}

/** Mois courant au format YYYY-MM (fuseau Dakar = UTC). */
export const moisCourant = () => new Date().toISOString().slice(0, 7);
export function libelleMois(m: string): string {
  const [a, mo] = m.split('-').map(Number);
  return new Intl.DateTimeFormat('fr-FR', { timeZone: 'UTC', month: 'long', year: 'numeric' }).format(new Date(Date.UTC(a, mo - 1, 1)));
}
