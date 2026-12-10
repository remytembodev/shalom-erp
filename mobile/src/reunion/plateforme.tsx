// Réunions, version navigateur de l'application (Expo web) : le navigateur fournit WebRTC lui-même.
import React, { useEffect, useRef } from 'react';
import type { Participant, RemoteTrack, TrackPublication } from 'livekit-client';

export function installer() {}
export async function demarrerAudio() {}
export async function arreterAudio() {}

/** Dans un navigateur, le son de chaque participant passe par un élément <audio> qu'il faut ajouter à la page. */
export function brancherSon(piste: RemoteTrack) {
  const el = piste.attach();
  el.style.display = 'none';
  document.body.appendChild(el);
  return () => { piste.detach(el); el.remove(); };
}

export const partageEcranPossible = typeof navigator !== 'undefined' && !!navigator.mediaDevices && typeof navigator.mediaDevices.getDisplayMedia === 'function';
export const sonDuPartage = true;

export function VueEcran({ publication }: { participant: Participant; publication: TrackPublication }) {
  const ref = useRef<HTMLVideoElement | null>(null);
  const piste = publication.track;
  useEffect(() => {
    const el = ref.current;
    if (!piste || !el) return;
    piste.attach(el);
    return () => { piste.detach(el); };
  }, [piste]);
  if (!piste) return null;
  return React.createElement('video', { ref, autoPlay: true, playsInline: true, muted: true, style: { width: '100%', height: '100%', objectFit: 'contain', background: '#050B15' } });
}
