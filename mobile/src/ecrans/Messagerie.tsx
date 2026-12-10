// Messagerie : la liste des conversations (annonces, privé, groupes) et le fil d'une conversation,
// avec photos, documents, fiches, messages vocaux, sondages et réactions.
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Alert, FlatList, Linking, Modal, Platform, Pressable, ScrollView, Switch, TextInput, View } from 'react-native';
import { useIsFocused } from '@react-navigation/native';
import { KeyboardAvoidingView, useKeyboardState } from 'react-native-keyboard-controller';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as DocumentPicker from 'expo-document-picker';
import { AudioQuality, IOSOutputFormat, RecordingOptions, RecordingPresets, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder } from 'expo-audio';

import { api, envoyerOuDifferer, Fichier, pluriel } from '../api';
import { Liste } from '../cadre';
import { useDonnees } from '../hooks';
import { Aller } from '../nav';
import { effacerNotificationsAffichees } from '../notifications';
import { choisirPhoto } from '../photo';
import { BarreRecherche, Bouton, C, Chargement, FeuilleChoix, Icone, Message, NomIcone, Note, P, T, s, vibrer } from '../ui';
import { FicheJointe, FilConversation, ListeConversations, MessageErp } from '../types';
import { Avatar, Bulle, CarteAnnonce, duree, FeuilleActions, jourLisible, quand, SeparateurJour } from './messagerie/elements';

/**
 * Réglage « voix » : mono, 32 kbit/s AAC (.m4a), environ 240 Ko par minute, soit 4 fois moins que le préréglage
 * « haute qualité » (stéréo 128 kbit/s, pensé pour la musique). Sur une connexion mobile lente, un vocal
 * trop lourd n'arrivait pas à monter à temps et restait bloqué dans la file d'attente.
 */
const REGLAGE_VOIX: RecordingOptions = {
  ...RecordingPresets.HIGH_QUALITY,
  sampleRate: 22050,
  numberOfChannels: 1,
  bitRate: 32000,
  android: { outputFormat: 'mpeg4', audioEncoder: 'aac' },
  ios: { ...RecordingPresets.HIGH_QUALITY.ios, outputFormat: IOSOutputFormat.MPEG4AAC, audioQuality: AudioQuality.MEDIUM },
  web: { mimeType: 'audio/webm', bitsPerSecond: 32000 },
};

const ICONE_APERCU: Record<string, NomIcone> = { vocal: 'mic', sondage: 'bar-chart-2', photo: 'image' };
const REACTIONS = ['👍', '❤️', '😂', '😮', '🙏', '✅'];
type Source = 'camera' | 'galerie' | 'document' | 'fiche' | 'sondage';

