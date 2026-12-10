// Réunions en ligne : liste, fiche, planification (ou réunion immédiate) et modification.
// La salle elle-même (audio + partage d'écran) est dans src/reunion/Salle.tsx.
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Alert, Pressable, View } from 'react-native';
import { useIsFocused } from '@react-navigation/native';

import { api, aujourdhui, pluriel } from '../api';
import { Liste } from '../cadre';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { ListeReunions as Donnees, ReunionDetail, ReunionResume, StatutReunion } from '../types';
import { Badge, BarreRecherche, Bouton, C, Carte, Chargement, Champ, ChampDate, Choix, Icone, Message, Note, P, T, Titre, s, vibrer } from '../ui';
import { Avatar } from './messagerie/elements';

const TON: Record<StatutReunion, 'ok' | 'neutre' | 'danger' | 'marque'> = { 'Ouverte': 'ok', 'À venir': 'neutre', 'Terminée': 'neutre', 'Annulée': 'danger' };
const MOIS_COURT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
const HEURE = /^([01]\d|2[0-3]):[0-5]\d$/;
export const libelleDuree = (m: number) => (m < 60 ? `${m} min` : `${Math.floor(m / 60)} h${m % 60 ? ` ${m % 60}` : ''}`);

function Pastille({ debut, passee }: { debut: string; passee?: boolean }) {
  const d = new Date(debut);
  return (
    <View style={{ width: 50, height: 54, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: passee ? C.traitFin : C.orClair }}>
      <T style={{ fontFamily: P.titre, fontSize: 19, color: passee ? C.texte2 : C.orTexte }}>{d.getDate()}</T>
      <T style={{ fontSize: 11, color: passee ? C.texte2 : C.orTexte, textTransform: 'uppercase' }}>{MOIS_COURT[d.getMonth()]}</T>
    </View>
  );
}

function LigneReunion({ r, aller, passee }: { r: ReunionResume; aller: Aller; passee?: boolean }) {
  return (
    <Carte onPress={() => aller({ nom: 'reunion', id: r.id })} accessibilityLabel={`${r.titre}, ${r.horaire}, ${r.statut}`} style={{ marginBottom: 10 }}>
      <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center' }}>
        <Pastille debut={r.debut} passee={passee} />
        <View style={{ flex: 1, minWidth: 0, gap: 3 }}>
          <T style={[s.gras, { fontSize: 16 }]} numberOfLines={2}>{r.titre}</T>
          <T style={{ fontSize: 13, color: C.doux }} numberOfLines={2}>{r.horaire} · {r.organisateur.nom} · {pluriel(r.nb_invites + 1, 'participant(s)')}</T>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 4 }}>
            <Badge texte={r.statut} ton={TON[r.statut]} />
          </View>
        </View>
        {r.ouverte
          ? <Pressable onPress={() => aller({ nom: 'salleReunion', id: r.id })} accessibilityRole="button" accessibilityLabel={`Rejoindre ${r.titre}`}
              style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, height: 44, borderRadius: 12, backgroundColor: pressed ? C.orSurvol : C.or })}>
              <Icone nom="mic" taille={16} couleur={C.bleu} /><T style={{ fontFamily: P.texteGras, color: C.bleu }}>Rejoindre</T>
            </Pressable>
          : <Icone nom="chevron-right" taille={20} couleur={C.doux} />}
      </View>
    </Carte>
  );
}

