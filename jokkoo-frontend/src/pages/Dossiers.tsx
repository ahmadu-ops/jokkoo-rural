import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { ArrowDown, ArrowUp, ChevronLeft, ChevronRight, Mic } from 'lucide-react';
import { api } from '../api/client';
import type { Canal, FiltresSignalements, Statut, TypeSignalement } from '../api/types';
import { CANAUX, EQUIPEMENTS, LU_PAR, MASQUE, STATUTS, TYPES, intitule } from '../i18n/libelles';
import { dateCourte, ilYa } from '../lib/dates';
import { Erreur, Etiquette, Pastille, Squelette, Vide } from '../components/ui';
import Fiche from './Fiche';

type Tri = NonNullable<FiltresSignalements['tri']>;
const PAR_PAGE = 25;

/** Champ village : liste déroulante avec recherche (datalist), renvoie le code NDG-xx */
function ChoixVillage({ valeur, surChoix }: { valeur: string; surChoix: (code: string) => void }) {
  const { data } = useQuery({ queryKey: ['villages'], queryFn: api.villages, staleTime: Infinity });
  const villages = data?.data ?? [];
  const nomActuel = villages.find((v) => v.code === valeur)?.nom ?? '';
  const [texte, setTexte] = useState(nomActuel);
  useEffect(() => setTexte(nomActuel), [nomActuel]);
  return (
    <>
      <input className="champ" list="liste-villages" placeholder="Tous les villages" aria-label="Village" value={texte}
        onChange={(e) => {
          setTexte(e.target.value);
          const v = villages.find((x) => x.nom.toLowerCase() === e.target.value.trim().toLowerCase());
          if (v) surChoix(v.code); else if (e.target.value === '') surChoix('');
        }} />
      <datalist id="liste-villages">{villages.map((v) => <option key={v.code} value={v.nom} />)}</datalist>
    </>
  );
}

