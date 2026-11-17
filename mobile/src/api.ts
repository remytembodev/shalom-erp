// Client de l'API, stockage du jeton et file d'attente hors connexion
import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

export type Utilisateur = {
  id: number; nom: string; email: string; role: string; role_libelle: string;
  droits: Record<string, string | boolean>;
  /** Reçoit des tâches sans accès aux projets (technicien) : onglet « Tâches ». */
  taches?: boolean;
};
export type Session = { serveur: string; token: string; utilisateur: Utilisateur; entreprise: string };

const CLE_SESSION = 'shalom_session';
const CLE_SERVEUR = 'shalom_serveur';
const CLE_FILE = 'shalom_file_attente';

// Le jeton est chiffré par le téléphone ; sur le web (tests), on retombe sur le stockage du navigateur
const coffre = {
  lire: (cle: string) => (Platform.OS === 'web' ? AsyncStorage.getItem(cle) : SecureStore.getItemAsync(cle)),
  ecrire: (cle: string, v: string) => (Platform.OS === 'web' ? AsyncStorage.setItem(cle, v) : SecureStore.setItemAsync(cle, v)),
  effacer: (cle: string) => (Platform.OS === 'web' ? AsyncStorage.removeItem(cle) : SecureStore.deleteItemAsync(cle)),
};

let session: Session | null = null;
let surExpiration: (() => void) | null = null;

export class ErreurApi extends Error {
  constructor(message: string, public statut: number, public donnees?: any) { super(message); }
}
export class ErreurReseau extends Error {}

/** Vrai si l'utilisateur a le droit demandé : peut('stock') pour lire, peut('stock', 'w') pour modifier. */
export const peut = (module: string, niveau: 'r' | 'w' = 'r') => {
  const d = session?.utilisateur.droits[module];
  return !!d && (d === true || niveau === 'r' || d === 'rw');
};
/** Session en mémoire (null si déconnecté). */
export const sessionCourante = () => session;
/** Image protégée du serveur (copie d'un courrier) : adresse et en-tête d'authentification pour <Image>. */
export const imageProtegee = (chemin: string) => (session ? { uri: `${session.serveur}/api${chemin}`, headers: { Authorization: `Bearer ${session.token}` } } : null);
/** Fonction appelée quand le serveur répond 401 (session expirée) : retour à l'écran de connexion. */
export const definirExpiration = (f: () => void) => { surExpiration = f; };

