// Connexion par empreinte digitale (ou reconnaissance faciale).
// À l'activation, le serveur remet une clé secrète rangée dans le coffre du téléphone avec « requireAuthentication » :
// le système ne la rend qu'après l'empreinte du propriétaire. Si les empreintes du téléphone changent, la clé devient
// illisible et il faut se reconnecter avec le mot de passe puis réactiver.
import * as LocalAuthentication from 'expo-local-authentication';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import { api, connecterParCle, ErreurApi, Session } from './api';

const CLE_SECRETE = 'shalom_empreinte_cle';
/** Informations non secrètes : à quel compte appartient l'empreinte de ce téléphone, et son numéro côté serveur. */
const CLE_COMPTE = 'shalom_empreinte_compte';
const PROTECTION = { requireAuthentication: true, authenticationPrompt: 'Confirmez avec votre empreinte' } as const;

export type CompteEmpreinte = { id: number; nom: string; email: string };

/** Le téléphone sait-il lire une empreinte (ou un visage) et en a-t-il une d'enregistrée ? */
export async function empreinteDisponible(): Promise<boolean> {
  if (Platform.OS === 'web') return false;
  try { return (await LocalAuthentication.hasHardwareAsync()) && (await LocalAuthentication.isEnrolledAsync()); }
  catch { return false; }
}

/** Compte pour lequel la connexion par empreinte est activée sur ce téléphone (null : aucun). */
export async function compteEmpreinte(): Promise<CompteEmpreinte | null> {
  try { const brut = await SecureStore.getItemAsync(CLE_COMPTE); return brut ? JSON.parse(brut) : null; }
  catch { return null; }
}

/** Oublie l'empreinte sur ce téléphone (sans prévenir le serveur). */
async function oublierLocalement() {
  await SecureStore.deleteItemAsync(CLE_SECRETE).catch(() => {});
  await SecureStore.deleteItemAsync(CLE_COMPTE).catch(() => {});
}

/** Active la connexion par empreinte pour le compte connecté (l'empreinte est demandée pour confirmer). */
export async function activerEmpreinte(session: Session): Promise<void> {
  if (!(await empreinteDisponible())) throw new ErreurApi("Aucune empreinte n'est enregistrée sur ce téléphone : ajoutez-en une dans ses réglages.", 0);
  // iOS ne demande pas l'empreinte à l'écriture du coffre : on la demande d'abord (Android la demande à l'écriture)
  if (Platform.OS === 'ios') {
    const r = await LocalAuthentication.authenticateAsync({ promptMessage: 'Activer la connexion par empreinte', cancelLabel: 'Annuler' });
    if (!r.success) throw new ErreurApi('Activation annulée.', 0);
  }
  const { cle, id } = await api.post('/biometrie/activer', { appareil: `Mobile ${Platform.OS}` });
  try {
    await SecureStore.setItemAsync(CLE_SECRETE, cle, PROTECTION);
  } catch {
    await api.post('/biometrie/desactiver', { id }).catch(() => {});
    throw new ErreurApi('Activation annulée.', 0);
  }
  const u = session.utilisateur;
  await SecureStore.setItemAsync(CLE_COMPTE, JSON.stringify({ id, nom: u.nom, email: u.email }));
}

/** Désactive la connexion par empreinte sur ce téléphone (et sur le serveur si une session est ouverte). */
export async function desactiverEmpreinte(): Promise<void> {
  const compte = await compteEmpreinte();
  if (compte) await api.post('/biometrie/desactiver', { id: compte.id }).catch(() => {});
  await oublierLocalement();
}

/**
 * Se connecter avec l'empreinte : le système affiche sa fenêtre, puis la clé relue ouvre une session.
 * Renvoie null si l'utilisateur annule ; lève une erreur lisible si l'empreinte n'est plus valable.
 */
export async function connecterAvecEmpreinte(): Promise<Session | null> {
  let cle: string | null;
  try {
    cle = await SecureStore.getItemAsync(CLE_SECRETE, PROTECTION);
  } catch {
    return null; // fenêtre annulée, trop d'essais : l'utilisateur peut réessayer ou utiliser son mot de passe
  }
  if (!cle) {
    // Empreintes du téléphone modifiées : le système a rendu la clé illisible
    await oublierLocalement();
    throw new ErreurApi('Les empreintes de ce téléphone ont changé. Connectez-vous avec votre mot de passe, puis réactivez la connexion par empreinte.', 0);
  }
  try {
    return await connecterParCle(cle);
  } catch (e) {
    if (e instanceof ErreurApi && e.donnees?.empreinte_invalide) await oublierLocalement();
    throw e;
  }
}
