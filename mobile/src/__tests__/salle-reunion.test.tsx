/// <reference types="jest" />
// Salle de réunion mobile : l'écran réel, avec une imitation du serveur de conférence (livekit-client).
// Vérifie le déroulé complet : accueil, connexion, arrivées, écran partagé, micro, main levée, modération, fin.
import React from 'react';
import { Alert } from 'react-native';
import { act, fireEvent, render, screen } from '@testing-library/react-native';

jest.mock('react-native-safe-area-context', () => require('react-native-safe-area-context/jest/mock').default);
jest.mock('expo-keep-awake', () => ({ activateKeepAwakeAsync: jest.fn(async () => {}), deactivateKeepAwake: jest.fn(async () => {}) }));
jest.mock('@expo/vector-icons', () => ({ Feather: () => null }));
jest.mock('../ui', () => {
  const vrai = jest.requireActual('../ui');
  return { ...vrai, vibrer: jest.fn() };
});

const mockAppels: { chemin: string; corps?: any }[] = [];
const mockReunion = {
  id: 5, titre: 'Revue budget', statut: 'Ouverte', horaire: "Aujourd'hui · 10:00 – 11:00", debut: '2026-12-10T10:00:00+01:00', duree: 60,
  organisateur: { id: 1, nom: 'Commercial Démo' }, nb_invites: 2, gere: true, ouverte: true, ouvre_a: '09:45',
  description: null, date: '2026-12-10', heure: '10:00', identite_organisateur: 'u1', configuree: true,
  invites: [{ id: 2, nom: 'Directrice Démo', role: 'Direction', identite: 'u2', present: false }, { id: 6, nom: 'Technicien Démo', role: 'Technicien', identite: 'u6', present: false }],
};
const mockEtat = { echec: false };
jest.mock('../api', () => ({
  api: {
    get: jest.fn(async () => mockReunion),
    post: jest.fn(async (chemin: string, corps?: any) => {
      mockAppels.push({ chemin, corps });
      if (chemin.endsWith('/jeton')) { if (mockEtat.echec) throw new Error('could not establish signal connection'); return { url: 'wss://salle.test', jeton: 'x.y.z', identite: 'u1' }; }
      if (chemin.endsWith('/moderer')) return { ok: true };
      if (chemin.endsWith('/terminer')) return { ok: true };
      return {};
    }),
  },
}));

const mockPlateforme = { demarrerAudio: jest.fn(async () => {}), arreterAudio: jest.fn(async () => {}), brancherSon: jest.fn(() => () => {}) };
jest.mock('../reunion/plateforme', () => ({
  installer: () => {},
  demarrerAudio: (...a: any[]) => mockPlateforme.demarrerAudio(...(a as [])),
  arreterAudio: (...a: any[]) => mockPlateforme.arreterAudio(...(a as [])),
  brancherSon: (...a: any[]) => mockPlateforme.brancherSon(...(a as [])),
  partageEcranPossible: true,
  sonDuPartage: false,
  VueEcran: () => {
    const { Text } = require('react-native');
    return <Text>VIDEO-ECRAN</Text>;
  },
}));

