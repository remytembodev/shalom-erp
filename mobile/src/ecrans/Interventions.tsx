// Interventions de maintenance : liste (mes interventions, à faire, terminées) et fiche sur site
// (démarrer, rapport, photos, signature du client, envoi du bon). Tout se garde hors ligne et part au retour du réseau.
import React, { useState } from 'react';
import { Image, Linking, Pressable, ScrollView, View } from 'react-native';
import { api, envoyerOuDifferer, Fichier, imageProtegee, peut } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import PaveSignature, { Traits } from '../PaveSignature';
import { choisirPhoto } from '../photo';
import { Badge, Bouton, C, Carte, Champ, Chargement, Choix, Icone, Message, Note, Onglets, P, T, Titre, s } from '../ui';
import { Liste } from '../cadre';
import { InterventionResume , InterventionDetail } from '../types';

type Vue = 'miennes' | 'a_faire' | 'terminees';
const TON: Record<string, 'marque' | 'ok' | 'alerte' | 'neutre'> = { Nouvelle: 'alerte', 'Planifiée': 'marque', 'En cours': 'marque', 'Terminée': 'ok' };
/** « 2026-12-05 14:30 » → « 05/12 à 14:30 ». */
const quand = (d?: string | null) => (d ? `${d.slice(8, 10)}/${d.slice(5, 7)} à ${d.slice(11, 16)}` : null);

/** Liste des interventions (onglet du technicien). */
export function ListeInterventions({ aller, version }: { aller: Aller; version: number }) {
  const tout = peut('maintenance');
  const [vue, setVue] = useState<Vue>(tout ? 'a_faire' : 'miennes');
  const { donnees, erreur, charge, recharger } = useDonnees<InterventionResume[]>(() => api.get(`/interventions?vue=${vue}`), [vue, version]);
  const options: { valeur: Vue; texte: string }[] = [...(tout ? [{ valeur: 'a_faire' as Vue, texte: 'À faire' }] : []), { valeur: 'miennes', texte: 'Les miennes' }, { valeur: 'terminees', texte: 'Terminées' }];
  return (
    <Liste donnees={donnees} charge={charge} recharger={recharger}
      entete={<>
        <Onglets valeur={vue} onChange={setVue} options={options} />
        <Message texte={erreur} />
      </>}
      vide={(
        <View style={{ alignItems: 'center', paddingVertical: 40, gap: 10 }}>
          <View style={{ width: 56, height: 56, borderRadius: 28, backgroundColor: C.bleuClair, alignItems: 'center', justifyContent: 'center' }}><Icone nom="tool" taille={24} couleur={C.bleu} /></View>
          <T style={{ color: C.texte2 }}>{vue === 'terminees' ? 'Aucune intervention terminée.' : 'Aucune intervention à faire.'}</T>
        </View>
      )}
      rendu={(x) => (
        <Carte onPress={() => aller({ nom: 'intervention', id: x.id })} accessibilityLabel={`${x.numero}, ${x.client}, ${x.statut}`} style={{ padding: 14 }}>
          <View style={s.ligne}>
            <View style={{ flex: 1 }}>
              <T style={s.gras} numberOfLines={1}>{x.client}</T>
              <Note>{x.titre}{x.equipement ? ` · ${x.equipement}` : ''}</Note>
            </View>
            <Icone nom="chevron-right" taille={18} couleur={C.doux} />
          </View>
          <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', marginTop: 8 }}>
            <Badge ton={TON[x.statut] ?? 'neutre'} texte={x.statut} />
            {x.priorite === 'Urgente' && x.statut !== 'Terminée' && <Badge ton="danger" texte="Urgent" />}
            {x.retard && <Badge ton="danger" texte="En retard" />}
            {x.delai_depasse && <Badge ton="danger" texte="Délai promis dépassé" />}
            {x.date_prevue && <Badge texte={quand(x.date_prevue)!} />}
            <Badge texte={x.type} />
          </View>
        </Carte>
      )} />
  );
}

