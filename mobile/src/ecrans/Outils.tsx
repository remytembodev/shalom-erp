// Calendrier, recherche globale, Gantt et charge par personne
import React, { useState } from 'react';
import { ScrollView, Text, TextInput, View } from 'react-native';
import { api, aujourdhui, jour } from '../api';
import { useDonnees } from '../hooks';
import { Aller, Cible } from '../nav';
import { Badge, Bouton, C, Carte, Chargement, Message, Note, s, Titre } from '../ui';

const TON: Record<string, 'ok' | 'danger' | 'alerte' | 'marque' | 'neutre'> = { ok: 'ok', danger: 'danger', alerte: 'alerte', marque: 'marque' };
const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const versDate = (d: string) => new Date(Number(d.slice(0, 4)), Number(d.slice(5, 7)) - 1, Number(d.slice(8, 10)));
const decalerMois = (mois: string, n: number) => {
  const d = new Date(Number(mois.slice(0, 4)), Number(mois.slice(5, 7)) - 1 + n, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

export function Calendrier({ aller }: { aller: Aller }) {
  const [mois, setMois] = useState(aujourdhui().slice(0, 7));
  const [miennes, setMiennes] = useState(false);
  const { donnees, erreur, charge } = useDonnees<any>(() => api.get(`/calendrier?mois=${mois}${miennes ? '&miennes=1' : ''}`), [mois, miennes]);
  const jours: [string, any[]][] = [];
  for (const e of donnees?.evenements ?? []) {
    const dernier = jours[jours.length - 1];
    if (dernier && dernier[0] === e.jour) dernier[1].push(e); else jours.push([e.jour, [e]]);
  }
  return (
    <View>
      <View style={[s.ligne, { marginBottom: 10 }]}>
        <Bouton titre="‹" variante="clair" onPress={() => setMois(decalerMois(mois, -1))} />
        <Text style={[s.gras, { flex: 1, textAlign: 'center', fontSize: 17 }]}>{donnees?.libelle ?? ' '}</Text>
        <Bouton titre="›" variante="clair" onPress={() => setMois(decalerMois(mois, 1))} />
      </View>
      <View style={{ marginBottom: 12 }}><Bouton titre={miennes ? 'Voir toutes les échéances' : 'Seulement les miennes'} variante="clair" onPress={() => setMiennes(!miennes)} /></View>
      <Message texte={erreur} />
      {charge && !donnees && <Chargement />}
      {donnees && jours.length === 0 && <Note>Aucune échéance ce mois-ci.</Note>}
      {jours.map(([date, evs]) => (
        <Carte key={date} style={date === aujourdhui() ? { borderColor: C.marque, borderWidth: 2 } : undefined}>
          <Titre>{JOURS[versDate(date).getDay()][0].toUpperCase() + JOURS[versDate(date).getDay()].slice(1)} {Number(date.slice(8, 10))}{date === aujourdhui() ? " — aujourd'hui" : ''}</Titre>
          {evs.map((e, i) => (
            <Carte key={i} onPress={e.cible ? () => aller(e.cible) : undefined} style={{ padding: 10, marginBottom: 6 }}>
              <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}><Badge ton={TON[e.ton] ?? 'neutre'} texte={e.type} /><Text style={{ flex: 1 }}>{e.texte}</Text></View>
              {!e.cible && <Note>Détail disponible sur la version web</Note>}
            </Carte>
          ))}
        </Carte>
      ))}
    </View>
  );
}

export function Recherche({ aller }: { aller: Aller }) {
  const [q, setQ] = useState('');
  const [lance, setLance] = useState('');
  const { donnees, erreur, charge } = useDonnees<any[]>(() => (lance.length >= 2 ? api.get(`/recherche?q=${encodeURIComponent(lance)}`) : Promise.resolve([])), [lance]);
  return (
    <View>
      <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
        <TextInput value={q} onChangeText={setQ} onSubmitEditing={() => setLance(q.trim())} placeholder="Nom, téléphone, facture, tâche…" returnKeyType="search" autoFocus
          accessibilityLabel="Rechercher dans l'ERP" style={[s.champ, { flex: 1, marginTop: 0 }]} placeholderTextColor="#9aa8a4" />
        <Bouton titre="Chercher" onPress={() => setLance(q.trim())} />
      </View>
      <Message texte={erreur} />
      {charge && lance.length >= 2 && <Chargement />}
      {!charge && lance.length >= 2 && donnees?.length === 0 && <Note>Aucun résultat pour « {lance} ».</Note>}
      {lance.length < 2 && <Note>Saisissez au moins deux caractères. La recherche couvre ce que votre profil a le droit de voir.</Note>}
      {!charge && donnees?.map((g) => (
        <Carte key={g.titre}>
          <Titre>{g.titre}</Titre>
          {g.resultats.map((r: { titre: string; detail: string; cible: Cible }, i: number) => (
            <Carte key={i} onPress={r.cible ? () => aller(r.cible!) : undefined} style={{ padding: 10, marginBottom: 6 }}>
              <Text style={s.gras}>{r.titre}</Text>
              <Note>{r.detail}{r.cible ? '' : ' · à ouvrir sur la version web'}</Note>
            </Carte>
          ))}
        </Carte>
      ))}
    </View>
  );
}

const JOUR_PX = 12;
const NOM_PX = 130;

export function Gantt({ id, aller }: { id: number; aller: Aller }) {
  const { donnees: p, erreur, charge } = useDonnees<any>(() => api.get(`/projets/${id}`), [id]);
  if (!p) return charge ? <Chargement /> : <Message texte={erreur} />;
  const jourMs = 86400000;
  // Une tâche sans date de début est dessinée sur 3 jours avant son échéance
  const lignes = p.taches.filter((t: any) => t.echeance || t.debut).map((t: any) => {
    const fin = versDate(t.echeance ?? t.debut);
    const debut = t.debut ? versDate(t.debut) : new Date(fin.getTime() - 2 * jourMs);
    return { t, debut, fin: fin < debut ? debut : fin };
  }).sort((a: any, b: any) => a.debut - b.debut);
  const sansDate = p.taches.filter((t: any) => !t.echeance && !t.debut);
  if (lignes.length === 0) return <Carte><Note>Aucune tâche datée. Les dates se saisissent sur la version web.</Note></Carte>;

  const jalons = p.jalons.filter((j: any) => j.echeance);
  const bornes = [...lignes.flatMap((l: any) => [l.debut.getTime(), l.fin.getTime()]), ...jalons.map((j: any) => versDate(j.echeance).getTime())];
  const min = Math.min(...bornes) - jourMs;
  const jours = Math.round((Math.max(...bornes) - min) / jourMs) + 3;
  const x = (d: Date) => Math.round((d.getTime() - min) / jourMs) * JOUR_PX;
  const auj = versDate(aujourdhui());
  const xAuj = auj.getTime() >= min && auj.getTime() <= min + jours * jourMs ? x(auj) + JOUR_PX / 2 : null;
  const semaines = Array.from({ length: Math.ceil(jours / 7) }, (_, i) => new Date(min + i * 7 * jourMs));
  const couleur = (t: any) => (t.statut === 'Terminé' ? '#7cc79f' : t.retard ? C.danger : t.statut === 'En cours' ? C.marque : '#9fb3ad');
  const titres: Record<number, string> = Object.fromEntries(p.taches.map((t: any) => [t.id, t.titre]));

  return (
    <View>
      <Carte>
        <Text style={[s.gras, { fontSize: 17 }]}>{p.nom}</Text>
        <Note>Faites glisser le diagramme vers la gauche pour voir la suite. Touchez une tâche pour l'ouvrir.</Note>
      </Carte>
      <Carte style={{ padding: 0, overflow: 'hidden' }}>
        <ScrollView horizontal showsHorizontalScrollIndicator>
          <View style={{ width: NOM_PX + jours * JOUR_PX }}>
            <View style={{ flexDirection: 'row', height: 24, borderBottomWidth: 1, borderBottomColor: C.trait }}>
              <View style={{ width: NOM_PX }} />
              <View style={{ flex: 1 }}>
                {semaines.map((d, i) => <Text key={i} style={{ position: 'absolute', left: i * 7 * JOUR_PX + 3, top: 4, fontSize: 10, color: C.doux }}>{`${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}`}</Text>)}
              </View>
            </View>
            {lignes.map(({ t, debut, fin }: any) => (
              <Carte key={t.id} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ flexDirection: 'row', padding: 0, marginBottom: 0, borderWidth: 0, borderBottomWidth: 1, borderRadius: 0, minHeight: 44 }}>
                <View style={{ width: NOM_PX, padding: 6, justifyContent: 'center' }}>
                  <Text numberOfLines={2} style={{ fontSize: 12, fontWeight: '600', color: C.texte }}>{t.titre}</Text>
                  {t.depend_de && <Text numberOfLines={1} style={{ fontSize: 10, color: C.doux }}>après {titres[t.depend_de] ?? '…'}</Text>}
                </View>
                <View style={{ flex: 1 }}>
                  {semaines.map((_, i) => <View key={i} style={{ position: 'absolute', left: i * 7 * JOUR_PX, top: 0, bottom: 0, borderLeftWidth: 1, borderLeftColor: '#edf1ef' }} />)}
                  {xAuj !== null && <View style={{ position: 'absolute', left: xAuj, top: 0, bottom: 0, borderLeftWidth: 2, borderLeftColor: C.danger }} />}
                  <View style={{ position: 'absolute', left: x(debut), width: Math.max(x(fin) - x(debut) + JOUR_PX, 8), top: 14, height: 16, borderRadius: 4, backgroundColor: couleur(t) }} />
                </View>
              </Carte>
            ))}
            {jalons.map((j: any) => (
              <View key={`j${j.id}`} style={{ flexDirection: 'row', minHeight: 40, borderBottomWidth: 1, borderBottomColor: C.trait, backgroundColor: '#f7f9f8' }}>
                <View style={{ width: NOM_PX, padding: 6, justifyContent: 'center' }}><Text numberOfLines={2} style={{ fontSize: 11, color: C.doux }}>Jalon : {j.nom}</Text></View>
                <View style={{ flex: 1 }}>
                  {xAuj !== null && <View style={{ position: 'absolute', left: xAuj, top: 0, bottom: 0, borderLeftWidth: 2, borderLeftColor: C.danger }} />}
                  <View style={{ position: 'absolute', left: x(versDate(j.echeance)), top: 14, width: 12, height: 12, backgroundColor: j.atteint ? C.ok : '#c9862a', transform: [{ rotate: '45deg' }] }} />
                </View>
              </View>
            ))}
          </View>
        </ScrollView>
      </Carte>
      <Carte>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
          <Badge texte="À faire" /><Badge ton="marque" texte="En cours" /><Badge ton="ok" texte="Terminé" /><Badge ton="danger" texte="En retard" />
        </View>
        <Note>Trait rouge : aujourd'hui. Losange : jalon de facturation.</Note>
        {sansDate.length > 0 && <Note>Sans date, absentes du diagramme : {sansDate.map((t: any) => t.titre).join(', ')}</Note>}
      </Carte>
    </View>
  );
}

