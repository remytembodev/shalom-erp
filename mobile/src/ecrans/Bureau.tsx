// Fonctions du web reprises sur mobile : notifications, pipeline, opportunité, modification d'une fiche, factures
import React, { useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';
import { api, aujourdhui, fmt, jour, lireNombre } from '../api';
import { useDonnees } from '../hooks';
import { Aller, Ecran } from '../nav';
import { effacerNotificationsAffichees } from '../notifications';
import { Badge, BarreRecherche, Onglets, Bouton, C, Carte, Champ, Chargement, Choix, Icone, Message, NomIcone, Note, P, T, Titre, s } from '../ui';
import { Liste } from '../cadre';
import { FactureResume , FactureDetail, Notification, OpportuniteDetail, Pipeline as PipelineApi, ProspectDetail, CompteTresorerie } from '../types';

const ICONE_GROUPE: Record<string, NomIcone> = { 'Pour vous': 'bell', 'À valider': 'credit-card', Retards: 'alert-triangle', Relances: 'clock', Courrier: 'mail', Stock: 'package' };

/** Onglets en pastilles (vues d'une liste). */
function Vues({ vues, valeur, onChange }: { vues: { cle: string; libelle: string }[]; valeur: string; onChange: (v: string) => void }) {
  return <Onglets options={vues.map((v) => ({ valeur: v.cle, texte: v.libelle }))} valeur={valeur} onChange={onChange} />;
}

// --- Notifications ---

/** Notifications : ce qui vous est confié (« Pour vous »), retards, validations, relances, courriers à traiter. */
export function Notifications({ aller, ouvrirDemandes, onVues }: { aller: Aller; ouvrirDemandes: () => void; onVues: () => void }) {
  const { donnees, erreur, charge, recharger } = useDonnees<Notification[]>(() => api.get('/notifications'), []);
  // Liste ouverte : tout ce qu'elle montre est vu, la pastille de la cloche revient à 0 et la barre du téléphone est vidée
  useEffect(() => {
    if (!donnees) return;
    effacerNotificationsAffichees();
    if (donnees.some((n) => n.nouvelle)) api.post('/notifications/vues').then(onVues).catch(() => {});
  }, [donnees, onVues]);
  const [lus, setLus] = useState<number[]>([]);
  // Un avis touché est marqué lu (sans attendre le serveur : il disparaît au prochain chargement)
  const ouvrir = (n: Notification) => {
    if (n.avis) { setLus((l) => [...l, n.avis as number]); api.post(`/avis/${n.avis}/lu`).catch(() => {}); }
    if (n.cible?.nom === 'demandes') ouvrirDemandes();
    else if (n.cible) aller(n.cible as Ecran);
  };
  const toutLu = async () => { try { await api.post('/avis/tout-lu'); await recharger(); } catch { /* réessayé au prochain chargement */ } };
  const groupes: [string, Notification[]][] = [];
  for (const n of donnees ?? []) {
    const g = groupes.find((x) => x[0] === n.groupe);
    if (g) g[1].push(n); else groupes.push([n.groupe, [n]]);
  }
  return (
    <View>
      <Message texte={erreur} />
      {charge && !donnees && <Chargement />}
      {donnees?.length === 0 && (
        <Carte style={{ alignItems: 'center', paddingVertical: 32 }}>
          <Icone nom="bell" taille={28} couleur={C.texte2} />
          <T style={[s.gras, { marginTop: 10 }]}>Rien en attente</T>
          <Note>Ce qui vous est confié, les validations, relances, retards et courriers à traiter apparaîtront ici.</Note>
        </Carte>
      )}
      {groupes.map(([groupe, items]) => (
        <View key={groupe} style={{ marginBottom: 6 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 }}>
            <T style={{ fontSize: 12, fontFamily: P.texteGras, color: C.doux, letterSpacing: 0.6, textTransform: 'uppercase' }}>{groupe}</T>
            {groupe === 'Pour vous' && (
              <Pressable onPress={toutLu} accessibilityRole="button" hitSlop={10} style={{ minHeight: 32, justifyContent: 'center' }}>
                <T style={{ fontSize: 13, color: C.bleu, textDecorationLine: 'underline' }}>Tout marquer comme lu</T>
              </Pressable>
            )}
          </View>
          {items.filter((n) => !n.avis || !lus.includes(n.avis)).map((n, i) => (
            <Carte key={n.avis ? `a${n.avis}` : i} onPress={n.cible || n.avis ? () => ouvrir(n) : undefined} accessibilityLabel={n.titre}
              style={{ flexDirection: 'row', gap: 12, padding: 12, marginBottom: 8 }}>
              <View style={{ width: 36, height: 36, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: n.ton === 'danger' ? C.dangerFond : n.ton === 'info' ? C.bleuClair : C.alerteFond }}>
                <Icone nom={ICONE_GROUPE[groupe] ?? 'bell'} taille={18} couleur={n.ton === 'danger' ? C.danger : n.ton === 'info' ? C.bleu : C.alerte} />
              </View>
              <View style={{ flex: 1, gap: 2 }}>
                <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: 6 }}>
                  {n.nouvelle && <View accessibilityLabel="Nouvelle" style={{ width: 8, height: 8, borderRadius: 4, marginTop: 7, backgroundColor: C.or }} />}
                  <T style={{ fontSize: 15, flex: 1, fontFamily: n.nouvelle ? P.texteGras : P.texte }}>{n.titre}</T>
                </View>
                {!!n.sous && <Note>{n.sous}</Note>}
              </View>
            </Carte>
          ))}
        </View>
      ))}
    </View>
  );
}