export default function Dossiers() {
  const { code } = useParams();
  const nav = useNavigate();
  const [sp, setSp] = useSearchParams();
  const lire = (k: string) => sp.get(k) ?? '';
  const page = Number(lire('page')) || 1;
  const tri = (lire('tri') as Tri) || 'date_reception';
  const ordre = (lire('ordre') as 'asc' | 'desc') || 'desc';

  // Les filtres vivent dans l'URL (liens depuis la carte : ?village=NDG-06)
  const maj = (k: string, v: string) => {
    const n = new URLSearchParams(sp);
    if (v) n.set(k, v); else n.delete(k);
    if (k !== 'page') n.delete('page');
    setSp(n, { replace: true });
  };

  const [q, setQ] = useState(lire('q'));
  useEffect(() => { const t = setTimeout(() => q !== lire('q') && maj('q', q), 350); return () => clearTimeout(t); }, [q]); // eslint-disable-line react-hooks/exhaustive-deps

  const filtres: FiltresSignalements = {
    statut: (lire('statut') as Statut) || undefined, type: (lire('type') as TypeSignalement) || undefined, village: lire('village') || undefined,
    canal: (lire('canal') as Canal) || undefined, responsable: lire('responsable') || undefined, du: lire('du') || undefined, au: lire('au') || undefined,
    q: lire('q') || undefined, tri, ordre, page, par_page: PAR_PAGE,
  };
  const liste = useQuery({ queryKey: ['signalements', 'liste', filtres], queryFn: () => api.signalements(filtres), placeholderData: keepPreviousData, refetchInterval: 20_000 });
  const resp = useQuery({ queryKey: ['responsables'], queryFn: api.responsables, staleTime: Infinity });

  const trier = (t: Tri) => {
    const n = new URLSearchParams(sp);
    n.set('tri', t); n.set('ordre', tri === t && ordre === 'desc' ? 'asc' : 'desc'); n.delete('page');
    setSp(n, { replace: true });
  };
  const fermerFiche = () => nav({ pathname: '/dossiers', search: sp.toString() });
  const TH = ({ t, children }: { t: Tri; children: string }) => (
    <th className="px-3 py-2 text-left font-medium" aria-sort={tri === t ? (ordre === 'asc' ? 'ascending' : 'descending') : 'none'}>
      <button className="inline-flex items-center gap-1 hover:text-brand-700" onClick={() => trier(t)}>
        {children}{tri === t && (ordre === 'asc' ? <ArrowUp size={13} aria-hidden /> : <ArrowDown size={13} aria-hidden />)}
      </button>
    </th>
  );
  const nbFiltres = ['statut', 'type', 'village', 'canal', 'responsable', 'du', 'au', 'q'].filter((k) => lire(k)).length;
  const meta = liste.data?.meta;

  const select = (k: string, label: string, options: [string, string][]) => (
    <div>
      <label className="etiquette" htmlFor={`f-${k}`}>{label}</label>
      <select id={`f-${k}`} className="champ" value={lire(k)} onChange={(e) => maj(k, e.target.value)}>
        <option value="">Tous</option>
        {options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
      </select>
    </div>
  );

  return (
    <div className="space-y-4">
      <h1 className="text-2xl">Dossiers</h1>
      <section className="carte grid grid-cols-2 gap-3 p-4 md:grid-cols-4 xl:grid-cols-8" aria-label="Filtres">
        <div className="col-span-2">
          <label className="etiquette" htmlFor="f-q">Recherche</label>
          <input id="f-q" className="champ" placeholder="Code, village, équipement…" value={q} onChange={(e) => setQ(e.target.value)} />
        </div>
        {select('statut', 'Statut', Object.entries(STATUTS))}
        {select('type', 'Type', Object.entries(TYPES))}
        <div><label className="etiquette">Village</label><ChoixVillage valeur={lire('village')} surChoix={(c) => maj('village', c)} /></div>
        {select('canal', 'Canal', Object.entries(CANAUX))}
        {select('responsable', 'Responsable', (resp.data?.data ?? []).map((r) => [r.id_responsable, `${r.fonction}`]))}
        <div><label className="etiquette" htmlFor="f-du">Du</label><input id="f-du" type="date" className="champ" value={lire('du')} onChange={(e) => maj('du', e.target.value)} /></div>
        <div><label className="etiquette" htmlFor="f-au">Au</label><input id="f-au" type="date" className="champ" value={lire('au')} onChange={(e) => maj('au', e.target.value)} /></div>
        {nbFiltres > 0 && (
          <div className="col-span-2 flex items-end md:col-span-4 xl:col-span-8">
            <button className="btn-second" onClick={() => { setQ(''); setSp(new URLSearchParams(), { replace: true }); }}>Effacer les filtres ({nbFiltres})</button>
          </div>
        )}
      </section>

      <section className="carte overflow-x-auto" aria-label="Liste des dossiers">
        {liste.isPending ? (
          <div className="space-y-3 p-4">{Array.from({ length: 8 }, (_, i) => <Squelette key={i} className="h-9" />)}</div>
        ) : liste.isError ? <Erreur erreur={liste.error} surReessayer={() => liste.refetch()} />
        : liste.data.data.length === 0 ? <Vide titre="Aucun dossier ne correspond" texte="Modifiez ou effacez les filtres." />
        : (
          <table className="w-full text-sm">
            <thead className="border-b border-line bg-sable-50 text-xs uppercase tracking-wide text-ink-600">
              <tr>
                <th className="px-3 py-2 text-left font-medium">Code</th><TH t="type">Type</TH><TH t="code_village">Village</TH>
                <th className="px-3 py-2 text-left font-medium">Canal</th><TH t="statut">Statut</TH><TH t="date_reception">Reçu le</TH>
                <th className="px-3 py-2 text-left font-medium">Responsable</th><th className="px-3 py-2 text-left font-medium">Analyse</th>
              </tr>
            </thead>
            <tbody className={liste.isPlaceholderData ? 'opacity-60' : ''}>
              {liste.data.data.map((s) => (
                <tr key={s.code} className={`cursor-pointer border-b border-line last:border-0 hover:bg-brand-50 ${s.code === code ? 'bg-brand-50' : ''}`} onClick={() => nav({ pathname: `/dossiers/${s.code}`, search: sp.toString() })}>
                  <td className="px-3 py-2.5 font-semibold">
                    <Link to={{ pathname: `/dossiers/${s.code}`, search: sp.toString() }} onClick={(e) => e.stopPropagation()} className="text-brand-700 underline">{s.code}</Link>
                    {s.nb_signalements > 1 && <span className="ml-1.5 rounded-full bg-sable-200 px-1.5 text-xs" title={`${s.nb_signalements} signalements regroupés`}>×{s.nb_signalements}</span>}
                  </td>
                  <td className="px-3 py-2.5">
                    {s.detail_masque ? <span title={MASQUE}>{intitule(s.type, null)}</span> : (
                      <>{intitule(s.type, s.equipement)}{s.equipement && <span className="sr-only"> ({EQUIPEMENTS[s.equipement]})</span>}</>
                    )}
                  </td>
                  <td className="px-3 py-2.5">{s.village}</td>
                  <td className="px-3 py-2.5">{CANAUX[s.canal]}{s.message_vocal && <Mic size={14} className="ml-1.5 inline text-ink-600" aria-label="Message vocal" />}</td>
                  <td className="px-3 py-2.5"><Pastille statut={s.statut} /></td>
                  <td className="whitespace-nowrap px-3 py-2.5" title={dateCourte(s.date_reception)}>{ilYa(s.date_reception)}</td>
                  <td className="px-3 py-2.5 text-ink-600">{s.responsable_fonction ?? '—'}</td>
                  <td className="px-3 py-2.5">{s.lu_par !== 'menu' ? <Etiquette>{s.lu_par === 'IA' ? 'IA' : s.lu_par === 'AGENT' ? 'Agent' : 'Mots-clés'}</Etiquette> : <span className="text-xs text-ink-300">{LU_PAR.menu}</span>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
        {meta && meta.total > 0 && (
          <div className="flex items-center justify-between border-t border-line px-4 py-3 text-sm">
            <span className="text-ink-600">{meta.total} dossier{meta.total > 1 ? 's' : ''}</span>
            <div className="flex items-center gap-2">
              <button className="btn-second px-2" aria-label="Page précédente" disabled={page <= 1} onClick={() => maj('page', String(page - 1))}><ChevronLeft size={16} /></button>
              <span>Page {meta.page} / {meta.derniere_page}</span>
              <button className="btn-second px-2" aria-label="Page suivante" disabled={page >= meta.derniere_page} onClick={() => maj('page', String(page + 1))}><ChevronRight size={16} /></button>
            </div>
          </div>
        )}
      </section>

      {code && <Fiche code={code} fermer={fermerFiche} />}
    </div>
  );
}
