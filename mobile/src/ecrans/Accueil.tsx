import React from 'react';
import { Text, View } from 'react-native';
import { fmt, jour } from '../api';
import { Aller } from '../nav';
import { Badge, Barre, Bouton, Carte, Message, Note, s, Titre } from '../ui';

export default function Accueil({ d, aller, charge }: { d: any; aller: Aller; charge: boolean }) {
  const t = d.tresorerie;
  return (
    <View>
      <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
        <View style={{ flex: 1 }}><Bouton titre="Rechercher" variante="clair" onPress={() => aller({ nom: 'recherche' })} /></View>
        <View style={{ flex: 1 }}><Bouton titre="Calendrier" variante="clair" onPress={() => aller({ nom: 'calendrier' })} /></View>
        {charge && <View style={{ flex: 1 }}><Bouton titre="Charge" variante="clair" onPress={() => aller({ nom: 'charge' })} /></View>}
      </View>
      {d.alertes.map((a: string, i: number) => <Message key={i} texte={a} ton="alerte" />)}

      {t && (
        <Carte>
          <Titre>Trésorerie</Titre>
          <Text style={s.chiffre}>{fmt(t.total_usd, 'USD')}</Text>
          <Note>Tous comptes, au taux du jour</Note>
          <View style={[s.ligne, { marginTop: 10 }]}><Note>Encaissé ce mois</Note><Text style={s.gras}>{fmt(t.entrees_mois)}</Text></View>
          <View style={s.ligne}><Note>Décaissé ce mois</Note><Text style={s.gras}>{fmt(t.sorties_mois)}</Text></View>
          <View style={s.ligne}><Note>À recouvrer</Note><Text style={s.gras}>{fmt(t.a_recouvrer_usd)}</Text></View>
          {t.nb_en_retard > 0 && <View style={{ marginTop: 6 }}><Badge ton="danger" texte={`${t.nb_en_retard} facture(s) en retard : ${fmt(t.en_retard_usd, 'USD')}`} /></View>}
          <View style={{ marginTop: 10 }}>
            {t.comptes.map((c: any) => (
              <View key={c.id} style={[s.ligne, { paddingVertical: 4 }]}>
                <Text style={{ flex: 1 }}>{c.nom}{c.alerte ? ' ⚠' : ''}</Text><Text style={{ fontVariant: ['tabular-nums'] }}>{fmt(c.solde, c.devise)}</Text>
              </View>
            ))}
          </View>
        </Carte>
      )}

      <Carte>
        <Titre>Relances à faire</Titre>
        {d.relances.length === 0 && <Note>Aucune relance en attente.</Note>}
        {d.relances.map((r: any) => (
          <Carte key={r.id} onPress={() => aller({ nom: 'prospect', id: r.tiers_id })} style={{ marginBottom: 8, padding: 10 }}>
            <Text style={s.gras}>{r.tiers}</Text>
            <Text>{r.libelle}</Text>
            <View style={{ marginTop: 4 }}><Badge ton={r.retard ? 'danger' : 'alerte'} texte={r.retard ? `En retard depuis le ${jour(r.echeance)}` : "Aujourd'hui"} /></View>
          </Carte>
        ))}
      </Carte>

      {d.mes_taches.length > 0 && (
        <Carte>
          <Titre>Mes tâches</Titre>
          {d.mes_taches.map((x: any) => (
            <Carte key={x.id} onPress={() => aller({ nom: 'tache', id: x.id })} style={{ marginBottom: 8, padding: 10 }}>
              <Text style={s.gras}>{x.titre}</Text>
              <Note>{x.projet}</Note>
              <View style={{ marginTop: 4 }}><Badge ton={x.retard ? 'danger' : 'neutre'} texte={`${x.statut}${x.echeance ? ' · ' + jour(x.echeance) : ''}`} /></View>
            </Carte>
          ))}
        </Carte>
      )}

      {d.pipeline && (
        <Carte>
          <Titre>Pipeline commercial</Titre>
          {d.pipeline.etapes.map((e: any) => (
            <View key={e.etape} style={[s.ligne, { paddingVertical: 4 }]}>
              <Text style={{ flex: 1 }}>{e.etape}</Text><Text style={{ width: 30, textAlign: 'right' }}>{e.nombre}</Text>
              <Text style={{ width: 110, textAlign: 'right', fontVariant: ['tabular-nums'] }}>{fmt(e.valeur_usd)}</Text>
            </View>
          ))}
          <Note>Conversion : {d.pipeline.taux_conversion === null ? '—' : d.pipeline.taux_conversion + ' %'} · Prévisionnel : {fmt(d.pipeline.previsionnel_usd, 'USD')}</Note>
        </Carte>
      )}

      {d.projets && d.projets.length > 0 && (
        <Carte>
          <Titre>Projets en cours</Titre>
          {d.projets.map((p: any) => (
            <Carte key={p.id} onPress={() => aller({ nom: 'projet', id: p.id })} style={{ marginBottom: 8, padding: 10 }}>
              <Text style={s.gras}>{p.nom}</Text>
              <Note>{p.client}</Note>
              <Barre pct={p.avancement} />
              <View style={s.ligne}><Note>Avancement {p.avancement} %</Note>{p.retards > 0 && <Badge ton="danger" texte={`${p.retards} tâche(s) en retard`} />}</View>
              {p.alerte_budget && <View style={{ marginTop: 4 }}><Badge ton={p.alerte_budget === 'depasse' ? 'danger' : 'alerte'} texte={p.alerte_budget === 'depasse' ? 'Budget dépassé' : 'Budget à 80 %'} /></View>}
            </Carte>
          ))}
        </Carte>
      )}
    </View>
  );
}