/** Fiche d'une intervention sur site. */
export function FicheIntervention({ id, onMessage }: { id: number; onMessage: (m: string) => void }) {
  const { donnees: i, erreur, charge, recharger } = useDonnees<InterventionDetail>(() => api.get(`/interventions/${id}`), [id]);
  const [rapport, setRapport] = useState<string | null>(null);
  const [etat, setEtat] = useState('En service');
  const [traits, setTraits] = useState<Traits>([]);
  const [signataire, setSignataire] = useState('');
  const [envoyer, setEnvoyer] = useState<'oui' | 'non'>('oui');
  const [photo, setPhoto] = useState<Fichier | null>(null);
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function agir(cle: string, action: () => Promise<{ differe: boolean }>, ok: string) {
    setOccupe(cle); setErreurAction(null);
    try {
      const r = await action();
      onMessage(r.differe ? 'Pas de réseau : la saisie sera envoyée à la prochaine connexion.' : ok);
      await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  if (!i) return charge ? <Chargement /> : <Message texte={erreur} />;
  const texteRapport = rapport ?? i.rapport ?? '';
  const aSigner = i.signable || (i.saisissable && i.statut === 'En cours');
  const signatureValide = traits.some((t) => t.length > 1) && signataire.trim() !== '';

  return (
    <View>
      <Carte>
        <View style={s.ligne}><T style={[s.gras, { fontSize: 18, flex: 1 }]}>{i.client}</T><Badge ton={TON[i.statut] ?? 'neutre'} texte={i.statut} /></View>
        <T style={{ marginTop: 4 }}>{i.titre}</T>
        <Note>{[i.numero, i.type, i.date_prevue ? `prévue le ${quand(i.date_prevue)}` : null].filter(Boolean).join(' · ')}</Note>
        <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', marginTop: 8 }}>
          {i.priorite === 'Urgente' && <Badge ton="danger" texte="Urgent" />}
          {i.delai_depasse && <Badge ton="danger" texte="Délai promis dépassé" />}
          <Badge ton={i.couverte ? 'ok' : 'alerte'} texte={i.couverte ? 'Couverte (contrat / garantie)' : 'Facturable'} />
        </View>
        {i.description ? <View style={{ marginTop: 10 }}><Note>Problème signalé</Note><T>{i.description}</T></View> : null}
        <View style={{ marginTop: 10, gap: 6 }}>
          {i.client_detail?.adresse ? <View style={{ flexDirection: 'row', gap: 8 }}><Icone nom="map-pin" taille={16} couleur={C.doux} /><T style={{ flex: 1 }}>{i.client_detail.adresse}</T></View> : null}
          {i.client_detail?.telephone ? (
            <Pressable onPress={() => Linking.openURL(`tel:${i.client_detail.telephone}`)} accessibilityRole="link" style={{ flexDirection: 'row', gap: 8, minHeight: 32, alignItems: 'center' }}>
              <Icone nom="phone" taille={16} couleur={C.bleu} /><T style={{ fontFamily: P.texteMoyen }}>{i.client_detail.contact ? `${i.client_detail.contact} · ` : ''}{i.client_detail.telephone}</T>
            </Pressable>
          ) : null}
          {i.equipement ? <View style={{ flexDirection: 'row', gap: 8 }}><Icone nom="hard-drive" taille={16} couleur={C.doux} /><T style={{ flex: 1 }}>{i.equipement}{i.equipement_detail?.numero_serie ? ` · N° ${i.equipement_detail.numero_serie}` : ''}</T></View> : null}
        </View>
      </Carte>

      <Message texte={erreurAction} />
      {i.saisissable && ['Nouvelle', 'Planifiée'].includes(i.statut) && (
        <View style={{ marginBottom: 12 }}>
          <Bouton titre="Je suis sur place : démarrer" icone="play" charge={occupe === 'demarrer'}
            onPress={() => agir('demarrer', () => envoyerOuDifferer(`/interventions/${id}/demarrer`, {}, `Démarrage : ${i.numero}`), 'Intervention démarrée.')} />
        </View>
      )}

      {(i.saisissable || i.rapport) && (
        <Carte>
          <Titre>Travaux réalisés</Titre>
          {i.saisissable && i.statut !== 'Terminée' ? (
            <>
              <Champ libelle="Rapport" value={texteRapport} onChangeText={setRapport} multiline placeholder="Diagnostic, pièces remplacées, réglages, conseils au client" />
              {i.equipement && <Choix libelle="État de l'équipement" valeur={etat} onChange={setEtat} options={(i.etats_equipement ?? []).map((e: string) => ({ valeur: e, texte: e }))} />}
            </>
          ) : <T>{i.rapport}</T>}
        </Carte>
      )}

      {(i.saisissable || i.photos?.length > 0) && (
        <Carte>
          <Titre>Photos</Titre>
          {i.photos?.length > 0 && (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 10 }}>
              {i.photos.map((p) => { const src = imageProtegee(p.image); return src ? <Image key={p.id} source={src} style={{ width: 96, height: 96, borderRadius: 10, marginRight: 8, backgroundColor: C.traitFin }} accessibilityLabel={p.nom} /> : null; })}
            </ScrollView>
          )}
          {i.saisissable && (photo ? (
            <View style={{ gap: 8 }}>
              <Image source={{ uri: photo.uri }} style={{ width: 96, height: 96, borderRadius: 10 }} accessibilityLabel="Photo à envoyer" />
              <Bouton titre="Envoyer la photo" icone="upload-cloud" charge={occupe === 'photo'}
                onPress={() => agir('photo', async () => { const r = await envoyerOuDifferer(`/interventions/${id}/photos`, {}, `Photo : ${i.numero}`, photo); setPhoto(null); return r; }, 'Photo ajoutée.')} />
              <Bouton titre="Annuler" variante="clair" onPress={() => setPhoto(null)} />
            </View>
          ) : (
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <View style={{ flex: 1 }}><Bouton titre="Photo" icone="camera" variante="clair" onPress={async () => { try { const p = await choisirPhoto('camera', 'intervention'); if (p) setPhoto(p); } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Photo impossible.'); } }} /></View>
              <View style={{ flex: 1 }}><Bouton titre="Galerie" icone="image" variante="clair" onPress={async () => { try { const p = await choisirPhoto('galerie', 'intervention'); if (p) setPhoto(p); } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Photo impossible.'); } }} /></View>
            </View>
          ))}
        </Carte>
      )}

      {i.signee_le ? (
        <Carte>
          <Titre>Bon signé</Titre>
          <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}><Icone nom="check-circle" taille={20} couleur={C.ok} /><T style={{ flex: 1 }}>Signé par {i.signataire} le {quand(i.signee_le)}</T></View>
        </Carte>
      ) : aSigner ? (
        <Carte>
          <Titre>Signature du client</Titre>
          <Note>Faites relire le rapport au client, puis faites-le signer avec le doigt.</Note>
          <View style={{ marginTop: 10 }}><PaveSignature onChange={setTraits} /></View>
          <Champ libelle="Nom du signataire" value={signataire} onChangeText={setSignataire} placeholder="Prénom et nom du client" autoCapitalize="words" />
          {i.client_detail?.email ? (
            <Choix libelle={`Envoyer le bon à ${i.client_detail.email}`} valeur={envoyer} onChange={setEnvoyer} options={[{ valeur: 'oui', texte: 'Oui' }, { valeur: 'non', texte: 'Non' }]} />
          ) : <Note>Le client n'a pas d'adresse e-mail : le bon sera disponible dans l'application web.</Note>}
          <View style={{ marginTop: 6 }}>
            <Bouton titre={i.statut === 'Terminée' ? 'Valider la signature' : 'Terminer et valider la signature'} icone="check" desactive={!signatureValide || (i.statut !== 'Terminée' && !texteRapport.trim())} charge={occupe === 'signature'}
              onPress={() => agir('signature', () => envoyerOuDifferer(`/interventions/${id}/signature`, {
                signataire: signataire.trim(), traits, envoyer: envoyer === 'oui' && !!i.client_detail?.email,
                ...(i.statut !== 'Terminée' ? { rapport: texteRapport.trim(), ...(i.equipement ? { etat_equipement: etat } : {}) } : {}),
              }, `Signature : ${i.numero}`), 'Bon signé.')} />
          </View>
          {i.statut !== 'Terminée' && !texteRapport.trim() && <Note>Rédigez d'abord le rapport ci-dessus.</Note>}
        </Carte>
      ) : null}

      {i.saisissable && i.statut === 'En cours' && (
        <Bouton titre="Terminer sans signature" variante="clair" charge={occupe === 'terminer'} desactive={!texteRapport.trim()}
          onPress={() => agir('terminer', () => envoyerOuDifferer(`/interventions/${id}/terminer`, { rapport: texteRapport.trim(), ...(i.equipement ? { etat_equipement: etat } : {}) }, `Fin : ${i.numero}`), 'Intervention terminée.')} />
      )}
    </View>
  );
}
