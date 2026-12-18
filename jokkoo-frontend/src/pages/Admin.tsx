// Administration (admin seulement) : relais et responsables.
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { api, ErreurApiClient } from '../api/client';
import type { Relais, RelaisEntree, Responsable, ResponsableEntree } from '../api/types';
import { Erreur, ErreurChamp, ErreurGenerale, Modal, Squelette, Vide } from '../components/ui';

type EditRelais = Partial<Relais> & { nouveau?: boolean };

function FormRelais({ init, fermer }: { init: EditRelais; fermer: () => void }) {
  const qc = useQueryClient();
  const villages = useQuery({ queryKey: ['villages'], queryFn: api.villages, staleTime: Infinity });
  const [f, setF] = useState<RelaisEntree>({
    nom_relais: init.nom_relais ?? '', role: init.role ?? 'chef_de_village', code_village: init.code_village ?? '',
    telephone: init.telephone ?? '', priorite: init.priorite ?? undefined, actif: init.actif ?? true,
  });
  const m = useMutation({
    mutationFn: () => (init.nouveau ? api.creerRelais(f) : api.modifierRelais(init.id_relais!, f)),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['relais'] }); toast.success(init.nouveau ? 'Relais créé' : 'Relais modifié'); fermer(); },
  });
  const set = <K extends keyof RelaisEntree>(k: K, v: RelaisEntree[K]) => setF({ ...f, [k]: v });
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); m.mutate(); }}>
      <div><label className="etiquette" htmlFor="r-nom">Nom</label><input id="r-nom" className="champ" value={f.nom_relais} onChange={(e) => set('nom_relais', e.target.value)} required /><ErreurChamp e={m.error} champ="nom_relais" /></div>
      <div className="grid grid-cols-2 gap-3">
        <div><label className="etiquette" htmlFor="r-role">Rôle</label>
          <select id="r-role" className="champ" value={f.role} onChange={(e) => set('role', e.target.value as RelaisEntree['role'])}>
            <option value="chef_de_village">Chef de village</option><option value="relais_sante">Relais santé</option>
          </select><ErreurChamp e={m.error} champ="role" /></div>
        <div><label className="etiquette" htmlFor="r-village">Village</label>
          <select id="r-village" className="champ" value={f.code_village} onChange={(e) => set('code_village', e.target.value)} required>
            <option value="">Choisir…</option>{villages.data?.data.map((v) => <option key={v.code} value={v.code}>{v.nom}</option>)}
          </select><ErreurChamp e={m.error} champ="code_village" /></div>
      </div>
      <div className="grid grid-cols-2 gap-3">
        <div><label className="etiquette" htmlFor="r-tel">Téléphone</label><input id="r-tel" className="champ" inputMode="tel" value={f.telephone} onChange={(e) => set('telephone', e.target.value)} required /><ErreurChamp e={m.error} champ="telephone" /></div>
        <div><label className="etiquette" htmlFor="r-prio">Priorité</label><input id="r-prio" type="number" min={1} className="champ" value={f.priorite ?? ''} onChange={(e) => set('priorite', e.target.value ? Number(e.target.value) : undefined)} /><ErreurChamp e={m.error} champ="priorite" /></div>
      </div>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.actif ?? true} onChange={(e) => set('actif', e.target.checked)} /> Relais actif</label>
      <ErreurGenerale e={m.error} />
      <div className="flex justify-end gap-2"><button type="button" className="btn-second" onClick={fermer}>Annuler</button><button className="btn-primaire" disabled={m.isPending}>Enregistrer</button></div>
    </form>
  );
}

