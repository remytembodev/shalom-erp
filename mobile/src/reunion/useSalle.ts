// Réunions : logique de la salle (connexion LiveKit, participants, micro, partage d'écran, main levée, modération).
// Partagée par le téléphone et la version navigateur ; seules l'audio et l'affichage vidéo diffèrent (plateforme.*).
import { useCallback, useEffect, useRef, useState } from 'react';
import { ConnectionQuality, DisconnectReason, Participant, RemoteTrack, Room, RoomEvent, Track, TrackPublication } from 'livekit-client';

import { api } from '../api';
import { AccesReunion, ReunionDetail } from '../types';
import { arreterAudio, brancherSon, demarrerAudio, partageEcranPossible, sonDuPartage } from './plateforme';

export type Phase = 'accueil' | 'connexion' | 'salle' | 'fin';
export type Fin = { titre: string; texte: string; revenir: boolean };
export type Annonce = { id: number; texte: string; alerte?: boolean };

/** Ce qu'affiche l'écran pour une personne présente. */
export type Presence = {
  identite: string; nom: string; moi: boolean; organisateur: boolean; micro: boolean; parle: boolean; main: boolean; presente: boolean;
  participant: Participant; pisteMicro?: string;
};

const R = DisconnectReason;
/** Texte de fin selon la raison donnée par le serveur de conférence. */
export function texteFin(raison: DisconnectReason | undefined, volontaire: boolean): Fin {
  if (raison === R.ROOM_DELETED) return { titre: 'La réunion est terminée', texte: "L'organisateur a terminé la réunion pour tous.", revenir: false };
  if (raison === R.PARTICIPANT_REMOVED) return { titre: 'Vous avez été retiré de la réunion', texte: "L'organisateur vous a fait sortir de la salle.", revenir: true };
  if (raison === R.DUPLICATE_IDENTITY) return { titre: 'Réunion ouverte ailleurs', texte: 'Vous avez rejoint cette réunion depuis un autre appareil.', revenir: true };
  if (volontaire) return { titre: 'Vous avez quitté la réunion', texte: '', revenir: true };
  return { titre: 'Connexion interrompue', texte: 'La connexion au serveur de conférence a été perdue.', revenir: true };
}

/** Message lisible pour un échec de connexion. */
export function messageConnexion(e: unknown): string {
  const m = e instanceof Error ? e.message : '';
  if (!m || /could not establish|websocket|failed to fetch|network|timeout/i.test(m)) return 'Connexion au serveur de conférence impossible. Vérifiez votre connexion Internet et réessayez.';
  return m;
}

