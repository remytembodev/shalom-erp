// Achats et fournisseurs (direction) : suivi des commandes, réception au dépôt même sans réseau,
// nouvelle commande avec autant de lignes que nécessaire, facture fournisseur rapprochée de la commande.
import React, { useMemo, useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { api, aujourdhui, dansJours, envoyerOuDifferer, ErreurApi, fmt, jour, lireNombre, pluriel } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, BarreRecherche, Bouton, C, Carte, Champ, ChampDate, Chargement, Choix, Icone, Message, Note, Onglets, P, Segment, T, Titre, s, vibrer } from '../ui';
import { Liste } from '../cadre';
import { CommandeResume, FactureFournisseurResume, Fournisseur, ListeAchats , CommandeDetail, ReferenceAchats } from '../types';

/** Quantité lisible : « 12 », « 3,5 ». */
const qte = (n: number | string) => String(Math.round(Number(n) * 1000) / 1000).replace('.', ',');
/** Nombre saisi (même règle que le serveur) ; NaN si illisible ou ambigu. Quantités : mode souple (« 1,500 » = 1,5). */
const nombre = (v: string, strict = true) => { const l = lireNombre(v, strict); return l.erreur !== undefined ? NaN : l.n; };
/** Message d'erreur de lecture d'un nombre, ou null. */
const erreurNombre = (v: string, strict = true) => lireNombre(v, strict).erreur ?? null;
/** Montants par devise : « 1 200,00 USD · 50 000,00 CDF ». */
const parDevise = (l: { devise: string; montant: number }[]) => l.map((x) => fmt(x.montant, x.devise)).join(' · ');

export const TON_COMMANDE: Record<string, 'neutre' | 'marque' | 'alerte' | 'ok' | 'danger'> = {
  Brouillon: 'neutre', 'Commandé': 'marque', 'Reçu partiellement': 'alerte', 'Reçu': 'ok', 'Annulé': 'danger',
};
const TON_FACTURE: Record<string, 'ok' | 'danger' | 'alerte' | 'neutre'> = { 'Payée': 'ok', 'En retard': 'danger', 'À payer': 'alerte', 'Annulée': 'neutre' };

type Rubrique = 'commandes' | 'factures' | 'fournisseurs';

/** Écran d'entrée : commandes, factures fournisseur et fournisseurs. */
export function Achats({ aller, version }: { aller: Aller; version: number }) {
  const [rubrique, setRubrique] = useState<Rubrique>('commandes');
  const [vue, setVue] = useState('a_recevoir');
  const segment = <Segment options={[{ valeur: 'commandes', texte: 'Commandes' }, { valeur: 'factures', texte: 'Factures' }, { valeur: 'fournisseurs', texte: 'Fournisseurs' }]} valeur={rubrique} onChange={setRubrique} />;
  if (rubrique === 'factures') return <Factures aller={aller} version={version} segment={segment} />;
  if (rubrique === 'fournisseurs') return <Fournisseurs aller={aller} version={version} segment={segment} />;
  return <Commandes aller={aller} version={version} vue={vue} setVue={setVue} voirFactures={() => setRubrique('factures')} segment={segment} />;
}

function Commandes({ aller, version, vue, setVue, voirFactures, segment }: { aller: Aller; version: number; vue: string; setVue: (v: string) => void; voirFactures: () => void; segment: React.ReactNode }) {
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees: d, erreur, charge, recharger } = useDonnees<ListeAchats>(() => api.get(`/achats?vue=${vue}&q=${encodeURIComponent(recherche)}`), [vue, recherche, version]);
  const k = d?.chiffres;
  return (
    <Liste donnees={d?.commandes} charge={charge} recharger={recharger}
      vide={<Vide texte={vue === 'a_recevoir' ? 'Aucune livraison attendue.' : vue === 'en_retard' ? 'Aucune livraison en retard.' : 'Aucune commande.'} />}
      rendu={(c) => <CarteCommande c={c} onPress={() => aller({ nom: 'commande', id: c.id })} />}
      pied={d?.modifiable && <View style={{ marginTop: 4 }}><Bouton titre="Nouveau bon de commande" icone="plus" onPress={() => aller({ nom: 'nouvelleCommande' })} /></View>}
      entete={<>
      {segment}
      {k && (
        <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
          <Indicateur libelle="À recevoir" valeur={String(k.a_recevoir)} onPress={() => setVue('a_recevoir')} />
          <Indicateur libelle="Livraisons en retard" valeur={String(k.en_retard)} alerte={k.en_retard > 0} onPress={() => setVue('en_retard')} />
          <Indicateur libelle="Factures à payer" valeur={k.a_payer.length ? parDevise(k.a_payer) : '0'} petit={k.a_payer.length > 0} alerte={k.factures_retard > 0} onPress={voirFactures} />
        </View>
      )}
      <BarreRecherche valeur={q} onChange={setQ} onLancer={setRecherche} placeholder="Numéro ou fournisseur" libelle="Rechercher une commande" />
      <Onglets options={[{ valeur: 'a_recevoir', texte: 'À recevoir' }, { valeur: 'en_retard', texte: 'En retard' }, { valeur: 'brouillons', texte: 'Brouillons' }, { valeur: 'recues', texte: 'Reçues' }, { valeur: 'toutes', texte: 'Toutes' }]} valeur={vue} onChange={setVue} />
      <Message texte={erreur} />
      </>} />
  );
}

