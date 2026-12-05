// Tâches : « Mes tâches » (technicien et toute personne qui reçoit des tâches) et fiche d'une tâche
import React, { useState } from 'react';
import { Image, Modal, Pressable, View } from 'react-native';
import { api, envoyerOuDifferer, Fichier, fmt, imageProtegee, jour, pluriel } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { choisirPhoto } from '../photo';
import { Badge, Bouton, C, Carte, Champ, Chargement, Choix, Icone, Message, Note, Onglets, P, T, Titre, s } from '../ui';
import { Liste } from '../cadre';
import { MesTaches as MesTachesApi, TacheResume , Photo, Tache } from '../types';

/** « Mes tâches » groupées par urgence (onglet du technicien). */
export function MesTaches({ aller, version }: { aller: Aller; version: number }) {
  const [vue, setVue] = useState<'ouvertes' | 'terminees'>('ouvertes');
  const { donnees, erreur, charge, recharger } = useDonnees<MesTachesApi>(() => api.get(`/mes-taches?vue=${vue}`), [vue, version]);
  // Les groupes (en retard, aujourd'hui…) deviennent des lignes de titre dans une seule liste
  const lignes: ({ titre: string; nb: number } | TacheResume)[] | undefined = donnees?.groupes.flatMap((g) => [{ titre: g.titre, nb: g.taches.length }, ...g.taches]);
  return (
    <Liste donnees={lignes} charge={charge} recharger={recharger} cle={(x) => ('id' in x ? `t${x.id}` : `g${x.titre}`)}
      entete={<>
        <Onglets valeur={vue} onChange={setVue} options={[{ valeur: 'ouvertes', texte: 'À faire' }, { valeur: 'terminees', texte: 'Terminées' }]} />
        <Message texte={erreur} />
      </>}
      vide={(
        <View style={{ alignItems: 'center', paddingVertical: 40, gap: 10 }}>
          <View style={{ width: 56, height: 56, borderRadius: 28, backgroundColor: C.bleuClair, alignItems: 'center', justifyContent: 'center' }}><Icone nom="check-square" taille={24} couleur={C.bleu} /></View>
          <T style={{ color: C.texte2 }}>{vue === 'ouvertes' ? 'Aucune tâche à faire.' : 'Aucune tâche terminée.'}</T>
        </View>
      )}
      rendu={(x) => !('id' in x)
        ? <T style={{ fontFamily: P.titre, fontSize: 14, color: x.titre === 'En retard' ? C.danger : C.texte2, marginTop: 6, marginBottom: 8, textTransform: 'uppercase', letterSpacing: 0.5 }}>{x.titre} · {x.nb}</T>
        : (
            <Carte onPress={() => aller({ nom: 'tache', id: x.id })} accessibilityLabel={`${x.titre}, ${x.statut}`} style={{ padding: 14 }}>
              <View style={s.ligne}>
                <View style={{ flex: 1 }}>
                  <T style={s.gras} numberOfLines={2}>{x.titre}</T>
                  <Note>{[x.lieu, x.projet].filter(Boolean).join(' · ')}</Note>
                </View>
                <Icone nom="chevron-right" taille={18} couleur={C.doux} />
              </View>
              <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', marginTop: 8 }}>
                <Badge ton={x.statut === 'Terminé' ? 'ok' : x.retard ? 'danger' : x.statut === 'En cours' ? 'marque' : 'neutre'} texte={`${x.statut}${x.echeance ? ' · ' + jour(x.echeance) : ''}`} />
                {x.bloquee && <Badge ton="alerte" texte="En attente" />}
                {x.priorite === 'Haute' && x.statut !== 'Terminé' && <Badge ton="danger" texte="Prioritaire" />}
                {x.photos > 0 && <Badge texte={pluriel(x.photos, 'photo(s)')} />}
              </View>
            </Carte>
          )} />
  );
}

