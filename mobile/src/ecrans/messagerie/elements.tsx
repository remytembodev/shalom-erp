// Éléments de la messagerie mobile : avatar, bulle, lecteur vocal, sondage, réactions, feuille d'actions.
import React, { useEffect, useRef, useState } from 'react';
import { Image, Linking, Modal, Pressable, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { AudioPlayer, setAudioModeAsync, useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import { imageProtegee, pluriel } from '../../api';
import { Aller, Ecran } from '../../nav';
import { Badge, C, Icone, NomIcone, P, T, s, vibrer } from '../../ui';
import { MessageErp, ReactionGroupe, Sondage } from '../../types';

export const BLEU_MIEN = C.bleu;
const TEINTES: [string, string][] = [['#DCE6F5', '#1D3A66'], ['#FFE3C2', '#8A4600'], ['#D7F0E0', '#12603B'], ['#EEDDF3', '#6E2A80'], ['#D6EEF2', '#0E5F70'], ['#FADCD9', '#9A2A1E']];
const ECRANS_FICHE = ['tache', 'projet', 'prospect', 'courrier', 'intervention', 'article', 'facture'];

export const initiales = (nom: string) => nom.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]!.toUpperCase()).join('') || '?';
const teinte = (nom: string) => { let h = 0; for (const c of nom) h = (h * 31 + c.charCodeAt(0)) >>> 0; return TEINTES[h % TEINTES.length]!; };
const deux = (n: number) => String(n).padStart(2, '0');
export const heure = (iso: string) => { const d = new Date(iso); return `${deux(d.getHours())}:${deux(d.getMinutes())}`; };
export const duree = (sec: number) => `${Math.floor(Math.max(0, sec) / 60)}:${deux(Math.floor(Math.max(0, sec) % 60))}`;

/** « 14:05 » aujourd'hui, « Hier », sinon « 03/12 ». */
export function quand(iso: string): string {
  const d = new Date(iso), auj = new Date();
  if (d.toDateString() === auj.toDateString()) return heure(iso);
  const hier = new Date(auj); hier.setDate(auj.getDate() - 1);
  return d.toDateString() === hier.toDateString() ? 'Hier' : `${deux(d.getDate())}/${deux(d.getMonth() + 1)}`;
}

const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
/** « Aujourd'hui », « Hier », « Mardi 8 décembre ». */
export function jourLisible(iso: string): string {
  const d = new Date(iso), auj = new Date();
  if (d.toDateString() === auj.toDateString()) return 'Aujourd\'hui';
  const hier = new Date(auj); hier.setDate(auj.getDate() - 1);
  if (d.toDateString() === hier.toDateString()) return 'Hier';
  const t = `${JOURS[d.getDay()]} ${d.getDate()} ${MOIS[d.getMonth()]}${d.getFullYear() !== auj.getFullYear() ? ` ${d.getFullYear()}` : ''}`;
  return t[0]!.toUpperCase() + t.slice(1);
}

export function Avatar({ nom, taille = 40, icone, fond }: { nom: string; taille?: number; icone?: NomIcone; fond?: 'annonces' | 'groupe' | 'client' }) {
  const [bg, fg] = fond === 'annonces' ? [C.or, '#fff'] : fond === 'groupe' ? [C.bleu, '#fff'] : fond === 'client' ? [C.ok, '#fff'] : teinte(nom);
  return (
    <View style={{ width: taille, height: taille, borderRadius: taille / 2, backgroundColor: bg, alignItems: 'center', justifyContent: 'center' }}>
      {icone ? <Icone nom={icone} taille={Math.round(taille * 0.45)} couleur={fg} /> : <T style={{ fontFamily: P.titre, fontSize: Math.round(taille * 0.36), color: fg }}>{initiales(nom)}</T>}
    </View>
  );
}

export const couleurNom = (nom: string) => teinte(nom)[1];