// --- Imitation de livekit-client ---
jest.mock('livekit-client', () => {
  const Source = { Microphone: 'microphone', ScreenShare: 'screen_share' };
  const RoomEvent: Record<string, string> = {};
  ['ParticipantConnected', 'ParticipantDisconnected', 'TrackSubscribed', 'TrackUnsubscribed', 'LocalTrackPublished', 'LocalTrackUnpublished', 'TrackMuted', 'TrackUnmuted',
    'ActiveSpeakersChanged', 'ParticipantAttributesChanged', 'ConnectionQualityChanged', 'Reconnecting', 'Reconnected', 'Disconnected'].forEach((k) => { RoomEvent[k] = k; });
  let n = 0;
  class Pub { trackSid: string; isMuted = false; track: any; source: string; constructor(src: string, kind: string) { this.source = src; this.trackSid = 'TR' + (++n); this.track = { kind, sid: this.trackSid }; } }
  class Participant {
    attributes: Record<string, string> = {}; pubs: Record<string, Pub> = {}; isSpeaking = false;
    room: any; identity: string; name: string;
    constructor(r: any, id: string, nom: string) { this.room = r; this.identity = id; this.name = nom; }
    getTrackPublication(s: string) { return this.pubs[s]; }
    get isMicrophoneEnabled() { const p = this.pubs.microphone; return !!(p && !p.isMuted); }
    get isScreenShareEnabled() { return !!this.pubs.screen_share; }
    async setMicrophoneEnabled(on: boolean) {
      if (on && !this.pubs.microphone) { this.pubs.microphone = new Pub('microphone', 'audio'); this.room.emit('LocalTrackPublished', this.pubs.microphone, this); return; }
      if (!this.pubs.microphone) return;
      this.pubs.microphone.isMuted = !on; this.room.emit(on ? 'TrackUnmuted' : 'TrackMuted', this.pubs.microphone, this);
    }
    async setScreenShareEnabled(on: boolean, options: any) {
      (global as any).__optionsPartage = options;
      if (on) { this.pubs.screen_share = new Pub('screen_share', 'video'); this.room.emit('LocalTrackPublished', this.pubs.screen_share, this); }
      else { const p = this.pubs.screen_share; delete this.pubs.screen_share; this.room.emit('LocalTrackUnpublished', p, this); }
    }
    async setAttributes(a: Record<string, string>) { Object.assign(this.attributes, a); this.room.emit('ParticipantAttributesChanged', a, this); }
  }
  class Room {
    h: Record<string, Function[]> = {}; remoteParticipants = new Map<string, Participant>(); localParticipant!: Participant;
    options: any;
    constructor(o: any) { this.options = o; (global as any).__salle = this; }
    on(e: string, f: Function) { (this.h[e] = this.h[e] || []).push(f); return this; }
    emit(e: string, ...a: any[]) { (this.h[e] || []).forEach((f) => f(...a)); }
    async connect(url: string, jeton: string) { (global as any).__connexion = { url, jeton }; this.localParticipant = new Participant(this, 'u1', 'Commercial Démo'); }
    async startAudio() {}
    async disconnect() { this.emit('Disconnected', 1); }
    arrivee(id: string, nom: string) { const p = new Participant(this, id, nom); this.remoteParticipants.set(id, p); this.emit('ParticipantConnected', p); const pub = new Pub('microphone', 'audio'); p.pubs.microphone = pub; this.emit('TrackSubscribed', pub.track, pub, p); return p; }
    ecran(id: string) { const p = this.remoteParticipants.get(id)!; const pub = new Pub('screen_share', 'video'); p.pubs.screen_share = pub; this.emit('TrackSubscribed', pub.track, pub, p); }
    depart(id: string) { const p = this.remoteParticipants.get(id)!; this.remoteParticipants.delete(id); this.emit('ParticipantDisconnected', p); }
  }
  return {
    Room, RoomEvent, Track: { Source, Kind: { Audio: 'audio', Video: 'video' } },
    ConnectionQuality: { Excellent: 'excellent', Good: 'good', Poor: 'poor', Lost: 'lost' },
    DisconnectReason: { UNKNOWN_REASON: 0, CLIENT_INITIATED: 1, DUPLICATE_IDENTITY: 2, PARTICIPANT_REMOVED: 4, ROOM_DELETED: 5 },
  };
});

import { SalleReunion } from '../reunion/Salle';

// Les confirmations (quitter, faire sortir, terminer) sont acceptées
jest.spyOn(Alert, 'alert').mockImplementation((_t, _m, boutons) => { const b = (boutons ?? []).find((x) => x.style === 'destructive'); b?.onPress?.(); });

const salle = () => (global as any).__salle;
const attendre = () => act(async () => { await new Promise((r) => setTimeout(r, 0)); });

beforeEach(() => { mockAppels.length = 0; mockEtat.echec = false; jest.clearAllMocks(); });