/** Fiche d'une tâche : état, photos d'intervention, commentaires, temps passé. */
export default function FicheTache({ id, statuts, aller, onMessage }: { id: number; statuts: string[]; aller: Aller; onMessage: (m: string) => void }) {
  const { donnees: t, erreur, charge, recharger } = useDonnees<Tache>(() => api.get(`/taches/${id}`), [id]);
  const [commentaire, setCommentaire] = useState('');
  const [heures, setHeures] = useState('');
  const [note, setNote] = useState('');
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  const [photo, setPhoto] = useState<Fichier | null>(null);
  const [legende, setLegende] = useState('');
  const [agrandie, setAgrandie] = useState<(Photo & { source: ReturnType<typeof imageProtegee> }) | null>(null);

  async function prendre(source: 'camera' | 'galerie') {
    setErreurAction(null);
    try { const p = await choisirPhoto(source, 'intervention'); if (p) setPhoto(p); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Photo impossible.'); }
  }

  async function agir(cle: string, action: () => Promise<{ differe: boolean } | void>, ok: string) {
    setOccupe(cle); setErreurAction(null);
    try {
      const r = await action();
      onMessage(r && r.differe ? 'Pas de réseau : la saisie sera envoyée à la prochaine connexion.' : ok);
      await recharger();
    } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); }
    finally { setOccupe(null); }
  }

  if (!t) return charge ? <Chargement /> : <Message texte={erreur} />;
  return (
    <View>
      <Carte>
        <T style={[s.gras, { fontSize: 18 }]}>{t.titre}</T>
        <Note>{[t.projet, t.phase].filter(Boolean).join(' · ')}</Note>
        {!t.projet_visible && t.lieu && (
          <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-start', marginTop: 6 }}>
            <Icone nom="map-pin" taille={16} couleur={C.doux} /><T style={{ flex: 1, fontSize: 14 }}>{[t.lieu.client, t.lieu.adresse].filter(Boolean).join(' · ')}</T>
          </View>
        )}
        <Note>Responsable : {t.responsable ?? 'non attribuée'}</Note>
        <Note>{jour(t.debut)} → {jour(t.echeance)}</Note>
        <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', marginTop: 6 }}>
          <Badge ton={t.statut === 'Terminé' ? 'ok' : 'marque'} texte={t.statut} />
          {t.retard && <Badge ton="danger" texte="En retard" />}
          {t.priorite === 'Haute' && <Badge ton="alerte" texte="Priorité haute" />}
        </View>
        {t.projet_visible && <View style={{ marginTop: 10 }}><Bouton titre="Voir le projet" variante="clair" onPress={() => aller({ nom: 'projet', id: t.projet_id })} /></View>}
      </Carte>
      {t.bloquee && t.precedente && (
        <Carte onPress={t.precedente.ouvrable ? () => aller({ nom: 'tache', id: t.precedente!.id }) : undefined} style={{ backgroundColor: C.alerteFond, borderColor: C.alerteBord }}>
          <T style={{ color: C.alerte }}>En attente de « {t.precedente.titre} », pas encore terminée.</T>
        </Carte>
      )}
      <Message texte={erreurAction} />

      {t.modifiable && (
        <Carte>
          <Choix libelle="État de la tâche" valeur={t.statut} options={statuts.map((x) => ({ valeur: x, texte: x }))}
            onChange={(v) => v !== t.statut && agir('statut', () => api.post(`/taches/${id}`, { statut: v }), 'Tâche mise à jour.')} />
        </Carte>
      )}

      <Carte>
        <Titre>Photos d'intervention</Titre>
        {t.photos.length === 0 && !photo && <Note>Aucune photo.</Note>}
        {t.photos.length > 0 && (
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 10 }}>
            {t.photos.map((p) => {
              const source = imageProtegee(p.image);
              return (
                <Pressable key={p.id} onPress={() => setAgrandie({ ...p, source })} accessibilityRole="imagebutton" accessibilityLabel={`Photo : ${p.nom}`}
                  style={{ width: '31%', aspectRatio: 1, borderRadius: 10, overflow: 'hidden', backgroundColor: C.traitFin }}>
                  {source && <Image source={source} style={{ width: '100%', height: '100%' }} resizeMode="cover" />}
                </Pressable>
              );
            })}
          </View>
        )}
        {t.modifiable && (photo ? (
          <View>
            <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center', marginBottom: 10 }}>
              <Image source={{ uri: photo.uri }} style={{ width: 72, height: 72, borderRadius: 10, backgroundColor: C.traitFin }} accessibilityLabel="Aperçu de la photo" />
              <View style={{ flex: 1 }}><Bouton titre="Changer" variante="clair" icone="refresh-cw" onPress={() => prendre('camera')} /></View>
            </View>
            <Champ libelle="Légende (facultatif)" value={legende} onChangeText={setLegende} placeholder="Avant travaux, câblage terminé…" />
            <Bouton titre="Envoyer la photo" icone="upload-cloud" charge={occupe === 'photo'}
              onPress={() => agir('photo', async () => {
                const r = await envoyerOuDifferer(`/taches/${id}/photos`, legende.trim() ? { legende: legende.trim() } : {}, `Photo : ${t.titre}`, photo);
                setPhoto(null); setLegende(''); return r;
              }, 'Photo ajoutée.')} />
          </View>
        ) : (
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <View style={{ flex: 1 }}><Bouton titre="Photo" icone="camera" onPress={() => prendre('camera')} /></View>
            <View style={{ flex: 1 }}><Bouton titre="Galerie" variante="clair" icone="image" onPress={() => prendre('galerie')} /></View>
          </View>
        ))}
      </Carte>
      <Modal visible={!!agrandie} transparent animationType="fade" onRequestClose={() => setAgrandie(null)}>
        <Pressable onPress={() => setAgrandie(null)} accessibilityRole="button" accessibilityLabel="Fermer la photo" style={{ flex: 1, backgroundColor: 'rgba(0,0,0,.92)', justifyContent: 'center', padding: 16 }}>
          {agrandie?.source && <Image source={agrandie.source} style={{ width: '100%', height: '75%' }} resizeMode="contain" />}
          {agrandie && <T style={{ color: '#fff', textAlign: 'center', marginTop: 12 }}>{agrandie.nom} · {agrandie.auteur}</T>}
        </Pressable>
      </Modal>

      <Carte>
        <Titre>Commentaires</Titre>
        {t.commentaires.length === 0 && <Note>Aucun commentaire.</Note>}
        {t.commentaires.map((c) => (
          <View key={c.id} style={{ marginBottom: 10 }}>
            <View style={{ flexDirection: 'row', gap: 6, alignItems: 'baseline' }}><T style={s.gras}>{c.auteur}</T><Note>{c.date}</Note></View>
            <T>{c.texte}</T>
          </View>
        ))}
        <Champ libelle="Ajouter un commentaire" placeholder="Où en est la tâche, un point à signaler…" value={commentaire} onChangeText={setCommentaire} multiline />
        <Bouton titre="Publier" variante="clair" charge={occupe === 'commentaire'} desactive={!commentaire.trim()}
          onPress={() => agir('commentaire', async () => { const r = await envoyerOuDifferer(`/taches/${id}/commentaires`, { texte: commentaire.trim() }, `Commentaire : ${t.titre}`); setCommentaire(''); return r; }, 'Commentaire ajouté.')} />
      </Carte>

      <Carte>
        <Titre>Temps passé — {fmt(t.heures_total)} h</Titre>
        {t.modifiable && (
          <View style={{ marginBottom: 10 }}>
            <Champ libelle="Heures aujourd'hui" value={heures} onChangeText={setHeures} keyboardType="decimal-pad" placeholder="2,5" />
            <Champ libelle="Note (facultatif)" placeholder="Ex. : câblage du 1er étage" value={note} onChangeText={setNote} />
            <Bouton titre="Enregistrer le temps" variante="clair" charge={occupe === 'temps'} desactive={!heures.trim()}
              onPress={() => agir('temps', async () => {
                const r = await envoyerOuDifferer(`/taches/${id}/temps`, { heures: heures.trim(), ...(note.trim() ? { note: note.trim() } : {}) }, `Temps passé : ${t.titre}`);
                setHeures(''); setNote(''); return r;
              }, 'Temps enregistré.')} />
          </View>
        )}
        {t.temps.length === 0 && <Note>Aucun temps saisi.</Note>}
        {t.temps.map((x) => (
          <View key={x.id} style={[s.ligne, { paddingVertical: 3 }]}>
            <Note>{jour(x.date)} · {x.auteur}{x.note ? ' · ' + x.note : ''}</Note><T style={{ fontVariant: ['tabular-nums'] }}>{fmt(x.heures)} h</T>
          </View>
        ))}
      </Carte>
    </View>
  );
}