export function SeparateurJour({ texte }: { texte: string }) {
  return (
    <View style={{ alignItems: 'center', marginVertical: 10 }}>
      <View style={{ backgroundColor: '#fff', borderRadius: 99, paddingHorizontal: 12, paddingVertical: 4, shadowColor: '#0B1F3A', shadowOpacity: 0.08, shadowRadius: 2, shadowOffset: { width: 0, height: 1 }, elevation: 1 }}>
        <T style={{ fontSize: 12, fontFamily: P.texteMoyen, color: C.texte2 }}>{texte}</T>
      </View>
    </View>
  );
}

// --- Lecteur de message vocal : un seul joue à la fois ---
let joueurActif: AudioPlayer | null = null;
let modeAudioPret = false;

export function Vocal({ m, sombre }: { m: MessageErp; sombre: boolean }) {
  // Le lien signé change à chaque relecture du fil : on garde le premier pour ne pas couper la lecture
  const source = useRef({ uri: m.fichier!.url }).current;
  const joueur = useAudioPlayer(source, { updateInterval: 200 });
  const st = useAudioPlayerStatus(joueur);
  const total = st.duration > 0 ? st.duration : (m.duree ?? 0);
  const part = total > 0 ? Math.min(1, st.currentTime / total) : 0;
  const [largeur, setLargeur] = useState(0);
  const barres = useRef(Array.from({ length: 26 }, (_, i) => 25 + ((m.id * 7919 + i * 104729) % 75))).current;

  useEffect(() => { if (st.didJustFinish) { joueur.pause(); joueur.seekTo(0); } }, [st.didJustFinish, joueur]);

  async function basculer() {
    if (st.playing) { joueur.pause(); return; }
    if (!modeAudioPret) { modeAudioPret = true; await setAudioModeAsync({ playsInSilentMode: true }).catch(() => {}); }
    if (joueurActif && joueurActif !== joueur) { try { joueurActif.pause(); } catch { /* joueur déjà libéré */ } }
    joueurActif = joueur;
    if (total > 0 && st.currentTime >= total - 0.2) await joueur.seekTo(0);
    joueur.play();
  }

  const couleurLu = sombre ? C.orSurBleu : C.or;
  const couleurBarre = sombre ? 'rgba(255,255,255,.35)' : 'rgba(11,31,58,.22)';
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, minWidth: 220, paddingVertical: 2 }}>
      <Pressable onPress={basculer} accessibilityRole="button" accessibilityLabel={st.playing ? 'Mettre en pause' : `Écouter le message vocal de ${duree(total)}`}
        style={({ pressed }) => ({ width: 40, height: 40, borderRadius: 20, backgroundColor: pressed ? C.orSurvol : C.or, alignItems: 'center', justifyContent: 'center' })}>
        <Icone nom={st.playing ? 'pause' : 'play'} taille={18} couleur="#fff" />
      </Pressable>
      <Pressable style={{ flex: 1, height: 30, flexDirection: 'row', alignItems: 'center', gap: 2 }} onLayout={(e) => setLargeur(e.nativeEvent.layout.width)}
        onPress={(e) => { if (total > 0 && largeur > 0) joueur.seekTo(Math.max(0, Math.min(total, (e.nativeEvent.locationX / largeur) * total))); }}
        accessibilityLabel="Avancer dans le message vocal">
        {barres.map((h, i) => <View key={i} style={{ flex: 1, height: `${h}%`, borderRadius: 2, backgroundColor: i / barres.length < part ? couleurLu : couleurBarre }} />)}
      </Pressable>
      <T style={{ fontSize: 12, color: sombre ? 'rgba(255,255,255,.8)' : C.doux, minWidth: 34, fontVariant: ['tabular-nums'] }}>{duree(st.playing || st.currentTime > 0 ? st.currentTime : total)}</T>
    </View>
  );
}

