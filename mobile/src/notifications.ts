// Notifications push du téléphone : autorisation, canal Android, jeton Expo envoyé au serveur, ouverture au toucher.
// Par confidentialité, le serveur n'envoie que la catégorie (« Nouvelle tâche ») ; le détail s'affiche dans l'application.
import AsyncStorage from '@react-native-async-storage/async-storage';
import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { Platform } from 'react-native';
import { api, estClient } from './api';
import type { Ecran } from './nav';

const CLE_JETON = 'shalom_jeton_push';

// Application ouverte : la notification s'affiche quand même (bandeau et liste)
if (Platform.OS !== 'web') Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
});

/**
 * État des notifications sur ce téléphone, montré dans « Mon compte » :
 * active (le serveur connaît le téléphone), refusee (autorisation refusée dans les réglages),
 * non_configuree (cette version de l'application n'est pas reliée au service de Google), indisponible (web, émulateur),
 * hors_ligne (pas de réseau pour prévenir le serveur : on réessaiera).
 */
export type EtatNotifications = 'active' | 'refusee' | 'non_configuree' | 'indisponible' | 'hors_ligne';
let dernierEtat: EtatNotifications | null = null;
let detailErreur: string | null = null;
export const etatNotifications = () => ({ etat: dernierEtat, detail: detailErreur });

/**
 * Demande l'autorisation, puis enregistre le jeton du téléphone auprès du serveur.
 * Sans bruit au démarrage ; le résultat est gardé pour « Mon compte », où l'on peut réessayer.
 */
export async function activerNotifications(): Promise<EtatNotifications> {
  dernierEtat = await enregistrerTelephone();
  return dernierEtat;
}

async function enregistrerTelephone(): Promise<EtatNotifications> {
  detailErreur = null;
  if (Platform.OS === 'web' || !Device.isDevice) return 'indisponible';
  try {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('defaut', {
        // eslint-disable-next-line import/namespace -- exporté par « export * » imbriqué, que la règle ne suit pas
        name: 'Notifications Ekenge Pilote', importance: Notifications.AndroidImportance.HIGH, lightColor: '#F28705',
      });
    }
    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') status = (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') return 'refusee';
    const projectId = Constants.easConfig?.projectId ?? (Constants.expoConfig?.extra as any)?.eas?.projectId;
    if (!projectId) { detailErreur = 'Projet Expo non indiqué dans la configuration de l\'application.'; return 'non_configuree'; }
    let jeton: string;
    try {
      jeton = (await Notifications.getExpoPushTokenAsync({ projectId })).data;
    } catch (e) {
      // Le plus souvent : application compilée sans le fichier Firebase (google-services.json)
      detailErreur = e instanceof Error ? e.message.slice(0, 200) : null;
      return 'non_configuree';
    }
    try {
      await api.post(estClient() ? '/client/notifications/appareil' : '/notifications/appareil', { jeton, appareil: `${Device.manufacturer ?? ''} ${Device.modelName ?? Platform.OS}`.trim() });
    } catch (e) {
      detailErreur = e instanceof Error ? e.message.slice(0, 200) : null;
      return 'hors_ligne';
    }
    await AsyncStorage.setItem(CLE_JETON, jeton);
    return 'active';
  } catch (e) {
    detailErreur = e instanceof Error ? e.message.slice(0, 200) : null;
    return 'non_configuree';
  }
}

/** À la déconnexion : le téléphone cesse de recevoir les notifications de ce compte. */
export async function retirerNotifications(): Promise<void> {
  try {
    const jeton = await AsyncStorage.getItem(CLE_JETON);
    if (jeton) await api.post(estClient() ? '/client/notifications/appareil/retirer' : '/notifications/appareil/retirer', { jeton });
    await AsyncStorage.removeItem(CLE_JETON);
  } catch {
    // le serveur oubliera de toute façon un jeton qui ne répond plus
  }
}

/** Écran à ouvrir pour une notification touchée ; à défaut, la liste des notifications. */
export function ecranDeNotification(r: Notifications.NotificationResponse): Ecran {
  const cible = (r.notification.request.content.data as any)?.cible;
  if (cible?.nom === 'prospection') return { nom: 'prospection' };
  if (cible?.nom === 'conversation' && Number.isInteger(cible.id)) return { nom: 'conversation', id: cible.id };
  if (cible?.nom === 'reunion' && Number.isInteger(cible.id)) return { nom: 'reunion', id: cible.id };
  return cible && ['tache', 'projet', 'prospect', 'courrier', 'intervention'].includes(cible.nom) && Number.isInteger(cible.id)
    ? { nom: cible.nom, id: cible.id } : { nom: 'notifications' };
}

/** Écoute les notifications touchées (y compris celle qui a ouvert l'application). Renvoie la fonction d'arrêt. */
export function surNotificationTouchee(ouvrir: (e: Ecran) => void): () => void {
  if (Platform.OS === 'web') return () => {}; // pas de notification push dans la version web de l'application
  try {
    const derniere = Notifications.getLastNotificationResponse();
    if (derniere) ouvrir(ecranDeNotification(derniere));
    const abonnement = Notifications.addNotificationResponseReceivedListener((r) => ouvrir(ecranDeNotification(r)));
    return () => abonnement.remove();
  } catch {
    return () => {};
  }
}

/** Application du client : une notification touchée ouvre le projet concerné (cible « client_projet »). */
export function surNotificationClient(ouvrir: (projet: number, onglet?: string) => void): () => void {
  if (Platform.OS === 'web') return () => {};
  const traiter = (r: Notifications.NotificationResponse) => {
    const cible = (r.notification.request.content.data as any)?.cible;
    if (cible?.nom === 'client_projet' && Number.isInteger(cible.id)) ouvrir(cible.id, typeof cible.onglet === 'string' ? cible.onglet : undefined);
  };
  try {
    const derniere = Notifications.getLastNotificationResponse();
    if (derniere) traiter(derniere);
    const abonnement = Notifications.addNotificationResponseReceivedListener(traiter);
    return () => abonnement.remove();
  } catch {
    return () => {};
  }
}

/**
 * Retire de la barre du téléphone les notifications déjà traitées dans l'application : toutes (filtre absent),
 * ou celles dont la cible répond au filtre (par exemple une conversation qu'on vient de lire).
 */
export async function effacerNotificationsAffichees(filtre?: (cible: any) => boolean): Promise<void> {
  if (Platform.OS === 'web') return;
  try {
    if (!filtre) { await Notifications.dismissAllNotificationsAsync(); return; }
    for (const n of await Notifications.getPresentedNotificationsAsync()) {
      if (filtre((n.request.content.data as any)?.cible)) await Notifications.dismissNotificationAsync(n.request.identifier);
    }
  } catch {
    // sans incidence : la notification restera simplement dans la barre
  }
}

/** Pastille sur l'icône de l'application (iPhone, et lanceurs Android qui l'affichent) : nouveautés non vues. */
export async function pastilleIcone(nombre: number): Promise<void> {
  if (Platform.OS === 'web') return;
  try {
    await Notifications.setBadgeCountAsync(Math.max(0, nombre));
    if (nombre === 0) await Notifications.dismissAllNotificationsAsync();
  } catch {
    // lanceur sans pastille
  }
}
