// Calendrier, recherche globale, Gantt et charge par personne
import React, { useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { api, aujourdhui, peut, pluriel } from '../api';
import { useDonnees } from '../hooks';
import { Aller, Cible } from '../nav';
import { Badge, BarreRecherche, C, Carte, Chargement, Icone, Message, NomIcone, Note, P, Segment, T, Titre, s } from '../ui';
import { Calendrier as CalendrierApi, Charge as ChargeApi, EvenementCalendrier, GroupeRecherche, Jalon, Projet, TacheProjet } from '../types';

const TON: Record<string, 'ok' | 'danger' | 'alerte' | 'marque' | 'neutre'> = { ok: 'ok', danger: 'danger', alerte: 'alerte', marque: 'marque' };
const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
/** Convertit aaaa-mm-jj en Date locale. */
const versDate = (d: string) => new Date(Number(d.slice(0, 4)), Number(d.slice(5, 7)) - 1, Number(d.slice(8, 10)));
/** Mois précédent ou suivant au format aaaa-mm. */
const decalerMois = (mois: string, n: number) => {
  const d = new Date(Number(mois.slice(0, 4)), Number(mois.slice(5, 7)) - 1 + n, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

/** Calendrier du mois ; bascule Toutes / Les miennes seulement avec le droit calendrier_equipe. */
export function Calendrier({ aller }: { aller: Aller }) {
  const [mois, setMois] = useState(aujourdhui().slice(0, 7));
  const equipe = peut('calendrier_equipe');
  const [miennes, setMiennes] = useState(false);
  const { donnees, erreur, charge } = useDonnees<CalendrierApi>(() => api.get(`/calendrier?mois=${mois}${miennes ? '&miennes=1' : ''}`), [mois, miennes]);
  const jours: [string, EvenementCalendrier[]][] = [];
  for (const e of donnees?.evenements ?? []) {
    const dernier = jours[jours.length - 1];
    if (dernier && dernier[0] === e.jour) dernier[1].push(e); else jours.push([e.jour, [e]]);
  }
  return (
    <View>
      <View style={[s.ligne, { marginBottom: 12 }]}>
        <BoutonIcone icone="chevron-left" libelle="Mois précédent" onPress={() => setMois(decalerMois(mois, -1))} />
        <Pressable onPress={() => setMois(aujourdhui().slice(0, 7))} accessibilityRole="button" accessibilityLabel="Revenir au mois en cours" style={{ flex: 1, alignItems: 'center' }}>
          <T style={{ fontFamily: P.titre, fontSize: 18, textTransform: 'capitalize' }}>{donnees?.libelle ?? ' '}</T>
        </Pressable>
        <BoutonIcone icone="chevron-right" libelle="Mois suivant" onPress={() => setMois(decalerMois(mois, 1))} />
      </View>
      {equipe && <Segment valeur={miennes ? 'miennes' : 'tout'} onChange={(v) => setMiennes(v === 'miennes')} options={[{ valeur: 'tout', texte: 'Toutes' }, { valeur: 'miennes', texte: 'Les miennes' }]} />}
      <Message texte={erreur} />
      {charge && !donnees && <Chargement />}
      {donnees && jours.length === 0 && <Vide icone="calendar" texte="Aucune échéance ce mois-ci." />}
      {jours.map(([date, evs]) => (
        <Carte key={date} style={date === aujourdhui() ? { borderColor: C.marque, borderWidth: 2 } : undefined}>
          <Titre>{JOURS[versDate(date).getDay()][0].toUpperCase() + JOURS[versDate(date).getDay()].slice(1)} {Number(date.slice(8, 10))}{date === aujourdhui() ? " — aujourd'hui" : ''}</Titre>
          {evs.map((e, i) => (
            <Pressable key={i} onPress={e.cible ? () => aller(e.cible!) : undefined} disabled={!e.cible} accessibilityRole={e.cible ? 'button' : undefined}
              style={({ pressed }) => [{ flexDirection: 'row', gap: 8, alignItems: 'center', paddingVertical: 10, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }, pressed && { opacity: 0.6 }]}>
              <Badge ton={TON[e.ton] ?? 'neutre'} texte={e.type} /><T style={{ flex: 1 }}>{e.texte}</T>
              {e.cible && <Icone nom="chevron-right" taille={18} couleur={C.doux} />}
            </Pressable>
          ))}
        </Carte>
      ))}
    </View>
  );
}

/** Recherche globale (limitée par le serveur aux droits de l'utilisateur). */
export function Recherche({ aller }: { aller: Aller }) {
  const [q, setQ] = useState('');
  const [lance, setLance] = useState('');
  const { donnees, erreur, charge } = useDonnees<GroupeRecherche[]>(() => (lance.length >= 2 ? api.get(`/recherche?q=${encodeURIComponent(lance)}`) : Promise.resolve([])), [lance]);
  return (
    <View>
      <BarreRecherche valeur={q} onChange={setQ} onLancer={setLance} placeholder="Nom, téléphone, facture, tâche…" libelle="Rechercher" autoFocus />
      <Message texte={erreur} />
      {charge && lance.length >= 2 && <Chargement />}
      {!charge && lance.length >= 2 && donnees?.length === 0 && <Vide icone="inbox" texte={`Aucun résultat pour « ${lance} ».`} />}
      {lance.length < 2 && <Vide icone="search" texte="Saisissez au moins deux caractères." />}
      {!charge && donnees?.map((g) => (
        <Carte key={g.titre}>
          <Titre>{g.titre}</Titre>
          {g.resultats.map((r, i) => (
            <Pressable key={i} onPress={r.cible ? () => aller(r.cible!) : undefined} disabled={!r.cible} accessibilityRole={r.cible ? 'button' : undefined}
              style={({ pressed }) => [s.ligne, { paddingVertical: 10, borderTopWidth: i ? 1 : 0, borderTopColor: C.traitFin }, pressed && { opacity: 0.6 }]}>
              <View style={{ flex: 1 }}><T style={s.gras}>{r.titre}</T><Note>{r.detail}</Note></View>
              {r.cible && <Icone nom="chevron-right" taille={18} couleur={C.doux} />}
            </Pressable>
          ))}
        </Carte>
      ))}
    </View>
  );
}

/** Bouton rond avec une icône (navigation du calendrier). */
function BoutonIcone({ icone, libelle, onPress }: { icone: NomIcone; libelle: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={libelle} hitSlop={6}
      style={({ pressed }) => [{ width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff', borderWidth: 1, borderColor: C.trait }, pressed && { opacity: 0.6 }]}>
      <Icone nom={icone} couleur={C.bleu} />
    </Pressable>
  );
}

/** État vide : icône et texte. */
function Vide({ icone, texte }: { icone: NomIcone; texte: string }) {
  return (
    <View style={{ alignItems: 'center', paddingVertical: 40, gap: 10 }}>
      <View style={{ width: 56, height: 56, borderRadius: 28, backgroundColor: C.bleuClair, alignItems: 'center', justifyContent: 'center' }}><Icone nom={icone} taille={24} couleur={C.bleu} /></View>
      <T style={{ color: C.texte2, textAlign: 'center' }}>{texte}</T>
    </View>
  );
}

const JOUR_PX = 12;
const NOM_PX = 130;

/** Diagramme de Gantt d'un projet, défilable horizontalement. */
export function Gantt({ id, aller }: { id: number; aller: Aller }) {
  const { donnees: p, erreur, charge } = useDonnees<Projet>(() => api.get(`/projets/${id}`), [id]);
  if (!p) return charge ? <Chargement /> : <Message texte={erreur} />;
  const jourMs = 86400000;
  // Une tâche sans date de début est dessinée sur 3 jours avant son échéance
  const lignes = p.taches.filter((t) => t.echeance || t.debut).map((t) => {
    const fin = versDate((t.echeance ?? t.debut) as string);
    const debut = t.debut ? versDate(t.debut) : new Date(fin.getTime() - 2 * jourMs);
    return { t, debut, fin: fin < debut ? debut : fin };
  }).sort((a, b) => a.debut.getTime() - b.debut.getTime());
  const sansDate = p.taches.filter((t) => !t.echeance && !t.debut);
  if (lignes.length === 0) return <Carte><Note>Aucune tâche datée.</Note></Carte>;

  const jalons = p.jalons.filter((j): j is Jalon & { echeance: string } => !!j.echeance);
  const bornes = [...lignes.flatMap((l) => [l.debut.getTime(), l.fin.getTime()]), ...jalons.map((j) => versDate(j.echeance).getTime())];
  const min = Math.min(...bornes) - jourMs;
  const jours = Math.round((Math.max(...bornes) - min) / jourMs) + 3;
  const x = (d: Date) => Math.round((d.getTime() - min) / jourMs) * JOUR_PX;
  const auj = versDate(aujourdhui());
  const xAuj = auj.getTime() >= min && auj.getTime() <= min + jours * jourMs ? x(auj) + JOUR_PX / 2 : null;
  const semaines = Array.from({ length: Math.ceil(jours / 7) }, (_, i) => new Date(min + i * 7 * jourMs));
  const couleur = (t: TacheProjet) => (t.statut === 'Terminé' ? C.ok : t.retard ? C.danger : t.statut === 'En cours' ? C.marque : C.gris);
  const titres: Record<number, string> = Object.fromEntries(p.taches.map((t) => [t.id, t.titre]));

  return (
    <View>
      <Carte>
        <T style={[s.gras, { fontSize: 17 }]}>{p.nom}</T>
        <Note>Faites glisser le diagramme vers la gauche pour voir la suite. Touchez une tâche pour l'ouvrir.</Note>
      </Carte>
      <Carte style={{ padding: 0, overflow: 'hidden' }}>
        <ScrollView horizontal showsHorizontalScrollIndicator>
          <View style={{ width: NOM_PX + jours * JOUR_PX }}>
            <View style={{ flexDirection: 'row', height: 24, borderBottomWidth: 1, borderBottomColor: C.trait }}>
              <View style={{ width: NOM_PX }} />
              <View style={{ flex: 1 }}>
                {semaines.map((d, i) => <T key={i} style={{ position: 'absolute', left: i * 7 * JOUR_PX + 3, top: 4, fontSize: 10, color: C.doux }}>{`${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}`}</T>)}
              </View>
            </View>
            {lignes.map(({ t, debut, fin }) => (
              <Carte key={t.id} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ flexDirection: 'row', padding: 0, marginBottom: 0, borderWidth: 0, borderBottomWidth: 1, borderRadius: 0, minHeight: 44 }}>
                <View style={{ width: NOM_PX, padding: 6, justifyContent: 'center' }}>
                  <T numberOfLines={2} style={{ fontSize: 12, fontWeight: '600', color: C.texte }}>{t.titre}</T>
                  {t.depend_de && <T numberOfLines={1} style={{ fontSize: 10, color: C.doux }}>après {titres[t.depend_de] ?? '…'}</T>}
                </View>
                <View style={{ flex: 1 }}>
                  {semaines.map((_, i) => <View key={i} style={{ position: 'absolute', left: i * 7 * JOUR_PX, top: 0, bottom: 0, borderLeftWidth: 1, borderLeftColor: C.traitFin }} />)}
                  {xAuj !== null && <View style={{ position: 'absolute', left: xAuj, top: 0, bottom: 0, borderLeftWidth: 2, borderLeftColor: C.danger }} />}
                  <View style={{ position: 'absolute', left: x(debut), width: Math.max(x(fin) - x(debut) + JOUR_PX, 8), top: 14, height: 16, borderRadius: 4, backgroundColor: couleur(t) }} />
                </View>
              </Carte>
            ))}
            {jalons.map((j) => (
              <View key={`j${j.id}`} style={{ flexDirection: 'row', minHeight: 40, borderBottomWidth: 1, borderBottomColor: C.trait, backgroundColor: C.fond }}>
                <View style={{ width: NOM_PX, padding: 6, justifyContent: 'center' }}><T numberOfLines={2} style={{ fontSize: 11, color: C.doux }}>Jalon : {j.nom}</T></View>
                <View style={{ flex: 1 }}>
                  {xAuj !== null && <View style={{ position: 'absolute', left: xAuj, top: 0, bottom: 0, borderLeftWidth: 2, borderLeftColor: C.danger }} />}
                  <View style={{ position: 'absolute', left: x(versDate(j.echeance)), top: 14, width: 12, height: 12, backgroundColor: j.atteint ? C.ok : C.or, transform: [{ rotate: '45deg' }] }} />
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
        {sansDate.length > 0 && <Note>Sans date, absentes du diagramme : {sansDate.map((t) => t.titre).join(', ')}</Note>}
      </Carte>
    </View>
  );
}

/** Charge de travail par personne. */
export function Charge({ aller }: { aller: Aller }) {
  const { donnees, erreur, charge } = useDonnees<ChargeApi>(() => api.get('/charge'), []);
  if (!donnees) return charge ? <Chargement /> : <Message texte={erreur} />;
  return (
    <View>
      {donnees.personnes.length === 0 && <Note>Aucune tâche attribuée.</Note>}
      {donnees.personnes.map((p) => (
        <Carte key={p.id}>
          <View style={s.ligne}><T style={[s.gras, { flex: 1 }]}>{p.nom}</T><Badge ton={p.retard.length ? 'danger' : 'ok'} texte={p.retard.length ? `${p.retard.length} en retard` : 'Aucun retard'} /></View>
          <Note>{p.role} · {pluriel(p.ouvertes, 'tâche(s) ouverte(s)')}{p.sans_date ? `, dont ${p.sans_date} sans date` : ''}</Note>
          <Note>Heures saisies : {String(p.heures_semaine).replace('.', ',')} cette semaine · {String(p.heures_mois).replace('.', ',')} ce mois</Note>
          {p.retard.map((t) => (
            <Carte key={`r${t.id}`} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ padding: 8, marginTop: 6, marginBottom: 0, backgroundColor: C.dangerFond }}>
              <T style={{ color: C.danger }}>{t.titre} — {t.projet}</T>
            </Carte>
          ))}
          {donnees.semaines.map((libelle: string, i: number) => p.semaines[i].length > 0 && (
            <View key={libelle} style={{ marginTop: 8 }}>
              <Note>{libelle} : {pluriel(p.semaines[i].length, 'tâche(s)')}{p.semaines[i].length > 5 ? ' — semaine chargée' : ''}</Note>
              {p.semaines[i].map((t) => (
                <Carte key={t.id} onPress={() => aller({ nom: 'tache', id: t.id })} style={{ padding: 8, marginTop: 4, marginBottom: 0 }}><T>{t.titre} <T style={{ color: C.doux }}>— {t.projet}</T></T></Carte>
              ))}
            </View>
          ))}
        </Carte>
      ))}
    </View>
  );
}
