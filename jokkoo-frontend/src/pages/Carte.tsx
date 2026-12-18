import { useEffect, useRef } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { toast } from 'sonner';
import { api } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import CarteVillages from '../components/CarteVillages';
import { Erreur, Pastille, Squelette, Vide } from '../components/ui';
import { useNbAVerifier } from '../components/Layout';
import { intitule } from '../i18n/libelles';
import { ilYa } from '../lib/dates';
import type { SignalementResume } from '../api/types';

const INTERVALLE = 15_000; // rafraîchissement automatique : effet « en direct »

function Compteur({ valeur, libelle, couleur }: { valeur: number | undefined; libelle: string; couleur?: string }) {
  return (
    <div className="carte flex-1 p-4">
      <div className="flex items-center gap-2 text-sm text-ink-600">
        {couleur && <span className="inline-block h-3 w-3 rounded-full" style={{ background: couleur }} aria-hidden />}{libelle}
      </div>
      <div className="mt-1 text-4xl font-semibold text-brand-900">{valeur ?? <Squelette className="mt-2 h-8 w-12" />}</div>
    </div>
  );
}

/** Toast quand un nouveau code apparaît dans la liste (sans détail pour naissance/décès) */
function messageNouveau(s: SignalementResume): string {
  return s.type === 'PAN'
    ? `Nouveau signalement ${s.code} : ${intitule(s.type, s.equipement)} à ${s.village}`
    : `Nouvelle pré-déclaration à ${s.village}`;
}

export default function Carte() {
  const { moi } = useAuth();
  const nav = useNavigate();
  const villages = useQuery({ queryKey: ['carte', 'villages'], queryFn: api.carteVillages, refetchInterval: INTERVALLE });
  const commune = useQuery({ queryKey: ['carte', 'commune'], queryFn: api.carteCommune, staleTime: Infinity });
  const derniers = useQuery({ queryKey: ['signalements', 'derniers'], queryFn: () => api.signalements({ par_page: 8 }), refetchInterval: INTERVALLE });
  const { data: nbAVerifier } = useNbAVerifier();

  // Détection des nouveaux codes : le premier chargement sert de référence (pas de toast)
  const vus = useRef<Set<string> | null>(null);
  useEffect(() => {
    const liste = derniers.data?.data;
    if (!liste) return;
    if (vus.current === null) { vus.current = new Set(liste.map((s) => s.code)); return; }
    const nouveaux = liste.filter((s) => !vus.current!.has(s.code));
    nouveaux.slice().reverse().forEach((s) => {
      toast(messageNouveau(s), { action: { label: 'Ouvrir', onClick: () => nav(`/dossiers/${s.code}`) } });
    });
    nouveaux.forEach((s) => vus.current!.add(s.code));
  }, [derniers.data, nav]);

  const f = villages.data?.features;
  const nb = (c: string) => f?.filter((v) => v.properties.couleur === c).length;
  const ouverts = f?.reduce((n, v) => n + v.properties.dossiers_ouverts, 0);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-4">
        <Compteur valeur={nb('rouge')} libelle="Villages en rouge (pannes)" couleur="var(--map-rouge)" />
        <Compteur valeur={nb('orange')} libelle="Villages en orange (état civil)" couleur="var(--map-orange)" />
        <Compteur valeur={ouverts} libelle="Dossiers ouverts" />
        {moi?.droits.voir_a_verifier && (
          <Link to="/a-verifier" className="flex-1 no-underline"><Compteur valeur={nbAVerifier} libelle="À vérifier" /></Link>
        )}
      </div>

      <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div className="carte relative h-[calc(100vh-19rem)] min-h-[440px] overflow-hidden p-0">
          {villages.isError ? <Erreur erreur={villages.error} surReessayer={() => villages.refetch()} />
            : villages.data ? <CarteVillages villages={villages.data} commune={commune.data} />
            : <Squelette className="h-full w-full" />}
          <div className="absolute bottom-3 left-3 right-3 z-[1000] flex flex-wrap gap-x-4 gap-y-0.5 rounded-lg border border-line bg-white/95 px-3 py-1.5 text-xs shadow-soft" aria-label="Légende">
            {([['var(--map-rouge)', 'Panne en cours'], ['var(--map-orange)', 'Naissance/décès à traiter'], ['var(--map-vert)', 'Réglé depuis moins de 24 h'], ['var(--map-gris)', 'Rien à signaler']] as const).map(([c, l]) => (
              <div key={l} className="flex items-center gap-1.5"><span className="inline-block h-2.5 w-2.5 rounded-full" style={{ background: c }} aria-hidden />{l}</div>
            ))}
          </div>
        </div>

        <section className="carte p-4" aria-label="Derniers dossiers">
          <div className="mb-2 flex items-center justify-between">
            <h2 className="text-base">Derniers dossiers</h2>
            <Link to="/dossiers" className="text-sm text-brand-700 underline">Tout voir</Link>
          </div>
          {derniers.isPending ? <div className="space-y-3">{Array.from({ length: 6 }, (_, i) => <Squelette key={i} className="h-10" />)}</div>
            : derniers.isError ? <Erreur erreur={derniers.error} surReessayer={() => derniers.refetch()} />
            : derniers.data.data.length === 0 ? <Vide titre="Aucun dossier pour le moment" />
            : (
              <ul className="divide-y divide-line">
                {derniers.data.data.map((s) => (
                  <li key={s.code}>
                    <Link to={`/dossiers/${s.code}`} className="flex items-center justify-between gap-2 rounded py-2.5 hover:bg-brand-50">
                      <div className="min-w-0">
                        <div className="truncate text-sm"><span className="font-semibold">{s.code}</span> · {intitule(s.type, s.equipement)}</div>
                        <div className="truncate text-xs text-ink-600">{s.village} · {ilYa(s.date_reception)}</div>
                      </div>
                      <Pastille statut={s.statut} />
                    </Link>
                  </li>
                ))}
              </ul>
            )}
        </section>
      </div>
    </div>
  );
}