/** Adresse du serveur sans / final ; https:// ajouté si aucun protocole n'est indiqué. */
export function normaliserServeur(url: string) {
  let u = url.trim().replace(/\/+$/, '');
  if (u && !/^https?:\/\//i.test(u)) u = 'https://' + u;
  return u;
}

/** Ancienne file commune à tous les comptes (versions précédentes) : son auteur est inconnu, elle est supprimée. */
const purgerAncienneFile = () => AsyncStorage.removeItem(CLE_FILE).catch(() => {});

/** Relit la session enregistrée dans le coffre du téléphone au démarrage. */
export async function chargerSession(): Promise<Session | null> {
  purgerAncienneFile();
  try {
    const brut = await coffre.lire(CLE_SESSION);
    session = brut ? JSON.parse(brut) : null;
  } catch { session = null; }
  return session;
}
/** Dernière adresse de serveur utilisée (pré-remplie à la connexion). */
export const dernierServeur = () => AsyncStorage.getItem(CLE_SERVEUR);

/** Fichier joint à une saisie (photo prise sur le téléphone). */
export type Fichier = { uri: string; nom: string; type: string };

/** Corps multipart : champs texte + fichier. Sur le web, l'adresse locale de la photo est relue en Blob. */
async function formulaire(champs: Record<string, any>, fichier: Fichier): Promise<FormData> {
  const f = new FormData();
  for (const [cle, v] of Object.entries(champs)) if (v !== undefined && v !== null) f.append(cle, String(v));
  if (Platform.OS === 'web') f.append('justificatif', await (await fetch(fichier.uri)).blob(), fichier.nom);
  else f.append('justificatif', { uri: fichier.uri, name: fichier.nom, type: fichier.type } as any);
  return f;
}

/** Appel HTTP brut au serveur : JSON ou multipart, erreurs traduites en ErreurApi / ErreurReseau. */
async function requete(serveur: string, chemin: string, options: { methode?: string; corps?: any; token?: string } = {}) {
  let reponse: Response;
  const multipart = typeof FormData !== 'undefined' && options.corps instanceof FormData;
  const controle = new AbortController();
  const minuterie = setTimeout(() => controle.abort(), multipart ? 60000 : 20000);
  try {
    reponse = await fetch(`${serveur}/api${chemin}`, {
      method: options.methode ?? 'GET',
      headers: {
        Accept: 'application/json',
        ...(options.corps && !multipart ? { 'Content-Type': 'application/json' } : {}),
        ...(options.token ? { Authorization: `Bearer ${options.token}` } : {}),
      },
      body: options.corps ? (multipart ? options.corps : JSON.stringify(options.corps)) : undefined,
      signal: controle.signal,
    });
  } catch {
    throw new ErreurReseau('Connexion impossible. Vérifiez le réseau et réessayez.');
  } finally { clearTimeout(minuterie); }
  const donnees = await reponse.json().catch(() => null);
  if (!reponse.ok) {
    const premiere = donnees?.errors ? (Object.values(donnees.errors)[0] as string[])[0] : null;
    throw new ErreurApi(premiere ?? donnees?.message ?? `Erreur ${reponse.status}`, reponse.status, donnees);
  }
  return donnees;
}

/** Si le compte a la double authentification, le serveur répond « code_requis » : on rappelle alors avec le code. */
export async function connecter(serveurSaisi: string, email: string, password: string, code?: string): Promise<Session> {
  const serveur = normaliserServeur(serveurSaisi);
  const r = await requete(serveur, '/connexion', { methode: 'POST', corps: { email, password, appareil: `Mobile ${Platform.OS}`, ...(code ? { code } : {}) } });
  // Le serveur a répondu sans jeton : l'adresse ne correspond pas au serveur d'Ekenge Pilote
  if (!r || typeof r !== 'object' || !r.token || !r.utilisateur) {
    throw new ErreurApi("Adresse du serveur incorrecte. Vérifiez-la auprès de l'administrateur.", 0);
  }
  session = { serveur, token: r.token, utilisateur: r.utilisateur, entreprise: r.entreprise };
  await coffre.ecrire(CLE_SESSION, JSON.stringify(session));
  await AsyncStorage.setItem(CLE_SERVEUR, serveur);
  return session;
}

/** Relit le profil et les droits : un changement de droits par l'administrateur s'applique sans se reconnecter. */
export async function rafraichirProfil(): Promise<void> {
  if (!session) return;
  try {
    const r = await api.get('/moi');
    if (r?.utilisateur && session) {
      session = { ...session, utilisateur: r.utilisateur, entreprise: r.entreprise ?? session.entreprise };
      await coffre.ecrire(CLE_SESSION, JSON.stringify(session));
    }
  } catch { /* hors ligne : on garde le profil connu */ }
}

/** Supprime le jeton sur le serveur (si possible) et efface la session locale. */
export async function deconnecter() {
  if (session) await requete(session.serveur, '/deconnexion', { methode: 'POST', token: session.token }).catch(() => {});
  session = null;
  await coffre.effacer(CLE_SESSION);
}

/** Appel authentifié avec le jeton de la session ; une réponse 401 déconnecte l'utilisateur. */
async function appel(chemin: string, methode = 'GET', corps?: any) {
  if (!session) throw new ErreurApi('Session expirée.', 401);
  try {
    return await requete(session.serveur, chemin, { methode, corps, token: session.token });
  } catch (e) {
    if (e instanceof ErreurApi && e.statut === 401) {
      session = null;
      await coffre.effacer(CLE_SESSION);
      surExpiration?.();
    }
    throw e;
  }
}

export const api = {
  get: (chemin: string) => appel(chemin),
  post: (chemin: string, corps?: any) => appel(chemin, 'POST', corps ?? {}),
};

// --- File d'attente : une saisie faite sans réseau est conservée puis envoyée plus tard ---
export type EnAttente = { id: string; chemin: string; corps: any; libelle: string; date: string; erreur?: string; fichier?: Fichier };

/**
 * File propre à chaque compte (et à chaque serveur) : sur un téléphone partagé, personne ne voit
 * ni n'envoie les saisies d'un autre. Sans session ouverte, il n'y a pas de file.
 */
const cleFile = () => (session ? `${CLE_FILE}:${session.utilisateur.id}@${session.serveur}` : null);

/** Saisies hors ligne en attente du compte connecté (jamais celles d'un autre compte). */
export async function fileAttente(): Promise<EnAttente[]> {
  const cle = cleFile();
  if (!cle) return [];
  try { return JSON.parse((await AsyncStorage.getItem(cle)) ?? '[]'); } catch { return []; }
}
/** Enregistre la file hors ligne du compte connecté. */
const ecrireFile = async (f: EnAttente[]) => { const cle = cleFile(); if (cle) await AsyncStorage.setItem(cle, JSON.stringify(f)); };

/** Envoie la saisie ; sans réseau, elle est mise en attente. Renvoie { differe: true } dans ce cas. */
/** Erreur passagère (réseau coupé, serveur saturé ou en maintenance) : la saisie est gardée pour plus tard. */
const passagere = (e: unknown) => e instanceof ErreurReseau || (e instanceof ErreurApi && (e.statut === 429 || e.statut >= 500));

/** Envoie une saisie ; sans réseau ou si le serveur est indisponible, la garde dans la file pour plus tard. */
export async function envoyerOuDifferer(chemin: string, corps: any, libelle: string, fichier?: Fichier): Promise<{ differe: boolean; donnees?: any }> {
  try {
    return { differe: false, donnees: await api.post(chemin, fichier ? await formulaire(corps, fichier) : corps) };
  } catch (e) {
    if (!passagere(e)) throw e;
    if (!cleFile()) throw e;
    const f = await fileAttente();
    f.push({ id: `${Date.now()}-${Math.round(Math.random() * 1e6)}`, chemin, corps, libelle, date: new Date().toISOString(), ...(fichier ? { fichier } : {}) });
    await ecrireFile(f);
    return { differe: true };
  }
}

/** Renvoie les saisies en attente. S'arrête à la première coupure ; une saisie refusée par le serveur est gardée avec son motif. */
export async function synchroniser(): Promise<{ envoyees: number; restantes: number }> {
  const f = await fileAttente();
  const restantes: EnAttente[] = [];
  let envoyees = 0;
  let coupure = false;
  for (const e of f) {
    if (coupure || e.erreur) { restantes.push(e); continue; }
    try { await api.post(e.chemin, e.fichier ? await formulaire(e.corps, e.fichier) : e.corps); envoyees++; }
    catch (err) {
      if (passagere(err)) { coupure = true; restantes.push(e); }
      else restantes.push({ ...e, erreur: err instanceof Error ? err.message : 'Refusée par le serveur' });
    }
  }
  await ecrireFile(restantes);
  return { envoyees, restantes: restantes.length };
}
/** Retire une saisie de la file (refusée par le serveur). */
export async function retirerEnAttente(id: string) {
  await ecrireFile((await fileAttente()).filter((e) => e.id !== id));
}

/** Formate un montant : 1 234,50 (avec la devise si donnée). */
export const fmt = (n: number | null | undefined, devise?: string) =>
  (Number(n) || 0).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + (devise ? ' ' + devise : '');
/** Date lisible jj/mm/aaaa à partir d'une date ISO. */
export const jour = (d?: string | null) => (d ? `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}` : '—');
/** Date du jour au format aaaa-mm-jj (heure locale). */
export const aujourdhui = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
/** Date dans n jours au format aaaa-mm-jj. */
export const dansJours = (n: number) => {
  const d = new Date(); d.setDate(d.getDate() + n);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
