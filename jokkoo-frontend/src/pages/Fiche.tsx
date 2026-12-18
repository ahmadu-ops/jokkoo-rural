// Fiche d'un dossier : panneau latéral (GET /signalements/{code}) + actions.
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CheckCircle2, Link2, Mic, X } from 'lucide-react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { api, ErreurApiClient } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import type { SignalementDetail } from '../api/types';
import { CANAUX, EQUIPEMENTS, LU_PAR, MASQUE, intitule } from '../i18n/libelles';
import { dateHeure, ilYa } from '../lib/dates';
import { Erreur, ErreurChamp, ErreurGenerale, Modal, Pastille, Squelette } from '../components/ui';

const Ligne = ({ l, children }: { l: string; children: ReactNode }) => (
  <div className="flex justify-between gap-4 py-1.5 text-sm"><dt className="text-ink-600">{l}</dt><dd className="text-right font-medium">{children}</dd></div>
);
const Bloc = ({ titre, children }: { titre: string; children: ReactNode }) => (
  <section className="rounded-lg border border-line p-4"><h3 className="mb-2 text-sm uppercase tracking-wide text-ink-600">{titre}</h3>{children}</section>
);

export default function Fiche({ code, fermer }: { code: string; fermer: () => void }) {
  const { moi } = useAuth();
  const qc = useQueryClient();
  const cle = ['signalements', 'detail', code];
  const confirmerRef = useRef(false);
  const q = useQuery({ queryKey: cle, queryFn: () => api.signalement(code), refetchInterval: 20_000 });

  useEffect(() => {
    const h = (e: KeyboardEvent) => e.key === 'Escape' && !confirmerRef.current && fermer();
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [fermer]);

  // Après chaque action : rafraîchir fiche, liste, carte et compteur « À vérifier »
  const apres = (d: SignalementDetail, message: string) => {
    qc.setQueryData(cle, d);
    void qc.invalidateQueries({ queryKey: ['signalements'] });
    void qc.invalidateQueries({ queryKey: ['carte'] });
    void qc.invalidateQueries({ queryKey: ['a-verifier'] });
    toast.success(message);
  };

  const d = q.data;
  const [confirmer, setConfirmer] = useState(false);
  confirmerRef.current = confirmer;
  const [commentaire, setCommentaire] = useState('');
  const regler = useMutation({
    mutationFn: () => api.marquerRegle(code, commentaire.trim() || undefined),
    onSuccess: (r) => { setConfirmer(false); setCommentaire(''); apres(r, `Dossier ${code} marqué comme réglé`); },
  });

  const [idResp, setIdResp] = useState('');
  const resp = useQuery({ queryKey: ['responsables'], queryFn: api.responsables, staleTime: Infinity, enabled: !!moi?.droits.affecter });
  const affecter = useMutation({ mutationFn: () => api.affecter(code, idResp), onSuccess: (r) => apres(r, 'Dossier réaffecté') });

  const [codeParent, setCodeParent] = useState('');
  const lier = useMutation({ mutationFn: () => api.lier(code, codeParent.trim().toUpperCase()), onSuccess: (r) => { setCodeParent(''); apres(r, 'Dossier rattaché') } });
  const delier = useMutation({ mutationFn: () => api.delier(code), onSuccess: (r) => apres(r, 'Dossier détaché') });

  return (
    <div className="fixed inset-0 z-[1500] flex justify-end bg-black/30" onMouseDown={(e) => e.target === e.currentTarget && fermer()}>
      <aside role="dialog" aria-label={`Dossier ${code}`} className="h-full w-full max-w-xl overflow-y-auto bg-sable-50 p-5 shadow-xl">
        <div className="mb-4 flex items-start justify-between gap-3">
          <div>
            <h2 className="text-xl">{code}{d && <span className="font-normal text-ink-600"> · {d.detail_masque ? intitule(d.type, null) : intitule(d.type, d.equipement)}</span>}</h2>
            {d && <div className="mt-2 flex items-center gap-2"><Pastille statut={d.statut} />{d.nb_signalements > 1 && <span className="text-sm text-ink-600">×{d.nb_signalements} signalements</span>}</div>}
          </div>
          <button className="rounded p-1.5 hover:bg-brand-100" aria-label="Fermer la fiche" onClick={fermer}><X size={20} /></button>
        </div>

        {q.isPending ? <div className="space-y-3"><Squelette className="h-28" /><Squelette className="h-40" /><Squelette className="h-40" /></div>
        : q.isError ? (
          q.error instanceof ErreurApiClient && (q.error.statut === 404 || q.error.statut === 403)
            ? <Erreur erreur={new ErreurApiClient(404, { message: 'Dossier introuvable (ou hors de votre périmètre).', code: 'INTROUVABLE' })} />
            : <Erreur erreur={q.error} surReessayer={() => q.refetch()} />
        ) : d && (
          <div className="space-y-4">
            {d.detail_masque && <div className="rounded-lg border border-sable-200 bg-[var(--st-rappele-bg)] px-4 py-3 text-sm text-[var(--st-rappele)]">{MASQUE}</div>}

            <Bloc titre="Résumé">
              <dl className="divide-y divide-line">
                <Ligne l="Village">{d.village}</Ligne>
                {d.detail_masque ? <Ligne l="Reçu le">{dateHeure(d.date_reception)}</Ligne> : (
                  <>
                    <Ligne l="Canal">{CANAUX[d.canal]}</Ligne>
                    {d.equipement && <Ligne l="Équipement">{EQUIPEMENTS[d.equipement]}</Ligne>}
                    <Ligne l="Reçu le">{dateHeure(d.date_reception)}</Ligne>
                    {d.date_rappel && <Ligne l="Rappelé le">{dateHeure(d.date_rappel)}</Ligne>}
                    {d.date_remontee && <Ligne l="Remonté le">{dateHeure(d.date_remontee)}</Ligne>}
                    {d.date_reglement && <Ligne l="Réglé le">{dateHeure(d.date_reglement)}</Ligne>}
                    <Ligne l="Responsable">{d.responsable_fonction ?? '—'}</Ligne>
                    <Ligne l="Analysé par">{LU_PAR[d.lu_par]}</Ligne>
                  </>
                )}
              </dl>
            </Bloc>

            {!d.detail_masque && !d.relais_verifie && (
              <div role="alert" className="flex gap-2 rounded-lg bg-[var(--st-rappele-bg)] px-4 py-3 text-sm text-[var(--st-rappele)]">
                <AlertTriangle size={18} className="shrink-0" aria-hidden /> Numéro inconnu : village déclaré par l’expéditeur.
              </div>
            )}

            {!d.detail_masque && (d.relais || d.texte || d.message_vocal) && (
              <Bloc titre="Relais et message">
                {d.relais && <p className="text-sm"><span className="font-medium">{d.relais.nom_relais}</span> · {d.relais.role === 'chef_de_village' ? 'Chef de village' : d.relais.role === 'relais_sante' ? 'Relais santé' : d.relais.role}{d.relais.telephone && <> · <a href={`tel:${d.relais.telephone}`} className="underline">{d.relais.telephone}</a></>}</p>}
                {d.texte && <blockquote className="mt-2 rounded-lg bg-sable-100 p-3 text-sm">{d.texte}</blockquote>}
                {d.message_vocal && (
                  <p className="mt-2 flex items-center gap-2 text-sm"><Mic size={16} aria-hidden /> Message vocal à écouter{d.message_vocal_ref && <span className="text-ink-600">({d.message_vocal_ref})</span>}</p>
                )}
              </Bloc>
            )}

            {!d.detail_masque && d.historique.length > 0 && (
              <Bloc titre="Historique">
                <ol className="relative ml-2 space-y-4 border-l-2 border-brand-100 pl-5">
                  {d.historique.map((h, i) => (
                    <li key={i} className="relative text-sm">
                      <span className="absolute -left-[27px] top-1 h-3 w-3 rounded-full border-2 border-white bg-brand-500" aria-hidden />
                      <div className="font-medium">{h.action}</div>
                      <div className="text-xs text-ink-600">{h.acteur} · {dateHeure(h.created_at)}</div>
                      {h.nouveau_statut && <div className="mt-1 flex items-center gap-1.5">{h.ancien_statut && <><Pastille statut={h.ancien_statut} /><span aria-hidden>→</span></>}<Pastille statut={h.nouveau_statut} /></div>}
                      {h.commentaire && <p className="mt-1 text-ink-600">« {h.commentaire} »</p>}
                    </li>
                  ))}
                </ol>
              </Bloc>
            )}

            {!d.detail_masque && d.messages.length > 0 && (
              <Bloc titre="Messages">
                <ul className="space-y-2">
                  {d.messages.map((m) => (
                    <li key={m.id} className={`flex ${m.sens === 'sortant' ? 'justify-end' : 'justify-start'}`}>
                      <div className={`max-w-[85%] rounded-xl px-3 py-2 text-sm ${m.sens === 'sortant' ? 'bg-brand-900 text-white' : 'bg-sable-100'}`}>
                        <div>{m.texte}</div>
                        <div className={`mt-1 text-[11px] ${m.sens === 'sortant' ? 'text-white/70' : 'text-ink-600'}`}>{m.sens === 'sortant' ? 'Envoyé' : 'Reçu'} · {ilYa(m.date)}</div>
                      </div>
                    </li>
                  ))}
                </ul>
              </Bloc>
            )}

            {!d.detail_masque && (
              <Bloc titre="Doublons">
                {d.liens.parent && (
                  <p className="text-sm">Rattaché au dossier <Link className="font-semibold text-brand-700 underline" to={`/dossiers/${d.liens.parent.code}`}>{d.liens.parent.code}</Link>
                    <span className="text-ink-600"> ({d.liens.parent.methode === 'ia' ? 'détecté par l’IA' : 'règle automatique'})</span></p>
                )}
                {d.liens.enfants.length > 0 && (
                  <p className="text-sm">Doublons rattachés : {d.liens.enfants.map((e, i) => <span key={e.code}>{i > 0 && ', '}<Link className="font-semibold text-brand-700 underline" to={`/dossiers/${e.code}`}>{e.code}</Link></span>)}</p>
                )}
                {!d.liens.parent && d.liens.enfants.length === 0 && <p className="text-sm text-ink-600">Aucun doublon rattaché.</p>}
                {moi?.droits.gerer_doublons && (
                  <div className="mt-3 border-t border-line pt-3">
                    {d.liens.parent ? (
                      <button className="btn-second" disabled={delier.isPending} onClick={() => delier.mutate()}>Détacher</button>
                    ) : (
                      <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); if (codeParent.trim()) lier.mutate(); }}>
                        <div className="flex-1">
                          <input className="champ" placeholder="Code du dossier parent (ex. P-0001)" aria-label="Code du dossier parent" value={codeParent} onChange={(e) => setCodeParent(e.target.value)} />
                          <ErreurChamp e={lier.error} champ="code_parent" /><ErreurGenerale e={lier.error} />
                        </div>
                        <button className="btn-second" disabled={lier.isPending || !codeParent.trim()}><Link2 size={15} aria-hidden /> Rattacher à…</button>
                      </form>
                    )}
                    <ErreurGenerale e={delier.error} />
                  </div>
                )}
              </Bloc>
            )}

            <Bloc titre="Actions">
              <div className="space-y-3">
                <button className="btn-primaire" disabled={d.statut === 'REGLE'} onClick={() => setConfirmer(true)}>
                  <CheckCircle2 size={16} aria-hidden /> {d.statut === 'REGLE' ? 'Déjà réglé' : 'Marquer comme réglé'}
                </button>
                {moi?.droits.affecter && (
                  <div>
                    <label className="etiquette" htmlFor="reaffecter">Réaffecter à…</label>
                    <div className="flex gap-2">
                      <select id="reaffecter" className="champ" value={idResp} onChange={(e) => setIdResp(e.target.value)}>
                        <option value="">Choisir un responsable</option>
                        {resp.data?.data.map((r) => <option key={r.id_responsable} value={r.id_responsable}>{r.fonction} ({r.structure})</option>)}
                      </select>
                      <button className="btn-second" disabled={!idResp || affecter.isPending} onClick={() => affecter.mutate()}>Réaffecter</button>
                    </div>
                    <ErreurChamp e={affecter.error} champ="id_responsable" /><ErreurGenerale e={affecter.error} />
                  </div>
                )}
              </div>
            </Bloc>
          </div>
        )}

        <Modal titre={`Marquer ${code} comme réglé`} ouvert={confirmer} fermer={() => setConfirmer(false)}>
          <form onSubmit={(e) => { e.preventDefault(); regler.mutate(); }} className="space-y-3">
            <p className="text-sm text-ink-600">Un dossier réglé ne peut pas être rouvert. Confirmer ?</p>
            <div>
              <label className="etiquette" htmlFor="commentaire">Commentaire (facultatif)</label>
              <textarea id="commentaire" className="champ" rows={3} value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
              <ErreurChamp e={regler.error} champ="commentaire" />
            </div>
            {regler.error instanceof ErreurApiClient && <p className="erreur-champ" role="alert">{regler.error.message}</p>}
            <div className="flex justify-end gap-2">
              <button type="button" className="btn-second" onClick={() => setConfirmer(false)}>Annuler</button>
              <button className="btn-primaire" disabled={regler.isPending}>{regler.isPending ? 'Enregistrement…' : 'Confirmer'}</button>
            </div>
          </form>
        </Modal>
      </aside>
    </div>
  );
}