// --- Pipeline et opportunité ---

/** Pipeline commercial par étape. */
export function Pipeline({ aller, version }: { aller: Aller; version: number }) {
  const { donnees, erreur, charge } = useDonnees<PipelineApi>(() => api.get('/pipeline'), [version]);
  const [ouvertes, setOuvertes] = useState(true);
  if (!donnees) return charge ? <Chargement /> : <Message texte={erreur} />;
  const etapes = donnees.etapes.filter((e) => ouvertes ? !['Gagné', 'Perdu'].includes(e.etape) : ['Gagné', 'Perdu'].includes(e.etape));
  return (
    <View>
      <Vues vues={[{ cle: 'o', libelle: 'En cours' }, { cle: 'c', libelle: 'Gagnées et perdues (60 j)' }]} valeur={ouvertes ? 'o' : 'c'} onChange={(v) => setOuvertes(v === 'o')} />
      {etapes.map((e) => (
        <View key={e.etape} style={{ marginBottom: 8 }}>
          <View style={[s.ligne, { marginBottom: 8 }]}>
            <T style={{ fontFamily: P.titre, fontSize: 16 }}>{e.etape} <T style={{ color: C.texte2, fontSize: 14 }}>· {e.nombre}</T></T>
            <T style={{ fontFamily: P.texteGras, fontVariant: ['tabular-nums'] }}>{fmt(e.valeur_usd)} USD</T>
          </View>
          {e.opportunites.length === 0 && <View style={{ marginBottom: 10 }}><Note>Aucune opportunité.</Note></View>}
          {e.opportunites.map((o) => (
            <Carte key={o.id} onPress={() => aller({ nom: 'opportunite', id: o.id })} accessibilityLabel={`${o.titre}, ${o.tiers}`} style={{ padding: 12, marginBottom: 8 }}>
              <T style={s.gras}>{o.titre}</T>
              <Note>{[o.tiers, `${fmt(o.montant)} ${o.devise}`, `${o.probabilite} %`, o.date_prevue && `prévue le ${jour(o.date_prevue)}`].filter(Boolean).join(' · ')}</Note>
              {o.motif_perte && <View style={{ marginTop: 6 }}><Badge ton="danger" texte={`Perdue : ${o.motif_perte}`} /></View>}
            </Carte>
          ))}
        </View>
      ))}
    </View>
  );
}

