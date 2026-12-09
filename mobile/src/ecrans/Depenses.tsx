// Demandes de dépense : liste, validation et décaissement selon les droits, nouvelle demande avec justificatif photo.
import * as ImagePicker from 'expo-image-picker';
import React, { useState } from 'react';
import { Image, Platform, Pressable, View } from 'react-native';
import { api, envoyerOuDifferer, Fichier, fmt, jour, lireNombre, peut } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Bouton, C, Carte, Champ, Choix, Icone, Message, Note, P, T, s } from '../ui';
import { Liste } from '../cadre';
import { CompteTresorerie, Demande , Reference } from '../types';

const TON: Record<string, 'alerte' | 'marque' | 'danger' | 'ok'> = { 'En attente': 'alerte', 'Approuvée': 'marque', 'Rejetée': 'danger', 'Payée': 'ok' };

/** Demandes de dépense avec validation et décaissement selon les droits. */
export function ListeDemandes({ aller, version, onMessage }: { aller: Aller; version: number; onMessage: (m: string) => void }) {
  const { donnees, erreur, charge, recharger } = useDonnees<Demande[]>(() => api.get('/demandes'), [version]);
  const [occupe, setOccupe] = useState<number | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  const [rejet, setRejet] = useState<number | null>(null);
  const [motifRejet, setMotifRejet] = useState('');
  const [aPayer, setAPayer] = useState<number | null>(null);
  const [compte, setCompte] = useState<number | null>(null);
  const { donnees: comptes } = useDonnees<CompteTresorerie[]>(() => (peut('tresorerie', 'w') ? api.get('/comptes') : Promise.resolve([])), [version]);

  async function decaisser(id: number) {
    if (!compte) { setErreurAction('Choisissez le compte à débiter.'); return; }
    setOccupe(id); setErreurAction(null);
    try { const r = await api.post(`/demandes/${id}/payer`, { compte_id: compte }); onMessage(r.message); setAPayer(null); setCompte(null); await recharger(); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Décaissement impossible.'); }
    finally { setOccupe(null); }
  }

  async function decider(id: number, decision: string) {
    setOccupe(id); setErreurAction(null);
    try {
      await api.post(`/demandes/${id}/decision`, { decision, ...(decision === 'Rejetée' && motifRejet.trim() ? { motif_rejet: motifRejet.trim() } : {}) });
      onMessage(`Demande ${decision.toLowerCase()}.`); setRejet(null); setMotifRejet(''); await recharger();
    }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }


  return (
    <Liste donnees={donnees} charge={charge} recharger={recharger} vide="Aucune demande." entete={<Message texte={erreur ?? erreurAction} />}
      rendu={(d) => (
        <Carte>
          <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{fmt(d.montant, d.devise)}</T><Badge ton={TON[d.statut] ?? 'alerte'} texte={d.statut} /></View>
          <T>{d.motif}</T>
          {d.justificatif && <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 4 }}><Icone nom="paperclip" taille={14} couleur={C.texte2} /><Note>Justificatif joint</Note></View>}
          {!!d.motif_rejet && <T style={{ fontSize: 13, color: C.danger, marginTop: 4 }}>Rejet : {d.motif_rejet}</T>}
          <Note>{[jour(d.date), d.demandeur, d.projet].filter(Boolean).join(' · ')}</Note>
          {d.statut === 'En attente' && peut('valider') && d.validable === false && <Note>Votre demande : un autre valideur doit l'approuver.</Note>}
          {d.statut === 'Approuvée' && !!d.refus_decaissement && <View style={{ marginTop: 6 }}><Note>{d.refus_decaissement}</Note></View>}
          {d.statut === 'Approuvée' && d.decaissable && (aPayer === d.id ? (
            <View style={{ marginTop: 10 }}>
              <Choix libelle="Compte à débiter" mode="feuille" valeur={compte} onChange={setCompte}
                options={(comptes ?? []).map((c) => ({ valeur: c.id, texte: `${c.nom} (${c.devise})`, detail: `Solde ${fmt(c.solde, c.devise)}` }))} />
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => { setAPayer(null); setCompte(null); }} /></View>
                <View style={{ flex: 1 }}><Bouton titre="Décaisser" charge={occupe === d.id} onPress={() => decaisser(d.id)} /></View>
              </View>
            </View>
          ) : <View style={{ marginTop: 10 }}><Bouton titre={`Décaisser ${fmt(d.montant, d.devise)}`} variante="clair" icone="log-out" onPress={() => { setAPayer(d.id); setCompte(null); }} /></View>)}
          {d.statut === 'En attente' && peut('valider') && d.validable !== false && (rejet === d.id ? (
            <View style={{ marginTop: 10 }}>
              <Champ libelle="Motif du rejet (transmis au demandeur)" placeholder="Ex. : montant trop élevé, joindre un devis" value={motifRejet} onChangeText={setMotifRejet} autoFocus />
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <View style={{ flex: 1 }}><Bouton titre="Annuler" variante="clair" onPress={() => { setRejet(null); setMotifRejet(''); }} /></View>
                <View style={{ flex: 1 }}><Bouton titre="Confirmer le rejet" variante="danger" charge={occupe === d.id} onPress={() => decider(d.id, 'Rejetée')} /></View>
              </View>
            </View>
          ) : (
            <View style={{ flexDirection: 'row', gap: 8, marginTop: 10 }}>
              <View style={{ flex: 1 }}><Bouton titre="Approuver" variante="plein" charge={occupe === d.id} onPress={() => decider(d.id, 'Approuvée')} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Rejeter" variante="danger" desactive={occupe === d.id} onPress={() => setRejet(d.id)} /></View>
            </View>
          ))}
        </Carte>
      )} />
  );
}

