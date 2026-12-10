// Salle de réunion sur le téléphone : plein écran sombre, mosaïque des participants, écran partagé en grand,
// barre de commandes (micro, présenter, main levée, participants, quitter), modération pour l'organisateur.
import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Modal, Platform, Pressable, ScrollView, StatusBar, Switch, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { activateKeepAwakeAsync, deactivateKeepAwake } from 'expo-keep-awake';

import { api } from '../api';
import { useDonnees } from '../hooks';
import { ReunionDetail } from '../types';
import { C, Icone, NomIcone, P, T, vibrer } from '../ui';
import { partageEcranPossible, VueEcran } from './plateforme';
import { Presence, useSalle } from './useSalle';

const S = { fond: '#0A1424', carte: '#13213A', carte2: '#1B2C4A', trait: 'rgba(255,255,255,0.08)', doux: '#9FB0C8', vert: '#2FB57A', rouge: '#E5484D', blanc: '#E8EEF7' };

const initiales = (nom: string) => nom.trim().split(/\s+/).slice(0, 2).map((m) => m.charAt(0).toUpperCase()).join('');

function Commande({ icone, libelle, onPress, ton, actif }: { icone: NomIcone; libelle: string; onPress: () => void; ton?: 'coupe' | 'rouge' | 'or'; actif?: boolean }) {
  const [fond, texte, bord] = ton === 'rouge' ? [S.rouge, '#fff', S.rouge] : ton === 'or' || actif ? [C.or, C.bleu, C.or] : ton === 'coupe' ? ['rgba(229,72,77,0.18)', '#FFC9CA', 'rgba(229,72,77,0.5)'] : [S.carte, S.blanc, S.trait];
  return (
    <Pressable onPress={() => { vibrer(); onPress(); }} accessibilityRole="button" accessibilityLabel={libelle} accessibilityState={{ selected: !!actif }}
      style={({ pressed }) => ({ flex: 1, minHeight: 62, borderRadius: 14, borderWidth: 1, borderColor: bord, backgroundColor: fond, opacity: pressed ? 0.8 : 1, alignItems: 'center', justifyContent: 'center', gap: 4, paddingHorizontal: 2 })}>
      <Icone nom={icone} taille={22} couleur={texte} />
      <T style={{ color: texte, fontSize: 11, textAlign: 'center' }} numberOfLines={2}>{libelle}</T>
    </Pressable>
  );
}

function Tuile({ p, petite }: { p: Presence; petite?: boolean }) {
  const etats = [p.organisateur && 'Organisateur', p.main && '✋ Main levée', !p.micro && 'Micro coupé', p.presente && 'Présente'].filter(Boolean).join(' · ');
  const taille = petite ? 44 : 64;
  return (
    <View accessible accessibilityLabel={`${p.nom}${p.moi ? ', vous' : ''}${p.micro ? '' : ', micro coupé'}${p.main ? ', main levée' : ''}${p.parle ? ', parle' : ''}`}
      style={{ width: petite ? 132 : '47%', minHeight: petite ? 108 : 150, backgroundColor: S.carte, borderRadius: 16, borderWidth: 2,
        borderColor: p.parle ? S.vert : p.main ? C.or : 'transparent', alignItems: 'center', justifyContent: 'center', padding: 10, gap: 6 }}>
      <View style={{ width: taille, height: taille, borderRadius: taille / 2, backgroundColor: '#1F4E8C', alignItems: 'center', justifyContent: 'center' }}>
        <T style={{ color: '#fff', fontFamily: P.texteGras, fontSize: petite ? 15 : 22 }}>{initiales(p.nom)}</T>
        {!p.micro && <View style={{ position: 'absolute', right: -4, bottom: -4, width: 24, height: 24, borderRadius: 12, backgroundColor: S.rouge, alignItems: 'center', justifyContent: 'center', borderWidth: 2, borderColor: S.carte }}>
          <Icone nom="mic-off" taille={12} couleur="#fff" /></View>}
      </View>
      <T style={{ color: '#fff', fontFamily: P.texteMoyen, fontSize: petite ? 13 : 15, textAlign: 'center' }} numberOfLines={1}>{p.nom}{p.moi ? ' (vous)' : ''}</T>
      {!!etats && !petite && <T style={{ color: p.micro ? S.doux : '#FFB4B6', fontSize: 12, textAlign: 'center' }} numberOfLines={2}>{etats}</T>}
    </View>
  );
}