/** Liste : réunions à venir (ou ouvertes) puis passées, et les deux boutons de création. */
export function ListeReunions({ aller, version }: { aller: Aller; version: number }) {
  const { donnees: d, erreur, charge, recharger } = useDonnees<Donnees>(() => api.get('/reunions'), [version]);
  // Retour sur la liste (après une réunion, une modification) : on relit, et toutes les 30 s pour voir une salle s'ouvrir
  const visible = useIsFocused();
  const deja = useRef(false);
  useEffect(() => { if (visible && deja.current) recharger(); if (visible) deja.current = true; }, [visible, recharger]);
  useEffect(() => { if (!visible) return; const t = setInterval(recharger, 30000); return () => clearInterval(t); }, [visible, recharger]);

  type Ligne = { r: ReunionResume; passee: boolean } | { titre: string };
  const lignes: Ligne[] | undefined = d ? [
    ...d.prochaines.map((r) => ({ r, passee: false })),
    ...(d.passees.length ? [{ titre: 'Réunions passées' }, ...d.passees.map((r) => ({ r, passee: true }))] : []),
  ] : undefined;

  return (
    <Liste donnees={lignes} charge={charge} recharger={recharger} cle={(l, i) => ('r' in l ? `r${l.r.id}` : `t${i}`)}
      entete={<View style={{ gap: 10, marginBottom: 12 }}>
        <Message texte={erreur} />
        <Note>Réunions audio de l'équipe, avec partage d'écran pour présenter un document.</Note>
        <View style={{ flexDirection: 'row', gap: 10 }}>
          <View style={{ flex: 1 }}><Bouton titre="Réunion immédiate" icone="mic" variante="clair" onPress={() => aller({ nom: 'planifierReunion', immediate: true })} /></View>
          <View style={{ flex: 1 }}><Bouton titre="Planifier" icone="plus" onPress={() => aller({ nom: 'planifierReunion' })} /></View>
        </View>
        {d && !d.prochaines.length && <Note>Aucune réunion prévue. Les participants sont prévenus par notification.</Note>}
      </View>}
      rendu={(l) => ('r' in l ? <LigneReunion r={l.r} aller={aller} passee={l.passee} />
        : <T style={{ fontFamily: P.texteGras, color: C.texte2, fontSize: 13, textTransform: 'uppercase', letterSpacing: 0.6, marginTop: 14, marginBottom: 8 }}>{l.titre}</T>)} />
  );
}

/** Fiche d'une réunion : horaire, ordre du jour, participants, et les actions permises. */
export function FicheReunion({ id, aller, onMessage }: { id: number; aller: Aller; onMessage: (t: string) => void }) {
  const { donnees: r, erreur, recharger } = useDonnees<ReunionDetail>(() => api.get(`/reunions/${id}`), [id]);
  const [occupe, setOccupe] = useState(false);
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  const visible = useIsFocused();
  const deja = useRef(false);
  useEffect(() => { if (visible && deja.current) recharger(); if (visible) deja.current = true; }, [visible, recharger]);

  if (!r) return erreur ? <Message texte={erreur} /> : <Chargement />;

  const confirmer = (titre: string, texte: string, action: () => Promise<void>, danger = true) =>
    Alert.alert(titre, texte, [{ text: 'Retour', style: 'cancel' }, { text: titre, style: danger ? 'destructive' : 'default', onPress: async () => {
      setOccupe(true); setErreurAction(null);
      try { await action(); vibrer('succes'); await recharger(); } catch (e) { setErreurAction(e instanceof Error ? e.message : 'Action impossible.'); vibrer('erreur'); }
      finally { setOccupe(false); }
    } }]);

  const actif = r.statut === 'À venir' || r.statut === 'Ouverte';
  return (
    <View>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 6 }}><Badge texte={r.statut} ton={TON[r.statut]} /></View>
      <Titre>{r.titre}</Titre>
      <T style={{ color: C.texte2, marginBottom: 14 }}>{r.horaire} · organisée par {r.organisateur.nom}</T>
      <Message texte={erreurAction} />
      {!r.configuree && actif && <Message ton="alerte" texte="La salle de réunion n'est pas encore configurée sur le serveur. Prévenez l'administrateur." />}

      {r.ouverte
        ? <View style={{ marginBottom: 14 }}><Bouton titre="Rejoindre la réunion" icone="mic" onPress={() => aller({ nom: 'salleReunion', id: r.id })} desactive={!r.configuree} /></View>
        : r.statut === 'À venir' && <Carte style={{ marginBottom: 14, backgroundColor: C.bleuClair }}>
          <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center' }}><Icone nom="clock" taille={18} couleur={C.bleu} />
            <T style={{ flex: 1, color: C.bleu }}>La salle ouvrira à {r.ouvre_a}, 15 minutes avant le début. Vous recevrez une notification.</T></View>
        </Carte>}

      <Carte style={{ marginBottom: 14 }}>
        <T style={[s.gras, { marginBottom: 6 }]}>Ordre du jour</T>
        <T style={{ color: r.description ? C.texte : C.doux }}>{r.description || "Aucun ordre du jour n'a été noté."}</T>
        <View style={{ marginTop: 12, gap: 4 }}>
          <T style={{ color: C.texte2 }}>Durée prévue : {libelleDuree(r.duree)}</T>
          <T style={{ color: C.texte2 }}>Format : audio, avec partage d'écran</T>
        </View>
      </Carte>

      <Carte style={{ marginBottom: 14 }}>
        <T style={[s.gras, { marginBottom: 8 }]}>Participants ({r.invites.length + 1})</T>
        {[{ id: r.organisateur.id, nom: r.organisateur.nom, role: 'organisateur', present: true }, ...r.invites].map((i) => (
          <View key={i.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 8, borderTopWidth: 1, borderTopColor: C.traitFin }}>
            <Avatar nom={i.nom} taille={36} />
            <View style={{ flex: 1 }}><T style={s.gras}>{i.nom}</T><T style={{ fontSize: 12, color: C.doux }}>{i.role}</T></View>
          </View>
        ))}
      </Carte>

      {r.gere && actif && <View style={{ gap: 10 }}>
        <Bouton titre="Modifier" icone="edit-2" variante="clair" desactive={occupe} onPress={() => aller({ nom: 'planifierReunion', id: r.id })} />
        {r.statut === 'À venir' && <Bouton titre="Annuler la réunion" variante="danger" charge={occupe}
          onPress={() => confirmer('Annuler la réunion', 'Les participants seront prévenus de l\'annulation.', async () => { await api.post(`/reunions/${r.id}/annuler`); onMessage('Réunion annulée. Les participants ont été prévenus.'); })} />}
        {r.statut === 'Ouverte' && <Bouton titre="Terminer pour tous" variante="danger" charge={occupe}
          onPress={() => confirmer('Terminer pour tous', 'Tous les participants quitteront la salle, qui sera fermée.', async () => { await api.post(`/reunions/${r.id}/terminer`); onMessage('Réunion terminée.'); })} />}
      </View>}
    </View>
  );
}