test('une réunion complète : accueil, connexion, arrivées, écran partagé, micro, main, modération, fin', async () => {
  const fermer = jest.fn();
  await render(<SalleReunion id={5} fermer={fermer} />);
  await attendre();
  expect(screen.getByText('Prêt à rejoindre ?')).toBeTruthy();

  // 1. Échec de connexion : message clair, on reste sur l'accueil (pas d'écran de fin)
  mockEtat.echec = true;
  await fireEvent.press(screen.getByText('Rejoindre la réunion'));
  await attendre();
  expect(screen.getByText(/Connexion au serveur de conférence impossible/)).toBeTruthy();
  expect(screen.queryByText('Connexion interrompue')).toBeNull();
  expect(screen.getByText('Réessayer')).toBeTruthy();

  // 2. Réessai réussi : session audio démarrée, micro publié
  mockEtat.echec = false;
  await fireEvent.press(screen.getByText('Réessayer'));
  await attendre();
  expect(mockPlateforme.demarrerAudio).toHaveBeenCalled();
  expect((global as any).__connexion).toEqual({ url: 'wss://salle.test', jeton: 'x.y.z' });
  expect(screen.getByText('Commercial Démo (vous)')).toBeTruthy();
  expect(screen.getByText('Couper le micro')).toBeTruthy();

  // 3. Arrivées : annonces, son branché, tuiles
  await act(async () => { salle().arrivee('u2', 'Directrice Démo'); salle().arrivee('u6', 'Technicien Démo'); });
  expect(screen.getByText('Directrice Démo a rejoint la réunion')).toBeTruthy();
  expect(mockPlateforme.brancherSon).toHaveBeenCalledTimes(2);
  expect(screen.getByLabelText('Participants : 3')).toBeTruthy();

  // 4. Écran partagé par une autre personne : affiché en grand
  await act(async () => { salle().ecran('u2'); });
  expect(screen.getByText('Écran de Directrice Démo')).toBeTruthy();
  expect(screen.getByText('VIDEO-ECRAN')).toBeTruthy();

  // 5. Je présente aussi : deux écrans, on peut choisir lequel voir ; Android : sans le son de l'écran
  await fireEvent.press(screen.getByLabelText('Présenter'));
  await attendre();
  expect((global as any).__optionsPartage.audio).toBe(false);
  expect(screen.getByText('Vous présentez votre écran')).toBeTruthy();
  await fireEvent.press(screen.getByLabelText("Voir l'écran de Directrice Démo"));
  expect(screen.getByText('Écran de Directrice Démo')).toBeTruthy();
  await fireEvent.press(screen.getByLabelText('Arrêter'));
  await attendre();
  expect(screen.getByLabelText('Présenter')).toBeTruthy();

  // 6. Micro : je le coupe moi-même (pas d'alerte), puis l'organisateur le coupe à distance (alerte)
  await fireEvent.press(screen.getByLabelText('Couper le micro'));
  await attendre();
  expect(screen.getByLabelText('Activer le micro')).toBeTruthy();
  expect(screen.queryByText(/L'organisateur a coupé votre micro/)).toBeNull();
  await fireEvent.press(screen.getByLabelText('Activer le micro'));
  await attendre();
  await act(async () => { const lp = salle().localParticipant; lp.pubs.microphone.isMuted = true; salle().emit('TrackMuted', lp.pubs.microphone, lp); });
  expect(screen.getByText(/L'organisateur a coupé votre micro/)).toBeTruthy();

  // 7. Main levée
  await fireEvent.press(screen.getByLabelText('Lever la main'));
  await attendre();
  expect(screen.getByLabelText('Baisser la main')).toBeTruthy();

  // 8. Liste et modération : couper le micro de la directrice, faire sortir le technicien
  await fireEvent.press(screen.getByLabelText('Participants : 3'));
  await fireEvent.press(screen.getAllByText('Couper le micro')[0]);
  await attendre();
  expect(mockAppels.find((a) => a.chemin === '/reunions/5/moderer' && a.corps.action === 'couper')?.corps).toMatchObject({ identite: 'u2', piste: expect.stringMatching(/^TR/) });
  await fireEvent.press(screen.getAllByText('Faire sortir')[1]);
  await attendre();
  expect(mockAppels.find((a) => a.corps?.action === 'retirer')?.corps).toMatchObject({ identite: 'u6' });

  // 9. Départ d'un participant
  await act(async () => { salle().depart('u6'); });
  expect(screen.getByText('Pas encore arrivés')).toBeTruthy();

  // 10. Terminer pour tous : appel au serveur, puis fermeture par le serveur
  await fireEvent.press(screen.getByLabelText('Terminer'));
  await attendre();
  expect(mockAppels.some((a) => a.chemin === '/reunions/5/terminer')).toBe(true);
  await act(async () => { salle().emit('Disconnected', 5); });
  expect(screen.getByText('La réunion est terminée')).toBeTruthy();
  expect(screen.queryByText('Rejoindre à nouveau')).toBeNull();
  expect(mockPlateforme.arreterAudio).toHaveBeenCalled();
  await fireEvent.press(screen.getByText('Retour aux réunions'));
  expect(fermer).toHaveBeenCalled();
});

test('retiré par l\'organisateur : écran dédié, on peut revenir', async () => {
  await render(<SalleReunion id={5} fermer={jest.fn()} />);
  await attendre();
  await fireEvent.press(screen.getByText('Rejoindre la réunion'));
  await attendre();
  await act(async () => { salle().emit('Disconnected', 4); });
  expect(screen.getByText('Vous avez été retiré de la réunion')).toBeTruthy();
  await fireEvent.press(screen.getByText('Rejoindre à nouveau'));
  await attendre();
  expect(screen.getByText('Prêt à rejoindre ?')).toBeTruthy();
});

test('quitter volontairement', async () => {
  await render(<SalleReunion id={5} fermer={jest.fn()} />);
  await attendre();
  await fireEvent.press(screen.getByText('Rejoindre la réunion'));
  await attendre();
  await fireEvent.press(screen.getByLabelText('Quitter'));
  await attendre();
  expect(screen.getByText('Vous avez quitté la réunion')).toBeTruthy();
});

test('écran quitté pendant la connexion : on n\'entre pas dans la salle en arrière-plan', async () => {
  (global as any).__connexion = undefined;
  let liberer: () => void = () => {};
  mockPlateforme.demarrerAudio.mockImplementationOnce(() => new Promise<void>((r) => { liberer = r; }));
  const vue = await render(<SalleReunion id={5} fermer={jest.fn()} />);
  await attendre();
  // (pas d'await sur l'appui : la connexion reste suspendue sur la session audio)
  fireEvent.press(screen.getByText('Rejoindre la réunion'));
  await attendre();
  await vue.unmount();
  await attendre();
  await act(async () => { liberer(); await new Promise((r) => setTimeout(r, 0)); });
  expect((global as any).__connexion).toBeUndefined();
  expect(mockPlateforme.arreterAudio).toHaveBeenCalled();
});