// --- Sondage : choix, résultats en barres, clôture ---
export function SondageCarte({ sondage: so, sombre, onVoter, onClore }: { sondage: Sondage; sombre: boolean; onVoter: (ids: number[]) => Promise<void>; onClore: (rouvrir: boolean) => void }) {
  const [choix, setChoix] = useState<number[]>(() => so.options.filter((o) => o.mien).map((o) => o.id));
  const [envoi, setEnvoi] = useState(false);
  useEffect(() => { setChoix(so.options.filter((o) => o.mien).map((o) => o.id)); }, [so]);
  const voir = so.a_vote || so.clos || so.peut_clore;
  const max = Math.max(0, ...so.options.map((o) => o.voix));
  const texte = sombre ? '#fff' : C.texte;
  const doux = sombre ? 'rgba(255,255,255,.75)' : C.doux;

  async function choisir(id: number) {
    if (so.clos || envoi) return;
    vibrer('leger');
    if (!so.multiple) { setChoix([id]); setEnvoi(true); try { await onVoter([id]); } finally { setEnvoi(false); } return; }
    setChoix((c) => (c.includes(id) ? c.filter((x) => x !== id) : [...c, id]));
  }
  async function valider() { setEnvoi(true); try { await onVoter(choix); } finally { setEnvoi(false); } }
  const change = so.multiple && JSON.stringify([...choix].sort()) !== JSON.stringify(so.options.filter((o) => o.mien).map((o) => o.id).sort());

  return (
    <View style={{ minWidth: 240, paddingVertical: 2 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
        <Icone nom="bar-chart-2" taille={14} couleur={sombre ? C.orSurBleu : C.orTexte} />
        <T style={{ fontSize: 11, fontFamily: P.texteGras, letterSpacing: 0.6, color: sombre ? C.orSurBleu : C.orTexte }}>SONDAGE{so.multiple ? ' · PLUSIEURS CHOIX' : ''}</T>
      </View>
      <T style={{ fontFamily: P.titre, fontSize: 16, color: texte, marginTop: 4, marginBottom: 10, lineHeight: 22 }}>{so.question}</T>
      <View style={{ gap: 6 }}>
        {so.options.map((o) => {
          const coche = choix.includes(o.id);
          const gagnant = so.clos && max > 0 && o.voix === max;
          return (
            <Pressable key={o.id} onPress={() => choisir(o.id)} disabled={so.clos} accessibilityRole={so.multiple ? 'checkbox' : 'radio'} accessibilityState={{ checked: coche, disabled: so.clos }}
              accessibilityLabel={`${o.libelle}${voir ? `, ${o.pourcentage} %, ${pluriel(o.voix, 'voix')}` : ''}`}
              style={{ borderRadius: 12, borderWidth: 1, borderColor: coche ? C.or : sombre ? 'rgba(255,255,255,.2)' : C.trait, backgroundColor: sombre ? 'rgba(255,255,255,.06)' : '#fff', overflow: 'hidden' }}>
              {voir && <View style={[StyleSheet.absoluteFill, { width: `${o.pourcentage}%`, backgroundColor: coche ? (sombre ? 'rgba(247,166,59,.3)' : C.orClair) : (sombre ? 'rgba(255,255,255,.1)' : C.bleuClair) }]} />}
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10, paddingHorizontal: 12 }}>
                {!so.clos && <View style={{ width: 20, height: 20, borderRadius: so.multiple ? 6 : 10, borderWidth: 2, borderColor: coche ? C.or : sombre ? 'rgba(255,255,255,.5)' : C.champ, backgroundColor: coche ? C.or : 'transparent', alignItems: 'center', justifyContent: 'center' }}>
                  {coche && <Icone nom="check" taille={13} couleur="#fff" />}
                </View>}
                <T style={{ flex: 1, color: texte, fontFamily: gagnant ? P.texteGras : P.texte, fontSize: 15 }}>{o.libelle}</T>
                {voir && <T style={{ color: texte, fontFamily: P.texteGras, fontSize: 13 }}>{o.pourcentage} %</T>}
              </View>
            </Pressable>
          );
        })}
      </View>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 8, gap: 8, flexWrap: 'wrap' }}>
        <T style={{ fontSize: 12, color: doux }}>{pluriel(so.votants, 'votant(s)')}{so.clos ? ' · Sondage clos' : !voir ? ' · votez pour voir les résultats' : ''}</T>
        {change && <Pressable onPress={valider} disabled={envoi} accessibilityRole="button" style={{ backgroundColor: C.or, borderRadius: 99, paddingHorizontal: 14, paddingVertical: 6 }}>
          <T style={{ fontFamily: P.texteGras, color: '#fff', fontSize: 13 }}>{so.a_vote ? 'Changer mon vote' : 'Voter'}</T>
        </Pressable>}
      </View>
      {so.peut_clore && <Pressable onPress={() => onClore(so.clos)} accessibilityRole="button" hitSlop={8} style={{ marginTop: 6, alignSelf: 'flex-start' }}>
        <T style={{ fontSize: 12, fontFamily: P.texteMoyen, color: doux, textDecorationLine: 'underline' }}>{so.clos ? 'Rouvrir le sondage' : 'Clore le sondage'}</T>
      </Pressable>}
    </View>
  );
}

