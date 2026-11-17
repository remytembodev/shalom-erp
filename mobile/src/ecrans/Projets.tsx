// Projets : liste des projets visibles et fiche d'un projet (tâches, jalons, chiffres selon les droits).
import React from 'react';
import { Text, View } from 'react-native';
import { api, fmt, jour } from '../api';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { Badge, Barre, Bouton, Carte, Chargement, Message, Note, P, T, Titre, s } from '../ui';

const TON: Record<string, 'marque' | 'ok' | 'alerte' | 'neutre'> = { 'En cours': 'marque', 'Terminé': 'ok', 'Suspendu': 'alerte' };

/** Liste des projets visibles. */
export function ListeProjets({ aller, version }: { aller: Aller; version: number }) {
  const { donnees, erreur, charge } = useDonnees<any[]>(() => api.get('/projets'), [version]);
  return (
    <View>
      <Message texte={erreur} />
      {charge && !donnees && <Chargement />}
      {donnees?.length === 0 && <Note>Aucun projet.</Note>}
      {donnees?.map((p) => (
        <Carte key={p.id} onPress={() => aller({ nom: 'projet', id: p.id })}>
          <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{p.nom}</T><Badge ton={TON[p.statut] ?? 'neutre'} texte={p.statut} /></View>
          <Note>{[p.client, p.fin ? 'fin prévue ' + jour(p.fin) : null].filter(Boolean).join(' · ')}</Note>
          <Barre pct={p.avancement} />
          <View style={s.ligne}><Note>Avancement {p.avancement} %</Note>{p.retards > 0 && <Badge ton="danger" texte={`${p.retards} tâche(s) en retard`} />}</View>
        </Carte>
      ))}
    </View>
  );
}

/** Fiche d'un projet : tâches, jalons, chiffres selon les droits. */
export function FicheProjet({ id, aller }: { id: number; aller: Aller }) {
  const { donnees: p, erreur, charge } = useDonnees<any>(() => api.get(`/projets/${id}`), [id]);

  if (!p) return charge ? <Chargement /> : <Message texte={erreur} />;
  const f = p.finances;
  return (
    <View>
      <Carte>
        <View style={s.ligne}><T style={[s.gras, { flex: 1, fontSize: 18 }]}>{p.nom}</T><Badge ton={TON[p.statut] ?? 'neutre'} texte={p.statut} /></View>
        <Note>{[p.client, p.chef ? 'Chef de projet : ' + p.chef : null].filter(Boolean).join(' · ')}</Note>
        <Note>{jour(p.debut)} → {jour(p.fin)}</Note>
        <Barre pct={p.avancement} />
        <Note>Avancement {p.avancement} %</Note>
        <View style={{ marginTop: 10 }}><Bouton titre="Voir le diagramme de Gantt" variante="clair" onPress={() => aller({ nom: 'gantt', id })} /></View>
      </Carte>

      {f && (
        <Carte>
          <Titre>Finances ({f.devise})</Titre>
          {f.alerte && <Message ton={f.alerte === 'depasse' ? 'danger' : 'alerte'} texte={f.alerte === 'depasse' ? 'Le budget est dépassé.' : '80 % du budget est consommé.'} />}
          {[['Contrat', f.contrat], ['Facturé', f.facture], ['Encaissé', f.encaisse], ['Budget', f.budget], ['Dépenses', f.depenses], ['Marge (facturé − dépenses)', f.marge]].map(([l, v]) => (
            <View key={l as string} style={[s.ligne, { paddingVertical: 3 }]}><Note>{l}</Note><T style={[s.gras, { fontVariant: ['tabular-nums'] }]}>{fmt(v as number)}</T></View>
          ))}
        </Carte>
      )}

      <Carte>
        <Titre>Tâches</Titre>
        <Note>Touchez une tâche pour changer son état, commenter ou saisir du temps.</Note>
        {p.taches.length === 0 && <Note>Aucune tâche.</Note>}
        {p.taches.map((t: any) => (
          <Carte key={t.id} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ padding: 10, marginBottom: 8 }}>
            <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{t.titre}</T><Badge ton={t.statut === 'Terminé' ? 'ok' : t.statut === 'En cours' ? 'marque' : 'neutre'} texte={t.statut} /></View>
            <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginTop: 4 }}>
              <Note>{[t.responsable ?? 'Non attribuée', t.echeance ? jour(t.echeance) : null].filter(Boolean).join(' · ')}</Note>
              {t.retard && <Badge ton="danger" texte="En retard" />}
              {t.bloquee && <Badge texte="En attente d'une autre tâche" />}
              {t.priorite === 'Haute' && <Badge ton="alerte" texte="Priorité haute" />}
            </View>
          </Carte>
        ))}
      </Carte>

      {p.jalons.length > 0 && (
        <Carte>
          <Titre>Jalons</Titre>
          {p.jalons.map((j: any) => (
            <View key={j.id} style={[s.ligne, { marginBottom: 6 }]}>
              <View style={{ flex: 1 }}><T>{j.nom}</T><Note>{jour(j.echeance)}</Note></View>
              <Badge ton={j.atteint ? 'ok' : 'neutre'} texte={j.atteint ? 'Atteint' : 'À venir'} />
            </View>
          ))}
        </Carte>
      )}
    </View>
  );
}
