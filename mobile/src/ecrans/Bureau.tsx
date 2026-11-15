// Fonctions du web reprises sur mobile : notifications, pipeline, opportunité, modification d'une fiche, factures
import React, { useState } from 'react';
import { Pressable, TextInput, View } from 'react-native';
import { api, aujourdhui, fmt, jour } from '../api';
import { useDonnees } from '../hooks';
import { Aller, Ecran } from '../nav';
import { Badge, Bouton, C, Carte, Champ, Chargement, Choix, Icone, Message, NomIcone, Note, P, T, Titre, s } from '../ui';

const TON: Record<string, 'danger' | 'alerte' | 'neutre'> = { danger: 'danger', alerte: 'alerte' };
const ICONE_GROUPE: Record<string, NomIcone> = { 'À valider': 'credit-card', Retards: 'alert-triangle', Relances: 'clock', Courrier: 'mail', Stock: 'package' };

/** Onglets en pastilles (vues d'une liste). */
function Vues({ vues, valeur, onChange }: { vues: { cle: string; libelle: string }[]; valeur: string; onChange: (v: string) => void }) {
  return (
    <View accessibilityRole="tablist" style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 }}>
      {vues.map((v) => {
        const actif = v.cle === valeur;
        return (
          <Pressable key={v.cle} onPress={() => onChange(v.cle)} accessibilityRole="tab" accessibilityState={{ selected: actif }} accessibilityLabel={v.libelle}
            style={[s.puce, actif && { backgroundColor: C.bleu, borderColor: C.bleu }]}>
            <T style={{ color: actif ? '#fff' : C.texte, fontSize: 14, fontFamily: actif ? P.texteMoyen : P.texte }}>{v.libelle}</T>
          </Pressable>
        );
      })}
    </View>
  );
}

// --- Notifications ---