export function Reactions({ groupes, onReagir, aDroite }: { groupes: ReactionGroupe[]; onReagir: (e: string) => void; aDroite?: boolean }) {
  if (!groupes.length) return null;
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 4, marginTop: -6, paddingHorizontal: 8, justifyContent: aDroite ? 'flex-end' : 'flex-start' }}>
      {groupes.map((g) => (
        <Pressable key={g.emoji} onPress={() => onReagir(g.emoji)} accessibilityRole="button" accessibilityLabel={`${g.emoji} ${g.nombre} : ${g.noms.join(', ')}${g.mien ? ', touchez pour retirer la vôtre' : ''}`}
          style={{ flexDirection: 'row', alignItems: 'center', gap: 3, height: 26, paddingHorizontal: 8, borderRadius: 13, borderWidth: 1, borderColor: g.mien ? C.or : C.trait, backgroundColor: g.mien ? C.orClair : '#fff' }}>
          <T style={{ fontSize: 13 }}>{g.emoji}</T><T style={{ fontSize: 11, fontFamily: P.texteGras, color: C.texte2 }}>{g.nombre}</T>
        </Pressable>
      ))}
    </View>
  );
}

/** Contenu d'un message : texte, vocal, photo, document, fiche, sondage. */
export function Contenu({ m, sombre, aller, onVoter, onClore }: {
  m: MessageErp; sombre: boolean; aller: Aller; onVoter: (sondageId: number, ids: number[]) => Promise<void>; onClore: (sondageId: number, rouvrir: boolean) => void;
}) {
  const [vue, setVue] = useState(false);
  const texte = sombre ? '#fff' : C.texte;
  if (m.supprime) return <T style={{ color: sombre ? 'rgba(255,255,255,.7)' : C.doux, fontStyle: 'italic' }}>Message supprimé</T>;
  const ouvrirFiche = () => {
    const c = m.lien?.cible;
    if (c && ECRANS_FICHE.includes(c.nom) && c.id) aller({ nom: c.nom, id: c.id } as Ecran);
    else if (c?.nom === 'prospection') aller({ nom: 'prospection' });
    else if (m.lien) Linking.openURL(m.lien.web);
  };
  const carteFond = sombre ? 'rgba(255,255,255,.1)' : C.fond;
  const ext = (m.fichier?.nom.split('.').pop() ?? '').toLowerCase();
  const couleurExt = ext === 'pdf' ? '#D93025' : ['doc', 'docx'].includes(ext) ? '#2B5DB8' : ['xls', 'xlsx', 'csv'].includes(ext) ? '#1E7E45' : ['ppt', 'pptx'].includes(ext) ? '#D2541C' : C.doux;
  return (
    <View style={{ gap: 6 }}>
      {m.genre === 'vocal' && m.fichier && <Vocal m={m} sombre={sombre} />}
      {m.genre === 'sondage' && m.sondage && <SondageCarte sondage={m.sondage} sombre={sombre} onVoter={(ids) => onVoter(m.sondage!.id, ids)} onClore={(r) => onClore(m.sondage!.id, r)} />}
      {m.fichier && m.fichier.image && (
        <Pressable onPress={() => setVue(true)} accessibilityRole="imagebutton" accessibilityLabel={`Agrandir la photo ${m.fichier.nom}`}>
          <Image source={imageProtegee(m.fichier.chemin) ?? undefined} style={{ width: 240, height: 200, borderRadius: 14, backgroundColor: C.traitFin }} resizeMode="cover" />
        </Pressable>
      )}
      {m.fichier && !m.fichier.image && m.genre !== 'vocal' && (
        <Pressable onPress={() => Linking.openURL(m.fichier!.url)} accessibilityRole="link" accessibilityLabel={`Ouvrir le document ${m.fichier.nom}`}
          style={{ flexDirection: 'row', alignItems: 'center', gap: 10, padding: 8, borderRadius: 12, backgroundColor: carteFond, minWidth: 220 }}>
          <View style={{ width: 36, height: 42, borderRadius: 8, backgroundColor: couleurExt, alignItems: 'center', justifyContent: 'flex-end', paddingBottom: 5 }}>
            <T style={{ color: '#fff', fontSize: 9, fontFamily: P.texteGras }}>{(ext || 'doc').slice(0, 4).toUpperCase()}</T>
          </View>
          <View style={{ flex: 1, minWidth: 0 }}>
            <T style={{ color: texte, fontFamily: P.texteMoyen, fontSize: 14 }} numberOfLines={1}>{m.fichier.nom}</T>
            <T style={{ color: sombre ? 'rgba(255,255,255,.7)' : C.doux, fontSize: 12 }}>{m.fichier.taille ? (m.fichier.taille > 1048576 ? `${(m.fichier.taille / 1048576).toFixed(1).replace('.', ',')} Mo` : `${Math.max(1, Math.round(m.fichier.taille / 1024))} Ko`) : ''} · Ouvrir</T>
          </View>
          <Icone nom="download" taille={18} couleur={texte} />
        </Pressable>
      )}
      {!!m.texte && <T selectable style={{ color: texte, fontSize: 15, lineHeight: 21 }}>{m.texte}</T>}
      {m.lien && (
        <Pressable onPress={ouvrirFiche} accessibilityRole="link" accessibilityLabel={`Ouvrir la fiche ${m.lien.titre}`}
          style={{ flexDirection: 'row', alignItems: 'center', gap: 10, padding: 8, borderRadius: 12, backgroundColor: carteFond, minWidth: 200 }}>
          <View style={{ width: 36, height: 36, borderRadius: 10, backgroundColor: sombre ? 'rgba(247,166,59,.2)' : C.orClair, alignItems: 'center', justifyContent: 'center' }}>
            <Icone nom="link" taille={16} couleur={sombre ? C.orSurBleu : C.orTexte} />
          </View>
          <View style={{ flex: 1, minWidth: 0 }}>
            <T style={{ color: texte, fontFamily: P.texteMoyen, fontSize: 14 }} numberOfLines={1}>{m.lien.titre}</T>
            <T style={{ color: sombre ? 'rgba(255,255,255,.7)' : C.doux, fontSize: 12 }}>Ouvrir la fiche</T>
          </View>
          <Icone nom="chevron-right" taille={18} couleur={texte} />
        </Pressable>
      )}
      {m.fichier?.image && (
        <Modal visible={vue} transparent animationType="fade" onRequestClose={() => setVue(false)} statusBarTranslucent>
          <Pressable onPress={() => setVue(false)} accessibilityRole="button" accessibilityLabel="Fermer la photo" style={{ flex: 1, backgroundColor: 'rgba(6,14,28,.95)', alignItems: 'center', justifyContent: 'center' }}>
            <Image source={imageProtegee(m.fichier.chemin) ?? undefined} style={{ width: '100%', height: '80%' }} resizeMode="contain" />
            <View style={{ position: 'absolute', top: 48, right: 16, width: 44, height: 44, borderRadius: 22, backgroundColor: 'rgba(255,255,255,.15)', alignItems: 'center', justifyContent: 'center' }}>
              <Icone nom="x" taille={22} couleur="#fff" />
            </View>
          </Pressable>
        </Modal>
      )}
    </View>
  );
}