function CarteCommande({ c, onPress }: { c: CommandeResume; onPress: () => void }) {
  return (
    <Carte onPress={onPress} accessibilityLabel={`Commande ${c.numero}, ${c.fournisseur}, ${c.statut}${c.retard ? ', livraison en retard' : ''}`}>
      <View style={s.ligne}>
        <T style={[s.gras, { flex: 1 }]} numberOfLines={1}>{c.fournisseur}</T>
        <T style={{ fontFamily: P.titre, fontSize: 15, fontVariant: ['tabular-nums'] }}>{fmt(c.total, c.devise)}</T>
      </View>
      <Note>{[c.numero, `du ${jour(c.date)}`, c.projet && `Projet : ${c.projet}`].filter(Boolean).join(' · ')}</Note>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 6 }}>
        <Badge ton={TON_COMMANDE[c.statut]} texte={c.statut} />
        {c.retard ? <Badge ton="danger" texte={`Livraison attendue le ${jour(c.livraison_prevue)}`} />
          : c.livraison_prevue && ['Commandé', 'Reçu partiellement'].includes(c.statut) ? <Badge texte={`Livraison le ${jour(c.livraison_prevue)}`} /> : null}
      </View>
    </Carte>
  );
}

function Factures({ aller, version, segment }: { aller: Aller; version: number; segment: React.ReactNode }) {
  const [vue, setVue] = useState('a_payer');
  const { donnees, erreur, charge, recharger } = useDonnees<FactureFournisseurResume[]>(() => api.get(`/achats/factures?vue=${vue}`), [vue, version]);
  return (
    <Liste donnees={donnees} charge={charge} recharger={recharger}
      entete={<>
        {segment}
        <Onglets options={[{ valeur: 'a_payer', texte: 'À payer' }, { valeur: 'payees', texte: 'Payées' }, { valeur: 'toutes', texte: 'Toutes' }]} valeur={vue} onChange={setVue} />
        <Message texte={erreur} />
      </>}
      vide={<Vide texte={vue === 'a_payer' ? 'Aucune facture fournisseur à payer.' : 'Aucune facture.'} />}
      pied={donnees && donnees.length > 0 && vue === 'a_payer' && <Note>Le paiement se fait par la caisse, depuis l'échéancier de la trésorerie.</Note>}
      rendu={(f) => (
        <Carte onPress={f.commande_id ? () => aller({ nom: 'commande', id: f.commande_id! }) : undefined} accessibilityLabel={`Facture ${f.numero}, ${f.fournisseur}, ${f.etat}`}>
          <View style={s.ligne}>
            <T style={[s.gras, { flex: 1 }]} numberOfLines={1}>{f.fournisseur}</T>
            <T style={{ fontFamily: P.titre, fontSize: 15, fontVariant: ['tabular-nums'] }}>{fmt(f.montant, f.devise)}</T>
          </View>
          <Note>{[`Facture ${f.numero}`, f.commande, `échéance ${jour(f.echeance)}`].filter(Boolean).join(' · ')}</Note>
          {!!f.motif_ecart && <Note>Écart : {f.motif_ecart}</Note>}
          <View style={{ marginTop: 6, flexDirection: 'row' }}><Badge ton={TON_FACTURE[f.etat] ?? 'neutre'} texte={f.etat} /></View>
        </Carte>
      )} />
  );
}

function Fournisseurs({ aller, version, segment }: { aller: Aller; version: number; segment: React.ReactNode }) {
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const { donnees, erreur, charge, recharger } = useDonnees<Fournisseur[]>(() => api.get(`/achats/fournisseurs?q=${encodeURIComponent(recherche)}`), [recherche, version]);
  return (
    <Liste donnees={donnees} charge={charge} recharger={recharger} vide={<Vide texte="Aucun fournisseur. Les fiches se créent sur le web." />}
      entete={<>
        {segment}
        <BarreRecherche valeur={q} onChange={setQ} onLancer={setRecherche} placeholder="Nom, contact ou secteur" libelle="Rechercher un fournisseur" />
        <Message texte={erreur} />
      </>}
      rendu={(t) => (
        <Carte>
          <T style={s.gras}>{t.nom}</T>
          <Note>{[t.contact, t.secteur].filter(Boolean).join(' · ') || 'Fournisseur'}</Note>
          {(t.en_cours > 0 || t.a_payer.length > 0) && (
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 6 }}>
              {t.en_cours > 0 && <Badge ton="marque" texte={pluriel(t.en_cours, 'commande(s) en cours')} />}
              {t.a_payer.length > 0 && <Badge ton="alerte" texte={`À payer : ${parDevise(t.a_payer)}`} />}
            </View>
          )}
          <View style={{ flexDirection: 'row', gap: 8, marginTop: 10 }}>
            {!!t.telephone && <Bouton titre="Appeler" icone="phone" variante="clair" onPress={() => Linking.openURL(`tel:${t.telephone}`)} />}
            <View style={{ flex: 1 }}><Bouton titre="Commander" icone="shopping-cart" variante="clair" onPress={() => aller({ nom: 'nouvelleCommande', fournisseur: t.id })} /></View>
          </View>
        </Carte>
      )} />
  );
}

