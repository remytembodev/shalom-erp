// Messagerie : la liste des conversations (annonces, privé, groupes) et le fil d'une conversation, avec photo et fiche jointes.
import React, { useEffect, useMemo, useState } from 'react';
import { Alert, FlatList, Image, Linking, Platform, Pressable, TextInput, View } from 'react-native';
import { KeyboardAvoidingView } from 'react-native-keyboard-controller';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, envoyerOuDifferer, Fichier, imageProtegee, pluriel } from '../api';
import { Liste } from '../cadre';
import { useDonnees } from '../hooks';
import { Aller, Ecran } from '../nav';
import { choisirPhoto } from '../photo';
import { Badge, BarreRecherche, Bouton, C, Chargement, FeuilleChoix, Icone, Message, Note, P, T, s } from '../ui';
import { ConversationResume, FicheJointe, FilConversation, ListeConversations, MessageErp } from '../types';

const ECRANS_FICHE = ['tache', 'projet', 'prospect', 'courrier', 'intervention', 'article', 'facture'];

const initiales = (nom: string) => nom.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]!.toUpperCase()).join('') || '?';

/** « 14:05 » aujourd'hui, « Hier », sinon « 03/12 ». */
function quand(iso: string, avecHeure = false): string {
  const d = new Date(iso);
  const auj = new Date();
  const heure = `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
  if (d.toDateString() === auj.toDateString()) return heure;
  const hier = new Date(auj); hier.setDate(auj.getDate() - 1);
  const date = d.toDateString() === hier.toDateString() ? 'Hier' : `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}`;
  return avecHeure ? `${date} ${heure}` : date;
}

function Pastille({ type, titre }: { type: ConversationResume['type']; titre: string }) {
  const fond = type === 'annonces' ? C.orClair : type === 'groupe' ? C.bleuClair : C.traitFin;
  return (
    <View style={{ width: 44, height: 44, borderRadius: 14, backgroundColor: fond, alignItems: 'center', justifyContent: 'center' }}>
      {type === 'prive'
        ? <T style={{ fontFamily: P.titre, fontSize: 14, color: C.bleu }}>{initiales(titre)}</T>
        : <Icone nom={type === 'annonces' ? 'bell' : 'users'} taille={20} couleur={type === 'annonces' ? C.orTexte : C.bleu} />}
    </View>
  );
}

/** Liste des conversations : annonces en tête, puis les plus récentes ; « Nouveau message » pour écrire à un collègue. */
export function ListeMessagerie({ aller, version }: { aller: Aller; version: number }) {
  const { donnees: d, erreur, charge, recharger } = useDonnees<ListeConversations>(() => api.get('/messagerie'), [version]);
  const [choix, setChoix] = useState(false);
  const [contacts, setContacts] = useState<{ id: number; nom: string; role: string }[]>([]);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  // Rafraîchit la liste toutes les 30 s tant que l'écran est ouvert
  useEffect(() => { const t = setInterval(() => { recharger(); }, 30000); return () => clearInterval(t); }, [recharger]);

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

  return (
    <>
      <Liste donnees={d?.conversations} charge={charge} recharger={recharger}
        entete={<View style={{ marginBottom: 12, gap: 10 }}>
          <Message texte={erreur ?? erreurAction} />
          <Bouton titre="Nouveau message" icone="edit-3" onPress={nouveau} />
          {d?.direction && <Note>Les groupes d'équipe se créent sur le web (Messagerie → Nouveau groupe).</Note>}
        </View>}
        rendu={(c) => (
          <Pressable key={c.id} onPress={() => aller({ nom: 'conversation', id: c.id })} accessibilityRole="button"
            accessibilityLabel={`${c.titre}${c.non_lus ? `, ${pluriel(c.non_lus, 'message(s) non lu(s)')}` : ''}`}
            style={({ pressed }) => [{ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, borderRadius: 16, backgroundColor: pressed ? C.traitFin : '#fff', borderWidth: 1, borderColor: C.trait, marginBottom: 8 }]}>
            <Pastille type={c.type} titre={c.titre} />
            <View style={{ flex: 1, minWidth: 0 }}>
              <T style={[s.gras, { fontSize: 15 }]} numberOfLines={1}>{c.titre}</T>
              <T style={{ color: c.non_lus ? C.texte : C.doux, fontFamily: c.non_lus ? P.texteGras : P.texte, fontSize: 13 }} numberOfLines={1}>
                {c.dernier ? `${c.type !== 'prive' || c.dernier.auteur === 'Vous' ? `${(c.dernier.auteur ?? '').split(' ')[0]} : ` : ''}${c.dernier.apercu}` : c.type === 'annonces' ? 'Aucune annonce pour l\'instant' : 'Aucun message'}
              </T>
            </View>
            <View style={{ alignItems: 'flex-end', gap: 4 }}>
              {c.dernier && <T style={{ fontSize: 12, color: C.doux }}>{quand(c.dernier.date)}</T>}
              {c.non_lus > 0 && <View style={{ minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 6, backgroundColor: C.or, alignItems: 'center', justifyContent: 'center' }}>
                <T style={{ fontSize: 12, fontFamily: P.texteGras, color: C.bleu }}>{c.non_lus}</T>
              </View>}
            </View>
          </Pressable>
        )} />
      <FeuilleChoix visible={choix} titre="Écrire à" valeur={null as number | null} onFermer={() => setChoix(false)} onChoisir={ouvrir}
        options={contacts.map((p) => ({ valeur: p.id, texte: p.nom, detail: p.role }))} />
    </>
  );
}

/** Un message : bulle (privé, groupe) ou bloc (annonce). */
function Bulle({ m, bulle, aller, onSupprimer }: { m: MessageErp; bulle: boolean; aller: Aller; onSupprimer: (m: MessageErp) => void }) {
  const [vue, setVue] = useState(false);
  const droite = bulle && m.mien;
  const ouvrirFiche = () => {
    const c = m.lien?.cible;
    if (c && ECRANS_FICHE.includes(c.nom) && c.id) aller({ nom: c.nom, id: c.id } as Ecran);
    else if (c?.nom === 'prospection') aller({ nom: 'prospection' });
    else if (m.lien) Linking.openURL(m.lien.web);
  };
  return (
    <Pressable onLongPress={m.peut_supprimer ? () => onSupprimer(m) : undefined} delayLongPress={450}
      accessibilityHint={m.peut_supprimer ? 'Appui long pour supprimer' : undefined}
      style={{ flexDirection: 'row', gap: 8, justifyContent: droite ? 'flex-end' : 'flex-start', marginVertical: 4 }}>
      {!droite && <View style={{ width: 32, height: 32, borderRadius: 10, backgroundColor: m.direction ? C.orClair : C.bleuClair, alignItems: 'center', justifyContent: 'center' }}>
        <T style={{ fontFamily: P.titre, fontSize: 11, color: C.bleu }}>{initiales(m.auteur)}</T>
      </View>}
      <View style={[{ maxWidth: bulle ? '82%' : undefined, flexShrink: 1 }, bulle && { backgroundColor: droite ? C.bleuClair : '#fff', borderRadius: 14, borderTopLeftRadius: droite ? 14 : 4, borderTopRightRadius: droite ? 4 : 14, paddingVertical: 8, paddingHorizontal: 12, borderWidth: droite ? 0 : 1, borderColor: C.trait }, !bulle && { flex: 1 }]}>
        <View style={{ flexDirection: 'row', gap: 6, alignItems: 'center', flexWrap: 'wrap' }}>
          {!droite && <T style={[s.gras, { fontSize: 13 }]}>{m.mien ? 'Vous' : m.auteur}</T>}
          {m.direction && !m.mien && <Badge ton="marque" texte="Direction" />}
          <T style={{ fontSize: 11, color: C.doux }}>{quand(m.date, true)}</T>
        </View>
        {m.supprime ? <T style={{ color: C.doux, fontStyle: 'italic', marginTop: 2 }}>Message supprimé</T> : <>
          {!!m.texte && <T selectable style={{ marginTop: 2, fontSize: 15, lineHeight: 21 }}>{m.texte}</T>}
          {m.lien && (
            <Pressable onPress={ouvrirFiche} accessibilityRole="link" accessibilityLabel={`Ouvrir la fiche ${m.lien.titre}`}
              style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 6, paddingVertical: 6, paddingHorizontal: 10, borderRadius: 10, borderWidth: 1, borderColor: C.trait, backgroundColor: '#fff', alignSelf: 'flex-start' }}>
              <Icone nom="arrow-right" taille={16} couleur={C.bleu} /><T style={[s.gras, { color: C.bleu, flexShrink: 1 }]} numberOfLines={1}>{m.lien.titre}</T>
            </Pressable>
          )}
          {m.fichier && (m.fichier.image ? (
            <Pressable onPress={() => setVue(!vue)} accessibilityRole="imagebutton" accessibilityLabel={`Photo ${m.fichier.nom}`}>
              <Image source={imageProtegee(m.fichier.chemin) ?? undefined} style={{ marginTop: 6, width: vue ? 280 : 200, height: vue ? 280 : 150, borderRadius: 10, backgroundColor: C.traitFin }} resizeMode={vue ? 'contain' : 'cover'} />
            </Pressable>
          ) : (
            <Pressable onPress={() => Linking.openURL(m.fichier!.url)} accessibilityRole="link" accessibilityLabel={`Ouvrir le fichier ${m.fichier.nom}`}
              style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 6, paddingVertical: 6, paddingHorizontal: 10, borderRadius: 10, borderWidth: 1, borderColor: C.trait, backgroundColor: '#fff', alignSelf: 'flex-start' }}>
              <Icone nom="file-text" taille={16} couleur={C.bleu} /><T style={[s.gras, { flexShrink: 1 }]} numberOfLines={1}>{m.fichier.nom}</T>
            </Pressable>
          ))}
        </>}
      </View>
    </Pressable>
  );
}

/** Fil d'une conversation : messages (les plus récents en bas), réponses sous les annonces, zone d'écriture. */
export function Conversation({ id, aller, onMessage }: { id: number; aller: Aller; onMessage: (m: string) => void }) {
  const marges = useSafeAreaInsets();
  const { donnees: d, erreur, recharger } = useDonnees<FilConversation>(() => api.get(`/messagerie/${id}`), [id]);
  const [texte, setTexte] = useState('');
  const [photo, setPhoto] = useState<Fichier | null>(null);
  const [fiche, setFiche] = useState<FicheJointe | null>(null);
  const [reponseA, setReponseA] = useState<MessageErp | null>(null);
  const [chercheFiche, setChercheFiche] = useState(false);
  const [q, setQ] = useState('');
  const [fiches, setFiches] = useState<FicheJointe[]>([]);
  const [envoi, setEnvoi] = useState(false);
  const [erreurEnvoi, setErreurEnvoi] = useState<string | null>(null);

  // Nouveaux messages des collègues : relecture toutes les 15 s
  useEffect(() => { const t = setInterval(() => { recharger(); }, 15000); return () => clearInterval(t); }, [recharger]);

  const annonces = d?.conversation.type === 'annonces';
  const inverse = useMemo(() => [...(d?.messages ?? [])].reverse(), [d]);
  const peutEcrire = !!d && (d.conversation.peut_ecrire || !!reponseA);

  async function chercher(v: string) {
    setQ(v);
    if (v.trim().length < 2) { setFiches([]); return; }
    try { setFiches(await api.get(`/messagerie/fiches?q=${encodeURIComponent(v.trim())}`)); } catch { setFiches([]); }
  }

  async function joindrePhoto(source: 'camera' | 'galerie') {
    try { const p = await choisirPhoto(source, 'photo-message'); if (p) setPhoto(p); }
    catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Photo indisponible.'); }
  }

  async function envoyer() {
    if (!texte.trim() && !photo && !fiche) return;
    setEnvoi(true); setErreurEnvoi(null);
    try {
      const corps = { texte: texte.trim(), parent_id: reponseA?.id, lien: fiche?.lien, lien_titre: fiche?.titre };
      const r = await envoyerOuDifferer(`/messagerie/${id}/messages`, corps, `Message : ${texte.trim().slice(0, 40) || 'pièce jointe'}`, photo ?? undefined);
      if (r.differe) onMessage('Pas de réseau : le message partira à la prochaine connexion.');
      setTexte(''); setPhoto(null); setFiche(null); setReponseA(null);
      await recharger();
    } catch (e) { setErreurEnvoi(e instanceof Error ? e.message : 'Envoi impossible.'); }
    finally { setEnvoi(false); }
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

  return (
    <KeyboardAvoidingView behavior="padding" style={{ flex: 1 }} keyboardVerticalOffset={0}>
      <View style={{ paddingHorizontal: 16, paddingVertical: 10, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: C.trait }}>
        <T style={[s.gras, { fontSize: 16 }]} numberOfLines={1}>{d.conversation.titre}</T>
        <T style={{ color: C.doux, fontSize: 12 }} numberOfLines={2}>{d.conversation.sous_titre}</T>
      </View>
      <FlatList
        inverted data={inverse} keyExtractor={(m) => String(m.id)} keyboardShouldPersistTaps="handled"
        contentContainerStyle={{ padding: 16, flexGrow: 1 }}
        ListEmptyComponent={<View style={{ transform: [{ scaleY: -1 }], paddingVertical: 24 }}><Note>{annonces ? (d.conversation.peut_ecrire ? 'Publiez une consigne ou une information pour toute l\'équipe.' : 'Les annonces de la direction s\'afficheront ici.') : 'Écrivez le premier message ci-dessous.'}</Note></View>}
        renderItem={({ item: m }) => annonces ? (
          <View style={{ backgroundColor: '#fff', borderRadius: 14, borderWidth: 1, borderColor: C.trait, borderLeftWidth: 4, borderLeftColor: C.or, padding: 12, marginBottom: 10 }}>
            <Bulle m={m} bulle={false} aller={aller} onSupprimer={supprimer} />
            {m.reponses.length > 0 && <View style={{ marginLeft: 20, marginTop: 6, paddingLeft: 10, borderLeftWidth: 2, borderLeftColor: C.traitFin }}>
              {m.reponses.map((r) => <Bulle key={r.id} m={r} bulle={false} aller={aller} onSupprimer={supprimer} />)}
            </View>}
            {!m.supprime && <Pressable onPress={() => setReponseA(m)} accessibilityRole="button" accessibilityLabel={`Répondre à l'annonce de ${m.auteur}`} hitSlop={8} style={{ marginTop: 6, alignSelf: 'flex-start' }}>
              <T style={[s.gras, { color: C.bleu, fontSize: 13 }]}>Répondre{m.reponses.length ? ` (${pluriel(m.reponses.length, 'réponse(s)')})` : ''}</T>
            </Pressable>}
          </View>
        ) : <Bulle m={m} bulle aller={aller} onSupprimer={supprimer} />}
      />
      <View style={{ backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: C.trait, paddingHorizontal: 12, paddingTop: 8, paddingBottom: 8 + marges.bottom }}>
        <Message texte={erreurEnvoi} />
        {!peutEcrire ? (
          <Note>Seule la direction publie des annonces. Touchez « Répondre » sous une annonce, ou écrivez en privé.</Note>
        ) : <>
          {reponseA && <Etiquette icone="corner-up-left" texte={`Réponse à l'annonce de ${reponseA.auteur}`} onRetirer={() => setReponseA(null)} />}
          {photo && <Etiquette icone="image" texte={photo.nom} onRetirer={() => setPhoto(null)} />}
          {fiche && <Etiquette icone="link" texte={fiche.titre} onRetirer={() => setFiche(null)} />}
          {chercheFiche && (
            <View style={{ marginBottom: 8 }}>
              <BarreRecherche valeur={q} onChange={chercher} onLancer={chercher} placeholder="Client, projet, facture…" libelle="Chercher une fiche à joindre" autoFocus />
              {fiches.slice(0, 6).map((f) => (
                <Pressable key={f.lien} onPress={() => { setFiche(f); setChercheFiche(false); setQ(''); setFiches([]); }} accessibilityRole="button" accessibilityLabel={`Joindre ${f.titre}`}
                  style={({ pressed }) => [{ paddingVertical: 8, paddingHorizontal: 6, borderRadius: 8 }, pressed && { backgroundColor: C.traitFin }]}>
                  <T style={s.gras} numberOfLines={1}>{f.titre}</T><T style={{ fontSize: 12, color: C.doux }} numberOfLines={1}>{f.detail}</T>
                </Pressable>
              ))}
              {q.trim().length >= 2 && fiches.length === 0 && <Note>Aucune fiche trouvée.</Note>}
            </View>
          )}
          <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 6 }}>
            <BoutonIcone icone="camera" libelle="Prendre une photo" onPress={() => joindrePhoto('camera')} />
            <BoutonIcone icone="image" libelle="Joindre une photo" onPress={() => joindrePhoto('galerie')} />
            <BoutonIcone icone="link" libelle="Joindre une fiche" actif={chercheFiche} onPress={() => setChercheFiche(!chercheFiche)} />
            <TextInput value={texte} onChangeText={setTexte} multiline maxLength={5000} placeholderTextColor="#8A96A8" accessibilityLabel="Message"
              placeholder={reponseA ? 'Votre réponse…' : annonces ? 'Annonce pour toute l\'équipe…' : 'Votre message…'}
              style={{ flex: 1, minHeight: 42, maxHeight: 120, borderWidth: 1, borderColor: C.champ, borderRadius: 21, paddingHorizontal: 14, paddingTop: 10, paddingBottom: 10, fontFamily: P.texte, fontSize: 15, color: C.texte, backgroundColor: '#fff' }} />
            <Pressable onPress={envoyer} disabled={envoi || (!texte.trim() && !photo && !fiche)} accessibilityRole="button" accessibilityLabel={annonces && !reponseA ? 'Publier l\'annonce' : 'Envoyer'}
              style={({ pressed }) => [{ width: 42, height: 42, borderRadius: 21, alignItems: 'center', justifyContent: 'center', backgroundColor: (!texte.trim() && !photo && !fiche) ? C.desactive : pressed ? C.orSurvol : C.or }]}>
              <Icone nom="send" taille={18} couleur={C.bleu} />
            </Pressable>
          </View>
        </>}
      </View>
    </KeyboardAvoidingView>
  );
}

function BoutonIcone({ icone, libelle, onPress, actif }: { icone: React.ComponentProps<typeof Icone>['nom']; libelle: string; onPress: () => void; actif?: boolean }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={libelle} hitSlop={4}
      style={({ pressed }) => [{ width: 38, height: 42, borderRadius: 12, alignItems: 'center', justifyContent: 'center' }, (pressed || actif) && { backgroundColor: C.bleuClair }]}>
      <Icone nom={icone} taille={20} couleur={C.bleu} />
    </Pressable>
  );
}

function Etiquette({ icone, texte, onRetirer }: { icone: React.ComponentProps<typeof Icone>['nom']; texte: string; onRetirer: () => void }) {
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