/** Bulle d'une conversation privée ou d'un groupe. */
export function Bulle({ m, groupe, suite, aller, onActions, onReagir, onVoter, onClore }: {
  m: MessageErp; groupe: boolean; suite: boolean; aller: Aller; onActions: (m: MessageErp) => void; onReagir: (m: MessageErp, e: string) => void;
  onVoter: (sondageId: number, ids: number[]) => Promise<void>; onClore: (sondageId: number, rouvrir: boolean) => void;
}) {
  const mien = m.mien;
  const media = !m.supprime && !!m.fichier?.image && !m.texte && !m.lien;
  const l = m.lecture;
  const etat = !l ? null : l.total > 0 && l.lus >= l.total ? 'tous' : l.lus > 0 ? 'part' : 'envoye';
  const meta = (
    <View style={[{ flexDirection: 'row', alignItems: 'center', gap: 3, alignSelf: 'flex-end', marginTop: 2 }, media && { position: 'absolute', right: 10, bottom: 8, backgroundColor: 'rgba(0,0,0,.45)', paddingHorizontal: 7, paddingVertical: 1, borderRadius: 99 }]}>
      <T style={{ fontSize: 11, color: media ? '#fff' : mien ? 'rgba(255,255,255,.65)' : C.doux }}>{heure(m.date)}</T>
      {etat && <View accessibilityLabel={etat === 'envoye' ? 'Envoyé' : 'Vu'} style={{ flexDirection: 'row' }}>
        <Icone nom="check" taille={13} couleur={etat === 'tous' ? C.orSurBleu : etat === 'part' ? '#A9C4EA' : 'rgba(255,255,255,.65)'} />
        {etat !== 'envoye' && <View style={{ marginLeft: -8 }}><Icone nom="check" taille={13} couleur={etat === 'tous' ? C.orSurBleu : '#A9C4EA'} /></View>}
      </View>}
    </View>
  );
  return (
    <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 6, marginTop: suite ? 2 : 8, justifyContent: mien ? 'flex-end' : 'flex-start', paddingLeft: mien ? 40 : 0, paddingRight: mien ? 0 : 40 }}>
      {groupe && !mien && (suite ? <View style={{ width: 30 }} /> : <Avatar nom={m.auteur} taille={30} />)}
      <View style={{ flexShrink: 1, alignItems: mien ? 'flex-end' : 'flex-start' }}>
        <Pressable onLongPress={() => { vibrer('leger'); onActions(m); }} delayLongPress={350} accessibilityHint="Appui long : réagir ou supprimer"
          style={{ backgroundColor: mien ? BLEU_MIEN : '#fff', borderRadius: 18, borderBottomRightRadius: mien ? 6 : 18, borderBottomLeftRadius: mien ? 18 : 6,
            borderTopRightRadius: mien && suite ? 6 : 18, borderTopLeftRadius: !mien && suite ? 6 : 18,
            paddingHorizontal: media ? 4 : 12, paddingTop: media ? 4 : 8, paddingBottom: media ? 4 : 6,
            shadowColor: '#0B1F3A', shadowOpacity: mien ? 0 : 0.08, shadowRadius: 1.5, shadowOffset: { width: 0, height: 1 }, elevation: mien ? 0 : 1 }}>
          {groupe && !mien && !suite && <T style={{ fontSize: 12, fontFamily: P.texteGras, color: couleurNom(m.auteur), marginBottom: 2 }}>{m.auteur}</T>}
          <Contenu m={m} sombre={mien} aller={aller} onVoter={onVoter} onClore={onClore} />
          {meta}
        </Pressable>
        <Reactions groupes={m.reactions} onReagir={(e) => onReagir(m, e)} aDroite={mien} />
      </View>
    </View>
  );
}