/** Petit indicateur cliquable en tête de liste. */
function Indicateur({ libelle, valeur, alerte, petit, onPress }: { libelle: string; valeur: string; alerte?: boolean; petit?: boolean; onPress?: () => void }) {
  const contenu = (
    <>
      <T style={{ fontSize: 12, color: C.texte2 }} numberOfLines={2}>{libelle}</T>
      <T style={{ fontFamily: P.titre, fontSize: petit ? 13 : 20, color: alerte ? C.danger : C.texte, marginTop: 2 }} numberOfLines={2}>{valeur}</T>
    </>
  );
  const style = { flex: 1, backgroundColor: C.carte, borderRadius: 14, borderWidth: 1, borderColor: alerte ? C.dangerBord : C.trait, padding: 10, minHeight: 72 };
  return onPress
    ? <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={`${libelle} : ${valeur}`} style={({ pressed }) => [style, pressed && { opacity: 0.8 }]}>{contenu}</Pressable>
    : <View accessible accessibilityLabel={`${libelle} : ${valeur}`} style={style}>{contenu}</View>;
}

const Vide = ({ texte }: { texte: string }) => (
  <View style={{ alignItems: 'center', paddingVertical: 28, gap: 8 }}>
    <Icone nom="shopping-cart" taille={28} couleur={C.gris} />
    <Note>{texte}</Note>
  </View>
);

