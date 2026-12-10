// Réunions, téléphone (Android et iPhone) : audio natif et affichage de l'écran partagé avec le module LiveKit.
import React from 'react';
import { Platform } from 'react-native';
import { AudioSession, registerGlobals, VideoTrack } from '@livekit/react-native';
import type { Participant, RemoteTrack, TrackPublication } from 'livekit-client';

let pret = false;
/** Branche WebRTC sur React Native (une seule fois, avant toute salle). */
export function installer() {
  if (pret) return;
  registerGlobals();
  pret = true;
}

/** Session audio de conversation : haut-parleur, écouteurs ou Bluetooth, réduction d'écho. */
export async function demarrerAudio() {
  installer();
  await AudioSession.startAudioSession();
}
export async function arreterAudio() {
  await AudioSession.stopAudioSession().catch(() => {});
}

/** Sur téléphone, le son des autres arrive tout seul : rien à brancher. */
export function brancherSon(_piste: RemoteTrack) { return () => {}; }

/**
 * Partage d'écran depuis le téléphone : Android oui (service de premier plan déclaré dans app.json).
 * iPhone : il faudrait une extension « Broadcast » ajoutée au projet iOS, non incluse pour l'instant.
 */
export const partageEcranPossible = Platform.OS === 'android';
/** Le son de l'écran partagé n'est pas pris en charge par Android : seulement l'image. */
export const sonDuPartage = false;

export function VueEcran({ participant, publication }: { participant: Participant; publication: TrackPublication }) {
  if (!publication.track) return null;
  return <VideoTrack trackRef={{ participant, publication, source: publication.source }} style={{ flex: 1 }} objectFit="contain" />;
}
