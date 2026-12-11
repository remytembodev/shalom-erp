// Client de l'API, stockage du jeton et file d'attente hors connexion
import AsyncStorage from '@react-native-async-storage/async-storage';
import * as Crypto from 'expo-crypto';
import * as SecureStore from 'expo-secure-store';
import nacl from 'tweetnacl';
import { decodeBase64, decodeUTF8, encodeBase64, encodeUTF8 } from 'tweetnacl-util';
import { Platform } from 'react-native';

export type Utilisateur = {
  id: number; nom: string; email: string; role: string; role_libelle: string;
  droits: Record<string, string | boolean>;
  /** Reçoit des tâches sans accès aux projets (technicien) : onglet « Tâches ». */
  taches?: boolean;
  /** Faux tant que la version en vigueur de la politique de confidentialité n'est pas acceptée. */
  confidentialite?: boolean;
  /** Module Maintenance, ou interventions confiées (technicien) : onglet « Interventions ». */
  interventions?: boolean;
  /** Déconnexion automatique après ce nombre de minutes sans activité (réglé par l'administrateur). */
  inactivite?: number;
};
/** Contact d'un client connecté à son espace client (suivi de ses projets). */
export type ProfilClient = { id: number; nom: string; email: string; telephone: string | null; societe: string | null; notifications_email: boolean; notifications_push: boolean };
/** Session : celle d'un membre du personnel, ou celle d'un client (client renseigné, sans droits ni écrans internes). */
export type Session = { serveur: string; token: string; utilisateur: Utilisateur; entreprise: string; client?: ProfilClient };

/**
 * Serveur d'Ekenge Pilote : fixe pour tous les utilisateurs. Pour un essai sur un poste de développement,
 * lancer Expo avec EXPO_PUBLIC_SERVEUR=http://ADRESSE:8000 (la valeur est intégrée à la compilation).
 */
export const SERVEUR = (process.env.EXPO_PUBLIC_SERVEUR || 'https://app.shalomekenge.com').replace(/\/+$/, '');

const CLE_SESSION = 'shalom_session';
const CLE_FILE = 'shalom_file_attente';
const CLE_CHIFFREMENT = 'shalom_cle_file';

// Aléa du système (expo-crypto) pour les clés et les nonces du chiffrement
nacl.setPRNG((x, n) => { const b = Crypto.getRandomBytes(n); for (let i = 0; i < n; i++) x[i] = b[i]; });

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
/** Vrai si la session est celle d'un client (espace client) et non d'un membre du personnel. */
export const estClient = () => !!session?.client;
/** Session en mémoire (null si déconnecté). */
export const sessionCourante = () => session;
/** Image protégée du serveur (copie d'un courrier) : adresse et en-tête d'authentification pour <Image>. */
export const imageProtegee = (chemin: string) => (session ? { uri: `${session.serveur}/api${chemin}`, headers: { Authorization: `Bearer ${session.token}` } } : null);
/** Fonction appelée quand le serveur répond 401 (session expirée) : retour à l'écran de connexion. */
export const definirExpiration = (f: () => void) => { surExpiration = f; };
let surConfidentialite: (() => void) | null = null;
/** Fonction appelée quand le serveur exige l'acceptation de la politique de confidentialité (nouvelle version). */
export const definirConfidentialiteRequise = (f: () => void) => { surConfidentialite = f; };


/** Ancienne file commune à tous les comptes (versions précédentes) : son auteur est inconnu, elle est supprimée. */
const purgerAncienneFile = () => AsyncStorage.removeItem(CLE_FILE).catch(() => {});

/** Relit la session enregistrée dans le coffre du téléphone au démarrage. */
export async function chargerSession(): Promise<Session | null> {
  purgerAncienneFile();
  try {
    const brut = await coffre.lire(CLE_SESSION);
    session = brut ? JSON.parse(brut) : null;
    // Session ouverte sur un autre serveur (ancienne version où l'adresse se choisissait) : reconnexion demandée
    if (session && session.serveur !== SERVEUR) { session = null; await coffre.effacer(CLE_SESSION); }
    // Application fermée puis rouverte après la durée d'inactivité : déconnexion
    if (session) {
      const derniere = Number(await AsyncStorage.getItem(CLE_ACTIVITE)) || 0;
      if (derniere) derniereActivite = derniere;
      if (inactiviteDepassee()) { await deconnecter(); inactiviteConstatee = true; }
    }
  } catch { session = null; }
  return session;
}