/** Carte d'annonce : auteur, contenu, réactions, « Lu par », réponses, bouton Répondre. */
export function CarteAnnonce({ m, aller, onActions, onReagir, onVoter, onClore, onRepondre }: {
  m: MessageErp; aller: Aller; onActions: (m: MessageErp) => void; onReagir: (m: MessageErp, e: string) => void;
  onVoter: (sondageId: number, ids: number[]) => Promise<void>; onClore: (sondageId: number, rouvrir: boolean) => void; onRepondre: (m: MessageErp) => void;
}) {
  return (
    <View style={{ backgroundColor: '#fff', borderRadius: 18, borderTopWidth: 3, borderTopColor: C.or, padding: 14, marginBottom: 12, shadowColor: '#0B1F3A', shadowOpacity: 0.06, shadowRadius: 8, shadowOffset: { width: 0, height: 2 }, elevation: 1 }}>
      <Pressable onLongPress={() => { vibrer('leger'); onActions(m); }} delayLongPress={350} accessibilityHint="Appui long : réagir ou supprimer">
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 10 }}>
          <Avatar nom={m.auteur} taille={40} />
          <View style={{ flex: 1, minWidth: 0 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, flexWrap: 'wrap' }}>
              <T style={[s.gras, { fontSize: 15 }]} numberOfLines={1}>{m.mien ? 'Vous' : m.auteur}</T>
              {m.direction && <Badge ton="marque" texte="Direction" />}
            </View>
            <T style={{ fontSize: 12, color: C.doux }}>{heure(m.date)}</T>
          </View>
        </View>
        <Contenu m={m} sombre={false} aller={aller} onVoter={onVoter} onClore={onClore} />
      </Pressable>
      {m.reactions.length > 0 && <View style={{ marginTop: 14 }}><Reactions groupes={m.reactions} onReagir={(e) => onReagir(m, e)} /></View>}
      {!m.supprime && (
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginTop: 10, paddingTop: 8, borderTopWidth: 1, borderTopColor: C.traitFin }}>
          {m.lecture ? <View style={{ flexDirection: 'row', alignItems: 'center', gap: 5 }} accessibilityLabel={`Lu par ${m.lecture.lus} sur ${m.lecture.total}${m.lecture.noms.length ? ' : ' + m.lecture.noms.join(', ') : ''}`}>
            <Icone nom="eye" taille={14} couleur={C.doux} /><T style={{ fontSize: 12, color: C.doux }}>Lu par {m.lecture.lus} sur {m.lecture.total}</T>
          </View> : <View />}
          <T style={{ fontSize: 12, color: C.doux }}>{m.reponses.length ? pluriel(m.reponses.length, 'réponse(s)') : 'Aucune réponse'}</T>
        </View>
      )}
      {m.reponses.length > 0 && (
        <View style={{ marginTop: 10, gap: 8 }}>
          {m.reponses.map((r) => (
            <View key={r.id} style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-start' }}>
              <Avatar nom={r.auteur} taille={28} />
              <View style={{ flex: 1, minWidth: 0, alignItems: 'flex-start' }}>
                <Pressable onLongPress={() => { vibrer('leger'); onActions(r); }} delayLongPress={350} accessibilityHint="Appui long : réagir ou supprimer"
                  style={{ backgroundColor: C.fond, borderRadius: 16, borderTopLeftRadius: 4, paddingHorizontal: 12, paddingVertical: 7, maxWidth: '100%' }}>
                  <View style={{ flexDirection: 'row', gap: 6, alignItems: 'baseline' }}>
                    <T style={{ fontFamily: P.texteGras, fontSize: 12 }}>{r.mien ? 'Vous' : r.auteur}</T>
                    <T style={{ fontSize: 11, color: C.doux }}>{quand(r.date)}</T>
                  </View>
                  <Contenu m={r} sombre={false} aller={aller} onVoter={onVoter} onClore={onClore} />
                </Pressable>
                {r.reactions.length > 0 && <View style={{ marginTop: 8 }}><Reactions groupes={r.reactions} onReagir={(e) => onReagir(r, e)} /></View>}
              </View>
            </View>
          ))}
        </View>
      )}
      {!m.supprime && (
        <Pressable onPress={() => onRepondre(m)} accessibilityRole="button" accessibilityLabel={`Répondre à l'annonce de ${m.auteur}`} hitSlop={6}
          style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', marginTop: 10, paddingVertical: 6, paddingHorizontal: 12, borderRadius: 99, backgroundColor: pressed ? C.bleuClair : 'transparent' })}>
          <Icone nom="message-circle" taille={16} couleur={C.bleu} /><T style={[s.gras, { color: C.bleu, fontSize: 13 }]}>Répondre</T>
        </Pressable>
      )}
    </View>
  );
}