/** Fiche d'une commande : avancement, lignes, réception au dépôt, factures. */
export function FicheCommande({ id, aller, onMessage }: { id: number; aller: Aller; onMessage: (m: string) => void }) {
  const { donnees: c, erreur, charge, recharger } = useDonnees<CommandeDetail>(() => api.get(`/achats/commandes/${id}`), [id]);
  const [quantites, setQuantites] = useState<Record<number, string>>({});
  const [bl, setBl] = useState('');
  const [notes, setNotes] = useState('');
  const [recevoir, setRecevoir] = useState(false);
  const [confirmerAnnulation, setConfirmerAnnulation] = useState(false);
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  const ouvrirReception = () => {
    if (!c) return;
    setQuantites(Object.fromEntries(c.lignes.filter((l) => l.reste > 0).map((l) => [l.id, qte(l.reste)])));
    setRecevoir(true); setErreurAction(null);
  };

  async function statut(action: 'commander' | 'annuler') {
    setOccupe(action); setErreurAction(null);
    try { const r = await api.post(`/achats/commandes/${id}/statut`, { action }); onMessage(r.message); setConfirmerAnnulation(false); await recharger(); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  async function receptionner() {
    if (!c) return;
    const saisies = Object.entries(quantites).filter(([, v]) => v.trim() !== '');
    const illisible = saisies.map(([, v]) => erreurNombre(v, false)).find(Boolean);
    if (illisible) { setErreurAction(illisible); return; }
    if (saisies.some(([, v]) => !(nombre(v, false) >= 0))) { setErreurAction('Une quantité est négative.'); return; }
    if (!saisies.some(([, v]) => nombre(v, false) > 0)) { setErreurAction('Indiquez au moins une quantité reçue.'); return; }
    setOccupe('reception'); setErreurAction(null);
    try {
      const corps = { quantites: Object.fromEntries(saisies.map(([k, v]) => [k, String(nombre(v, false))])), reference: bl.trim() || undefined, notes: notes.trim() || undefined, date: aujourdhui() };
      const r = await envoyerOuDifferer(`/achats/commandes/${id}/receptions`, corps, `Réception ${c.numero} · ${c.fournisseur}`);
      onMessage(r.differe ? 'Pas de réseau : la réception sera envoyée à la prochaine connexion.' : r.donnees.message);
      setRecevoir(false); setBl(''); setNotes('');
      await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Réception impossible.'); }
    finally { setOccupe(null); }
  }

  if (!c) return charge ? <Chargement /> : <Message texte={erreur} />;
  // Avancement en valeur (des pièces et un forfait de transport ne s'additionnent pas)
  const total = Number(c.total);
  const pct = total > 0 ? Math.min(100, Math.round((100 * c.recu) / total)) : 0;
  return (
    <View>
      <Carte style={{ backgroundColor: C.bleu, borderColor: C.bleu }}>
        <T style={{ color: C.menuTexte, fontSize: 13 }}>{c.numero} · du {jour(c.date)}{c.auteur ? ` · ${c.auteur}` : ''}</T>
        <T style={{ color: '#fff', fontFamily: P.titre, fontSize: 19, marginVertical: 4 }}>{c.fournisseur}</T>
        <T style={[s.chiffre, { color: '#fff', fontSize: 28 }]}>{fmt(c.total)} <T style={{ color: C.orSurBleu, fontSize: 14, fontFamily: P.texteGras }}>{c.devise}</T></T>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 8 }}>
          <Badge ton={TON_COMMANDE[c.statut]} texte={c.statut} />
          {c.retard && <Badge ton="danger" texte={`Livraison attendue le ${jour(c.livraison_prevue)}`} />}
        </View>
        {!c.retard && !!c.livraison_prevue && <T style={{ color: C.menuTexte, fontSize: 13, marginTop: 8 }}>Livraison prévue le {jour(c.livraison_prevue)}</T>}
        {!!c.projet && <T style={{ color: C.menuTexte, fontSize: 13, marginTop: 4 }}>Projet : {c.projet}</T>}
        {c.statut !== 'Brouillon' && c.statut !== 'Annulé' && (
          <View style={{ marginTop: 12 }}>
            <View style={[s.ligne, { marginBottom: 6 }]}><T style={{ color: C.menuTexte, fontSize: 13 }}>Reçu : {fmt(c.recu, c.devise)}</T><T style={{ color: '#fff', fontFamily: P.texteGras }}>{pct} %</T></View>
            <View accessibilityRole="progressbar" accessibilityValue={{ min: 0, max: 100, now: pct }} style={{ height: 8, borderRadius: 4, backgroundColor: 'rgba(255,255,255,.15)', overflow: 'hidden' }}>
              <View style={{ width: `${pct}%`, height: 8, backgroundColor: pct >= 100 ? '#4ADE80' : C.or }} />
            </View>
          </View>
        )}
      </Carte>

      <Message texte={erreurAction} />
      {/* Action principale selon l'étape, puis le contact */}
      {c.actions.commander && <View style={{ marginBottom: 10 }}><Bouton titre="Passer la commande" icone="send" charge={occupe === 'commander'} onPress={() => statut('commander')} /></View>}
      {c.actions.receptionner && !recevoir && <View style={{ marginBottom: 10 }}><Bouton titre="Réceptionner la marchandise" icone="package" onPress={ouvrirReception} /></View>}
      {!!c.telephone && (
        <View style={{ marginBottom: 12 }}><Bouton titre={`Appeler ${c.fournisseur}`} icone="phone" variante="clair" onPress={() => Linking.openURL(`tel:${c.telephone}`)} /></View>
      )}

      {recevoir && (
        <Carte>
          <Titre>Réception</Titre>
          <Note>Quantités réellement livrées, pré-remplies avec ce qui reste attendu. Les articles du stock y entrent automatiquement.</Note>
          <View style={{ marginTop: 10 }}>
            {c.lignes.filter((l) => l.reste > 0).map((l) => (
              <Champ key={l.id} libelle={`${l.designation} — reste ${qte(l.reste)}${l.unite ? ' ' + l.unite : ''}`} value={quantites[l.id] ?? ''} keyboardType="decimal-pad"
                onChangeText={(v) => setQuantites((x) => ({ ...x, [l.id]: v }))} placeholder="0" />
            ))}
          </View>
          <Champ libelle="N° du bon de livraison (facultatif)" value={bl} onChangeText={setBl} placeholder="Ex. : BL-2045" />
          <Champ libelle="Remarques (facultatif)" value={notes} onChangeText={setNotes} placeholder="Colis abîmé, article manquant…" />
          <Bouton titre="Enregistrer la réception" icone="check" charge={occupe === 'reception'} onPress={receptionner} />
          <View style={{ marginTop: 8 }}><Bouton titre="Annuler" variante="clair" onPress={() => { setRecevoir(false); setErreurAction(null); }} /></View>
        </Carte>
      )}

      <Carte>
        <Titre>Lignes · {c.lignes.length}</Titre>
        {c.lignes.map((l, i) => (
          <View key={l.id} style={{ paddingVertical: 10, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }}>
            <View style={s.ligne}>
              <T style={{ flex: 1, fontFamily: P.texteMoyen }}>{l.designation}</T>
              <T style={{ fontVariant: ['tabular-nums'], fontFamily: P.texteMoyen }}>{fmt(l.montant)}</T>
            </View>
            <Note>{qte(l.quantite)} × {fmt(l.prix)}{l.article ? ' · article du stock' : ''}</Note>
            {c.statut !== 'Brouillon' && c.statut !== 'Annulé' && (
              <View style={{ flexDirection: 'row', marginTop: 4 }}>
                {l.reste <= 0 ? <Badge ton="ok" texte="Reçu en totalité" /> : Number(l.recue) > 0 ? <Badge ton="alerte" texte={`Reçu ${qte(l.recue)} · reste ${qte(l.reste)}`} /> : <Badge texte="En attente" />}
              </View>
            )}
          </View>
        ))}
      </Carte>

      {(c.factures.length > 0 || c.actions.facturer) && (
        <Carte>
          <Titre>Factures du fournisseur</Titre>
          <View style={[s.ligne, { marginTop: 4 }]}><Note>Reçu</Note><T style={{ fontVariant: ['tabular-nums'] }}>{fmt(c.recu, c.devise)}</T></View>
          <View style={s.ligne}><Note>Déjà facturé</Note><T style={{ fontVariant: ['tabular-nums'] }}>{fmt(c.facture, c.devise)}</T></View>
          <View style={[s.ligne, { marginBottom: 8 }]}><Note>Reste à facturer</Note><T style={{ fontVariant: ['tabular-nums'], fontFamily: P.texteGras }}>{fmt(c.attendu, c.devise)}</T></View>
          {c.factures.map((f) => (
            <View key={f.id} style={{ paddingVertical: 8, borderTopWidth: 1, borderTopColor: C.traitFin }}>
              <View style={s.ligne}><T style={s.gras}>Facture {f.numero}</T><Badge ton={TON_FACTURE[f.etat] ?? 'neutre'} texte={f.etat} /></View>
              <Note>{fmt(f.montant, f.devise)} · échéance {jour(f.echeance)}{f.motif_ecart ? ` · écart : ${f.motif_ecart}` : ''}</Note>
            </View>
          ))}
          {c.actions.facturer && <View style={{ marginTop: 8 }}><Bouton titre="Saisir la facture du fournisseur" icone="file-text" variante="clair" onPress={() => aller({ nom: 'factureFournisseur', commande: id })} /></View>}
        </Carte>
      )}

      {c.receptions.length > 0 && (
        <Carte>
          <Titre>Réceptions</Titre>
          {c.receptions.map((x, i) => (
            <View key={i} style={{ paddingVertical: 8, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }}>
              <T style={{ fontFamily: P.texteMoyen }}>{jour(x.date)}{x.reference ? ` · BL ${x.reference}` : ''}{x.par ? ` · ${x.par}` : ''}</T>
              <Note>{x.detail}</Note>
              {!!x.notes && <Note>{x.notes}</Note>}
            </View>
          ))}
        </Carte>
      )}

      {!!c.notes && <Carte><Titre>Notes</Titre><T>{c.notes}</T></Carte>}

      {/* Action destructive : en bas, avec confirmation sur place */}
      {c.actions.annuler && (
        confirmerAnnulation ? (
          <Carte style={{ borderColor: C.dangerBord, backgroundColor: C.dangerFond }}>
            <T style={{ color: C.danger, fontFamily: P.texteMoyen, marginBottom: 10 }}>Annuler la commande {c.numero} ? Le fournisseur ne doit plus livrer.</T>
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <View style={{ flex: 1 }}><Bouton titre="Garder" variante="clair" onPress={() => setConfirmerAnnulation(false)} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Annuler la commande" charge={occupe === 'annuler'} onPress={() => statut('annuler')} /></View>
            </View>
          </Carte>
        ) : (
          <Pressable onPress={() => { vibrer(); setConfirmerAnnulation(true); }} accessibilityRole="button" accessibilityLabel="Annuler la commande"
            style={{ alignSelf: 'center', minHeight: 44, justifyContent: 'center', paddingHorizontal: 16, marginBottom: 12 }}>
            <T style={{ color: C.danger, fontFamily: P.texteMoyen }}>Annuler la commande</T>
          </Pressable>
        )
      )}
    </View>
  );
}

type Ligne = { cle: number; article: number | null; designation: string; quantite: string; prix: string };
const ligneVide = (cle: number): Ligne => ({ cle, article: null, designation: '', quantite: '1', prix: '' });

/** Nouveau bon de commande : autant de lignes que nécessaire, total en direct. */
export function NouvelleCommande({ fournisseur, onTermine }: { fournisseur?: number; onTermine: (m: string) => void }) {
  const { donnees: ref, erreur: erreurRef } = useDonnees<ReferenceAchats>(() => api.get('/achats/reference'), []);
  const [tiers, setTiers] = useState<number | null>(fournisseur ?? null);
  const [devise, setDevise] = useState('USD');
  const [livraison, setLivraison] = useState('');
  const [projet, setProjet] = useState<number | null>(null);
  const [notes, setNotes] = useState('');
  const [lignes, setLignes] = useState<Ligne[]>([ligneVide(1)]);
  const [occupe, setOccupe] = useState<'brouillon' | 'commander' | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);

  const modifier = (cle: number, champs: Partial<Ligne>) => setLignes((ls) => ls.map((l) => (l.cle === cle ? { ...l, ...champs } : l)));
  const choisirArticle = (cle: number, id: number | null) => {
    const a = ref?.articles.find((x) => x.id === id);
    setLignes((ls) => ls.map((l) => (l.cle === cle ? { ...l, article: id, designation: a ? a.nom : l.designation, prix: a && !l.prix && a.prix ? String(a.prix).replace('.', ',') : l.prix } : l)));
  };
  const remplies = lignes.filter((l) => l.designation.trim() || l.article);
  // Ligne commencée (quantité ou prix saisis) mais sans désignation : on la signale au lieu de l'ignorer
  const incompletes = lignes.map((l, i) => ({ l, n: i + 1 })).filter(({ l }) => !l.designation.trim() && !l.article && (l.prix.trim() !== '' || l.quantite.trim() !== '1'));
  const total = useMemo(() => remplies.reduce((t, l) => t + (nombre(l.quantite, false) || 0) * (nombre(l.prix) || 0), 0), [remplies]);

  async function enregistrer(commander: boolean) {
    if (!tiers) { setErreur('Choisissez le fournisseur.'); return; }
    if (incompletes.length) { setErreur(`Ligne ${incompletes.map((x) => x.n).join(', ')} : indiquez la désignation ou choisissez l'article (ou retirez la ligne).`); return; }
    if (!remplies.length) { setErreur('Ajoutez au moins une ligne.'); return; }
    const lue = remplies.map((l, i) => { const e = erreurNombre(l.quantite, false) ?? (l.prix.trim() ? erreurNombre(l.prix) : null); return e && `Ligne ${lignes.indexOf(l) + 1 || i + 1} : ${e}`; }).find(Boolean);
    if (lue) { setErreur(lue); return; }
    if (remplies.some((l) => !(nombre(l.quantite, false) > 0))) { setErreur('Chaque ligne doit avoir une quantité.'); return; }
    setOccupe(commander ? 'commander' : 'brouillon'); setErreur(null);
    try {
      const r = await api.post('/achats/commandes', {
        tiers_id: tiers, date: aujourdhui(), devise, livraison_prevue: livraison || undefined, projet_id: projet ?? undefined, notes: notes.trim() || undefined, commander: commander ? 1 : 0,
        lignes: remplies.map((l) => ({ article_id: l.article ?? undefined, designation: l.designation.trim(), quantite: String(nombre(l.quantite, false)), prix: l.prix.trim() ? String(nombre(l.prix)) : '0' })),
      });
      vibrer('succes');
      onTermine(r.message);
    } catch (e) { setErreur(e instanceof ErreurApi || e instanceof Error ? e.message : 'Enregistrement impossible.'); vibrer('erreur'); }
    finally { setOccupe(null); }
  }

  if (!ref) return erreurRef ? <Message texte={erreurRef} /> : <Chargement />;
  return (
    <View>
      <Carte>
        <Choix libelle="Fournisseur" mode="feuille" valeur={tiers} onChange={setTiers} options={ref.fournisseurs.map((f) => ({ valeur: f.id, texte: f.nom, detail: f.detail ?? undefined }))} />
        {ref.fournisseurs.length === 0 && <Message ton="alerte" texte="Aucun fournisseur enregistré : créez d'abord sa fiche sur le web." />}
        <Choix libelle="Devise" valeur={devise} onChange={setDevise} options={[{ valeur: 'USD', texte: 'USD' }, { valeur: 'CDF', texte: 'CDF' }]} />
        <ChampDate libelle="Livraison souhaitée (facultatif)" valeur={livraison} onChange={setLivraison} min={aujourdhui()} />
        {ref.projets.length > 0 && <Choix libelle="Projet (facultatif)" mode="feuille" valeur={projet} onChange={setProjet} options={[{ valeur: null, texte: 'Aucun' }, ...ref.projets.map((p) => ({ valeur: p.id, texte: p.nom }))]} />}
      </Carte>

      <Titre>Lignes</Titre>
      {lignes.map((l, i) => {
        const montant = (nombre(l.quantite, false) || 0) * (nombre(l.prix) || 0);
        return (
          <Carte key={l.cle}>
            <View style={[s.ligne, { marginBottom: 4 }]}>
              <T style={{ fontFamily: P.texteGras, color: C.texte2 }}>Ligne {i + 1}</T>
              {lignes.length > 1 && (
                <Pressable onPress={() => setLignes((ls) => ls.filter((x) => x.cle !== l.cle))} accessibilityRole="button" accessibilityLabel={`Retirer la ligne ${i + 1}`}
                  hitSlop={8} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
                  <Icone nom="trash-2" taille={18} couleur={C.danger} />
                </Pressable>
              )}
            </View>
            {ref.articles.length > 0 && (
              <Choix libelle="Article du stock" mode="feuille" valeur={l.article} onChange={(v) => choisirArticle(l.cle, v)}
                options={[{ valeur: null, texte: 'Hors stock (service, transport…)' }, ...ref.articles.map((a) => ({ valeur: a.id, texte: a.nom, detail: a.detail || undefined }))]} />
            )}
            <Champ libelle="Désignation" value={l.designation} onChangeText={(v) => modifier(l.cle, { designation: v })} placeholder="Ex. : câble coaxial 100 m" />
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <View style={{ flex: 1 }}><Champ libelle="Quantité" value={l.quantite} onChangeText={(v) => modifier(l.cle, { quantite: v })} keyboardType="decimal-pad" /></View>
              <View style={{ flex: 1.3 }}><Champ libelle={`Prix unitaire (${devise})`} value={l.prix} onChangeText={(v) => modifier(l.cle, { prix: v })} keyboardType="decimal-pad" placeholder="0,00" /></View>
            </View>
            {montant > 0 && <T style={{ textAlign: 'right', color: C.texte2, fontVariant: ['tabular-nums'] }}>Montant : {fmt(montant, devise)}</T>}
          </Carte>
        );
      })}
      <View style={{ marginBottom: 14 }}>
        <Bouton titre="Ajouter une ligne" icone="plus" variante="clair" onPress={() => setLignes((ls) => [...ls, ligneVide(Math.max(...ls.map((x) => x.cle)) + 1)])} />
      </View>

      <Carte>
        <Champ libelle="Notes pour le fournisseur (facultatif)" value={notes} onChangeText={setNotes} placeholder="Conditions de livraison, contact sur place…" multiline />
        <View style={[s.ligne, { marginBottom: 12 }]}>
          <T style={{ fontFamily: P.texteMoyen }}>Total · {remplies.length} ligne{remplies.length > 1 ? 's' : ''}</T>
          <T accessibilityLiveRegion="polite" style={{ fontFamily: P.titre, fontSize: 20, fontVariant: ['tabular-nums'] }}>{fmt(total, devise)}</T>
        </View>
        <Message texte={erreur} />
        <Bouton titre="Passer la commande" icone="send" charge={occupe === 'commander'} desactive={occupe !== null} onPress={() => enregistrer(true)} />
        <View style={{ marginTop: 8 }}><Bouton titre="Enregistrer en brouillon" variante="clair" charge={occupe === 'brouillon'} desactive={occupe !== null} onPress={() => enregistrer(false)} /></View>
      </Carte>
    </View>
  );
}