function OngletRelais() {
  const qc = useQueryClient();
  const villages = useQuery({ queryKey: ['villages'], queryFn: api.villages, staleTime: Infinity });
  const [village, setVillage] = useState('');
  const q = useQuery({ queryKey: ['relais', village], queryFn: () => api.relais(village || undefined) });
  const [edit, setEdit] = useState<EditRelais | null>(null);
  const [aSupprimer, setASupprimer] = useState<Relais | null>(null);
  const nomVillage = (c: string) => villages.data?.data.find((v) => v.code === c)?.nom ?? c;
  const maj = () => qc.invalidateQueries({ queryKey: ['relais'] });

  const basculer = useMutation({ mutationFn: (r: Relais) => api.modifierRelais(r.id_relais, { actif: !r.actif }), onSuccess: () => { void maj(); toast.success('Relais mis à jour'); } });
  const supprimer = useMutation({
    mutationFn: (r: Relais) => api.supprimerRelais(r.id_relais),
    onSuccess: () => { void maj(); setASupprimer(null); toast.success('Relais supprimé'); },
  });
  // Suppression refusée (relais déjà utilisé) → on propose de le désactiver
  const refuse = supprimer.error instanceof ErreurApiClient && supprimer.error.statut === 422;

  return (
    <div className="space-y-3">
      <div className="flex items-end justify-between gap-3">
        <div className="w-64"><label className="etiquette" htmlFor="a-village">Village</label>
          <select id="a-village" className="champ" value={village} onChange={(e) => setVillage(e.target.value)}>
            <option value="">Tous les villages</option>{villages.data?.data.map((v) => <option key={v.code} value={v.code}>{v.nom}</option>)}
          </select></div>
        <button className="btn-primaire" onClick={() => setEdit({ nouveau: true, code_village: village })}>Nouveau relais</button>
      </div>
      <div className="carte overflow-x-auto">
        {q.isPending ? <div className="space-y-2 p-4">{Array.from({ length: 6 }, (_, i) => <Squelette key={i} className="h-9" />)}</div>
          : q.isError ? <Erreur erreur={q.error} surReessayer={() => q.refetch()} />
          : q.data.data.length === 0 ? <Vide titre="Aucun relais" /> : (
            <table className="w-full text-sm">
              <thead className="border-b border-line bg-sable-50 text-xs uppercase tracking-wide text-ink-600"><tr>
                {['Code', 'Nom', 'Rôle', 'Village', 'Téléphone', 'Statut', ''].map((h) => <th key={h} className="px-3 py-2 text-left font-medium">{h}</th>)}</tr></thead>
              <tbody>
                {q.data.data.map((r) => (
                  <tr key={r.id_relais} className="border-b border-line last:border-0">
                    <td className="px-3 py-2 font-medium">{r.id_relais}</td><td className="px-3 py-2">{r.nom_relais}</td>
                    <td className="px-3 py-2">{r.role === 'chef_de_village' ? 'Chef de village' : 'Relais santé'}</td><td className="px-3 py-2">{nomVillage(r.code_village)}</td>
                    <td className="px-3 py-2">{r.telephone ?? '—'}</td>
                    <td className="px-3 py-2"><span className={`rounded-full px-2 py-0.5 text-xs font-medium ${r.actif ? 'bg-[var(--st-regle-bg)] text-[var(--st-regle)]' : 'bg-sable-100 text-ink-600'}`}>{r.actif ? 'Actif' : 'Inactif'}</span></td>
                    <td className="space-x-1 whitespace-nowrap px-3 py-2 text-right">
                      <button className="btn-second px-2.5 py-1 text-xs" onClick={() => setEdit(r)}>Modifier</button>
                      <button className="btn-second px-2.5 py-1 text-xs" disabled={basculer.isPending} onClick={() => basculer.mutate(r)}>{r.actif ? 'Désactiver' : 'Activer'}</button>
                      <button className="btn-danger px-2.5 py-1 text-xs" onClick={() => { supprimer.reset(); setASupprimer(r); }}>Supprimer</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
      </div>
      <Modal titre={edit?.nouveau ? 'Nouveau relais' : 'Modifier le relais'} ouvert={!!edit} fermer={() => setEdit(null)}>{edit && <FormRelais init={edit} fermer={() => setEdit(null)} />}</Modal>
      <Modal titre="Supprimer le relais" ouvert={!!aSupprimer} fermer={() => setASupprimer(null)}>
        {aSupprimer && (
          <div className="space-y-3 text-sm">
            <p>Supprimer <strong>{aSupprimer.nom_relais}</strong> ({aSupprimer.id_relais}) ?</p>
            {refuse && (
              <div role="alert" className="rounded-lg bg-[var(--st-rappele-bg)] p-3 text-[var(--st-rappele)]">
                {(supprimer.error as ErreurApiClient).message} Vous pouvez le désactiver à la place.
              </div>
            )}
            <div className="flex justify-end gap-2">
              <button className="btn-second" onClick={() => setASupprimer(null)}>Annuler</button>
              {refuse
                ? <button className="btn-primaire" onClick={() => { basculer.mutate({ ...aSupprimer, actif: true }); setASupprimer(null); }}>Désactiver ce relais</button>
                : <button className="btn-danger" disabled={supprimer.isPending} onClick={() => supprimer.mutate(aSupprimer)}>Supprimer</button>}
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

function FormResp({ init, fermer }: { init: Partial<Responsable> & { nouveau?: boolean }; fermer: () => void }) {
  const qc = useQueryClient();
  const [f, setF] = useState<ResponsableEntree>({ recoit: init.recoit ?? '', fonction: init.fonction ?? '', structure: init.structure ?? '', nom: init.nom ?? '', telephone: init.telephone ?? '' });
  const m = useMutation({
    mutationFn: () => (init.nouveau ? api.creerResponsable(f) : api.modifierResponsable(init.id_responsable!, f)),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['responsables'] }); toast.success('Responsable enregistré'); fermer(); },
  });
  const champ = (k: keyof ResponsableEntree, l: string, req = true) => (
    <div><label className="etiquette" htmlFor={`rp-${k}`}>{l}</label>
      <input id={`rp-${k}`} className="champ" value={f[k]} required={req} disabled={!init.nouveau && (k === 'recoit')} onChange={(e) => setF({ ...f, [k]: e.target.value })} /><ErreurChamp e={m.error} champ={k} /></div>
  );
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); m.mutate(); }}>
      {champ('nom', 'Nom')}{champ('telephone', 'Téléphone')}{champ('fonction', 'Fonction')}{champ('structure', 'Structure')}{champ('recoit', 'Reçoit (ex. forage)')}
      <ErreurGenerale e={m.error} />
      <div className="flex justify-end gap-2"><button type="button" className="btn-second" onClick={fermer}>Annuler</button><button className="btn-primaire" disabled={m.isPending}>Enregistrer</button></div>
    </form>
  );
}

function OngletResponsables() {
  const q = useQuery({ queryKey: ['responsables'], queryFn: api.responsables });
  const [edit, setEdit] = useState<(Partial<Responsable> & { nouveau?: boolean }) | null>(null);
  return (
    <div className="space-y-3">
      <div className="flex justify-end"><button className="btn-primaire" onClick={() => setEdit({ nouveau: true })}>Nouveau responsable</button></div>
      <div className="carte overflow-x-auto">
        {q.isPending ? <div className="space-y-2 p-4">{Array.from({ length: 5 }, (_, i) => <Squelette key={i} className="h-9" />)}</div>
          : q.isError ? <Erreur erreur={q.error} surReessayer={() => q.refetch()} /> : (
            <table className="w-full text-sm">
              <thead className="border-b border-line bg-sable-50 text-xs uppercase tracking-wide text-ink-600"><tr>
                {['Code', 'Nom', 'Fonction', 'Structure', 'Reçoit', 'Téléphone', ''].map((h) => <th key={h} className="px-3 py-2 text-left font-medium">{h}</th>)}</tr></thead>
              <tbody>
                {q.data.data.map((r) => (
                  <tr key={r.id_responsable} className="border-b border-line last:border-0">
                    <td className="px-3 py-2 font-medium">{r.id_responsable}</td><td className="px-3 py-2">{r.nom}</td><td className="px-3 py-2">{r.fonction}</td>
                    <td className="px-3 py-2">{r.structure}</td><td className="px-3 py-2">{r.recoit}</td><td className="px-3 py-2">{r.telephone}</td>
                    <td className="px-3 py-2 text-right"><button className="btn-second px-2.5 py-1 text-xs" onClick={() => setEdit(r)}>Modifier</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
      </div>
      <Modal titre={edit?.nouveau ? 'Nouveau responsable' : 'Modifier le responsable'} ouvert={!!edit} fermer={() => setEdit(null)}>{edit && <FormResp init={edit} fermer={() => setEdit(null)} />}</Modal>
    </div>
  );
}

export default function Admin() {
  const [onglet, setOnglet] = useState<'relais' | 'responsables'>('relais');
  return (
    <div className="space-y-4">
      <h1 className="text-2xl">Administration</h1>
      <div role="tablist" className="flex gap-1 border-b border-line">
        {([['relais', 'Relais'], ['responsables', 'Responsables']] as const).map(([k, l]) => (
          <button key={k} role="tab" aria-selected={onglet === k} onClick={() => setOnglet(k)}
            className={`-mb-px border-b-2 px-4 py-2 text-sm font-medium ${onglet === k ? 'border-ocre-500 text-brand-900' : 'border-transparent text-ink-600 hover:text-ink-900'}`}>{l}</button>
        ))}
      </div>
      {onglet === 'relais' ? <OngletRelais /> : <OngletResponsables />}
    </div>
  );
}