/** Formulaire : planifier, ouvrir une réunion immédiate, ou modifier une réunion existante (id). */
export function PlanifierReunion({ id, immediate, aller, onTermine }: { id?: number; immediate?: boolean; aller: Aller; onTermine: (message: string) => void }) {
  const { donnees: d, erreur } = useDonnees<Donnees>(() => api.get('/reunions'), []);
  const { donnees: existante } = useDonnees<ReunionDetail | null>(() => (id ? api.get(`/reunions/${id}`) : Promise.resolve(null)), [id]);
  const [titre, setTitre] = useState('');
  const [description, setDescription] = useState('');
  const [date, setDate] = useState(aujourdhui());
  const [heure, setHeure] = useState(() => { const h = new Date(); h.setMinutes(h.getMinutes() < 30 ? 30 : 60, 0, 0); return `${String(h.getHours()).padStart(2, '0')}:${String(h.getMinutes()).padStart(2, '0')}`; });
  const [duree, setDuree] = useState(immediate ? 30 : 60);
  const [invites, setInvites] = useState<number[]>([]);
  const [q, setQ] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [erreurEnvoi, setErreurEnvoi] = useState<string | null>(null);

  useEffect(() => {
    if (!existante) return;
    setTitre(existante.titre); setDescription(existante.description ?? ''); setDate(existante.date); setHeure(existante.heure);
    setDuree(existante.duree); setInvites(existante.invites.map((i) => i.id));
  }, [existante]);

  const personnes = useMemo(() => {
    const t = q.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    return (d?.invitables ?? []).filter((p) => !t || invites.includes(p.id) || `${p.nom} ${p.role}`.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').includes(t));
  }, [d, q, invites]);

  if (!d) return erreur ? <Message texte={erreur} /> : <Chargement />;
  if (id && !existante) return <Chargement />;

  const durees = (immediate ? d.durees.filter((m) => m <= 120) : d.durees).map((m) => ({ valeur: m, texte: libelleDuree(m) }));
  const pret = titre.trim().length > 0 && invites.length > 0 && (immediate || (!!date && HEURE.test(heure)));

  async function envoyer() {
    setEnvoi(true); setErreurEnvoi(null);
    const corps = { titre: titre.trim(), description: description.trim() || null, duree, invites, ...(immediate ? { maintenant: true } : { date, heure }) };
    try {
      if (id) { await api.post(`/reunions/${id}`, corps); vibrer('succes'); onTermine('Réunion modifiée. Les participants ont été prévenus.'); return; }
      const r: ReunionDetail = await api.post('/reunions', corps);
      vibrer('succes');
      if (immediate) { onTermine('Salle ouverte : les participants sont prévenus.'); aller({ nom: 'salleReunion', id: r.id }); }
      else onTermine('Réunion planifiée. Les invités ont été prévenus.');
    } catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Envoi impossible.'); vibrer('erreur'); }
    finally { setEnvoi(false); }
  }

  return (
    <View>
      {immediate && <Note>La salle s'ouvre tout de suite ; les participants reçoivent une notification pour vous rejoindre.</Note>}
      <Champ libelle="Objet de la réunion" value={titre} onChangeText={setTitre} placeholder="Ex. : Revue du planning de la semaine" maxLength={150} />
      {!immediate && <>
        <ChampDate libelle="Date" valeur={date} onChange={setDate} min={aujourdhui()} />
        <Champ libelle="Heure de début" value={heure} onChangeText={setHeure} placeholder="09:30" keyboardType="numbers-and-punctuation" maxLength={5} />
        {!!heure && !HEURE.test(heure) && <Message ton="alerte" texte="Heure attendue au format 09:30." />}
      </>}
      <Choix libelle="Durée prévue" options={durees} valeur={duree} onChange={setDuree} mode="pastilles" />
      <Champ libelle="Ordre du jour (facultatif)" value={description} onChangeText={setDescription} multiline maxLength={2000} placeholder="Points à aborder, documents à préparer…" />

      <T style={[s.libelle, { marginTop: 4 }]}>Participants ({invites.length} choisi{invites.length > 1 ? 's' : ''}) · vous en faites partie d'office</T>
      <View style={{ marginBottom: 8 }}><BarreRecherche valeur={q} onChange={setQ} onLancer={setQ} placeholder="Rechercher un collègue" libelle="Rechercher un collègue" /></View>
      <Carte style={{ paddingVertical: 4, marginBottom: 16 }}>
        {personnes.length === 0 && <Note>Aucun collègue ne correspond.</Note>}
        {personnes.map((p) => {
          const coche = invites.includes(p.id);
          return (
            <Pressable key={p.id} onPress={() => { vibrer(); setInvites((l) => (coche ? l.filter((x) => x !== p.id) : [...l, p.id])); }}
              accessibilityRole="checkbox" accessibilityState={{ checked: coche }} accessibilityLabel={`${p.nom}, ${p.role}`}
              style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10, borderRadius: 12, backgroundColor: pressed ? C.traitFin : 'transparent' })}>
              <Avatar nom={p.nom} taille={36} />
              <View style={{ flex: 1 }}><T style={s.gras}>{p.nom}</T><T style={{ fontSize: 12, color: C.doux }}>{p.role}</T></View>
              <View style={{ width: 24, height: 24, borderRadius: 7, borderWidth: 2, borderColor: coche ? C.or : C.champ, backgroundColor: coche ? C.or : '#fff', alignItems: 'center', justifyContent: 'center' }}>
                {coche && <Icone nom="check" taille={16} couleur="#fff" />}
              </View>
            </Pressable>
          );
        })}
      </Carte>
      <Message texte={erreurEnvoi} />
      <Bouton titre={id ? 'Enregistrer' : immediate ? 'Ouvrir la salle' : 'Planifier et inviter'} icone={immediate ? 'mic' : 'check'} onPress={envoyer} charge={envoi} desactive={!pret} />
      {!invites.length && <Note>Choisissez au moins un participant.</Note>}
    </View>
  );
}