/** Liste des conversations : annonces en tête, puis les plus récentes ; « Nouveau message » pour écrire à un collègue. */
export function ListeMessagerie({ aller, version }: { aller: Aller; version: number }) {
  const { donnees: d, erreur, charge, recharger } = useDonnees<ListeConversations>(() => api.get('/messagerie'), [version]);
  const [choix, setChoix] = useState(false);
  const [contacts, setContacts] = useState<{ id: number; nom: string; role: string }[]>([]);
  const [erreurAction, setErreurAction] = useState<string | null>(null);
  const [q, setQ] = useState('');

  // Rafraîchit la liste toutes les 20 s tant que l'écran est ouvert
  useEffect(() => { const t = setInterval(() => { recharger(); }, 20000); return () => clearInterval(t); }, [recharger]);
  // Retour depuis une conversation : ses messages viennent d'être lus, sa pastille disparaît aussitôt
  const visible = useIsFocused();
  const dejaVisible = useRef(false);
  useEffect(() => {
    if (visible && dejaVisible.current) recharger();
    if (visible) dejaVisible.current = true;
  }, [visible, recharger]);

  async function nouveau() {
    setErreurAction(null);
    try { setContacts(await api.get('/messagerie/contacts')); setChoix(true); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Liste des collègues indisponible.'); }
  }

  async function ouvrir(id: number | null) {
    setChoix(false);
    if (!id) return;
    try { const r = await api.post('/messagerie/prive', { user_id: id }); aller({ nom: 'conversation', id: r.id }); }
    catch (e) { setErreurAction(e instanceof Error ? e.message : 'Conversation impossible à ouvrir.'); }
  }

  const filtrees = useMemo(() => (d?.conversations ?? []).filter((c) => !q.trim() || c.titre.toLowerCase().includes(q.trim().toLowerCase())), [d, q]);

  return (
    <>
      <Liste donnees={d ? filtrees : undefined} charge={charge} recharger={recharger}
        entete={<View style={{ marginBottom: 8, gap: 10 }}>
          <Message texte={erreur ?? erreurAction} />
          <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}>
            <View style={{ flex: 1 }}><BarreRecherche valeur={q} onChange={setQ} onLancer={setQ} placeholder="Rechercher une conversation" libelle="Rechercher une conversation" /></View>
            <Pressable onPress={nouveau} accessibilityRole="button" accessibilityLabel="Nouveau message"
              style={({ pressed }) => ({ width: 48, height: 48, borderRadius: 24, backgroundColor: pressed ? C.orSurvol : C.or, alignItems: 'center', justifyContent: 'center' })}>
              <Icone nom="edit-3" taille={20} couleur="#fff" />
            </Pressable>
          </View>
          {d?.direction && <Note>Les groupes d'équipe se créent sur le web (Messagerie → icône des personnes).</Note>}
        </View>}
        rendu={(c) => {
          const icone = c.dernier?.genre ? ICONE_APERCU[c.dernier.genre] : undefined;
          return (
            <Pressable key={c.id} onPress={() => aller({ nom: 'conversation', id: c.id })} accessibilityRole="button"
              accessibilityLabel={`${c.titre}${c.non_lus ? `, ${pluriel(c.non_lus, 'message(s) non lu(s)')}` : ''}`}
              style={({ pressed }) => [{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10, paddingHorizontal: 10, borderRadius: 16, backgroundColor: pressed ? C.traitFin : 'transparent' }]}>
              {c.type === 'annonces' ? <Avatar nom="Annonces" taille={50} icone="bell" fond="annonces" />
                : c.type === 'groupe' ? <Avatar nom={c.titre} taille={50} icone="users" fond="groupe" />
                : c.type === 'client' ? <Avatar nom={c.titre} taille={50} icone="briefcase" fond="client" /> : <Avatar nom={c.titre} taille={50} />}
              <View style={{ flex: 1, minWidth: 0, gap: 2 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                  <T style={{ flex: 1, fontFamily: c.non_lus ? P.texteGras : P.texteMoyen, fontSize: 16 }} numberOfLines={1}>{c.titre}</T>
                  {c.dernier && <T style={{ fontSize: 12, color: c.non_lus ? C.orTexte : C.doux, fontFamily: c.non_lus ? P.texteGras : P.texte }}>{quand(c.dernier.date)}</T>}
                </View>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                  <View style={{ flex: 1, flexDirection: 'row', alignItems: 'center', gap: 4, minWidth: 0 }}>
                    {c.dernier && (c.type !== 'prive' || c.dernier.auteur === 'Vous') && <T style={{ color: C.doux, fontSize: 14 }}>{(c.dernier.auteur ?? '').split(' ')[0]} :</T>}
                    {icone && <Icone nom={icone} taille={14} couleur={C.doux} />}
                    <T style={{ flex: 1, color: c.non_lus ? C.texte : C.doux, fontFamily: c.non_lus ? P.texteMoyen : P.texte, fontSize: 14 }} numberOfLines={1}>
                      {c.dernier ? c.dernier.apercu : c.type === 'annonces' ? 'Aucune annonce pour l\'instant' : 'Aucun message'}
                    </T>
                  </View>
                  {c.non_lus > 0 && <View style={{ minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 6, backgroundColor: C.or, alignItems: 'center', justifyContent: 'center' }}>
                    <T style={{ fontSize: 12, fontFamily: P.texteGras, color: '#fff' }}>{c.non_lus > 99 ? '99+' : c.non_lus}</T>
                  </View>}
                </View>
              </View>
            </Pressable>
          );
        }} />
      <FeuilleChoix visible={choix} titre="Écrire à" valeur={null as number | null} onFermer={() => setChoix(false)} onChoisir={ouvrir}
        options={contacts.map((p) => ({ valeur: p.id, texte: p.nom, detail: p.role }))} />
    </>
  );
}

type Element = { cle: string; jour?: string; m?: MessageErp; suite?: boolean };

/** Fil d'une conversation : messages (les plus récents en bas), réponses sous les annonces, zone d'écriture. */
export function Conversation({ id, aller, onMessage, onLu }: { id: number; aller: Aller; onMessage: (m: string) => void; onLu?: () => void }) {
  const marges = useSafeAreaInsets();
  const { donnees: d, erreur, recharger } = useDonnees<FilConversation>(() => api.get(`/messagerie/${id}`), [id]);
  // Fil affiché = messages lus (le serveur les marque à l'ouverture) : pastilles remises à jour,
  // notifications de cette conversation retirées de la barre du téléphone
  const nbAffiches = d?.messages.length;
  useEffect(() => {
    if (nbAffiches === undefined) return;
    effacerNotificationsAffichees((cible) => cible?.nom === 'conversation' && cible.id === id);
    onLu?.();
  }, [nbAffiches, id, onLu]);
  const [texte, setTexte] = useState('');
  const [piece, setPiece] = useState<(Fichier & { image: boolean }) | null>(null);
  const [fiche, setFiche] = useState<FicheJointe | null>(null);
  const [reponseA, setReponseA] = useState<MessageErp | null>(null);
  const [chercheFiche, setChercheFiche] = useState(false);
  const [menu, setMenu] = useState(false);
  const [sondage, setSondage] = useState(false);
  const [actions, setActions] = useState<MessageErp | null>(null);
  const [q, setQ] = useState('');
  const [fiches, setFiches] = useState<FicheJointe[]>([]);
  const [envoi, setEnvoi] = useState(false);
  const [erreurEnvoi, setErreurEnvoi] = useState<string | null>(null);
  // Enregistrement d'un message vocal
  const enregistreur = useAudioRecorder(REGLAGE_VOIX);
  // Clavier ouvert : la zone d'écriture se colle au clavier (sans la marge de la barre de navigation du téléphone)
  const clavierOuvert = useKeyboardState((k) => k.isVisible);
  const [enreg, setEnreg] = useState<number | null>(null); // heure de début
  const [secondes, setSecondes] = useState(0);
  const saisie = useRef<React.ComponentRef<typeof TextInput>>(null);

  // Nouveaux messages, lectures, réactions et votes des collègues : relecture toutes les 10 s (pas pendant un enregistrement)
  useEffect(() => { const t = setInterval(() => { if (enreg === null) recharger(); }, 10000); return () => clearInterval(t); }, [recharger, enreg]);
  useEffect(() => {
    if (enreg === null) return;
    const t = setInterval(() => { const s2 = (Date.now() - enreg) / 1000; setSecondes(s2); if (s2 >= 300) arreter(true); }, 250);
    return () => clearInterval(t);
  }, [enreg]); // eslint-disable-line react-hooks/exhaustive-deps

  const type = d?.conversation.type;
  const annonces = type === 'annonces';
  const peutEcrire = !!d && (d.conversation.peut_ecrire || !!reponseA);
  const contenu = !!texte.trim() || !!piece || !!fiche;

  // Liste inversée (le plus récent en bas) avec les séparateurs de jour et les messages regroupés par auteur
  const elements = useMemo<Element[]>(() => {
    const ms = d?.messages ?? [];
    const res: Element[] = [];
    ms.forEach((m, i) => {
      const prec = ms[i - 1];
      const nouveauJour = !prec || new Date(prec.date).toDateString() !== new Date(m.date).toDateString();
      if (nouveauJour) res.push({ cle: `j-${m.id}`, jour: jourLisible(m.date) });
      const suite = !annonces && !nouveauJour && !!prec && !prec.supprime && prec.auteur_id === m.auteur_id && (new Date(m.date).getTime() - new Date(prec.date).getTime()) < 300000;
      res.push({ cle: `m-${m.id}`, m, suite });
    });
    return res.reverse();
  }, [d, annonces]);

  async function chercher(v: string) {
    setQ(v);
    if (v.trim().length < 2) { setFiches([]); return; }
    try { setFiches(await api.get(`/messagerie/fiches?q=${encodeURIComponent(v.trim())}`)); } catch { setFiches([]); }
  }

  async function joindre(source: Source) {
    setMenu(false); setErreurEnvoi(null);
    if (source === 'fiche') { setChercheFiche(true); return; }
    if (source === 'sondage') { setSondage(true); return; }
    try {
      if (source === 'document') {
        const r = await DocumentPicker.getDocumentAsync({ copyToCacheDirectory: true, multiple: false,
          type: ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'text/plain', 'text/csv', 'image/*'] });
        if (r.canceled || !r.assets?.length) return;
        const a = r.assets[0]!;
        if ((a.size ?? 0) > 10 * 1048576) { setErreurEnvoi('Le fichier dépasse 10 Mo.'); return; }
        const t = a.mimeType ?? 'application/octet-stream';
        setPiece({ uri: a.uri, nom: a.name, type: t, image: t.startsWith('image/') });
        return;
      }
      const p = await choisirPhoto(source, 'photo-message');
      if (p) setPiece({ ...p, image: true });
    } catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Pièce jointe indisponible.'); }
  }

  async function poster(corps: Record<string, unknown>, fichier: Fichier | undefined, libelle: string) {
    setEnvoi(true); setErreurEnvoi(null);
    try {
      const r = await envoyerOuDifferer(`/messagerie/${id}/messages`, { ...corps, parent_id: reponseA?.id }, libelle, fichier);
      if (r.differe) onMessage('Réseau insuffisant : le message est gardé et partira automatiquement à la prochaine connexion.');
      vibrer('succes');
      await recharger();
      return true;
    } catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Envoi impossible.'); return false; }
    finally { setEnvoi(false); }
  }

  async function envoyer() {
    if (!contenu || envoi) return;
    const ok = await poster({ texte: texte.trim(), lien: fiche?.lien, lien_titre: fiche?.titre }, piece ?? undefined, `Message : ${texte.trim().slice(0, 40) || 'pièce jointe'}`);
    if (ok) { setTexte(''); setPiece(null); setFiche(null); setReponseA(null); }
  }

  async function demarrer() {
    setErreurEnvoi(null);
    try {
      const droit = await requestRecordingPermissionsAsync();
      if (!droit.granted) {
        // Refus définitif (« Ne plus demander ») : Android n'affiche plus la demande, on propose d'ouvrir les réglages
        Alert.alert('Micro non autorisé', 'Pour envoyer un message vocal, autorisez le micro pour Ekenge Pilote dans les réglages du téléphone (Autorisations › Micro).', [
          { text: 'Annuler', style: 'cancel' },
          { text: 'Ouvrir les réglages', onPress: () => { Linking.openSettings().catch(() => {}); } },
        ]);
        return;
      }
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      await enregistreur.prepareToRecordAsync();
      enregistreur.record();
      vibrer('leger');
      setSecondes(0); setEnreg(Date.now());
    } catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Enregistrement impossible.'); }
  }

  async function arreter(envoyerVocal: boolean) {
    if (enreg === null) return;
    const s2 = Math.round((Date.now() - enreg) / 1000);
    setEnreg(null);
    try { await enregistreur.stop(); } catch { /* déjà arrêté */ }
    await setAudioModeAsync({ allowsRecording: false, playsInSilentMode: true }).catch(() => {});
    const uri = enregistreur.uri;
    if (!envoyerVocal) return;
    if (!uri || s2 < 1) { setErreurEnvoi('Message vocal trop court : maintenez l\'enregistrement au moins une seconde.'); return; }
    const web = Platform.OS === 'web';
    const ok = await poster({ genre: 'vocal', duree: s2 }, { uri, nom: `vocal.${web ? 'webm' : 'm4a'}`, type: web ? 'audio/webm' : 'audio/mp4' }, `Message vocal (${duree(s2)})`);
    if (ok) setReponseA(null);
  }

  async function reagir(m: MessageErp, e: string) {
    try { await api.post(`/messagerie/messages/${m.id}/reagir`, { emoji: e }); await recharger(); }
    catch (err) { setErreurEnvoi(err instanceof Error ? err.message : 'Réaction impossible.'); }
  }
  async function voter(sondageId: number, ids: number[]) {
    try { await api.post(`/messagerie/sondages/${sondageId}/voter`, { options: ids }); vibrer('succes'); await recharger(); }
    catch (err) { setErreurEnvoi(err instanceof Error ? err.message : 'Vote impossible.'); }
  }
  async function clore(sondageId: number, rouvrir: boolean) {
    try { await api.post(`/messagerie/sondages/${sondageId}/clore`, rouvrir ? { rouvrir: 1 } : {}); await recharger(); }
    catch (err) { setErreurEnvoi(err instanceof Error ? err.message : 'Action impossible.'); }
  }
  function supprimer(m: MessageErp) {
    const faire = async () => {
      try { await api.post(`/messagerie/messages/${m.id}/supprimer`); onMessage('Message supprimé.'); await recharger(); }
      catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Suppression impossible.'); }
    };
    if (Platform.OS === 'web') { if (window.confirm('Supprimer ce message pour tout le monde ?')) faire(); return; }
    Alert.alert('Supprimer ce message ?', 'Il sera effacé pour tout le monde.', [{ text: 'Annuler', style: 'cancel' }, { text: 'Supprimer', style: 'destructive', onPress: faire }]);
  }

  if (!d) return <View style={s.page}>{erreur ? <Message texte={erreur} /> : <Chargement />}</View>;

  const options: { cle: Source; icone: NomIcone; texte: string; couleur: string }[] = [
    { cle: 'camera', icone: 'camera', texte: 'Appareil photo', couleur: '#D2541C' },
    { cle: 'galerie', icone: 'image', texte: 'Galerie', couleur: '#7A4BD3' },
    { cle: 'document', icone: 'file-text', texte: 'Document', couleur: '#2B5DB8' },
    // Fil d'un client (espace client) : ni fiche interne ni sondage
    ...(type !== 'client' ? [{ cle: 'fiche' as const, icone: 'link' as NomIcone, texte: 'Fiche', couleur: C.or }] : []),
    ...(!reponseA && type !== 'client' && d.conversation.peut_ecrire ? [{ cle: 'sondage' as const, icone: 'bar-chart-2' as NomIcone, texte: 'Sondage', couleur: '#1E7E45' }] : []),
  ];

  return (
    <KeyboardAvoidingView behavior="padding" automaticOffset style={{ flex: 1, backgroundColor: '#F3F5F9' }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingVertical: 10, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: C.trait }}>
        {annonces ? <Avatar nom="Annonces" taille={38} icone="bell" fond="annonces" /> : type === 'groupe' ? <Avatar nom={d.conversation.titre} taille={38} icone="users" fond="groupe" /> : type === 'client' ? <Avatar nom={d.conversation.titre} taille={38} icone="briefcase" fond="client" /> : <Avatar nom={d.conversation.titre} taille={38} />}
        <View style={{ flex: 1, minWidth: 0 }}>
          <T style={[s.gras, { fontSize: 16 }]} numberOfLines={1}>{d.conversation.titre}</T>
          <T style={{ color: C.doux, fontSize: 12 }} numberOfLines={1}>{d.conversation.sous_titre}</T>
        </View>
      </View>
      <FlatList
        inverted={elements.length > 0} data={elements} keyExtractor={(e) => e.cle} keyboardShouldPersistTaps="handled"
        contentContainerStyle={{ paddingHorizontal: annonces ? 12 : 10, paddingVertical: 12, flexGrow: 1 }}
        ListEmptyComponent={<View style={{ flex: 1, paddingVertical: 40, paddingHorizontal: 20, alignItems: 'center', justifyContent: 'center', gap: 10 }}>
          <View style={{ width: 64, height: 64, borderRadius: 32, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center' }}><Icone nom={annonces ? 'bell' : 'message-circle'} taille={28} couleur={C.or} /></View>
          <T style={[s.gras, { fontSize: 16 }]}>{annonces ? 'Aucune annonce pour l\'instant' : 'Aucun message'}</T>
          <Note>{annonces ? (d.conversation.peut_ecrire ? 'Publiez une consigne, une information ou un sondage pour toute l\'équipe.' : 'Les annonces de la direction s\'afficheront ici.') : 'Écrivez, envoyez une photo, un vocal ou lancez un sondage.'}</Note>
        </View>}
        renderItem={({ item: e }) => {
          if (e.jour) return <SeparateurJour texte={e.jour} />;
          const m = e.m!;
          return annonces
            ? <CarteAnnonce m={m} aller={aller} onActions={setActions} onReagir={reagir} onVoter={voter} onClore={clore} onRepondre={(x) => { setReponseA(x); setTimeout(() => saisie.current?.focus(), 50); }} />
            : <Bulle m={m} groupe={type === 'groupe'} suite={!!e.suite} aller={aller} onActions={setActions} onReagir={reagir} onVoter={voter} onClore={clore} />;
        }}
      />
      <View style={{ backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: C.trait, paddingHorizontal: 10, paddingTop: 8, paddingBottom: 8 + (clavierOuvert ? 0 : marges.bottom) }}>
        <Message texte={erreurEnvoi} />
        {!peutEcrire ? (
          <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center', paddingHorizontal: 6, paddingVertical: 4 }}>
            <Icone nom="info" taille={16} couleur={C.doux} />
            <T style={{ flex: 1, fontSize: 13, color: C.texte2 }}>Seule la direction publie ici. Touchez « Répondre » sous une annonce, ou écrivez en privé.</T>
          </View>
        ) : <>
          {reponseA && <Etiquette icone="corner-up-left" texte={`Réponse à ${reponseA.mien ? 'votre annonce' : reponseA.auteur}`} onRetirer={() => setReponseA(null)} />}
          {piece && <Etiquette icone={piece.image ? 'image' : 'file-text'} texte={piece.nom} onRetirer={() => setPiece(null)} />}
          {fiche && <Etiquette icone="link" texte={fiche.titre} onRetirer={() => setFiche(null)} />}
          {chercheFiche && (
            <View style={{ marginBottom: 8 }}>
              <View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}>
                <View style={{ flex: 1 }}><BarreRecherche valeur={q} onChange={chercher} onLancer={chercher} placeholder="Client, projet, facture…" libelle="Chercher une fiche à joindre" autoFocus /></View>
                <BoutonIcone icone="x" libelle="Fermer la recherche de fiche" onPress={() => { setChercheFiche(false); setQ(''); setFiches([]); }} />
              </View>
              {fiches.slice(0, 6).map((f) => (
                <Pressable key={f.lien} onPress={() => { setFiche(f); setChercheFiche(false); setQ(''); setFiches([]); }} accessibilityRole="button" accessibilityLabel={`Joindre ${f.titre}`}
                  style={({ pressed }) => [{ paddingVertical: 8, paddingHorizontal: 6, borderRadius: 8 }, pressed && { backgroundColor: C.traitFin }]}>
                  <T style={s.gras} numberOfLines={1}>{f.titre}</T><T style={{ fontSize: 12, color: C.doux }} numberOfLines={1}>{f.detail}</T>
                </Pressable>
              ))}
              {q.trim().length >= 2 && fiches.length === 0 && <Note>Aucune fiche trouvée.</Note>}
            </View>
          )}
          {enreg !== null ? (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 46 }}>
              <BoutonIcone icone="trash-2" libelle="Annuler l'enregistrement" onPress={() => arreter(false)} />
              <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: '#E5383B' }} />
              <T style={{ fontFamily: P.texteGras, fontSize: 15, fontVariant: ['tabular-nums'] }} accessibilityLiveRegion="polite">{duree(secondes)}</T>
              <T style={{ flex: 1, color: C.doux, fontSize: 13 }}>Enregistrement…</T>
              <Pressable onPress={() => arreter(true)} accessibilityRole="button" accessibilityLabel="Envoyer le message vocal"
                style={({ pressed }) => ({ width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', backgroundColor: pressed ? C.orSurvol : C.or })}>
                <Icone nom="send" taille={19} couleur="#fff" />
              </Pressable>
            </View>
          ) : (
            <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 6 }}>
              <View style={{ flex: 1, flexDirection: 'row', alignItems: 'flex-end', backgroundColor: C.fond, borderRadius: 23, paddingHorizontal: 4 }}>
                <BoutonIcone icone="paperclip" libelle="Joindre : photo, document, fiche ou sondage" onPress={() => setMenu(true)} />
                <TextInput ref={saisie} value={texte} onChangeText={setTexte} multiline maxLength={5000} placeholderTextColor="#8A96A8" accessibilityLabel="Message"
                  placeholder={reponseA ? 'Votre réponse…' : annonces ? 'Annonce pour toute l\'équipe…' : 'Message'}
                  style={{ flex: 1, minHeight: 46, maxHeight: 130, paddingHorizontal: 6, paddingTop: 12, paddingBottom: 12, fontFamily: P.texte, fontSize: 16, color: C.texte }} />
                {!texte && !piece && <BoutonIcone icone="camera" libelle="Prendre une photo" onPress={() => joindre('camera')} />}
              </View>
              {contenu ? (
                <Pressable onPress={envoyer} disabled={envoi} accessibilityRole="button" accessibilityLabel={annonces && !reponseA ? 'Publier l\'annonce' : 'Envoyer'}
                  style={({ pressed }) => ({ width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', backgroundColor: envoi ? C.desactive : pressed ? C.orSurvol : C.or })}>
                  <Icone nom="send" taille={19} couleur="#fff" />
                </Pressable>
              ) : (
                <Pressable onPress={demarrer} disabled={envoi} accessibilityRole="button" accessibilityLabel="Enregistrer un message vocal"
                  style={({ pressed }) => ({ width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', backgroundColor: pressed ? C.bleu2 : C.bleu })}>
                  <Icone nom="mic" taille={20} couleur="#fff" />
                </Pressable>
              )}
            </View>
          )}
        </>}
      </View>

      {/* Menu « Joindre » */}
      <Modal visible={menu} transparent animationType="fade" onRequestClose={() => setMenu(false)} statusBarTranslucent>
        <View style={{ flex: 1, justifyContent: 'flex-end' }}>
          <Pressable onPress={() => setMenu(false)} accessibilityRole="button" accessibilityLabel="Fermer" style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: 'rgba(11,31,58,.4)' }} />
          <View style={{ backgroundColor: '#fff', borderTopLeftRadius: 22, borderTopRightRadius: 22, paddingHorizontal: 16, paddingTop: 10, paddingBottom: 16 + marges.bottom }}>
            <View style={{ alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: C.champ, marginBottom: 14 }} />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', rowGap: 18 }}>
              {options.map((o) => (
                <Pressable key={o.cle} onPress={() => joindre(o.cle)} accessibilityRole="button" accessibilityLabel={o.texte} style={({ pressed }) => ({ width: '33.33%', alignItems: 'center', gap: 6, opacity: pressed ? 0.75 : 1 })}>
                  <View style={{ width: 56, height: 56, borderRadius: 28, backgroundColor: o.couleur, alignItems: 'center', justifyContent: 'center' }}><Icone nom={o.icone} taille={24} couleur="#fff" /></View>
                  <T style={{ fontSize: 13, textAlign: 'center', color: C.texte }}>{o.texte}</T>
                </Pressable>
              ))}
            </View>
          </View>
        </View>
      </Modal>

      <NouveauSondage visible={sondage} onFermer={() => setSondage(false)}
        onCreer={async (so) => { const ok = await poster({ sondage: so }, undefined, `Sondage : ${so.question.slice(0, 40)}`); if (ok) setSondage(false); }} />
      <FeuilleActions m={actions} reactions={d.reactions?.length ? d.reactions : REACTIONS} onFermer={() => setActions(null)} onReagir={reagir} onSupprimer={supprimer} />
    </KeyboardAvoidingView>
  );
}

/** Création d'un sondage : question, 2 à 10 réponses, un ou plusieurs choix. */
function NouveauSondage({ visible, onFermer, onCreer }: { visible: boolean; onFermer: () => void; onCreer: (s: { question: string; options: string[]; multiple: boolean }) => Promise<void> }) {
  const marges = useSafeAreaInsets();
  const [question, setQuestion] = useState('');
  const [reponses, setReponses] = useState(['', '', '']);
  const [multiple, setMultiple] = useState(false);
  const [envoi, setEnvoi] = useState(false);
  useEffect(() => { if (visible) { setQuestion(''); setReponses(['', '', '']); setMultiple(false); } }, [visible]);
  const remplies = reponses.map((r) => r.trim()).filter(Boolean);
  const pret = !!question.trim() && remplies.length >= 2;
  const champ = { borderWidth: 1, borderColor: C.champ, borderRadius: 12, paddingHorizontal: 12, height: 48, fontFamily: P.texte, fontSize: 16, color: C.texte, backgroundColor: '#fff' } as const;
  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onFermer} statusBarTranslucent>
      <KeyboardAvoidingView behavior="padding" automaticOffset style={{ flex: 1, justifyContent: 'flex-end' }}>
        <Pressable onPress={onFermer} accessibilityRole="button" accessibilityLabel="Fermer" style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: 'rgba(11,31,58,.45)' }} />
        <View style={{ maxHeight: '88%', backgroundColor: '#fff', borderTopLeftRadius: 22, borderTopRightRadius: 22, paddingHorizontal: 16, paddingTop: 10, paddingBottom: 16 + marges.bottom }}>
          <View style={{ alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: C.champ, marginBottom: 12 }} />
          <View style={[s.ligne, { marginBottom: 12 }]}>
            <T accessibilityRole="header" style={{ fontFamily: P.titre, fontSize: 18 }}>Nouveau sondage</T>
            <BoutonIcone icone="x" libelle="Fermer" onPress={onFermer} />
          </View>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ gap: 10 }}>
            <T style={{ fontFamily: P.texteMoyen, fontSize: 14 }}>Question</T>
            <TextInput value={question} onChangeText={setQuestion} maxLength={300} placeholder="ex. Quelle date pour la réunion ?" placeholderTextColor="#8A96A8" accessibilityLabel="Question du sondage" style={champ} />
            <T style={{ fontFamily: P.texteMoyen, fontSize: 14, marginTop: 6 }}>Réponses</T>
            {reponses.map((r, i) => (
              <View key={i} style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}>
                <TextInput value={r} onChangeText={(v) => setReponses((l) => l.map((x, j) => (j === i ? v : x)))} maxLength={150} placeholder={`Réponse ${i + 1}`} placeholderTextColor="#8A96A8" accessibilityLabel={`Réponse ${i + 1}`} style={[champ, { flex: 1 }]} />
                {reponses.length > 2 && <BoutonIcone icone="x" libelle={`Retirer la réponse ${i + 1}`} onPress={() => setReponses((l) => l.filter((_, j) => j !== i))} />}
              </View>
            ))}
            {reponses.length < 10 && <Pressable onPress={() => setReponses((l) => [...l, ''])} accessibilityRole="button" style={{ flexDirection: 'row', gap: 6, alignItems: 'center', paddingVertical: 8 }}>
              <Icone nom="plus" taille={18} couleur={C.bleu} /><T style={[s.gras, { color: C.bleu }]}>Ajouter une réponse</T>
            </Pressable>}
            <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 6 }}>
              <T style={{ flex: 1, fontSize: 15 }}>Plusieurs réponses par personne</T>
              <Switch value={multiple} onValueChange={setMultiple} trackColor={{ true: C.or, false: C.champ }} thumbColor="#fff" accessibilityLabel="Autoriser plusieurs réponses par personne" />
            </View>
            <Bouton titre="Lancer le sondage" icone="bar-chart-2" charge={envoi} desactive={!pret}
              onPress={async () => { setEnvoi(true); try { await onCreer({ question: question.trim(), options: remplies, multiple }); } finally { setEnvoi(false); } }} />
          </ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

function BoutonIcone({ icone, libelle, onPress }: { icone: NomIcone; libelle: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={libelle} hitSlop={4}
      style={({ pressed }) => [{ width: 40, height: 46, borderRadius: 20, alignItems: 'center', justifyContent: 'center' }, pressed && { backgroundColor: C.bleuClair }]}>
      <Icone nom={icone} taille={21} couleur={C.texte2} />
    </Pressable>
  );
}

function Etiquette({ icone, texte, onRetirer }: { icone: NomIcone; texte: string; onRetirer: () => void }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', maxWidth: '100%', backgroundColor: C.bleuClair, borderRadius: 99, paddingLeft: 10, paddingRight: 4, paddingVertical: 4, marginBottom: 6 }}>
      <Icone nom={icone} taille={14} couleur={C.bleu} />
      <T style={{ fontSize: 13, flexShrink: 1 }} numberOfLines={1}>{texte}</T>
      <Pressable onPress={onRetirer} accessibilityRole="button" accessibilityLabel={`Retirer ${texte}`} hitSlop={8} style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center' }}>
        <Icone nom="x" taille={14} couleur={C.texte2} />
      </Pressable>
    </View>
  );
}