export function Notifications({ aller, ouvrirDemandes }: { aller: Aller; ouvrirDemandes: () => void }) {
  const { donnees, erreur, charge } = useDonnees<any[]>(() => api.get('/notifications'), []);
  const groupes: [string, any[]][] = [];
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
          <Note>Les validations, relances, retards et courriers à traiter apparaîtront ici.</Note>
        </Carte>
      )}
      {groupes.map(([groupe, items]) => (
        <View key={groupe} style={{ marginBottom: 6 }}>
          <T style={{ fontSize: 12, fontFamily: P.texteGras, color: C.doux, letterSpacing: 0.6, textTransform: 'uppercase', marginBottom: 8 }}>{groupe}</T>
          {items.map((n, i) => (
            <Carte key={i} onPress={n.cible ? () => (n.cible.nom === 'demandes' ? ouvrirDemandes() : aller(n.cible as Ecran)) : undefined} accessibilityLabel={n.titre}
              style={{ flexDirection: 'row', gap: 12, padding: 12, marginBottom: 8 }}>
              <View style={{ width: 36, height: 36, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: n.ton === 'danger' ? C.dangerFond : C.alerteFond }}>
                <Icone nom={ICONE_GROUPE[groupe] ?? 'bell'} taille={18} couleur={n.ton === 'danger' ? C.danger : C.alerte} />
              </View>
              <View style={{ flex: 1, gap: 2 }}>
                <T style={{ fontSize: 15 }}>{n.titre}</T>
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

export function Pipeline({ aller, version }: { aller: Aller; version: number }) {
  const { donnees, erreur, charge } = useDonnees<any>(() => api.get('/pipeline'), [version]);
  const [ouvertes, setOuvertes] = useState(true);
  if (!donnees) return charge ? <Chargement /> : <Message texte={erreur} />;
  const etapes = donnees.etapes.filter((e: any) => ouvertes ? !['Gagné', 'Perdu'].includes(e.etape) : ['Gagné', 'Perdu'].includes(e.etape));
  return (
    <View>
      <Vues vues={[{ cle: 'o', libelle: 'En cours' }, { cle: 'c', libelle: 'Gagnées et perdues (60 j)' }]} valeur={ouvertes ? 'o' : 'c'} onChange={(v) => setOuvertes(v === 'o')} />
      {etapes.map((e: any) => (
        <View key={e.etape} style={{ marginBottom: 8 }}>
          <View style={[s.ligne, { marginBottom: 8 }]}>
            <T style={{ fontFamily: P.titre, fontSize: 16 }}>{e.etape} <T style={{ color: C.texte2, fontSize: 14 }}>· {e.nombre}</T></T>
            <T style={{ fontFamily: P.texteGras, fontVariant: ['tabular-nums'] }}>{fmt(e.valeur_usd)} $</T>
          </View>
          {e.opportunites.length === 0 && <View style={{ marginBottom: 10 }}><Note>Aucune opportunité.</Note></View>}
          {e.opportunites.map((o: any) => (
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

export function FicheOpportunite({ id, aller, onMessage }: { id: number; aller: Aller; onMessage: (m: string) => void }) {
  const { donnees: o, erreur, charge, recharger } = useDonnees<any>(() => api.get(`/opportunites/${id}`), [id]);
  const [etape, setEtape] = useState<string | null>(null);
  const [motif, setMotif] = useState<string | null>(null);
  const [occupe, setOccupe] = useState(false);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function changer() {
    if (!etape || etape === o.etape) return;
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

export function ModifierProspect({ id, origines, onTermine }: { id: number; origines: string[]; onTermine: (m: string) => void }) {
  const { donnees: t, erreur, charge } = useDonnees<any>(() => api.get(`/prospects/${id}`), [id]);
  const [f, setF] = useState<any>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  const [occupe, setOccupe] = useState(false);
  if (!t) return charge ? <Chargement /> : <Message texte={erreur} />;
  const v = f ?? { type: t.type, nom: t.nom ?? '', contact: t.contact ?? '', telephone: t.telephone ?? '', email: t.email ?? '', adresse: t.adresse ?? '', secteur: t.secteur ?? '', origine: t.origine ?? null };
  const maj = (cle: string) => (x: any) => setF({ ...v, [cle]: x });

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
      <Champ libelle="Nom (entreprise ou particulier)" value={v.nom} onChangeText={maj('nom')} />
      <Champ libelle="Personne de contact" value={v.contact} onChangeText={maj('contact')} />
      <Champ libelle="Téléphone" value={v.telephone} onChangeText={maj('telephone')} keyboardType="phone-pad" />
      <Champ libelle="E-mail" value={v.email} onChangeText={maj('email')} keyboardType="email-address" autoCapitalize="none" />
      <Champ libelle="Adresse" value={v.adresse} onChangeText={maj('adresse')} />
      <Champ libelle="Secteur d'activité" value={v.secteur} onChangeText={maj('secteur')} />
      <Choix libelle="Origine du contact" valeur={v.origine} onChange={maj('origine')} options={[{ valeur: null, texte: 'Non précisée' }, ...origines.map((o) => ({ valeur: o, texte: o }))]} />
      <Message texte={erreurAction} />
      <Bouton titre="Mettre à jour la fiche" variante="or" charge={occupe} onPress={enregistrer} />
    </Carte>
  );
}

// --- Factures ---

const TON_FACTURE: Record<string, 'ok' | 'alerte' | 'danger' | 'neutre'> = { Payée: 'ok', Partielle: 'alerte', Impayée: 'neutre', Annulée: 'neutre' };

export function ListeFactures({ aller, version }: { aller: Aller; version: number }) {
  const [vue, setVue] = useState('impayees');
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees, erreur, charge } = useDonnees<any[]>(() => api.get(`/factures?vue=${vue}&q=${encodeURIComponent(recherche)}`), [vue, recherche, version]);
  return (
    <View>
      <TextInput value={q} onChangeText={setQ} onSubmitEditing={() => setRecherche(q.trim())} placeholder="Numéro ou client" returnKeyType="search"
        accessibilityLabel="Rechercher une facture" style={[s.champ, { marginTop: 0, marginBottom: 10 }]} placeholderTextColor="#8A96A8" />
      <Vues vues={[{ cle: 'impayees', libelle: 'À encaisser' }, { cle: 'retard', libelle: 'En retard' }, { cle: 'toutes', libelle: 'Toutes' }]} valeur={vue} onChange={setVue} />
      <Message texte={erreur} />
      {charge && !donnees && <Chargement />}
      {donnees?.length === 0 && <Note>Aucune facture.</Note>}
      {donnees?.map((f) => (
        <Carte key={f.id} onPress={() => aller({ nom: 'facture', id: f.id })} accessibilityLabel={`Facture ${f.numero}, ${f.client}`}>
          <View style={s.ligne}><T style={s.gras}>{f.numero}</T><Badge ton={f.retard ? 'danger' : TON_FACTURE[f.statut] ?? 'neutre'} texte={f.retard ? 'En retard' : f.statut} /></View>
          <T>{f.client}</T>
          <Note>Reste {fmt(f.reste, f.devise)} sur {fmt(f.total, f.devise)}{f.echeance ? ` · échéance ${jour(f.echeance)}` : ''}</Note>
        </Carte>
      ))}
    </View>
  );
}

export function FicheFacture({ id, onMessage }: { id: number; onMessage: (m: string) => void }) {
  const { donnees: f, erreur, charge, recharger } = useDonnees<any>(() => api.get(`/factures/${id}`), [id]);
  const { donnees: comptes } = useDonnees<any[]>(() => (f?.encaissable ? api.get('/comptes') : Promise.resolve([])), [f?.encaissable]);
  const [compte, setCompte] = useState<number | null>(null);
  const [montant, setMontant] = useState('');
  const [mode, setMode] = useState<string | null>(null);
  const [occupe, setOccupe] = useState(false);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function encaisser() {
    if (!compte) { setErreurAction('Choisissez le compte qui reçoit le paiement.'); return; }
    setOccupe(true); setErreurAction(null);
    try {
      const r = await api.post(`/factures/${id}/paiements`, { compte_id: compte, montant: montant.trim() || String(f.reste), date: aujourdhui(), ...(mode ? { mode } : {}) });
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
          <Bouton titre="Enregistrer le paiement" variante="or" charge={occupe} onPress={encaisser} />
          <View style={{ marginTop: 8 }}><Note>Le montant est converti si le compte n'est pas dans la devise de la facture. Le reçu PDF est disponible sur le web.</Note></View>
        </Carte>
      )}
      <Carte>
        <Titre>Détail</Titre>
        {f.lignes.map((l: any, i: number) => (
          <View key={i} style={[s.ligne, { paddingVertical: 6, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }]}>
            <T style={{ flex: 1 }}>{l.designation} <T style={{ color: C.texte2 }}>× {String(l.quantite).replace('.', ',')}</T></T>
            <T style={{ fontVariant: ['tabular-nums'] }}>{fmt(l.prix * l.quantite)}</T>
          </View>
        ))}
      </Carte>
      <Carte>
        <Titre>Paiements reçus</Titre>
        {f.paiements.length === 0 && <Note>Aucun paiement pour l'instant.</Note>}
        {f.paiements.map((p: any, i: number) => <Note key={i}>{jour(p.date)} · {fmt(p.montant, p.devise)} · {p.compte}{p.mode ? ` · ${p.mode}` : ''}</Note>)}
      </Carte>
    </View>
  );
}