/** Nouvelle demande de dépense avec justificatif photo (même hors ligne). */
export function NouvelleDemande({ reference, onTermine }: { reference: Reference; onTermine: (message: string) => void }) {
  const [montant, setMontant] = useState('');
  const [devise, setDevise] = useState('USD');
  const [motif, setMotif] = useState('');
  const [projet, setProjet] = useState<number | null>(null);
  const [poste, setPoste] = useState<string | null>(null);
  const [categorie, setCategorie] = useState<number | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [charge, setCharge] = useState(false);
  const [photo, setPhoto] = useState<Fichier | null>(null);

  /** Photo du devis ou du reçu : appareil photo, ou galerie sur le web et en secours. */
  async function prendrePhoto(source: 'camera' | 'galerie') {
    setErreur(null);
    try {
      if (source === 'camera') {
        const droit = await ImagePicker.requestCameraPermissionsAsync();
        if (!droit.granted) { setErreur("L'accès à l'appareil photo a été refusé. Autorisez-le dans les réglages du téléphone, ou choisissez une photo existante."); return; }
      }
      const options: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 0.6, allowsEditing: false };
      const r = source === 'camera' ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
      if (r.canceled || !r.assets?.length) return;
      const a = r.assets[0];
      const type = a.mimeType ?? 'image/jpeg';
      setPhoto({ uri: a.uri, nom: a.fileName ?? `justificatif.${type.split('/')[1] ?? 'jpg'}`, type });
    } catch {
      setErreur("Impossible d'ouvrir l'appareil photo sur cet appareil.");
    }
  }

  async function envoyer() {
    const lu = lireNombre(montant);
    if (lu.erreur !== undefined) { setErreur(lu.erreur); return; }
    const m = lu.n;
    if (!(m > 0) || !motif.trim()) { setErreur('Indiquez un montant supérieur à zéro et un motif.'); return; }
    setCharge(true); setErreur(null);
    try {
      const corps: Record<string, string | number> = { montant: m, devise, motif: motif.trim() };
      if (projet) corps.projet_id = projet;
      if (projet && poste) corps.poste = poste;
      if (categorie) corps.categorie_id = categorie;
      const r = await envoyerOuDifferer('/demandes', corps, `Demande de dépense : ${motif.trim()}`, photo ?? undefined);
      onTermine(r.differe ? 'Pas de réseau : la demande sera envoyée à la prochaine connexion.'
        : r.donnees.statut === 'Approuvée' ? 'Demande enregistrée et approuvée.' : 'Demande envoyée pour validation.');
    } catch (e) { setErreur(e instanceof Error ? e.message : 'Envoi impossible.'); }
    finally { setCharge(false); }
  }

  return (
    <Carte>
      <Message texte={erreur} />
      <Champ libelle="Montant" placeholder="0,00" value={montant} onChangeText={setMontant} keyboardType="decimal-pad" />
      <Choix libelle="Devise" valeur={devise} onChange={setDevise} options={reference.devises.map((d: string) => ({ valeur: d, texte: d }))} />
      <Champ libelle="Motif" placeholder="Ex. : location d’une nacelle pour la pose" value={motif} onChangeText={setMotif} multiline />
      <Choix libelle="Catégorie" valeur={categorie} onChange={setCategorie} options={[{ valeur: null, texte: 'Aucune' }, ...reference.categories.map((c) => ({ valeur: c.id, texte: c.nom }))]} />
      <Choix libelle="Projet" valeur={projet} onChange={setProjet} options={[{ valeur: null, texte: 'Aucun' }, ...reference.projets.map((p) => ({ valeur: p.id, texte: p.nom }))]} />
      {projet !== null && <Choix libelle="Poste budgétaire" valeur={poste} onChange={setPoste} options={[{ valeur: null, texte: 'Non précisé' }, ...reference.postes.map((p: string) => ({ valeur: p, texte: p }))]} />}
      <T style={s.libelle}>Justificatif (facultatif)</T>
      {photo ? (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 8, marginBottom: 14 }}>
          <Image source={{ uri: photo.uri }} style={{ width: 72, height: 72, borderRadius: 12, backgroundColor: C.traitFin }} accessibilityLabel="Aperçu du justificatif" />
          <View style={{ flex: 1, gap: 2 }}><T style={{ fontFamily: P.texteMoyen, fontSize: 14 }} numberOfLines={1}>{photo.nom}</T><Note>Sera envoyé avec la demande</Note></View>
          <Pressable onPress={() => setPhoto(null)} accessibilityRole="button" accessibilityLabel="Retirer le justificatif" style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="x" couleur={C.texte2} />
          </Pressable>
        </View>
      ) : (
        <View style={{ flexDirection: 'row', gap: 8, marginTop: 8, marginBottom: 14 }}>
          {Platform.OS !== 'web' && (
            <Pressable onPress={() => prendrePhoto('camera')} accessibilityRole="button" accessibilityLabel="Prendre une photo du justificatif"
              style={({ pressed }) => [{ flex: 1, minHeight: 64, borderRadius: 12, borderWidth: 1.5, borderStyle: 'dashed', borderColor: C.pointille, alignItems: 'center', justifyContent: 'center', gap: 4 }, pressed && { opacity: 0.7 }]}>
              <Icone nom="camera" couleur={C.bleu} /><T style={{ fontSize: 13, fontFamily: P.texteMoyen }}>Prendre une photo</T>
            </Pressable>
          )}
          <Pressable onPress={() => prendrePhoto('galerie')} accessibilityRole="button" accessibilityLabel="Choisir une photo existante"
            style={({ pressed }) => [{ flex: 1, minHeight: 64, borderRadius: 12, borderWidth: 1.5, borderStyle: 'dashed', borderColor: C.pointille, alignItems: 'center', justifyContent: 'center', gap: 4 }, pressed && { opacity: 0.7 }]}>
            <Icone nom="image" couleur={C.bleu} /><T style={{ fontSize: 13, fontFamily: P.texteMoyen }}>Choisir une photo</T>
          </Pressable>
        </View>
      )}
      <View style={{ height: 10 }} />
      <Bouton titre="Envoyer la demande" onPress={envoyer} charge={charge} />
    </Carte>
  );
}