export function SalleReunion({ id, fermer }: { id: number; fermer: () => void }) {
  const { donnees: reunion, erreur: erreurChargement, recharger } = useDonnees<ReunionDetail>(() => api.get(`/reunions/${id}`), [id]);
  const salle = useSalle(reunion);
  const marges = useSafeAreaInsets();
  const [muet, setMuet] = useState(false);
  const [liste, setListe] = useState(false);
  const [chrono, setChrono] = useState(0);

  // Écran toujours allumé pendant la réunion : verrouillé, Android pourrait couper le micro
  useEffect(() => {
    if (salle.phase !== 'salle') return;
    activateKeepAwakeAsync('reunion').catch(() => {});
    const debut = Date.now();
    const t = setInterval(() => setChrono(Math.floor((Date.now() - debut) / 1000)), 1000);
    return () => { clearInterval(t); deactivateKeepAwake('reunion').catch(() => {}); };
  }, [salle.phase]);
  const duree = `${String(Math.floor(chrono / 60)).padStart(2, '0')}:${String(chrono % 60).padStart(2, '0')}`;

  function quitter() {
    if (salle.phase !== 'salle') { fermer(); return; }
    Alert.alert('Quitter la réunion ?', 'Vous pourrez la rejoindre à nouveau tant qu\'elle est ouverte.', [
      { text: 'Rester', style: 'cancel' }, { text: 'Quitter', style: 'destructive', onPress: salle.quitter },
    ]);
  }
  function terminer() {
    Alert.alert('Terminer la réunion pour tous ?', 'Tous les participants quitteront la salle, qui sera fermée.', [
      { text: 'Retour', style: 'cancel' }, { text: 'Terminer', style: 'destructive', onPress: salle.terminerPourTous },
    ]);
  }

  const enTete = (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingTop: marges.top + 8, paddingBottom: 10, paddingHorizontal: 12, borderBottomWidth: 1, borderBottomColor: S.trait }}>
      <Pressable onPress={quitter} accessibilityRole="button" accessibilityLabel={salle.phase === 'salle' ? 'Quitter la réunion' : 'Retour'} hitSlop={8}
        style={{ width: 44, height: 44, borderRadius: 12, alignItems: 'center', justifyContent: 'center' }}>
        <Icone nom="chevron-left" taille={24} couleur={S.blanc} />
      </Pressable>
      <View style={{ flex: 1, minWidth: 0 }}>
        <T style={{ color: '#fff', fontFamily: P.titre, fontSize: 16 }} numberOfLines={1}>{reunion?.titre ?? 'Réunion'}</T>
        <T style={{ color: S.doux, fontSize: 12 }}>{salle.phase === 'salle' ? `${salle.etat} · ${duree}` : salle.etat}</T>
      </View>
      {salle.phase === 'salle' && <Pressable onPress={() => setListe(true)} accessibilityRole="button" accessibilityLabel={`Participants : ${salle.presences.length}`}
        style={{ flexDirection: 'row', alignItems: 'center', gap: 6, height: 40, paddingHorizontal: 12, borderRadius: 10, backgroundColor: S.carte, borderWidth: 1, borderColor: S.trait }}>
        <Icone nom="users" taille={18} couleur={S.blanc} /><T style={{ color: S.blanc }}>{salle.presences.length}</T>
      </Pressable>}
    </View>
  );

  let corps: React.ReactNode;
  if (!reunion) {
    corps = <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 24, gap: 12 }}>
      {erreurChargement ? <><T style={{ color: '#FFC9CA', textAlign: 'center' }}>{erreurChargement}</T><Pressable onPress={recharger}><T style={{ color: C.orSurBleu }}>Réessayer</T></Pressable></>
        : <ActivityIndicator color={C.or} />}
    </View>;
  } else if (salle.phase === 'accueil' || salle.phase === 'connexion') {
    const bloque = !reunion.ouverte || !reunion.configuree;
    corps = <ScrollView contentContainerStyle={{ flexGrow: 1, justifyContent: 'center', padding: 20 }}>
      <View style={{ backgroundColor: S.carte, borderRadius: 18, padding: 22, borderWidth: 1, borderColor: S.trait }}>
        <T style={{ color: C.or, fontFamily: P.texteGras, fontSize: 11, letterSpacing: 0.8, textTransform: 'uppercase' }}>Réunion audio · partage d'écran</T>
        <T style={{ color: '#fff', fontFamily: P.titre, fontSize: 22, marginTop: 6 }}>Prêt à rejoindre ?</T>
        <T style={{ color: S.doux, marginTop: 4, marginBottom: 16 }}>{reunion.horaire} · organisée par {reunion.organisateur.nom}</T>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 16 }}>
          <Switch value={muet} onValueChange={setMuet} trackColor={{ true: C.or, false: '#3A4A66' }} thumbColor="#fff" accessibilityLabel="Entrer avec le micro coupé" />
          <T style={{ color: S.blanc, flex: 1 }}>Entrer avec le micro coupé</T>
        </View>
        {!partageEcranPossible && Platform.OS === 'ios' && <T style={{ color: S.doux, fontSize: 13, marginBottom: 12 }}>Sur iPhone, vous pouvez écouter, parler et voir l'écran présenté ; la présentation de votre propre écran se fait depuis un ordinateur.</T>}
        {!reunion.ouverte && <T style={{ color: '#FFD9A8', marginBottom: 12 }}>{reunion.statut === 'À venir' ? `La salle ouvrira à ${reunion.ouvre_a}.` : `Cette réunion est ${reunion.statut.toLowerCase()}.`}</T>}
        {!reunion.configuree && <T style={{ color: '#FFC9CA', marginBottom: 12 }}>La salle n'est pas encore configurée sur le serveur. Prévenez l'administrateur.</T>}
        {!!salle.erreur && <View accessibilityRole="alert" style={{ backgroundColor: 'rgba(229,72,77,0.14)', borderWidth: 1, borderColor: 'rgba(229,72,77,0.4)', borderRadius: 10, padding: 10, marginBottom: 12 }}>
          <T style={{ color: '#FFC9CA' }}>{salle.erreur}</T></View>}
        <Pressable disabled={bloque || salle.phase === 'connexion'} onPress={() => salle.rejoindre(muet)} accessibilityRole="button" accessibilityState={{ disabled: bloque, busy: salle.phase === 'connexion' }}
          style={({ pressed }) => ({ height: 52, borderRadius: 14, backgroundColor: bloque ? '#3A4A66' : pressed ? C.orSurvol : C.or, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 })}>
          {salle.phase === 'connexion' ? <ActivityIndicator color={C.bleu} /> : <Icone nom="mic" taille={18} couleur={bloque ? S.doux : C.bleu} />}
          <T style={{ fontFamily: P.texteGras, fontSize: 16, color: bloque ? S.doux : C.bleu }}>{salle.phase === 'connexion' ? 'Connexion…' : salle.erreur ? 'Réessayer' : 'Rejoindre la réunion'}</T>
        </Pressable>
      </View>
    </ScrollView>;
  } else if (salle.phase === 'fin' && salle.fin) {
    corps = <View style={{ flex: 1, justifyContent: 'center', padding: 20 }}>
      <View style={{ backgroundColor: S.carte, borderRadius: 18, padding: 22, gap: 8, borderWidth: 1, borderColor: S.trait }}>
        <T style={{ color: '#fff', fontFamily: P.titre, fontSize: 22 }} accessibilityRole="header">{salle.fin.titre}</T>
        {!!salle.fin.texte && <T style={{ color: S.doux }}>{salle.fin.texte}</T>}
        <View style={{ flexDirection: 'row', gap: 10, marginTop: 12 }}>
          {salle.fin.revenir && <Pressable onPress={() => { salle.revenir(); recharger(); }} accessibilityRole="button" style={{ flex: 1, height: 48, borderRadius: 12, borderWidth: 1, borderColor: S.trait, alignItems: 'center', justifyContent: 'center' }}>
            <T style={{ color: S.blanc, fontFamily: P.texteMoyen }}>Rejoindre à nouveau</T></Pressable>}
          <Pressable onPress={fermer} accessibilityRole="button" style={{ flex: 1, height: 48, borderRadius: 12, backgroundColor: C.or, alignItems: 'center', justifyContent: 'center' }}>
            <T style={{ color: C.bleu, fontFamily: P.texteGras }}>Retour aux réunions</T></Pressable>
        </View>
      </View>
    </View>;
  } else {
    const ecran = salle.ecranAffiche && salle.affiche;
    corps = <View style={{ flex: 1 }}>
      {ecran ? <View style={{ flex: 1, padding: 12, gap: 10 }}>
        <View style={{ flex: 1, backgroundColor: '#050B15', borderRadius: 14, overflow: 'hidden', borderWidth: 1, borderColor: S.trait }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 12, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: S.trait }}>
            <Icone nom="monitor" taille={16} couleur={S.doux} />
            <T style={{ color: '#fff', fontFamily: P.texteMoyen, flex: 1 }} numberOfLines={1}>{salle.affiche!.moi ? 'Vous présentez votre écran' : `Écran de ${salle.affiche!.nom}`}</T>
          </View>
          {salle.presentateurs.length > 1 && <ScrollView horizontal contentContainerStyle={{ gap: 6, padding: 8 }} style={{ flexGrow: 0 }}>
            {salle.presentateurs.map((p) => (
              <Pressable key={p.identite} onPress={() => salle.choisirEcran(p.identite)} accessibilityRole="button" accessibilityLabel={p.moi ? 'Voir mon écran' : `Voir l'écran de ${p.nom}`} accessibilityState={{ selected: p.identite === salle.affiche!.identite }}
                style={{ paddingHorizontal: 12, height: 32, borderRadius: 16, justifyContent: 'center', backgroundColor: p.identite === salle.affiche!.identite ? C.or : 'transparent', borderWidth: 1, borderColor: S.trait }}>
                <T style={{ color: p.identite === salle.affiche!.identite ? C.bleu : S.doux, fontSize: 13 }}>{p.moi ? 'Mon écran' : p.nom}</T>
              </Pressable>))}
          </ScrollView>}
          {salle.affiche!.moi && Platform.OS !== 'web'
            ? <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 20, gap: 8 }}>
                <Icone nom="cast" taille={40} couleur={C.or} />
                <T style={{ color: '#fff', fontFamily: P.texteMoyen, textAlign: 'center' }}>Votre écran est visible par tous les participants.</T>
                <T style={{ color: S.doux, textAlign: 'center', fontSize: 13 }}>Ouvrez le document à présenter dans une autre application, puis revenez ici pour arrêter.</T>
              </View>
            : <VueEcran participant={salle.affiche!.participant} publication={salle.ecranAffiche!} />}
        </View>
        <ScrollView horizontal contentContainerStyle={{ gap: 10 }} style={{ flexGrow: 0 }}>
          {salle.presences.map((p) => <Tuile key={p.identite} p={p} petite />)}
        </ScrollView>
      </View>
        : <ScrollView contentContainerStyle={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12, padding: 12, justifyContent: 'center', alignContent: 'center', flexGrow: 1 }}>
          {salle.presences.map((p) => <Tuile key={p.identite} p={p} />)}
        </ScrollView>}
    </View>;
  }

  const moi = salle.moi;
  return (
    <View style={{ flex: 1, backgroundColor: S.fond }}>
      <StatusBar barStyle="light-content" />
      {enTete}
      {corps}
      {/* Annonces (arrivées, main levée, micro coupé) au-dessus des commandes */}
      <View pointerEvents="none" accessibilityLiveRegion="polite" style={{ position: 'absolute', left: 16, right: 16, bottom: (salle.phase === 'salle' ? 96 : 24) + marges.bottom, gap: 8, alignItems: 'center' }}>
        {salle.annonces.map((a) => (
          <View key={a.id} style={{ backgroundColor: a.alerte ? '#FFF4E5' : '#fff', borderRadius: 12, paddingHorizontal: 14, paddingVertical: 10, maxWidth: 480 }}>
            <T style={{ color: a.alerte ? '#6B3700' : C.bleu, fontSize: 13, textAlign: 'center' }}>{a.texte}</T>
          </View>))}
      </View>
      {salle.phase === 'salle' && moi && <View style={{ flexDirection: 'row', gap: 6, paddingHorizontal: 10, paddingTop: 10, paddingBottom: 10 + marges.bottom, borderTopWidth: 1, borderTopColor: S.trait, backgroundColor: '#0E1A2F' }}>
        <Commande icone={moi.micro ? 'mic' : 'mic-off'} libelle={moi.micro ? 'Couper le micro' : 'Activer le micro'} ton={moi.micro ? undefined : 'coupe'} onPress={salle.basculerMicro} />
        {partageEcranPossible && <Commande icone="monitor" libelle={salle.partageActif ? 'Arrêter' : 'Présenter'} actif={salle.partageActif} onPress={salle.basculerPartage} />}
        <Commande icone="thumbs-up" libelle={moi.main ? 'Baisser la main' : 'Lever la main'} actif={moi.main} onPress={salle.basculerMain} />
        <Commande icone="phone-off" libelle="Quitter" ton="rouge" onPress={quitter} />
        {reunion?.gere && <Commande icone="x-octagon" libelle="Terminer" onPress={terminer} />}
      </View>}

      <Modal visible={liste} animationType="slide" transparent onRequestClose={() => setListe(false)}>
        <View style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.45)' }}>
          <View style={{ backgroundColor: '#0E1A2F', borderTopLeftRadius: 20, borderTopRightRadius: 20, maxHeight: '80%', paddingBottom: marges.bottom + 12 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', padding: 16 }}>
              <T style={{ color: '#fff', fontFamily: P.titre, fontSize: 18, flex: 1 }} accessibilityRole="header">Participants</T>
              <Pressable onPress={() => setListe(false)} accessibilityRole="button" accessibilityLabel="Fermer la liste" hitSlop={8} style={{ width: 40, height: 40, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: S.carte }}>
                <Icone nom="x" taille={20} couleur={S.blanc} /></Pressable>
            </View>
            <ScrollView contentContainerStyle={{ paddingHorizontal: 16, gap: 4 }}>
              {salle.presences.map((p) => (
                <View key={p.identite} style={{ paddingVertical: 10, borderRadius: 12, backgroundColor: p.parle ? 'rgba(47,181,122,0.12)' : 'transparent', paddingHorizontal: 8 }}>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                    <View style={{ width: 36, height: 36, borderRadius: 18, backgroundColor: '#1F4E8C', alignItems: 'center', justifyContent: 'center' }}><T style={{ color: '#fff', fontFamily: P.texteGras, fontSize: 13 }}>{initiales(p.nom)}</T></View>
                    <View style={{ flex: 1 }}>
                      <T style={{ color: '#fff', fontFamily: P.texteMoyen }}>{p.nom}</T>
                      <T style={{ color: S.doux, fontSize: 12 }}>{[p.micro ? 'Micro ouvert' : 'Micro coupé', p.moi && 'vous', p.organisateur && 'organisateur', p.main && 'main levée'].filter(Boolean).join(' · ')}</T>
                    </View>
                  </View>
                  {reunion?.gere && !p.moi && <View style={{ flexDirection: 'row', gap: 16, paddingLeft: 46, marginTop: 6 }}>
                    {p.micro && <Pressable onPress={() => salle.moderer(p, 'couper')} accessibilityRole="button" hitSlop={8}><T style={{ color: '#9CC2FF', textDecorationLine: 'underline' }}>Couper le micro</T></Pressable>}
                    <Pressable onPress={() => Alert.alert(`Faire sortir ${p.nom} ?`, 'Cette personne pourra rejoindre à nouveau tant que la réunion est ouverte.', [{ text: 'Retour', style: 'cancel' }, { text: 'Faire sortir', style: 'destructive', onPress: () => salle.moderer(p, 'retirer') }])}
                      accessibilityRole="button" hitSlop={8}><T style={{ color: '#9CC2FF', textDecorationLine: 'underline' }}>Faire sortir</T></Pressable>
                  </View>}
                </View>
              ))}
              {salle.absents.length > 0 && <T style={{ color: S.doux, fontSize: 12, textTransform: 'uppercase', letterSpacing: 0.6, marginTop: 14, marginBottom: 4 }}>Pas encore arrivés</T>}
              {salle.absents.map((a) => (
                <View key={a.identite} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 8, paddingHorizontal: 8, opacity: 0.6 }}>
                  <View style={{ width: 36, height: 36, borderRadius: 18, backgroundColor: '#1F4E8C', alignItems: 'center', justifyContent: 'center' }}><T style={{ color: '#fff', fontFamily: P.texteGras, fontSize: 13 }}>{initiales(a.nom)}</T></View>
                  <T style={{ color: '#fff' }}>{a.nom}</T>
                </View>))}
            </ScrollView>
          </View>
        </View>
      </Modal>
    </View>
  );
}
