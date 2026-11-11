import React, { useState } from 'react';
import { Text, View } from 'react-native';
import { api, fmt, jour } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Barre, Carte, Chargement, Choix, Message, Note, s, Titre } from '../ui';

const TON: Record<string, 'marque' | 'ok' | 'alerte' | 'neutre'> = { 'En cours': 'marque', 'Terminé': 'ok', 'Suspendu': 'alerte' };

export function ListeProjets({ aller, version }: { aller: Aller; version: number }) {
  const { donnees, erreur, charge } = useDonnees<any[]>(() => api.get('/projets'), [version]);
  return (
    <View>
      <Message texte={erreur} />
      {charge && !donnees && <Chargement />}
      {donnees?.length === 0 && <Note>Aucun projet.</Note>}
      {donnees?.map((p) => (
        <Carte key={p.id} onPress={() => aller({ nom: 'projet', id: p.id })}>
          <View style={s.ligne}><Text style={[s.gras, { flex: 1 }]}>{p.nom}</Text><Badge ton={TON[p.statut] ?? 'neutre'} texte={p.statut} /></View>
          <Note>{[p.client, p.fin ? 'fin prévue ' + jour(p.fin) : null].filter(Boolean).join(' · ')}</Note>
          <Barre pct={p.avancement} />
          <View style={s.ligne}><Note>Avancement {p.avancement} %</Note>{p.retards > 0 && <Badge ton="danger" texte={`${p.retards} tâche(s) en retard`} />}</View>
        </Carte>
      ))}
    </View>
  );
}

export function FicheProjet({ id, statuts, onMessage }: { id: number; statuts: string[]; onMessage: (m: string) => void }) {
  const { donnees: p, erreur, charge, recharger } = useDonnees<any>(() => api.get(`/projets/${id}`), [id]);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  async function changer(tache: number, statut: string) {
    setErreurAction(null);
    try { await api.post(`/taches/${tache}`, { statut }); onMessage('Tâche mise à jour.'); await recharger(); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Mise à jour impossible.'); }
  }

  if (!p) return charge ? <Chargement /> : <Message texte={erreur} />;
  const f = p.finances;
  return (
    <View>
      <Carte>
        <View style={s.ligne}><Text style={[s.gras, { flex: 1, fontSize: 18 }]}>{p.nom}</Text><Badge ton={TON[p.statut] ?? 'neutre'} texte={p.statut} /></View>
        <Note>{[p.client, p.chef ? 'Chef de projet : ' + p.chef : null].filter(Boolean).join(' · ')}</Note>
        <Note>{jour(p.debut)} → {jour(p.fin)}</Note>
        <Barre pct={p.avancement} />
        <Note>Avancement {p.avancement} %</Note>
      </Carte>
      <Message texte={erreurAction} />

      {f && (
        <Carte>
          <Titre>Finances ({f.devise})</Titre>
          {f.alerte && <Message ton={f.alerte === 'depasse' ? 'danger' : 'alerte'} texte={f.alerte === 'depasse' ? 'Le budget est dépassé.' : '80 % du budget est consommé.'} />}
          {[['Contrat', f.contrat], ['Facturé', f.facture], ['Encaissé', f.encaisse], ['Budget', f.budget], ['Dépenses', f.depenses], ['Marge (facturé − dépenses)', f.marge]].map(([l, v]) => (
            <View key={l as string} style={[s.ligne, { paddingVertical: 3 }]}><Note>{l}</Note><Text style={[s.gras, { fontVariant: ['tabular-nums'] }]}>{fmt(v as number)}</Text></View>
          ))}
        </Carte>
      )}

      <Carte>
        <Titre>Tâches</Titre>
        {p.taches.length === 0 && <Note>Aucune tâche.</Note>}
        {p.taches.map((t: any) => (
          <View key={t.id} style={{ marginBottom: 12, paddingBottom: 10, borderBottomWidth: 1, borderBottomColor: '#edf1ef' }}>
            <Text style={s.gras}>{t.titre}</Text>
            <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginVertical: 4 }}>
              <Note>{[t.responsable ?? 'Non attribuée', t.echeance ? jour(t.echeance) : null].filter(Boolean).join(' · ')}</Note>
              {t.retard && <Badge ton="danger" texte="En retard" />}
              {t.priorite === 'Haute' && <Badge ton="alerte" texte="Priorité haute" />}
            </View>
            {t.modifiable
              ? <Choix libelle="État" valeur={t.statut} onChange={(v) => v !== t.statut && changer(t.id, v)} options={statuts.map((x) => ({ valeur: x, texte: x }))} />
              : <Badge ton={t.statut === 'Terminé' ? 'ok' : 'neutre'} texte={t.statut} />}
          </View>
        ))}
      </Carte>

      {p.jalons.length > 0 && (
        <Carte>
          <Titre>Jalons</Titre>
          {p.jalons.map((j: any) => (
            <View key={j.id} style={[s.ligne, { marginBottom: 6 }]}>
              <View style={{ flex: 1 }}><Text>{j.nom}</Text><Note>{jour(j.echeance)}</Note></View>
              <Badge ton={j.atteint ? 'ok' : 'neutre'} texte={j.atteint ? 'Atteint' : 'À venir'} />
            </View>
          ))}
        </Carte>
      )}
    </View>
  );
}