/** Facture reçue d'un fournisseur pour une commande : montant attendu proposé, motif demandé en cas d'écart. */
export function FactureFournisseur({ commande, onTermine }: { commande: number; onTermine: (m: string) => void }) {
  const { donnees: c, erreur: erreurChargement } = useDonnees<CommandeDetail>(() => api.get(`/achats/commandes/${commande}`), [commande]);
  const [numero, setNumero] = useState('');
  const [montant, setMontant] = useState<string | null>(null);
  const [echeance, setEcheance] = useState(() => dansJours(30));
  const [motif, setMotif] = useState('');
  const [occupe, setOccupe] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);

  if (!c) return erreurChargement ? <Message texte={erreurChargement} /> : <Chargement />;
  const valeur = montant ?? (c.attendu > 0 ? String(c.attendu).replace('.', ',') : '');
  const ecart = nombre(valeur) - c.attendu;
  const avecEcart = valeur.trim() !== '' && !isNaN(ecart) && Math.abs(ecart) > Math.max(0.01, c.attendu * 0.005);

  async function enregistrer() {
    if (!c) return;
    if (!numero.trim()) { setErreur('Indiquez le numéro de la facture du fournisseur.'); return; }
    if (erreurNombre(valeur)) { setErreur(erreurNombre(valeur)); return; }
    if (!(nombre(valeur) > 0)) { setErreur('Indiquez le montant de la facture.'); return; }
    if (avecEcart && !motif.trim()) { setErreur("Précisez le motif de l'écart."); return; }
    setOccupe(true); setErreur(null);
    try {
      const r = await api.post('/achats/factures', {
        tiers_id: c.fournisseur_id, bon_commande_id: c.id, numero_fournisseur: numero.trim(), date: aujourdhui(), echeance, devise: c.devise,
        montant: String(nombre(valeur)), motif_ecart: avecEcart ? motif.trim() : undefined,
      });
      vibrer('succes');
      onTermine(r.message);
    } catch (e) { setErreur(e instanceof Error ? e.message : 'Enregistrement impossible.'); vibrer('erreur'); }
    finally { setOccupe(false); }
  }

  return (
    <View>
      <Carte>
        <T style={s.gras}>{c.fournisseur}</T>
        <Note>Commande {c.numero} · reste à facturer {fmt(c.attendu, c.devise)}</Note>
      </Carte>
      <Carte>
        <Champ libelle="N° de la facture du fournisseur" value={numero} onChangeText={setNumero} placeholder="Tel qu'il figure sur la facture" autoCapitalize="characters" />
        <Champ libelle={`Montant total (${c.devise})`} value={valeur} onChangeText={setMontant} keyboardType="decimal-pad" placeholder="0,00" />
        {avecEcart && (
          <>
            <Message ton="alerte" texte={`${ecart > 0 ? 'Supérieur' : 'Inférieur'} de ${fmt(Math.abs(ecart), c.devise)} au montant attendu (${fmt(c.attendu, c.devise)}).`} />
            <Champ libelle="Motif de l'écart" value={motif} onChangeText={setMotif} placeholder="Ex. : frais de transport, remise accordée" />
          </>
        )}
        <ChampDate libelle="À payer avant le" valeur={echeance} onChange={setEcheance} min={aujourdhui()} />
        <Note>La facture devient une dette dans l'échéancier : la caisse la paiera.</Note>
        <View style={{ marginTop: 12 }}>
          <Message texte={erreur} />
          <Bouton titre="Enregistrer la facture" icone="check" charge={occupe} onPress={enregistrer} />
        </View>
      </Carte>
    </View>
  );
}
