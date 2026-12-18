import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { api } from '../api/client';
import type { AVerifierItem, Equipement, TypeSignalement } from '../api/types';
import { EQUIPEMENTS, INTENTIONS, RAISONS, TYPES } from '../i18n/libelles';
import { dateHeure } from '../lib/dates';
import { Erreur, ErreurChamp, ErreurGenerale, Modal, Squelette, Vide } from '../components/ui';

/** Après valider/rejeter : la liste, le badge, la carte et les dossiers changent */
function useRafraichir() {
  const qc = useQueryClient();
  return () => ['a-verifier', 'signalements', 'carte'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));
}

function Valider({ item, fermer }: { item: AVerifierItem; fermer: () => void }) {
  const rafraichir = useRafraichir();
  const { data: villages } = useQuery({ queryKey: ['villages'], queryFn: api.villages, staleTime: Infinity, enabled: item.code_village === null });
  // Pré-remplissage à partir de l'analyse, modifiable
  const intention = item.analyse?.intention;
  const [type, setType] = useState<TypeSignalement | ''>(intention === 'PANNE' ? 'PAN' : intention === 'NAISSANCE' ? 'NAI' : intention === 'DECES' ? 'DEC' : '');
  const [equipement, setEquipement] = useState<Equipement | ''>(item.analyse?.equipement ?? '');
  const [village, setVillage] = useState('');
  const [commentaire, setCommentaire] = useState('');
  const m = useMutation({
    mutationFn: () => api.valider(item.id, {
      type: type as TypeSignalement,
      ...(type === 'PAN' && equipement ? { equipement } : {}),
      ...(item.code_village === null && village ? { code_village: village } : {}),
      ...(commentaire.trim() ? { commentaire: commentaire.trim() } : {}),
    }),
    onSuccess: (d) => {
      rafraichir(); fermer();
      toast.success(<span>Dossier {d.code} créé · <Link to={`/dossiers/${d.code}`} className="underline">Ouvrir</Link></span>);
    },
  });
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); m.mutate(); }}>
      <div>
        <label className="etiquette" htmlFor="v-type">Type</label>
        <select id="v-type" className="champ" value={type} onChange={(e) => setType(e.target.value as TypeSignalement)} required>
          <option value="">Choisir…</option>
          {Object.entries(TYPES).map(([c, l]) => <option key={c} value={c}>{l}</option>)}
        </select>
        <ErreurChamp e={m.error} champ="type" />
      </div>
      {type === 'PAN' && (
        <div>
          <label className="etiquette" htmlFor="v-eq">Équipement</label>
          <select id="v-eq" className="champ" value={equipement} onChange={(e) => setEquipement(e.target.value as Equipement)} required>
            <option value="">Choisir…</option>
            {Object.entries(EQUIPEMENTS).map(([c, l]) => <option key={c} value={c}>{l}</option>)}
          </select>
          <ErreurChamp e={m.error} champ="equipement" />
        </div>
      )}
      {item.code_village === null && (
        <div>
          <label className="etiquette" htmlFor="v-village">Village</label>
          <select id="v-village" className="champ" value={village} onChange={(e) => setVillage(e.target.value)} required>
            <option value="">Choisir…</option>
            {villages?.data.map((v) => <option key={v.code} value={v.code}>{v.nom}</option>)}
          </select>
          <ErreurChamp e={m.error} champ="code_village" />
        </div>
      )}
      <div>
        <label className="etiquette" htmlFor="v-com">Commentaire (facultatif)</label>
        <textarea id="v-com" className="champ" rows={2} value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
      </div>
      <ErreurGenerale e={m.error} />
      <div className="flex justify-end gap-2">
        <button type="button" className="btn-second" onClick={fermer}>Annuler</button>
        <button className="btn-primaire" disabled={m.isPending || !type}>{m.isPending ? 'Création…' : 'Valider et créer le dossier'}</button>
      </div>
    </form>
  );
}

function Rejeter({ item, fermer }: { item: AVerifierItem; fermer: () => void }) {
  const rafraichir = useRafraichir();
  const [commentaire, setCommentaire] = useState('');
  const m = useMutation({ mutationFn: () => api.rejeter(item.id, commentaire.trim() || undefined), onSuccess: () => { rafraichir(); fermer(); toast.success('Message rejeté'); } });
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); m.mutate(); }}>
      <p className="text-sm text-ink-600">Aucun dossier ne sera créé pour ce message.</p>
      <div>
        <label className="etiquette" htmlFor="r-com">Commentaire (facultatif)</label>
        <textarea id="r-com" className="champ" rows={2} value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
        <ErreurChamp e={m.error} champ="commentaire" />
      </div>
      <ErreurGenerale e={m.error} />
      <div className="flex justify-end gap-2">
        <button type="button" className="btn-second" onClick={fermer}>Annuler</button>
        <button className="btn-danger" disabled={m.isPending}>Rejeter</button>
      </div>
    </form>
  );
}

