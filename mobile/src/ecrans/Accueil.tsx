// Tableau de bord mobile : raccourcis selon les droits, période, alertes, trésorerie, relances, tâches, pipeline, projets.
import React from 'react';
import { Pressable, View } from 'react-native';
import { fmt, jour, peut, pluriel } from '../api';
import { Aller, Onglet } from '../nav';
import { Badge, Balayable, Barre, C, Carte, Icone, NomIcone, Note, P, Segment, T, Titre, s } from '../ui';
import { TableauDeBord } from '../types';

const PERIODES = [{ cle: 'mois', texte: 'Ce mois' }, { cle: 'trimestre', texte: 'Trimestre' }, { cle: 'annee', texte: 'Année' }];

/** Tableau de bord : chaque bloc n'apparaît que si les données sont fournies (donc autorisées) par le serveur. */
export default function Accueil({ d, aller, onglets, charge, periode, choisirPeriode, onRelanceFaite }: { d: TableauDeBord; aller: Aller; onglets: Onglet[]; charge: boolean; periode: string; choisirPeriode: (p: string) => void; onRelanceFaite: (id: number) => void }) {
  const t = d.tresorerie;
  const libelle = (PERIODES.find((p) => p.cle === periode)?.texte ?? 'Ce mois').toLowerCase();
  return (
    <View>
      <View accessibilityRole="toolbar" style={{ flexDirection: 'row', flexWrap: 'wrap', rowGap: 14, marginBottom: 18, marginHorizontal: -4 }}>
        {peut('prospects', 'w') && <Raccourci icone="user-plus" libelle="Prospect" cle onPress={() => aller({ nom: 'nouveauProspect' })} />}
        {peut('demandes') && <Raccourci icone="credit-card" libelle="Dépense" cle={!peut('prospects', 'w')} onPress={() => aller({ nom: 'nouvelleDemande' })} />}
        <Raccourci icone="message-circle" libelle="Messages" pastille={d.messages_non_lus} onPress={() => aller({ nom: 'messagerie' })} />
        <Raccourci icone="mic" libelle="Réunions" pastille={d.reunions_ouvertes} onPress={() => aller({ nom: 'reunions' })} />
        <Raccourci icone="calendar" libelle="Calendrier" onPress={() => aller({ nom: 'calendrier' })} />
        {charge && <Raccourci icone="bar-chart-2" libelle="Charge" onPress={() => aller({ nom: 'charge' })} />}
        {peut('prospects', 'w') && <Raccourci icone="map" libelle="Programme" onPress={() => aller({ nom: 'prospection' })} />}
        {peut('prospects') && <Raccourci icone="trello" libelle="Pipeline" onPress={() => aller({ nom: 'pipeline' })} />}
        {peut('tresorerie') && <Raccourci icone="file-text" libelle="Factures" onPress={() => aller({ nom: 'factures' })} />}
        {peut('achats') && <Raccourci icone="shopping-cart" libelle="Achats" onPress={() => aller({ nom: 'achats' })} />}
        {peut('courrier') && !onglets.includes('courrier') && <Raccourci icone="mail" libelle="Courrier" onPress={() => aller({ nom: 'courriers' })} />}
        {peut('stock') && !onglets.includes('stock') && <Raccourci icone="package" libelle="Stock" onPress={() => aller({ nom: 'stock' })} />}
        {(peut('maintenance') || (d.mes_interventions ?? []).length > 0) && !onglets.includes('interventions') && <Raccourci icone="tool" libelle="Interventions" onPress={() => aller({ nom: 'interventions' })} />}
        <Raccourci icone="search" libelle="Rechercher" onPress={() => aller({ nom: 'recherche' })} />
      </View>
      {(t || d.pipeline) && (
        <Segment options={PERIODES.map((p) => ({ valeur: p.cle, texte: p.texte }))} valeur={periode} onChange={choisirPeriode} />
      )}
      {d.alertes.length > 0 && (
        <View accessibilityRole="alert" style={{ backgroundColor: C.alerteFond, borderRadius: 14, borderWidth: 1, borderColor: C.alerteBord, padding: 12, marginBottom: 12, gap: 8 }}>
          {d.alertes.map((a: string, i: number) => (
            <View key={i} style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }}>
              <Icone nom="alert-triangle" taille={16} couleur={C.alerte} /><T style={{ flex: 1, fontSize: 14, color: C.alerte }}>{a}</T>
            </View>
          ))}
        </View>
      )}

      {t && (
        <Carte style={{ backgroundColor: C.bleu, borderColor: C.bleu }}>
          <T style={{ color: C.menuTexte, fontSize: 13 }}>Trésorerie totale</T>
          <T style={[s.chiffre, { color: '#fff', fontSize: 28, marginVertical: 2 }]}>{fmt(t.total_usd)} <T style={{ color: C.orSurBleu, fontSize: 14, fontFamily: P.texteGras }}>USD</T></T>
          <T style={{ color: C.menuTexte, fontSize: 13 }}>Tous comptes, au taux du jour</T>
          <View style={{ height: 1, backgroundColor: 'rgba(255,255,255,.12)', marginVertical: 12 }} />
          <View style={s.ligne}><T style={{ color: C.menuTexte, fontSize: 13 }}>Encaissé · {libelle}</T><T style={{ color: '#fff', fontFamily: P.texteMoyen, fontVariant: ['tabular-nums'] }}>{fmt(t.entrees_mois)}</T></View>
          <View style={s.ligne}><T style={{ color: C.menuTexte, fontSize: 13 }}>Décaissé · {libelle}</T><T style={{ color: '#fff', fontFamily: P.texteMoyen, fontVariant: ['tabular-nums'] }}>{fmt(t.sorties_mois)}</T></View>
          <View style={s.ligne}><T style={{ color: C.menuTexte, fontSize: 13 }}>À recouvrer</T><T style={{ color: '#fff', fontFamily: P.texteMoyen, fontVariant: ['tabular-nums'] }}>{fmt(t.a_recouvrer_usd)}</T></View>
        </Carte>
      )}
      {t && (
        <Carte>
          <Titre>Soldes par compte</Titre>
          {t.nb_en_retard > 0 && <View style={{ marginTop: 6 }}><Badge ton="danger" texte={`${pluriel(t.nb_en_retard, 'facture(s) en retard')} : ${fmt(t.en_retard_usd, 'USD')}`} /></View>}
          <View style={{ marginTop: 10 }}>
            {t.comptes.map((c) => (
              <View key={c.id} style={[s.ligne, { paddingVertical: 4 }]}>
                <View style={{ flex: 1, gap: 2 }}><T>{c.nom}</T>{c.alerte && <Badge ton="alerte" texte="Sous le seuil" />}</View><T style={{ fontVariant: ['tabular-nums'], fontFamily: P.texteMoyen }}>{fmt(c.solde, c.devise)}</T>
              </View>
            ))}
          </View>
        </Carte>
      )}

      {d.prospection && (d.prospection.aujourdhui.length > 0 || d.prospection.demain > 0 || d.prospection.en_retard > 0) && (
        <Carte onPress={() => aller({ nom: 'prospection' })} accessibilityLabel="Ouvrir mon programme de prospection">
          <View style={s.ligne}><View style={{ flex: 1 }}><Titre>Ma prospection du jour</Titre></View><Icone nom="chevron-right" taille={18} couleur={C.doux} /></View>
          {d.prospection.aujourdhui.length === 0 && <Note>Rien de prévu aujourd'hui.</Note>}
          {d.prospection.aujourdhui.map((a, i) => (
            <View key={a.id} style={{ flexDirection: 'row', gap: 10, paddingVertical: 8, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }}>
              <T style={{ width: 46, fontVariant: ['tabular-nums'], color: C.texte2, fontWeight: '600' }}>{a.heure ?? '—'}</T>
              <View style={{ flex: 1 }}><T style={s.gras}>{a.type}{a.cible ? ` · ${a.cible}` : ''}</T>{!!a.objectif && <Note>{a.objectif}</Note>}</View>
            </View>
          ))}
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 6 }}>
            <Badge ton="marque" texte={`Demain : ${d.prospection.demain ? pluriel(d.prospection.demain, 'action(s)') : 'rien de prévu'}`} />
            {d.prospection.en_retard > 0 && <Badge ton="danger" texte={pluriel(d.prospection.en_retard, 'action(s) en retard')} />}
          </View>
        </Carte>
      )}

      {(peut('prospects') || d.relances.length > 0) && <Carte>
        <Titre>Relances à faire</Titre>
        {d.relances.length === 0 && <Note>Aucune relance en attente.</Note>}
        {d.relances.length > 0 && peut('prospects', 'w') && <Note>Balayez une relance vers la gauche pour la marquer comme faite.</Note>}
        <View style={{ marginTop: 8 }}>
        {d.relances.map((r) => {
          const ouvrir = () => aller({ nom: 'prospect', id: r.tiers_id });
          const libelle = `${r.tiers} : ${r.libelle}`;
          const carte = (
            <Carte style={{ marginBottom: 0, padding: 12 }}>
              <T style={s.gras}>{r.tiers}</T>
              <T>{r.libelle}</T>
              <View style={{ marginTop: 4 }}><Badge ton={r.retard ? 'danger' : 'alerte'} texte={r.retard ? `En retard depuis le ${jour(r.echeance)}` : "Aujourd'hui"} /></View>
            </Carte>
          );
          return peut('prospects', 'w')
            ? <Balayable key={r.id} libelle="Fait" onAction={() => onRelanceFaite(r.id)} onPress={ouvrir} accessibilityLabel={libelle}>{carte}</Balayable>
            : <Pressable key={r.id} onPress={ouvrir} accessibilityRole="button" accessibilityLabel={libelle} style={{ marginBottom: 8 }}>{carte}</Pressable>;
        })}
        </View>
      </Carte>}

      {(d.mes_interventions ?? []).length > 0 && (
        <Carte>
          <Titre>Mes interventions</Titre>
          {d.mes_interventions.map((x) => (
            <Carte key={x.id} onPress={() => aller({ nom: 'intervention', id: x.id })} style={{ marginBottom: 8, padding: 10 }}>
              <T style={s.gras}>{x.client}</T>
              <Note>{x.titre}</Note>
              <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', marginTop: 4 }}>
                {x.urgente && <Badge ton="danger" texte="Urgent" />}
                <Badge ton={x.retard ? 'danger' : 'neutre'} texte={`${x.statut}${x.date_prevue ? ' · ' + jour(x.date_prevue.slice(0, 10)) + ' ' + x.date_prevue.slice(11, 16) : ''}`} />
              </View>
            </Carte>
          ))}
        </Carte>
      )}

      {d.maintenance && (d.maintenance.en_retard > 0 || d.maintenance.delais_depasses > 0 || d.maintenance.contrats_fin.length > 0 || d.maintenance.a_facturer.length > 0) && (
        <Carte onPress={() => aller({ nom: 'interventions' })}>
          <Titre>Maintenance</Titre>
          <View style={{ flexDirection: 'row', gap: 24, marginTop: 8 }}>
            <View><Note>Ouvertes</Note><T style={{ fontFamily: P.titre, fontSize: 17 }}>{d.maintenance.ouvertes}</T></View>
            <View><Note>En retard</Note><T style={{ fontFamily: P.titre, fontSize: 17, color: d.maintenance.en_retard ? C.danger : C.texte }}>{d.maintenance.en_retard}</T></View>
            <View><Note>Délai dépassé</Note><T style={{ fontFamily: P.titre, fontSize: 17, color: d.maintenance.delais_depasses ? C.danger : C.texte }}>{d.maintenance.delais_depasses}</T></View>
          </View>
          {d.maintenance.contrats_fin.map((c) => (
            <View key={'f' + c.id} style={{ marginTop: 6 }}><Badge ton={c.echu ? 'danger' : 'alerte'} texte={`${c.reference} · ${c.client} : ${c.echu ? 'échu le' : 'échéance le'} ${jour(c.date_fin)}`} /></View>
          ))}
          {d.maintenance.a_facturer.map((c) => (
            <View key={'a' + c.id} style={{ marginTop: 6 }}><Badge ton="alerte" texte={`${c.reference} · ${c.client} : ${pluriel(c.periodes, 'période(s) à facturer')}`} /></View>
          ))}
        </Carte>
      )}

      {d.mes_taches.length > 0 && (
        <Carte>
          <Titre>Mes tâches</Titre>
          {d.mes_taches.map((x) => (
            <Carte key={x.id} onPress={() => aller({ nom: 'tache', id: x.id })} style={{ marginBottom: 8, padding: 10 }}>
              <T style={s.gras}>{x.titre}</T>
              <Note>{x.projet}</Note>
              <View style={{ marginTop: 4 }}><Badge ton={x.retard ? 'danger' : 'neutre'} texte={`${x.statut}${x.echeance ? ' · ' + jour(x.echeance) : ''}`} /></View>
            </Carte>
          ))}
        </Carte>
      )}

      {d.pipeline && (
        <Carte>
          <Titre>Pipeline commercial</Titre>
          {(() => {
            const ouvertes = d.pipeline.etapes.filter((e) => !['Gagné', 'Perdu'].includes(e.etape));
            const max = Math.max(1, ...ouvertes.map((e) => e.valeur_usd));
            const teintes = ['#B9C4D4', '#8D9DB4', '#5F7393', '#2E4669', C.bleu];
            return ouvertes.map((e, i) => (
              <View key={e.etape} style={{ paddingVertical: 5 }}>
                <View style={s.ligne}>
                  <T style={{ fontSize: 14 }}>{e.etape} <T style={{ fontSize: 13, color: C.texte2 }}>· {e.nombre}</T></T>
                  <T style={{ fontSize: 14, fontFamily: P.texteMoyen, fontVariant: ['tabular-nums'] }}>{fmt(e.valeur_usd)} USD</T>
                </View>
                <View style={{ height: 8, borderRadius: 4, backgroundColor: C.traitFin, marginTop: 5, overflow: 'hidden' }}>
                  <View style={{ width: `${Math.round(100 * e.valeur_usd / max)}%`, height: '100%', borderRadius: 4, backgroundColor: teintes[i] ?? C.bleu }} />
                </View>
              </View>
            ));
          })()}
          <View style={{ flexDirection: 'row', gap: 24, marginTop: 12, paddingTop: 12, borderTopWidth: 1, borderTopColor: C.traitFin }}>
            <View><Note>Conversion</Note><T style={{ fontFamily: P.titre, fontSize: 17 }}>{d.pipeline.taux_conversion === null ? '—' : d.pipeline.taux_conversion + ' %'}</T></View>
            <View><Note>Gagné · {libelle}</Note><T style={{ fontFamily: P.titre, fontSize: 17, color: C.ok, fontVariant: ['tabular-nums'] }}>{fmt(d.pipeline.gagne_periode_usd ?? 0)} USD</T></View>
            <View><Note>Prévisionnel pondéré</Note><T style={{ fontFamily: P.titre, fontSize: 17, fontVariant: ['tabular-nums'] }}>{fmt(d.pipeline.previsionnel_usd)} USD</T></View>
          </View>
        </Carte>
      )}

      {d.projets && d.projets.length > 0 && (
        <Carte>
          <Titre>Projets en cours</Titre>
          {d.projets.map((p) => (
            <Carte key={p.id} onPress={() => aller({ nom: 'projet', id: p.id })} style={{ marginBottom: 8, padding: 10 }}>
              <T style={s.gras}>{p.nom}</T>
              <Note>{p.client}</Note>
              <Barre pct={p.avancement} />
              <View style={s.ligne}><Note>Avancement {p.avancement} %</Note>{p.retards > 0 && <Badge ton="danger" texte={pluriel(p.retards, 'tâche(s) en retard')} />}</View>
              {p.alerte_budget && <View style={{ marginTop: 4 }}><Badge ton={p.alerte_budget === 'depasse' ? 'danger' : 'alerte'} texte={p.alerte_budget === 'depasse' ? 'Budget dépassé' : 'Budget à 80 %'} /></View>}
            </Carte>
          ))}
        </Carte>
      )}
    </View>
  );
}