/** Feuille d'actions d'un message (appui long) : réactions rapides, supprimer. */
export function FeuilleActions({ m, reactions, onFermer, onReagir, onSupprimer }: {
  m: MessageErp | null; reactions: string[]; onFermer: () => void; onReagir: (m: MessageErp, e: string) => void; onSupprimer: (m: MessageErp) => void;
}) {
  const marges = useSafeAreaInsets();
  return (
    <Modal visible={!!m} transparent animationType="fade" onRequestClose={onFermer} statusBarTranslucent>
      <View style={{ flex: 1, justifyContent: 'flex-end' }}>
        <Pressable onPress={onFermer} accessibilityRole="button" accessibilityLabel="Fermer" style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: 'rgba(11,31,58,.4)' }} />
        {m && <View style={{ backgroundColor: '#fff', borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 16, paddingBottom: 16 + marges.bottom, gap: 10 }}>
          <View style={{ alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: C.champ }} />
          {!m.supprime && <View style={{ flexDirection: 'row', justifyContent: 'space-between', backgroundColor: C.fond, borderRadius: 99, padding: 6 }}>
            {reactions.map((e) => {
              const mien = m.reactions.some((g) => g.emoji === e && g.mien);
              return (
                <Pressable key={e} onPress={() => { onReagir(m, e); onFermer(); }} accessibilityRole="button" accessibilityLabel={`Réagir ${e}`}
                  style={({ pressed }) => ({ width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', backgroundColor: mien ? C.orPastille : pressed ? '#fff' : 'transparent', transform: [{ scale: pressed ? 1.15 : 1 }] })}>
                  <T style={{ fontSize: 24 }}>{e}</T>
                </Pressable>
              );
            })}
          </View>}
          {m.peut_supprimer && (
            <Pressable onPress={() => { onFermer(); onSupprimer(m); }} accessibilityRole="button"
              style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 52, paddingHorizontal: 12, borderRadius: 12, backgroundColor: pressed ? C.dangerFond : 'transparent' })}>
              <Icone nom="trash-2" taille={20} couleur={C.danger} /><T style={{ color: C.danger, fontFamily: P.texteMoyen, fontSize: 16 }}>Supprimer pour tout le monde</T>
            </Pressable>
          )}
        </View>}
      </View>
    </Modal>
  );
}