export function Charge({ aller }: { aller: Aller }) {
  const { donnees, erreur, charge } = useDonnees<any>(() => api.get('/charge'), []);
  if (!donnees) return charge ? <Chargement /> : <Message texte={erreur} />;
  return (
    <View>
      {donnees.personnes.length === 0 && <Note>Aucune tâche attribuée.</Note>}
      {donnees.personnes.map((p: any) => (
        <Carte key={p.id}>
          <View style={s.ligne}><Text style={[s.gras, { flex: 1 }]}>{p.nom}</Text><Badge ton={p.retard.length ? 'danger' : 'ok'} texte={p.retard.length ? `${p.retard.length} en retard` : 'Aucun retard'} /></View>
          <Note>{p.role} · {p.ouvertes} tâche(s) ouverte(s){p.sans_date ? `, dont ${p.sans_date} sans date` : ''}</Note>
          <Note>Heures saisies : {String(p.heures_semaine).replace('.', ',')} cette semaine · {String(p.heures_mois).replace('.', ',')} ce mois</Note>
          {p.retard.map((t: any) => (
            <Carte key={`r${t.id}`} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ padding: 8, marginTop: 6, marginBottom: 0, backgroundColor: '#fbe9e7' }}>
              <Text style={{ color: '#8c1d18' }}>{t.titre} — {t.projet}</Text>
            </Carte>
          ))}
          {donnees.semaines.map((libelle: string, i: number) => p.semaines[i].length > 0 && (
            <View key={libelle} style={{ marginTop: 8 }}>
              <Note>{libelle} : {p.semaines[i].length} tâche(s){p.semaines[i].length > 5 ? ' — semaine chargée' : ''}</Note>
              {p.semaines[i].map((t: any) => (
                <Carte key={t.id} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ padding: 8, marginTop: 4, marginBottom: 0 }}><Text>{t.titre} <Text style={{ color: C.doux }}>— {t.projet}</Text></Text></Carte>
              ))}
            </View>
          ))}
        </Carte>
      ))}
    </View>
  );
}