export function useSalle(reunion: ReunionDetail | null) {
  const room = useRef<Room | null>(null);
  const connecte = useRef(false);
  const vivant = useRef(true);
  const rejoignant = useRef(false);
  const volontaire = useRef(false);
  const coupureVolontaire = useRef(false);
  const sons = useRef(new Map<string, () => void>());
  const minuteries = useRef(new Set<ReturnType<typeof setTimeout>>());
  const [phase, setPhase] = useState<Phase>('accueil');
  const [erreur, setErreur] = useState<string | null>(null);
  const [fin, setFin] = useState<Fin | null>(null);
  const [etat, setEtat] = useState('Pas encore connecté');
  const [annonces, setAnnonces] = useState<Annonce[]>([]);
  const [ecranChoisi, setEcranChoisi] = useState<string | null>(null);
  const [, setVersion] = useState(0);
  const majour = useCallback(() => setVersion((v) => v + 1), []);

  const annoncer = useCallback((texte: string, alerte?: boolean) => {
    const id = Date.now() + Math.random();
    setAnnonces((a) => [...a.slice(-2), { id, texte, alerte }]);
    const t = setTimeout(() => { minuteries.current.delete(t); setAnnonces((a) => a.filter((x) => x.id !== id)); }, 4500);
    minuteries.current.add(t);
  }, []);

  const nomDe = useCallback((p: Participant) => {
    if (p.name) return p.name;
    if (!reunion) return 'Participant';
    if (p.identity === reunion.identite_organisateur) return reunion.organisateur.nom;
    return reunion.invites.find((i) => i.identite === p.identity)?.nom ?? 'Participant';
  }, [reunion]);

  const nettoyerSons = () => { sons.current.forEach((f) => f()); sons.current.clear(); };

  const terminerSession = useCallback((raison?: DisconnectReason) => {
    connecte.current = false;
    nettoyerSons();
    room.current = null;
    setEcranChoisi(null);
    setFin(texteFin(raison, volontaire.current));
    setEtat('Déconnecté');
    setPhase('fin');
    arreterAudio();
  }, []);

  const brancher = useCallback((r: Room) => {
    const E = RoomEvent;
    r.on(E.ParticipantConnected, (p) => { annoncer(`${nomDe(p)} a rejoint la réunion`); majour(); })
      .on(E.ParticipantDisconnected, (p) => { annoncer(`${nomDe(p)} a quitté la réunion`); majour(); })
      .on(E.TrackSubscribed, (piste: RemoteTrack, pub: TrackPublication, p: Participant) => {
        if (piste.kind === Track.Kind.Audio) sons.current.set(piste.sid ?? String(Math.random()), brancherSon(piste));
        if (pub.source === Track.Source.ScreenShare) { setEcranChoisi(p.identity); annoncer(`${nomDe(p)} présente son écran`); }
        majour();
      })
      .on(E.TrackUnsubscribed, (piste: RemoteTrack) => {
        const f = piste.sid ? sons.current.get(piste.sid) : undefined;
        if (f) { f(); sons.current.delete(piste.sid!); }
        majour();
      })
      .on(E.LocalTrackPublished, majour)
      .on(E.LocalTrackUnpublished, majour)
      .on(E.TrackMuted, (pub: TrackPublication, p: Participant) => {
        if (p === r.localParticipant && pub.source === Track.Source.Microphone && !coupureVolontaire.current) {
          annoncer("L'organisateur a coupé votre micro. Vous pouvez le rallumer pour reprendre la parole.", true);
        }
        majour();
      })
      .on(E.TrackUnmuted, majour)
      .on(E.ActiveSpeakersChanged, majour)
      .on(E.ParticipantAttributesChanged, (change: Record<string, string>, p: Participant) => {
        if (change?.main === '1' && p !== r.localParticipant) annoncer(`${nomDe(p)} lève la main`);
        majour();
      })
      .on(E.ConnectionQualityChanged, (q: ConnectionQuality, p: Participant) => {
        if (p === r.localParticipant) setEtat(q === ConnectionQuality.Poor ? 'Connexion faible' : q === ConnectionQuality.Lost ? 'Connexion perdue' : 'Connecté');
      })
      .on(E.Reconnecting, () => setEtat('Reconnexion…'))
      .on(E.Reconnected, () => { setEtat('Connecté'); annoncer('Reconnecté'); })
      .on(E.Disconnected, (raison?: DisconnectReason) => { if (r === room.current && connecte.current) terminerSession(raison); });
  }, [annoncer, majour, nomDe, terminerSession]);

  const rejoindre = useCallback(async (muet: boolean) => {
    if (!reunion || rejoignant.current) return;
    rejoignant.current = true;
    setErreur(null); setPhase('connexion'); volontaire.current = false;
    let r: Room | null = null;
    try {
      const acces: AccesReunion = await api.post(`/reunions/${reunion.id}/jeton`);
      if (!vivant.current) return;
      await demarrerAudio();
      if (!vivant.current) { arreterAudio(); return; }
      r = new Room({
        adaptiveStream: true, dynacast: true,
        audioCaptureDefaults: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
        publishDefaults: { dtx: true, red: true },
      });
      room.current = r;
      brancher(r);
      await r.connect(acces.url, acces.jeton);
      // Écran quitté pendant la connexion : on ne reste surtout pas dans la salle sans interface
      if (!vivant.current) { r.disconnect().catch(() => {}); arreterAudio(); return; }
      connecte.current = true;
      await r.startAudio().catch(() => {});
      try { await r.localParticipant.setMicrophoneEnabled(!muet); }
      catch { annoncer('Micro indisponible ou refusé : vous pouvez écouter, mais pas parler. Autorisez le micro dans les réglages du téléphone.', true); }
      setEtat('Connecté'); setFin(null); setPhase('salle'); majour();
    } catch (e) {
      // Tentative ratée : sa déconnexion de nettoyage ne doit pas afficher l'écran de fin
      room.current = null; connecte.current = false;
      if (r) r.disconnect().catch(() => {});
      arreterAudio();
      if (vivant.current) { setErreur(messageConnexion(e)); setPhase('accueil'); }
    } finally {
      rejoignant.current = false;
    }
  }, [reunion, brancher, annoncer, majour]);

  const quitter = useCallback(() => { volontaire.current = true; room.current?.disconnect(); }, []);

  // En quittant l'écran, on quitte proprement la salle
  useEffect(() => { vivant.current = true; const attentes = minuteries.current; return () => {
    vivant.current = false;
    volontaire.current = true; connecte.current = false;
    room.current?.disconnect(); room.current = null;
    nettoyerSons(); arreterAudio();
    attentes.forEach(clearTimeout); attentes.clear();
  }; }, []);

  const basculerMicro = useCallback(async () => {
    const r = room.current; if (!r) return;
    const actif = r.localParticipant.isMicrophoneEnabled;
    coupureVolontaire.current = actif;
    try { await r.localParticipant.setMicrophoneEnabled(!actif); }
    catch { annoncer('Micro indisponible : autorisez-le dans les réglages du téléphone.', true); }
    finally { coupureVolontaire.current = false; majour(); }
  }, [annoncer, majour]);

  const basculerPartage = useCallback(async () => {
    const r = room.current; if (!r || !partageEcranPossible) return;
    const activer = !r.localParticipant.isScreenShareEnabled;
    try {
      await r.localParticipant.setScreenShareEnabled(activer, { audio: sonDuPartage, contentHint: 'detail', resolution: { width: 1920, height: 1080, frameRate: 15 } });
      if (activer) { setEcranChoisi(r.localParticipant.identity); annoncer('Vous présentez votre écran à tous les participants.'); }
    } catch (e) {
      const nom = e instanceof Error ? e.name : '';
      if (nom !== 'NotAllowedError' && nom !== 'AbortError') annoncer("Partage d'écran impossible : " + (e instanceof Error ? e.message : 'refusé.'), true);
    }
    majour();
  }, [annoncer, majour]);

  const basculerMain = useCallback(async () => {
    const r = room.current; if (!r) return;
    const levee = r.localParticipant.attributes?.main === '1';
    try { await r.localParticipant.setAttributes({ main: levee ? '' : '1' }); } catch { annoncer('Action impossible pour le moment.', true); }
    majour();
  }, [annoncer, majour]);

  const moderer = useCallback(async (p: Presence, action: 'couper' | 'retirer') => {
    if (!reunion) return;
    try {
      await api.post(`/reunions/${reunion.id}/moderer`, { action, identite: p.identite, piste: p.pisteMicro });
      annoncer(action === 'couper' ? `Micro de ${p.nom} coupé` : `${p.nom} a été retiré de la réunion`);
    } catch (e) { annoncer(e instanceof Error ? e.message : 'Action impossible.', true); }
  }, [reunion, annoncer]);

  const terminerPourTous = useCallback(async () => {
    if (!reunion) return;
    volontaire.current = true;
    try {
      await api.post(`/reunions/${reunion.id}/terminer`);
      // Le serveur ferme la salle ; à défaut, on part de soi-même
      const t = setTimeout(() => {
        minuteries.current.delete(t);
        const encore = room.current;
        if (!encore) return;
        connecte.current = false;
        encore.disconnect().catch(() => {});
        terminerSession(DisconnectReason.ROOM_DELETED);
      }, 3000);
      minuteries.current.add(t);
    } catch (e) { annoncer(e instanceof Error ? e.message : 'Impossible de terminer la réunion.', true); }
  }, [reunion, annoncer, terminerSession]);

  // --- Photographie de la salle pour l'affichage ---
  const r = room.current;
  const presences: Presence[] = [];
  if (r && reunion) {
    const tous: Participant[] = [r.localParticipant, ...Array.from(r.remoteParticipants.values())];
    for (const p of tous) {
      const micro = p.getTrackPublication(Track.Source.Microphone);
      const actif = !!(micro && micro.track && !micro.isMuted);
      presences.push({
        identite: p.identity, nom: nomDe(p), moi: p === r.localParticipant, organisateur: p.identity === reunion.identite_organisateur,
        micro: actif, parle: p.isSpeaking && actif, main: p.attributes?.main === '1',
        presente: !!p.getTrackPublication(Track.Source.ScreenShare)?.track, participant: p, pisteMicro: micro?.trackSid,
      });
    }
  }
  const presentateurs = presences.filter((p) => p.presente);
  const affiche = presentateurs.find((p) => p.identite === ecranChoisi) ?? presentateurs[presentateurs.length - 1] ?? null;
  const moi = presences.find((p) => p.moi) ?? null;
  const absents = reunion ? [{ identite: reunion.identite_organisateur, nom: reunion.organisateur.nom }, ...reunion.invites.map((i) => ({ identite: i.identite, nom: i.nom }))]
    .filter((x) => !presences.some((p) => p.identite === x.identite)) : [];

  return {
    phase, erreur, fin, etat, annonces, presences, presentateurs, affiche, moi, absents,
    ecranAffiche: affiche ? affiche.participant.getTrackPublication(Track.Source.ScreenShare) ?? null : null,
    partageActif: !!r?.localParticipant.isScreenShareEnabled,
    choisirEcran: setEcranChoisi, rejoindre, quitter, basculerMicro, basculerPartage, basculerMain, moderer, terminerPourTous,
    revenir: () => { setFin(null); setPhase('accueil'); },
  };
}
