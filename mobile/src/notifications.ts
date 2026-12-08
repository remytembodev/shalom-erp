// Notifications push du téléphone : autorisation, canal Android, jeton Expo envoyé au serveur, ouverture au toucher.
// Par confidentialité, le serveur n'envoie que la catégorie (« Nouvelle tâche ») ; le détail s'affiche dans l'application.
import AsyncStorage from '@react-native-async-storage/async-storage';
import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { Platform } from 'react-native';
import { api } from './api';
import type { Ecran } from './nav';

const CLE_JETON = 'shalom_jeton_push';

// Application ouverte : la notification s'affiche quand même (bandeau et liste)
if (Platform.OS !== 'web') Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
});

/**
 * Demande l'autorisation, puis enregistre le jeton du téléphone auprès du serveur.
 * Silencieux en cas d'échec (Expo Go, émulateur, refus, pas de réseau) : on réessaiera au prochain démarrage.
 */
export async function activerNotifications(): Promise<void> {
  if (Platform.OS === 'web' || !Device.isDevice) return;
  try {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('defaut', {
        // eslint-disable-next-line import/namespace -- exporté par « export * » imbriqué, que la règle ne suit pas
        name: 'Notifications Ekenge Pilote', importance: Notifications.AndroidImportance.HIGH, lightColor: '#F28705',
      });
    }
    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') status = (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') return;
    const projectId = Constants.easConfig?.projectId ?? (Constants.expoConfig?.extra as any)?.eas?.projectId;
    if (!projectId) return;
    const { data: jeton } = await Notifications.getExpoPushTokenAsync({ projectId });
    await api.post('/notifications/appareil', { jeton, appareil: `${Device.manufacturer ?? ''} ${Device.modelName ?? Platform.OS}`.trim() });
    await AsyncStorage.setItem(CLE_JETON, jeton);
  } catch {
    // pas de notification push sur cet appareil pour l'instant
  }
}

/** À la déconnexion : le téléphone cesse de recevoir les notifications de ce compte. */
export async function retirerNotifications(): Promise<void> {
  try {
    const jeton = await AsyncStorage.getItem(CLE_JETON);
    if (jeton) await api.post('/notifications/appareil/retirer', { jeton });
    await AsyncStorage.removeItem(CLE_JETON);
  } catch {
    // le serveur oubliera de toute façon un jeton qui ne répond plus
  }
}

/** Écran à ouvrir pour une notification touchée ; à défaut, la liste des notifications. */
export function ecranDeNotification(r: Notifications.NotificationResponse): Ecran {
  const cible = (r.notification.request.content.data as any)?.cible;
  if (cible?.nom === 'prospection') return { nom: 'prospection' };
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
