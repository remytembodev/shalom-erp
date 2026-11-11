import React, { useState } from 'react';
import { Text, View } from 'react-native';
import { api, envoyerOuDifferer, fmt, jour } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Bouton, Carte, Champ, Chargement, Choix, Message, Note, s, Titre } from '../ui';

export default function FicheTache({ id, statuts, aller, onMessage }: { id: number; statuts: string[]; aller: Aller; onMessage: (m: string) => void }) {
  const { donnees: t, erreur, charge, recharger } = useDonnees<any>(() => api.get(`/taches/${id}`), [id]);
  const [commentaire, setCommentaire] = useState('');
  const [heures, setHeures] = useState('');
  const [note, setNote] = useState('');
  const [occupe, setOccupe] = useState<string | null>(null);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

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
        <Text style={[s.gras, { fontSize: 18 }]}>{t.titre}</Text>
        <Note>{[t.projet, t.phase].filter(Boolean).join(' · ')}</Note>
        <Note>Responsable : {t.responsable ?? 'non attribuée'}</Note>
        <Note>{jour(t.debut)} → {jour(t.echeance)}</Note>
        <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', marginTop: 6 }}>
          <Badge ton={t.statut === 'Terminé' ? 'ok' : 'marque'} texte={t.statut} />
          {t.retard && <Badge ton="danger" texte="En retard" />}
          {t.priorite === 'Haute' && <Badge ton="alerte" texte="Priorité haute" />}
        </View>
        <View style={{ marginTop: 10 }}><Bouton titre="Voir le projet" variante="clair" onPress={() => aller({ nom: 'projet', id: t.projet_id })} /></View>
      </Carte>
      {t.bloquee && t.precedente && (
        <Carte onPress={() => aller({ nom: 'tache', id: t.precedente.id })} style={{ backgroundColor: '#fff3d6' }}>
          <Text style={{ color: '#6b4700' }}>Cette tâche dépend de « {t.precedente.titre} », qui n'est pas encore terminée. Touchez pour l'ouvrir.</Text>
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
        <Titre>Commentaires</Titre>
        {t.commentaires.length === 0 && <Note>Aucun commentaire.</Note>}
        {t.commentaires.map((c: any) => (
          <View key={c.id} style={{ marginBottom: 10 }}>
            <View style={{ flexDirection: 'row', gap: 6, alignItems: 'baseline' }}><Text style={s.gras}>{c.auteur}</Text><Note>{c.date}</Note></View>
            <Text>{c.texte}</Text>
          </View>
        ))}
        <Champ libelle="Ajouter un commentaire" value={commentaire} onChangeText={setCommentaire} multiline />
        <Bouton titre="Publier" charge={occupe === 'commentaire'} desactive={!commentaire.trim()}
          onPress={() => agir('commentaire', async () => { const r = await envoyerOuDifferer(`/taches/${id}/commentaires`, { texte: commentaire.trim() }, `Commentaire : ${t.titre}`); setCommentaire(''); return r; }, 'Commentaire ajouté.')} />
      </Carte>

      <Carte>
        <Titre>Temps passé — {fmt(t.heures_total)} h</Titre>
        {t.modifiable && (
          <View style={{ marginBottom: 10 }}>
            <Champ libelle="Heures aujourd'hui" value={heures} onChangeText={setHeures} keyboardType="decimal-pad" placeholder="2,5" />
            <Champ libelle="Note (facultatif)" value={note} onChangeText={setNote} />
            <Bouton titre="Enregistrer le temps" variante="clair" charge={occupe === 'temps'} desactive={!heures.trim()}
              onPress={() => agir('temps', async () => {
                const r = await envoyerOuDifferer(`/taches/${id}/temps`, { heures: heures.trim(), ...(note.trim() ? { note: note.trim() } : {}) }, `Temps passé : ${t.titre}`);
                setHeures(''); setNote(''); return r;
              }, 'Temps enregistré.')} />
          </View>
        )}
        {t.temps.length === 0 && <Note>Aucun temps saisi.</Note>}
        {t.temps.map((x: any) => (
          <View key={x.id} style={[s.ligne, { paddingVertical: 3 }]}>
            <Note>{jour(x.date)} · {x.auteur}{x.note ? ' · ' + x.note : ''}</Note><Text style={{ fontVariant: ['tabular-nums'] }}>{fmt(x.heures)} h</Text>
          </View>
        ))}
      </Carte>
    </View>
  );
}