// --- Déconnexion après inactivité ---
const CLE_ACTIVITE = 'shalom_derniere_activite';
let derniereActivite = Date.now();
let activiteEnregistree = 0;
/** Vrai si la dernière session a été fermée pour inactivité (message sur l'écran de connexion). */
export let inactiviteConstatee = false;

/** Durée d'inactivité autorisée, en millisecondes (30 minutes si le serveur ne la précise pas). */
export const limiteInactivite = () => Math.max(5, session?.utilisateur.inactivite ?? 30) * 60000;

/** Note une action de l'utilisateur (toucher l'écran) ; gardée sur le téléphone au plus toutes les 30 secondes. */
export function noterActivite() {
  derniereActivite = Date.now();
  if (derniereActivite - activiteEnregistree > 30000) {
    activiteEnregistree = derniereActivite;
    AsyncStorage.setItem(CLE_ACTIVITE, String(derniereActivite)).catch(() => {});
  }
}

/** La durée d'inactivité autorisée est-elle dépassée ? */
export const inactiviteDepassee = () => !!session && Date.now() - derniereActivite > limiteInactivite();

/** Déconnecte pour inactivité (le message s'affiche sur l'écran de connexion). */
export async function deconnecterInactif() {
  inactiviteConstatee = true;
  await deconnecter();
}

/** Efface le message d'inactivité (après une nouvelle connexion). */
export function oublierInactivite() { inactiviteConstatee = false; }

/** Fichier joint à une saisie (photo prise sur le téléphone). */
export type Fichier = { uri: string; nom: string; type: string };

/** Corps multipart : champs texte + fichier. Sur le web, l'adresse locale de la photo est relue en Blob. */
async function formulaire(champs: Record<string, any>, fichier: Fichier): Promise<FormData> {
  const f = new FormData();
  for (const [cle, v] of Object.entries(champs)) if (v !== undefined && v !== null) f.append(cle, String(v));
  if (Platform.OS === 'web') f.append('justificatif', await (await fetch(fichier.uri)).blob(), fichier.nom);
  else {
    // Le fetch d'Expo (installé à la place de celui de React Native) n'accepte pas une pièce décrite par sa
    // seule adresse { uri } : il lève « Unsupported FormDataPart implementation ». Il lit le contenu par bytes().
    // L'adresse reste fournie pour le fetch de React Native ; le nom et le type servent aux deux.
    // Chargé ici seulement : le module n'a pas d'équivalent sur le web
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    const { File: FichierLocal } = require('expo-file-system') as typeof import('expo-file-system');
    const fichierLocal = new FichierLocal(fichier.uri);
    f.append('justificatif', { uri: fichier.uri, name: fichier.nom, type: fichier.type, bytes: () => fichierLocal.bytes() } as any);
  }
  return f;
}

/** Accès au corps multipart pour les tests. */
export const formulairePourTest = formulaire;

/** Appel HTTP brut au serveur : JSON ou multipart, erreurs traduites en ErreurApi / ErreurReseau. */
async function requete(serveur: string, chemin: string, options: { methode?: string; corps?: any; token?: string; cle?: string } = {}) {
  let reponse: Response;
  const multipart = typeof FormData !== 'undefined' && options.corps instanceof FormData;
  const controle = new AbortController();
  // Envoi de fichier : 3 minutes, pour laisser monter un vocal ou une photo sur une connexion mobile lente
  const minuterie = setTimeout(() => controle.abort(), multipart ? 180000 : 20000);
  try {
    reponse = await fetch(`${serveur}/api${chemin}`, {
      method: options.methode ?? 'GET',
      headers: {
        Accept: 'application/json',
        ...(options.corps && !multipart ? { 'Content-Type': 'application/json' } : {}),
        ...(options.token ? { Authorization: `Bearer ${options.token}` } : {}),
        // Clé d'unicité : le serveur n'enregistre qu'une fois une saisie renvoyée après une coupure
        ...(options.cle ? { 'Idempotency-Key': options.cle } : {}),
      },
      body: options.corps ? (multipart ? options.corps : JSON.stringify(options.corps)) : undefined,
      signal: controle.signal,
    });
  } catch {
    if (controle.signal.aborted) throw new ErreurReseau('Envoi trop lent : la connexion est trop faible pour ce fichier. Réessayez avec un meilleur réseau.');
    throw new ErreurReseau('Connexion impossible. Vérifiez le réseau et réessayez.');
  } finally { clearTimeout(minuterie); }
  const donnees = await reponse.json().catch(() => null);
  if (!reponse.ok) {
    const premiere = donnees?.errors ? (Object.values(donnees.errors)[0] as string[])[0] : null;
    // Adresse inconnue du serveur : l'application est plus récente que le serveur (mise à jour du site en retard)
    if (reponse.status === 404 && /^The route .* could not be found/.test(donnees?.message ?? '')) {
      throw new ErreurApi('Cette fonction n\'est pas encore installée sur le serveur. Prévenez l\'administrateur : le site doit être mis à jour.', 404, donnees);
    }
    throw new ErreurApi(premiere ?? donnees?.message ?? `Erreur ${reponse.status}`, reponse.status, donnees);
  }
  return donnees;
}

