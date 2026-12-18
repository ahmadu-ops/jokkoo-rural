import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Printer } from 'lucide-react';
import { api } from '../api/client';
import { EQUIPEMENTS, TYPES } from '../i18n/libelles';
import { libelleMois, moisCourant } from '../lib/dates';
import { Erreur, Squelette } from '../components/ui';

const Chiffre = ({ v, l }: { v?: number; l: string }) => (
  <div className="carte p-4">
    <div className="text-sm text-ink-600">{l}</div>
    <div className="mt-1 text-4xl font-semibold text-brand-900">{v ?? <Squelette className="mt-2 h-8 w-14" />}</div>
  </div>
);

export default function Bilan() {
  const [mois, setMois] = useState(moisCourant());
  const q = useQuery({ queryKey: ['stats', mois], queryFn: () => api.statsMensuel(mois), enabled: /^\d{4}-\d{2}$/.test(mois) });
  const s = q.data;
  const top10 = (s?.pannes_par_village ?? []).slice(0, 10);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl">Bilan mensuel</h1>
          <p className="text-ink-600 first-letter:uppercase">Commune de Ndiédieng · {/^\d{4}-\d{2}$/.test(mois) ? libelleMois(mois) : ''}</p>
        </div>
        <div className="no-print flex items-end gap-3">
          <div>
            <label className="etiquette" htmlFor="mois">Mois</label>
            <input id="mois" type="month" className="champ" value={mois} onChange={(e) => e.target.value && setMois(e.target.value)} />
          </div>
          <button className="btn-primaire" onClick={() => window.print()}><Printer size={16} aria-hidden /> Imprimer</button>
        </div>
      </div>

      {q.isError ? <Erreur erreur={q.error} surReessayer={() => q.refetch()} /> : (
        <>
          <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <Chiffre v={s?.total_signalements} l="Dossiers reçus" />
            <Chiffre v={s?.dossiers_regles} l="Dossiers réglés" />
            <Chiffre v={s?.pre_declarations_transmises.naissances} l="Naissances pré-déclarées" />
            <Chiffre v={s?.pre_declarations_transmises.deces} l="Décès pré-déclarés" />
          </div>

          <section className="carte p-4">
            <h2 className="mb-3 text-base">Pannes par village (10 premiers)</h2>
            {!s ? <Squelette className="h-64" /> : top10.length === 0 ? <p className="py-10 text-center text-sm text-ink-600">Aucune panne ce mois-ci.</p> : (
              <div className="h-72" role="img" aria-label="Histogramme des pannes par village">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={top10} margin={{ top: 8, right: 8, left: -16, bottom: 40 }}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#DDE3DE" vertical={false} />
                    <XAxis dataKey="village" interval={0} angle={-35} textAnchor="end" height={70} tick={{ fontSize: 12 }} />
                    <YAxis allowDecimals={false} tick={{ fontSize: 12 }} />
                    <Tooltip cursor={{ fill: '#F1F7F3' }} />
                    <Bar dataKey="pannes" name="Pannes" fill="#143B29" radius={[4, 4, 0, 0]} isAnimationActive={false} />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            )}
          </section>

          <section className="carte overflow-x-auto">
            <h2 className="p-4 pb-2 text-base">Délais moyens de traitement</h2>
            {!s ? <div className="p-4"><Squelette className="h-32" /></div> : (
              <table className="w-full text-sm">
                <thead className="border-y border-line bg-sable-50 text-xs uppercase tracking-wide text-ink-600">
                  <tr><th className="px-4 py-2 text-left font-medium">Type</th><th className="px-4 py-2 text-left font-medium">Équipement</th><th className="px-4 py-2 text-right font-medium">Reçus</th><th className="px-4 py-2 text-right font-medium">Réglés</th><th className="px-4 py-2 text-right font-medium">Délai moyen</th></tr>
                </thead>
                <tbody>
                  {s.delais_moyens.map((d, i) => (
                    <tr key={i} className="border-b border-line last:border-0">
                      <td className="px-4 py-2">{TYPES[d.type]}</td>
                      <td className="px-4 py-2">{d.equipement ? EQUIPEMENTS[d.equipement] : '—'}</td>
                      <td className="px-4 py-2 text-right">{d.recus}</td><td className="px-4 py-2 text-right">{d.regles}</td>
                      <td className="px-4 py-2 text-right font-medium">{d.delai_moyen_jours === null ? '—' : `${d.delai_moyen_jours.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} j`}</td>
                    </tr>
                  ))}
                  {s.delais_moyens.length === 0 && <tr><td colSpan={5} className="px-4 py-8 text-center text-ink-600">Aucune donnée pour ce mois.</td></tr>}
                </tbody>
              </table>
            )}
          </section>
        </>
      )}
    </div>
  );
}