export default function AVerifier() {
  const [page, setPage] = useState(1);
  const q = useQuery({ queryKey: ['a-verifier', 'liste', page], queryFn: () => api.aVerifier(page), refetchInterval: 20_000 });
  const [action, setAction] = useState<{ item: AVerifierItem; mode: 'valider' | 'rejeter' } | null>(null);

  return (
    <div className="space-y-4">
      <h1 className="text-2xl">À vérifier</h1>
      <p className="text-sm text-ink-600">Messages que le système n’a pas osé classer seul. Aucun dossier n’est créé tant qu’un agent n’a pas validé.</p>
      {q.isPending ? <div className="space-y-3"><Squelette className="h-40" /><Squelette className="h-40" /></div>
        : q.isError ? <Erreur erreur={q.error} surReessayer={() => q.refetch()} />
        : q.data.data.length === 0 ? <div className="carte"><Vide titre="Rien à vérifier" texte="Tous les messages ont été traités." /></div>
        : (
          <div className="grid gap-4 xl:grid-cols-2">
            {q.data.data.map((it) => {
              const a = it.analyse;
              return (
                <article key={it.id} className="carte space-y-3 p-4">
                  <div className="flex items-start justify-between gap-3">
                    <div>
                      <div className="font-semibold">{it.village ?? 'Village inconnu'}</div>
                      <div className="text-xs text-ink-600">{it.telephone} · {dateHeure(it.date)}</div>
                    </div>
                    <span className="rounded-full bg-[var(--st-rappele-bg)] px-2.5 py-0.5 text-xs font-medium text-[var(--st-rappele)]">{RAISONS[it.raison]}</span>
                  </div>
                  <blockquote className="rounded-lg bg-sable-100 p-3 text-sm">{it.texte}</blockquote>
                  {a ? (
                    <div className="space-y-1.5 text-sm">
                      <div className="flex items-center gap-2">
                        <span className="text-ink-600">Analyse :</span> <span className="font-medium">{INTENTIONS[a.intention]}{a.equipement && ` · ${EQUIPEMENTS[a.equipement]}`}</span>
                      </div>
                      <div className="flex items-center gap-2" title={`Confiance ${Math.round(a.confiance * 100)} %`}>
                        <span className="text-ink-600">Confiance :</span>
                        <div className="h-2 w-28 overflow-hidden rounded-full bg-sable-200" role="progressbar" aria-valuenow={Math.round(a.confiance * 100)} aria-valuemin={0} aria-valuemax={100} aria-label="Confiance de l’analyse">
                          <div className="h-full bg-brand-500" style={{ width: `${Math.round(a.confiance * 100)}%` }} />
                        </div>
                        <span className="text-xs">{Math.round(a.confiance * 100)} %</span>
                      </div>
                      {a.resume_fr && <p className="text-ink-600">{a.resume_fr}</p>}
                      {a.village_cite && <p className="text-ink-600">Village cité : <span className="font-medium text-ink-900">{a.village_cite}</span></p>}
                    </div>
                  ) : <p className="text-sm text-ink-600">Aucune analyse disponible.</p>}
                  <div className="flex gap-2 pt-1">
                    <button className="btn-primaire" onClick={() => setAction({ item: it, mode: 'valider' })}>Valider</button>
                    <button className="btn-second" onClick={() => setAction({ item: it, mode: 'rejeter' })}>Rejeter</button>
                  </div>
                </article>
              );
            })}
          </div>
        )}
      {q.data && q.data.meta.derniere_page > 1 && (
        <div className="flex items-center justify-center gap-3 text-sm">
          <button className="btn-second" disabled={page <= 1} onClick={() => setPage(page - 1)}>Précédent</button>
          Page {q.data.meta.page} / {q.data.meta.derniere_page}
          <button className="btn-second" disabled={page >= q.data.meta.derniere_page} onClick={() => setPage(page + 1)}>Suivant</button>
        </div>
      )}
      <Modal titre={action?.mode === 'valider' ? 'Valider le message' : 'Rejeter le message'} ouvert={!!action} fermer={() => setAction(null)}>
        {action && (action.mode === 'valider' ? <Valider item={action.item} fermer={() => setAction(null)} /> : <Rejeter item={action.item} fermer={() => setAction(null)} />)}
      </Modal>
    </div>
  );
}