/** Si le compte a la double authentification, le serveur répond « code_requis » : on rappelle alors avec le code. */
export async function connecter(email: string, password: string, code?: string): Promise<Session> {
  const serveur = SERVEUR;
  const r = await requete(serveur, '/connexion', { methode: 'POST', corps: { email, password, appareil: `Mobile ${Platform.OS}`, ...(code ? { code } : {}) } });
  return ouvrirSession(r);
}

// --- Lien d'invitation d'un client (reçu par e-mail, ouvert dans l'application ; sans connexion) ---

/** Jeton contenu dans un lien d'invitation : ekengepilote://invitation/XXX ou https://…/espace-client/invitation/XXX. */
export function jetonInvitation(url: string | null | undefined): string | null {
  const m = /(?:^ekengepilote:\/\/invitation\/|\/espace-client\/invitation\/)([A-Za-z0-9]{48})(?:[/?#]|$)/.exec(url ?? '');
  return m ? m[1]! : null;
}

export type EtatInvitation =
  | { etat: 'valide'; duree: string; email: string; nom: string; premiere: boolean; expire_le: string }
  | { etat: 'expire' | 'invalide'; duree: string };

export const invitation = {
  lire: (jeton: string): Promise<EtatInvitation> => requete(SERVEUR, `/client/invitation/${jeton}`),
  activer: (jeton: string, password: string, confirmation: string, accepte: boolean): Promise<{ ok: true; email: string; message: string }> =>
    requete(SERVEUR, `/client/invitation/${jeton}`, { methode: 'POST', corps: { password, password_confirmation: confirmation, accepte } }),
  renvoyer: (jeton: string): Promise<{ ok: true; message: string }> => requete(SERVEUR, `/client/invitation/${jeton}/renvoyer`, { methode: 'POST', corps: {} }),
};

/** Connexion par empreinte : la clé, relue dans le coffre après l'empreinte, est échangée contre une session. */
export async function connecterParCle(cle: string): Promise<Session> {
  const r = await requete(SERVEUR, '/connexion/empreinte', { methode: 'POST', corps: { cle, appareil: `Mobile ${Platform.OS}` } });
  return ouvrirSession(r);
}

/** Garde la session renvoyée par le serveur (connexion par mot de passe ou par empreinte). */
async function ouvrirSession(r: any): Promise<Session> {
  const serveur = SERVEUR;
  // Le serveur a répondu sans jeton : l'adresse ne correspond pas au serveur d'Ekenge Pilote
  if (!r || typeof r !== 'object' || !r.token || !(r.utilisateur || (r.type === 'client' && r.client))) {
    throw new ErreurApi('Service momentanément indisponible. Réessayez plus tard.', 0);
  }
  session = r.type === 'client'
    // Client : aucun droit sur les modules internes ; pas de déconnexion rapide pour inactivité (30 jours)
    ? { serveur, token: r.token, entreprise: r.entreprise, client: r.client,
        utilisateur: { id: r.client.id, nom: r.client.nom, email: r.client.email, role: 'client', role_libelle: 'Client', droits: {}, inactivite: 43200 } }
    : { serveur, token: r.token, utilisateur: r.utilisateur, entreprise: r.entreprise };
  await coffre.ecrire(CLE_SESSION, JSON.stringify(session));
  oublierInactivite();
  activiteEnregistree = 0;
  noterActivite();
  return session;
}

/** Relit le profil et les droits : un changement de droits par l'administrateur s'applique sans se reconnecter. */
export async function rafraichirProfil(): Promise<void> {
  if (!session) return;
  try {
    if (session.client) {
      const c = await api.get('/client/moi');
      if (c?.client && session) { session = { ...session, client: c.client }; await coffre.ecrire(CLE_SESSION, JSON.stringify(session)); }
      return;
    }
    const r = await api.get('/moi');
    if (r?.utilisateur && session) {
      session = { ...session, utilisateur: r.utilisateur, entreprise: r.entreprise ?? session.entreprise };
      await coffre.ecrire(CLE_SESSION, JSON.stringify(session));
    }
  } catch { /* hors ligne : on garde le profil connu */ }
}

/** Remplace le jeton de la session (le serveur en a donné un nouveau, par exemple après un changement de mot de passe). */
export async function remplacerJeton(token: string) {
  if (!session) return;
  session = { ...session, token };
  await coffre.ecrire(CLE_SESSION, JSON.stringify(session));
}

/** Supprime le jeton sur le serveur (si possible) et efface la session locale. */
export async function deconnecter() {
  if (session) await requete(session.serveur, session.client ? '/client/deconnexion' : '/deconnexion', { methode: 'POST', token: session.token }).catch(() => {});
  session = null;
  await coffre.effacer(CLE_SESSION);
}

/** Appel authentifié avec le jeton de la session ; une réponse 401 déconnecte l'utilisateur. */
async function appel(chemin: string, methode = 'GET', corps?: any, cle?: string) {
  if (!session) throw new ErreurApi('Session expirée.', 401);
  try {
    return await requete(session.serveur, chemin, { methode, corps, token: session.token, cle });
  } catch (e) {
    if (e instanceof ErreurApi && e.statut === 403 && e.donnees?.code === 'confidentialite_requise') surConfidentialite?.();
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
  post: (chemin: string, corps?: any, cle?: string) => appel(chemin, 'POST', corps ?? {}, cle),
  /** Envoi immédiat (pas de file hors ligne) de champs et d'un fichier facultatif (champ « justificatif »). */
  envoyer: async (chemin: string, champs: Record<string, any>, fichier?: Fichier | null) => appel(chemin, 'POST', fichier ? await formulaire(champs, fichier) : champs),
};

// --- File d'attente : une saisie faite sans réseau est conservée puis envoyée plus tard ---
export type EnAttente = { id: string; chemin: string; corps: any; libelle: string; date: string; erreur?: string; fichier?: Fichier };

/**
 * File propre à chaque compte (et à chaque serveur) : sur un téléphone partagé, personne ne voit
 * ni n'envoie les saisies d'un autre. Sans session ouverte, il n'y a pas de file.
 */
const cleFile = () => (session ? `${CLE_FILE}:${session.utilisateur.id}@${session.serveur}` : null);

/*
 * Chiffrement de la file hors ligne : les saisies (montants, clients, commentaires) sont chiffrées avant d'être écrites
 * dans le stockage de l'application (XSalsa20-Poly1305, tweetnacl). La clé, propre au téléphone, est dans le coffre
 * sécurisé (SecureStore), jamais à côté des données.
 */
let cleChiffrement: Uint8Array | null = null;
async function cleDeChiffrement(): Promise<Uint8Array> {
  if (cleChiffrement) return cleChiffrement;
  const enregistree = await coffre.lire(CLE_CHIFFREMENT);
  if (enregistree) return (cleChiffrement = decodeBase64(enregistree));
  const nouvelle = nacl.randomBytes(nacl.secretbox.keyLength);
  await coffre.ecrire(CLE_CHIFFREMENT, encodeBase64(nouvelle));
  return (cleChiffrement = nouvelle);
}

/** Chiffre un texte : « v1:nonce:contenu » en base64. */
export async function chiffrer(texte: string): Promise<string> {
  const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
  return `v1:${encodeBase64(nonce)}:${encodeBase64(nacl.secretbox(decodeUTF8(texte), nonce, await cleDeChiffrement()))}`;
}

/** Déchiffre un texte produit par chiffrer() ; un ancien contenu en clair (avant chiffrement) est rendu tel quel. */
export async function dechiffrer(valeur: string): Promise<string> {
  if (!valeur.startsWith('v1:')) return valeur;
  const [, nonce, contenu] = valeur.split(':');
  const clair = nacl.secretbox.open(decodeBase64(contenu), decodeBase64(nonce), await cleDeChiffrement());
  if (!clair) throw new Error('File hors ligne illisible');
  return encodeUTF8(clair);
}

/** Saisies hors ligne en attente du compte connecté (jamais celles d'un autre compte), déchiffrées. */
export async function fileAttente(): Promise<EnAttente[]> {
  const cle = cleFile();
  if (!cle) return [];
  try {
    const brut = await AsyncStorage.getItem(cle);
    return brut ? JSON.parse(await dechiffrer(brut)) : [];
  } catch { return []; }
}
/** Enregistre la file hors ligne du compte connecté, chiffrée. */
const ecrireFile = async (f: EnAttente[]) => { const cle = cleFile(); if (cle) await AsyncStorage.setItem(cle, await chiffrer(JSON.stringify(f))); };

/** Envoie la saisie ; sans réseau, elle est mise en attente. Renvoie { differe: true } dans ce cas. */
/**
 * Erreur passagère (réseau coupé, serveur saturé ou en maintenance) : la saisie est gardée pour plus tard.
 * Une erreur interne du serveur (500) n'en est pas une : renvoyer la même saisie échouerait indéfiniment,
 * on l'affiche donc au lieu de faire croire à une coupure de réseau.
 */
const passagere = (e: unknown) => e instanceof ErreurReseau || (e instanceof ErreurApi && [409, 429, 502, 503, 504].includes(e.statut));

/** Envoie une saisie ; sans réseau ou si le serveur est indisponible, la garde dans la file pour plus tard. */
export async function envoyerOuDifferer(chemin: string, corps: any, libelle: string, fichier?: Fichier): Promise<{ differe: boolean; donnees?: any }> {
  // La même clé accompagne la saisie à chaque tentative : si le serveur l'a déjà enregistrée, il ne la double pas
  const id = Crypto.randomUUID();
  try {
    return { differe: false, donnees: await api.post(chemin, fichier ? await formulaire(corps, fichier) : corps, id) };
  } catch (e) {
    if (!passagere(e)) throw e;
    if (!cleFile()) throw e;
    const f = await fileAttente();
    f.push({ id, chemin, corps, libelle, date: new Date().toISOString(), ...(fichier ? { fichier } : {}) });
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
    try { await api.post(e.chemin, e.fichier ? await formulaire(e.corps, e.fichier) : e.corps, e.id); envoyees++; }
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

/**
 * Lit un nombre saisi — même règle que le serveur (Erp::nombre) et le web :
 * « 1 234,56 », « 1.234,56 » et « 1,234.56 » valent 1234,56 ; « 1.500 » ou « 1,500 » sont ambigus pour un montant
 * (mille cinq cents ou un et demi ?) et sont refusés. strict = false pour les quantités (« 1,500 » = 1,5).
 */
export function lireNombre(v: string | number | null | undefined, strict = true): { n: number; erreur?: undefined; vide?: boolean } | { n?: undefined; erreur: string } {
  if (typeof v === 'number') return { n: v };
  const brut = String(v ?? '').trim();
  let s = brut.replace(/[\s  ']/g, '');
  if (s === '') return { n: 0, vide: true };
  const neg = /^[-−]/.test(s);
  s = s.replace(/^[-−]+/, '');
  if (!/^[0-9.,]*[0-9][0-9.,]*$/.test(s)) return { erreur: `« ${brut} » n'est pas un nombre valide.` };
  const groupes = (e: string, sep: string) => new RegExp(`^\\d{1,3}(\\${sep}\\d{3})*$`).test(e);
  const p = s.lastIndexOf('.'), c = s.lastIndexOf(',');
  let n: string;
  if (p >= 0 && c >= 0) {
    const dec = Math.max(p, c), mil = dec === p ? ',' : '.', ent = s.slice(0, dec), fr = s.slice(dec + 1);
    if (!/^\d+$/.test(fr) || !groupes(ent, mil)) return { erreur: `« ${brut} » est mal écrit : utilisez par exemple 1 234,56.` };
    n = ent.split(mil).join('') + '.' + fr;
  } else if (p >= 0 || c >= 0) {
    const sep = p >= 0 ? '.' : ',';
    if (s.split(sep).length > 2) {
      if (!groupes(s, sep)) return { erreur: `« ${brut} » est mal écrit : utilisez par exemple 1 234 567.` };
      n = s.split(sep).join('');
    } else {
      if (strict && new RegExp(`^\\d{1,3}\\${sep}\\d{3}$`).test(s)) {
        const [a, b] = s.split(sep);
        return { erreur: `« ${brut} » est ambigu : écrivez ${a}${b} ou ${a},${b.replace(/0+$/, '') || '0'}.` };
      }
      n = s.replace(',', '.');
      if (/^\.|\.$/.test(n)) return { erreur: `« ${brut} » n'est pas un nombre valide.` };
    }
  } else n = s;
  return { n: (neg ? -1 : 1) * parseFloat(n) };
}

/** Nombre suivi du texte accordé : « 1 tâche en retard », « 3 tâches en retard » (chaque « (s) » s'accorde). */
export const pluriel = (n: number, texte: string) => `${n} ${texte.replace(/\(s\)/g, Math.abs(n) >= 2 ? 's' : '')}`;
/** Formate un montant : 1 234,50 (avec la devise si donnée). */
export const fmt = (n: number | string | null | undefined, devise?: string) =>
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