/** Tuile de raccourci de la grille (quatre par ligne). */
function Raccourci({ icone, libelle, onPress, cle, pastille }: { icone: NomIcone; libelle: string; onPress: () => void; cle?: boolean; pastille?: number }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={pastille ? `${libelle}, ${pastille} non lu(s)` : libelle} style={({ pressed }) => [{ width: '25%', alignItems: 'center', gap: 6, paddingHorizontal: 2 }, pressed && { opacity: 0.7 }]}>
      <View style={{ width: 52, height: 52, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: cle ? C.or : '#fff', borderWidth: cle ? 0 : 1, borderColor: C.trait }}>
        <Icone nom={icone} taille={22} couleur={C.bleu} />
        {!!pastille && (
          <View style={{ position: 'absolute', top: -6, right: -6, minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 5, backgroundColor: C.or, borderWidth: 2, borderColor: C.fond, alignItems: 'center', justifyContent: 'center' }}>
            <T style={{ fontSize: 11, fontFamily: P.texteGras, color: C.bleu }}>{pastille > 99 ? '99+' : pastille}</T>
          </View>
        )}
      </View>
      <T style={{ fontSize: 12, fontFamily: P.texteMoyen, textAlign: 'center' }} numberOfLines={1}>{libelle}</T>
    </Pressable>
  );
}