/** Fiche d'une opportunité et changement d'étape. */
export function FicheOpportunite({ id, aller, onMessage }: { id: number; aller: Aller; onMessage: (m: string) => void }) {
  const { donnees: o, erreur, charge, recharger } = useDonnees<OpportuniteDetail>(() => api.get(`/opportunites/${id}`), [id]);
  const [etape, setEtape] = useState<string | null>(null);
  const [motif, setMotif] = useState<string | null>(null);
  const [occupe, setOccupe] = useState(false);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function changer() {
    if (!o || !etape || etape === o.etape) return;
    if (etape === 'Perdu' && !motif) { setErreurAction('Indiquez le motif de la perte.'); return; }
    setOccupe(true); setErreurAction(null);
    try {
      const r = await api.post(`/opportunites/${id}/etape`, { etape, ...(etape === 'Perdu' ? { motif_perte: motif } : {}) });
      onMessage(r.message); setEtape(null); setMotif(null); await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Changement impossible.'); }
    finally { setOccupe(false); }
  }

  if (!o) return charge ? <Chargement /> : <Message texte={erreur} />;
  const ouvertes = o.etapes.filter((e: string) => !['Gagné', 'Perdu'].includes(e));
  const pos = ouvertes.indexOf(o.etape);
  return (
    <View>
      <Carte>
        <T style={[s.gras, { fontSize: 18, marginBottom: 4 }]}>{o.titre}</T>
        <Pressable onPress={() => aller({ nom: 'prospect', id: o.tiers_id })} accessibilityRole="link"><T style={{ color: C.bleu, textDecorationLine: 'underline' }}>{o.tiers}</T></Pressable>
        <T style={[s.chiffre, { marginTop: 10 }]}>{fmt(o.montant)} <T style={{ fontSize: 14, color: C.texte2 }}>{o.devise}</T></T>
        <Note>Probabilité {o.probabilite} %{o.date_prevue ? ` · conclusion prévue le ${jour(o.date_prevue)}` : ''}{o.commercial ? ` · ${o.commercial}` : ''}</Note>
        {pos >= 0 ? (
          <View style={{ flexDirection: 'row', gap: 4, marginTop: 12 }} accessibilityLabel={`Étape ${o.etape}, ${pos + 1} sur ${ouvertes.length}`}>
            {ouvertes.map((e: string, i: number) => <View key={e} style={{ flex: 1, height: 6, borderRadius: 3, backgroundColor: i < pos ? C.bleu : i === pos ? C.or : C.traitFin }} />)}
          </View>
        ) : <View style={{ marginTop: 10 }}><Badge ton={o.etape === 'Gagné' ? 'ok' : 'danger'} texte={o.etape + (o.motif_perte ? ` : ${o.motif_perte}` : '')} /></View>}
        <View style={{ marginTop: 6 }}><Note>Étape : {o.etape}</Note></View>
        {!!o.service && <View style={{ marginTop: 6 }}><Note>Service demandé : {o.service}</Note></View>}
      </Carte>
      {o.modifiable && !['Gagné', 'Perdu'].includes(o.etape) && (
        <Carte>
          <Titre>Changer d'étape</Titre>
          <Choix libelle="Nouvelle étape" mode="feuille" valeur={etape} onChange={(v) => { setEtape(v); setErreurAction(null); }}
            options={o.etapes.filter((e: string) => e !== o.etape).map((e: string) => ({ valeur: e, texte: e, detail: e === 'Gagné' ? 'Le prospect devient client et le projet est créé' : e === 'Perdu' ? 'Motif demandé' : undefined }))} />
          {etape === 'Perdu' && <Choix libelle="Motif de la perte" valeur={motif} onChange={setMotif} options={o.motifs.map((m: string) => ({ valeur: m, texte: m }))} />}
          <Message texte={erreurAction} />
          <Bouton titre={etape === 'Gagné' ? 'Marquer comme gagnée' : etape === 'Perdu' ? 'Marquer comme perdue' : 'Enregistrer'} variante={etape === 'Perdu' ? 'danger' : 'or'} desactive={!etape} charge={occupe} onPress={changer} />
        </Carte>
      )}
    </View>
  );
}

// --- Modification d'une fiche prospect ---

/** Modification d'une fiche client ou prospect. */
type FormProspect = { type: string; nom: string; contact: string; telephone: string; email: string; adresse: string; secteur: string; origine: string | null };

export function ModifierProspect({ id, origines, onTermine }: { id: number; origines: string[]; onTermine: (m: string) => void }) {
  const { donnees: t, erreur, charge } = useDonnees<ProspectDetail>(() => api.get(`/prospects/${id}`), [id]);
  // Champs de la fiche en cours de modification (null : valeurs du serveur)
  const [f, setF] = useState<FormProspect | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  const [occupe, setOccupe] = useState(false);
  if (!t) return charge ? <Chargement /> : <Message texte={erreur} />;
  const v: FormProspect = f ?? { type: t.type, nom: t.nom ?? '', contact: t.contact ?? '', telephone: t.telephone ?? '', email: t.email ?? '', adresse: t.adresse ?? '', secteur: t.secteur ?? '', origine: t.origine ?? null };
  const maj = <K extends keyof FormProspect>(cle: K) => (x: FormProspect[K]) => setF({ ...v, [cle]: x });

  async function enregistrer() {
    if (!v.nom.trim()) { setErreurAction('Le nom est obligatoire.'); return; }
    setOccupe(true); setErreurAction(null);
    try { const r = await api.post(`/prospects/${id}`, { ...v, nom: v.nom.trim() }); onTermine(r.message); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Enregistrement impossible.'); }
    finally { setOccupe(false); }
  }

  return (
    <Carte>
      <Choix libelle="Type" valeur={v.type} onChange={maj('type')} options={[{ valeur: 'prospect', texte: 'Prospect' }, { valeur: 'client', texte: 'Client' }, { valeur: 'fournisseur', texte: 'Fournisseur' }]} />
      <Champ libelle="Nom (entreprise ou particulier)" placeholder="Ex. : Hôtel Bel Horizon" icone="briefcase" value={v.nom} onChangeText={maj('nom')} />
      <Champ libelle="Personne de contact" placeholder="Ex. : Mme Kabeya" icone="user" value={v.contact} onChangeText={maj('contact')} />
      <Champ libelle="Téléphone" placeholder="+243 81 000 0000" icone="phone" value={v.telephone} onChangeText={maj('telephone')} keyboardType="phone-pad" />
      <Champ libelle="E-mail" placeholder="contact@exemple.cd" icone="mail" value={v.email} onChangeText={maj('email')} keyboardType="email-address" autoCapitalize="none" />
      <Champ libelle="Adresse" placeholder="Avenue, numéro, quartier, ville" icone="map-pin" value={v.adresse} onChangeText={maj('adresse')} />
      <Champ libelle="Secteur d'activité" placeholder="Ex. : Hôtellerie, Santé, Banque" value={v.secteur} onChangeText={maj('secteur')} />
      <Choix libelle="Origine du contact" valeur={v.origine} onChange={maj('origine')} options={[{ valeur: null, texte: 'Non précisée' }, ...origines.map((o) => ({ valeur: o, texte: o }))]} />
      <Message texte={erreurAction} />
      <Bouton titre="Mettre à jour la fiche" charge={occupe} onPress={enregistrer} />
    </Carte>
  );
}

// --- Factures ---

const TON_FACTURE: Record<string, 'ok' | 'alerte' | 'danger' | 'neutre'> = { Payée: 'ok', 'Soldée par avoir': 'ok', Partielle: 'alerte', Impayée: 'neutre', Annulée: 'neutre' };

/** Factures à encaisser, en retard ou toutes. */
export function ListeFactures({ aller, version }: { aller: Aller; version: number }) {
  const [vue, setVue] = useState('impayees');
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees, erreur, charge, recharger } = useDonnees<FactureResume[]>(() => api.get(`/factures?vue=${vue}&q=${encodeURIComponent(recherche)}`), [vue, recherche, version]);
  return (
    <Liste donnees={donnees} charge={charge} recharger={recharger} vide="Aucune facture."
      entete={<>
        <BarreRecherche valeur={q} onChange={setQ} onLancer={setRecherche} placeholder="Numéro ou client" libelle="Rechercher une facture" />
        <Vues vues={[{ cle: 'impayees', libelle: 'À encaisser' }, { cle: 'retard', libelle: 'En retard' }, { cle: 'toutes', libelle: 'Toutes' }]} valeur={vue} onChange={setVue} />
        <Message texte={erreur} />
      </>}
      rendu={(f) => (
        <Carte onPress={() => aller({ nom: 'facture', id: f.id })} accessibilityLabel={`Facture ${f.numero}, ${f.client}`}>
          {/* Même présentation que les factures fournisseur : client en titre, montant restant bien visible */}
          <View style={s.ligne}>
            <T style={[s.gras, { flex: 1 }]} numberOfLines={1}>{f.client}</T>
            <T style={{ fontFamily: P.titre, fontSize: 15, fontVariant: ['tabular-nums'] }}>{fmt(f.reste, f.devise)}</T>
          </View>
          <Note>{f.numero} · total {fmt(f.total, f.devise)}{f.echeance ? ` · échéance ${jour(f.echeance)}` : ''}</Note>
          <View style={{ flexDirection: 'row', marginTop: 6 }}><Badge ton={f.retard ? 'danger' : TON_FACTURE[f.statut] ?? 'neutre'} texte={f.retard ? 'En retard' : f.statut} /></View>
        </Carte>
      )} />
  );
}

/** Fiche d'une facture et enregistrement d'un encaissement. */
export function FicheFacture({ id, onMessage }: { id: number; onMessage: (m: string) => void }) {
  const { donnees: f, erreur, charge, recharger } = useDonnees<FactureDetail>(() => api.get(`/factures/${id}`), [id]);
  const { donnees: comptes } = useDonnees<CompteTresorerie[]>(() => (f?.encaissable ? api.get('/comptes') : Promise.resolve([])), [f?.encaissable]);
  const [compte, setCompte] = useState<number | null>(null);
  const [montant, setMontant] = useState('');
  const [mode, setMode] = useState<string | null>(null);
  const [occupe, setOccupe] = useState(false);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function encaisser() {
    if (!compte) { setErreurAction('Choisissez le compte qui reçoit le paiement.'); return; }
    const lu = lireNombre(montant);
    if (lu.erreur !== undefined) { setErreurAction(lu.erreur); return; }
    setOccupe(true); setErreurAction(null);
    try {
      const r = await api.post(`/factures/${id}/paiements`, { compte_id: compte, montant: montant.trim() || String(f?.reste ?? ''), date: aujourdhui(), ...(mode ? { mode } : {}) });
      onMessage(r.message); setMontant(''); await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Paiement impossible.'); }
    finally { setOccupe(false); }
  }

  if (!f) return charge ? <Chargement /> : <Message texte={erreur} />;
  return (
    <View>
      <Carte>
        <View style={s.ligne}><T style={[s.gras, { fontSize: 18 }]}>{f.numero}</T><Badge ton={f.retard ? 'danger' : TON_FACTURE[f.statut] ?? 'neutre'} texte={f.retard ? 'En retard' : f.statut} /></View>
        <T style={{ marginTop: 4 }}>{f.client}{f.projet ? ` · ${f.projet}` : ''}</T>
        <Note>Émise le {jour(f.date)}{f.echeance ? ` · échéance ${jour(f.echeance)}` : ''}</Note>
        <View style={{ flexDirection: 'row', gap: 20, marginTop: 12 }}>
          <View><Note>Total</Note><T style={{ fontFamily: P.titre, fontSize: 16 }}>{fmt(f.total, f.devise)}</T></View>
          <View><Note>Payé</Note><T style={{ fontFamily: P.titre, fontSize: 16, color: C.ok }}>{fmt(f.paye)}</T></View>
          <View><Note>Reste</Note><T style={{ fontFamily: P.titre, fontSize: 16, color: f.reste > 0 ? C.danger : C.texte }}>{fmt(f.reste)}</T></View>
        </View>
      </Carte>
      {f.encaissable && (
        <Carte>
          <Titre>Encaisser un paiement</Titre>
          <Choix libelle="Compte" mode="feuille" valeur={compte} onChange={setCompte} options={(comptes ?? []).map((c) => ({ valeur: c.id, texte: `${c.nom} (${c.devise})`, detail: `Solde ${fmt(c.solde, c.devise)}` }))} />
          <Champ libelle={`Montant (reste ${fmt(f.reste, f.devise)})`} value={montant} onChangeText={setMontant} keyboardType="decimal-pad" placeholder={String(f.reste).replace('.', ',')} />
          <Choix libelle="Mode de paiement" valeur={mode} onChange={setMode} options={[{ valeur: null, texte: 'Non précisé' }, ...f.modes.map((m: string) => ({ valeur: m, texte: m }))]} />
          <Message texte={erreurAction} />
          <Bouton titre="Enregistrer le paiement" charge={occupe} onPress={encaisser} />
        </Carte>
      )}
      <Carte>
        <Titre>Détail</Titre>
        {f.lignes.map((l, i) => (
          <View key={i} style={[s.ligne, { paddingVertical: 6, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }]}>
            <T style={{ flex: 1 }}>{l.designation} <T style={{ color: C.texte2 }}>× {String(l.quantite).replace('.', ',')}</T></T>
            <T style={{ fontVariant: ['tabular-nums'] }}>{fmt(Number(l.prix) * Number(l.quantite))}</T>
          </View>
        ))}
      </Carte>
      <Carte>
        <Titre>Paiements reçus</Titre>
        {f.paiements.length === 0 && <Note>Aucun paiement pour l'instant.</Note>}
        {f.paiements.map((p, i) => <Note key={i}>{jour(p.date)} · {fmt(p.montant, p.devise)} · {p.compte}{p.mode ? ` · ${p.mode}` : ''}</Note>)}
      </Carte>
    </View>
  );
}
