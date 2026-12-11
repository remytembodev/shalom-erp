/// <reference types="jest" />
/// <reference types="node" />
// Tests de src/api.ts : formatage, session et file des saisies hors ligne (isolée par compte, reprise après une panne)
import type AsyncStorageType from '@react-native-async-storage/async-storage';

jest.mock('@react-native-async-storage/async-storage', () => require('@react-native-async-storage/async-storage/jest/async-storage-mock'));
// Coffre sécurisé simulé, conservé d'un rechargement de module à l'autre (comme sur un vrai téléphone)
const mockCoffre = new Map<string, string>();
jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async (k: string) => mockCoffre.get(k) ?? null),
  setItemAsync: jest.fn(async (k: string, v: string) => { mockCoffre.set(k, v); }),
  deleteItemAsync: jest.fn(async (k: string) => { mockCoffre.delete(k); }),
}));

jest.mock('expo-crypto', () => ({ getRandomBytes: (n: number) => Uint8Array.from(require('crypto').randomBytes(n)), randomUUID: () => require('crypto').randomUUID() }));

// Réponse simulée du serveur
const reponse = (statut: number, corps: unknown) => Promise.resolve({ ok: statut < 400, status: statut, json: async () => corps } as Response);
const profil = (id: number) => ({ id, nom: `Utilisateur ${id}`, email: `u${id}@test.cd`, role: 'commercial', role_libelle: 'Commercial', droits: { prospects: 'rw' } });

let api: typeof import('../api');
// Même instance de stockage simulé que celle utilisée par api.ts (recréée à chaque test par resetModules)
let AsyncStorage: typeof AsyncStorageType;

beforeEach(async () => {
  jest.resetModules();
  process.env.EXPO_PUBLIC_SERVEUR = 'https://erp.test';
  mockCoffre.clear();
  AsyncStorage = require('@react-native-async-storage/async-storage').default ?? require('@react-native-async-storage/async-storage');
  await AsyncStorage.clear();
  global.fetch = jest.fn();
  api = require('../api');
});

/** Connecte l'utilisateur n° id sur le serveur de test. */
async function connecter(id: number) {
  (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, { token: `jeton-${id}`, utilisateur: profil(id), entreprise: 'Test' }));
  return api.connecter(`u${id}@test.cd`, 'motdepasse1');
}

describe('formatage', () => {
  test('montants à la française', () => {
    expect(api.fmt(1234.5)).toBe('1 234,50');
    expect(api.fmt(1234567.891, 'USD')).toBe('1 234 567,89 USD');
    expect(api.fmt(null)).toBe('0,00');
  });
  test("le serveur est fixe : https://app.shalomekenge.com, sauf poste de développement", () => {
    expect(api.SERVEUR).toBe('https://erp.test');
    jest.resetModules();
    delete process.env.EXPO_PUBLIC_SERVEUR;
    expect(require('../api').SERVEUR).toBe('https://app.shalomekenge.com');
  });
});

describe('session et droits', () => {
  test('les droits viennent du profil reçu à la connexion', async () => {
    expect(api.peut('prospects')).toBe(false);
    await connecter(1);
    expect(api.peut('prospects')).toBe(true);
    expect(api.peut('prospects', 'w')).toBe(true);
    expect(api.peut('tresorerie')).toBe(false);
  });
  test("une adresse qui n'est pas un serveur Ekenge Pilote est refusée", async () => {
    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, '<html>autre site</html>'));
    await expect(api.connecter('a@b.cd', 'x')).rejects.toThrow('Service momentanément indisponible');
  });
  test('une session ouverte sur un autre serveur (ancienne version) demande une reconnexion', async () => {
    await connecter(1);
    // Même serveur : la session est retrouvée au redémarrage de l'application
    jest.resetModules();
    expect(await require('../api').chargerSession()).not.toBeNull();
    // Serveur différent : la session est écartée
    jest.resetModules();
    process.env.EXPO_PUBLIC_SERVEUR = 'https://app.shalomekenge.com';
    const nouvelle: typeof import('../api') = require('../api');
    expect(await nouvelle.chargerSession()).toBeNull();
  });
});

describe('déconnexion après inactivité', () => {
  afterEach(() => jest.restoreAllMocks());

  test("la durée vient du serveur ; dépassée, l'application se déconnecte, même fermée puis rouverte", async () => {
    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, { token: 'jeton-1', utilisateur: { ...profil(1), inactivite: 10 }, entreprise: 'Test' }));
    await api.connecter('u1@test.cd', 'motdepasse1');
    const debut = Date.now();
    expect(api.limiteInactivite()).toBe(10 * 60000);
    jest.spyOn(Date, 'now').mockReturnValue(debut + 9 * 60000);
    expect(api.inactiviteDepassee()).toBe(false);
    api.noterActivite(); // l'utilisateur touche l'écran : le compteur repart
    jest.spyOn(Date, 'now').mockReturnValue(debut + 18 * 60000);
    expect(api.inactiviteDepassee()).toBe(false);

    // Application rouverte 25 minutes après la dernière action : session refusée, message prévu
    jest.spyOn(Date, 'now').mockReturnValue(debut + 34 * 60000);
    const garde = await AsyncStorage.getItem('shalom_derniere_activite');
    expect(Number(garde)).toBe(debut + 18 * 60000 - 9 * 60000); // dernière action notée : à 9 minutes
    jest.resetModules();
    process.env.EXPO_PUBLIC_SERVEUR = 'https://erp.test';
    // Le stockage du téléphone survit à la fermeture de l'application
    const stockage = require('@react-native-async-storage/async-storage');
    await (stockage.default ?? stockage).setItem('shalom_derniere_activite', garde);
    const rouverte: typeof import('../api') = require('../api');
    (global.fetch as jest.Mock).mockImplementation(() => reponse(200, { ok: true }));
    expect(await rouverte.chargerSession()).toBeNull();
    expect(rouverte.inactiviteConstatee).toBe(true);
  });
});

describe('file des saisies hors ligne', () => {
  test('sans réseau, la saisie est gardée pour plus tard', async () => {
    await connecter(1);
    (global.fetch as jest.Mock).mockImplementationOnce(() => Promise.reject(new TypeError('Network request failed')));
    const r = await api.envoyerOuDifferer('/prospects/1/relances', { libelle: 'Rappeler' }, 'Relance : Hôtel');
    expect(r.differe).toBe(true);
    expect((await api.fileAttente()).map((e) => e.libelle)).toEqual(['Relance : Hôtel']);
  });

  test('serveur en maintenance (503) ou saturé (429) : gardée aussi, jamais marquée refusée', async () => {
    await connecter(1);
    (global.fetch as jest.Mock)
      .mockImplementationOnce(() => reponse(503, { message: 'Maintenance' }))
      .mockImplementationOnce(() => reponse(429, { message: 'Trop de demandes' }));
    expect((await api.envoyerOuDifferer('/a', {}, 'A')).differe).toBe(true);
    expect((await api.envoyerOuDifferer('/b', {}, 'B')).differe).toBe(true);
    // À la synchronisation, encore indisponible : rien n'est marqué en erreur
    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(503, {}));
    const s = await api.synchroniser();
    expect(s).toEqual({ envoyees: 0, restantes: 2 });
    expect((await api.fileAttente()).every((e) => !e.erreur)).toBe(true);
  });

  test('une saisie refusée (422) est signalée tout de suite, pas mise en file', async () => {
    await connecter(1);
    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(422, { errors: { libelle: ['Indiquez la prochaine action.'] } }));
    await expect(api.envoyerOuDifferer('/x', {}, 'X')).rejects.toThrow('Indiquez la prochaine action.');
    expect(await api.fileAttente()).toEqual([]);
  });

  test('les saisies en attente ne sont visibles que par le compte qui les a faites', async () => {
    await connecter(1);
    (global.fetch as jest.Mock).mockImplementationOnce(() => Promise.reject(new TypeError('Network request failed')));
    await api.envoyerOuDifferer('/x', {}, 'Saisie du compte 1');
    expect(await api.fileAttente()).toHaveLength(1);

    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, { ok: true }));
    await api.deconnecter();
    await connecter(2);
    expect(await api.fileAttente()).toEqual([]);

    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, { ok: true }));
    await api.deconnecter();
    await connecter(1);
    expect((await api.fileAttente()).map((e) => e.libelle)).toEqual(['Saisie du compte 1']);
  });

  test('la file est chiffrée dans le stockage du téléphone, et la clé est ailleurs', async () => {
    await connecter(1);
    (global.fetch as jest.Mock).mockImplementationOnce(() => Promise.reject(new TypeError('Network request failed')));
    await api.envoyerOuDifferer('/demandes', { montant: 650, motif: 'Location nacelle Hôtel Bel Horizon' }, 'Demande : nacelle');
    const cles = await AsyncStorage.getAllKeys();
    const brut = (await AsyncStorage.multiGet(cles)).map(([, v]) => v ?? '').join(' ');
    expect(brut).toContain('v1:');
    expect(brut).not.toContain('nacelle');
    expect(brut).not.toContain('"montant"'); // pas « 650 » seul : un horodatage ou le chiffré peut contenir ces chiffres
    expect(cles.some((k) => k.includes('cle_file'))).toBe(false); // la clé est dans le coffre sécurisé, pas ici
    expect((await api.fileAttente())[0].corps.motif).toBe('Location nacelle Hôtel Bel Horizon');
  });

  test('une file en clair (version précédente) reste lisible et repart chiffrée', async () => {
    await connecter(1);
    expect(await api.fileAttente()).toEqual([]); // aucune file encore
    const ancienne = [{ id: 'a', chemin: '/x', corps: { texte: 'ancienne' }, libelle: 'Ancienne saisie', date: '2026-11-01' }];
    await AsyncStorage.setItem('shalom_file_attente:1@https://erp.test', JSON.stringify(ancienne));
    expect((await api.fileAttente())[0].libelle).toBe('Ancienne saisie');
    (global.fetch as jest.Mock).mockImplementationOnce(() => Promise.reject(new TypeError('Network request failed')));
    await api.envoyerOuDifferer('/y', {}, 'Nouvelle');
    expect(await AsyncStorage.getItem('shalom_file_attente:1@https://erp.test')).toMatch(/^v1:/);
    expect((await api.fileAttente()).map((e) => e.libelle)).toEqual(['Ancienne saisie', 'Nouvelle']);
  });

  test('un contenu altéré est rejeté (chiffrement authentifié)', async () => {
    const c = await api.chiffrer('secret');
    const [v, n, contenu] = c.split(':');
    const altere = `${v}:${n}:${contenu.slice(0, -4)}AAAA`;
    await expect(api.dechiffrer(altere)).rejects.toThrow('illisible');
    expect(await api.dechiffrer(c)).toBe('secret');
  });

  test('la même clé d\'unicité accompagne la saisie à chaque tentative (pas de doublon si la réponse s\'est perdue)', async () => {
    await connecter(1);
    // 1re tentative : le serveur a peut-être enregistré, mais la réponse se perd
    (global.fetch as jest.Mock).mockImplementationOnce(() => Promise.reject(new TypeError('Network request failed')));
    await api.envoyerOuDifferer('/demandes', { montant: 650 }, 'Demande');
    // 2e tentative à la synchronisation, puis un envoi concurrent signalé « en cours » (409) reste en file
    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(409, { message: 'Envoi en cours' }));
    expect(await api.synchroniser()).toEqual({ envoyees: 0, restantes: 1 });
    (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(201, { ok: true }));
    expect(await api.synchroniser()).toEqual({ envoyees: 1, restantes: 0 });
    const cles = (global.fetch as jest.Mock).mock.calls.filter((c) => String(c[0]).endsWith('/demandes')).map((c) => c[1].headers['Idempotency-Key']);
    expect(cles).toHaveLength(3);
    expect(new Set(cles).size).toBe(1);
    expect(cles[0]).toMatch(/^[0-9a-f-]{36}$/);
  });

  test('intervention hors ligne : démarrage puis signature du client repartent intacts, dans l\'ordre', async () => {
    await connecter(1);
    const horsLigne = () => Promise.reject(new TypeError('Network request failed'));
    (global.fetch as jest.Mock).mockImplementationOnce(horsLigne).mockImplementationOnce(horsLigne);
    const traits = [[[0.1, 0.5], [0.2, 0.3], [0.3, 0.7]], [[0.5, 0.5], [0.6, 0.4]]];
    await api.envoyerOuDifferer('/interventions/4/demarrer', {}, 'Démarrage : INT-2026-0004');
    const signature = { rapport: 'Connecteur remplacé', etat_equipement: 'En service', signataire: 'M. Lunda', traits, envoyer: true };
    expect((await api.envoyerOuDifferer('/interventions/4/signature', signature, 'Signature : INT-2026-0004')).differe).toBe(true);
    (global.fetch as jest.Mock).mockImplementation(() => reponse(200, { ok: true }));
    expect(await api.synchroniser()).toEqual({ envoyees: 2, restantes: 0 });
    const appels = (global.fetch as jest.Mock).mock.calls.filter((c) => String(c[0]).includes('/interventions/'));
    expect(appels.slice(-2).map((c) => String(c[0]))).toEqual(['https://erp.test/api/interventions/4/demarrer', 'https://erp.test/api/interventions/4/signature']);
    expect(JSON.parse(appels[appels.length - 1][1].body)).toEqual(signature);
  });

  test('au retour du réseau, la file est envoyée dans l\'ordre', async () => {
    await connecter(1);
    (global.fetch as jest.Mock)
      .mockImplementationOnce(() => Promise.reject(new TypeError('Network request failed')))
      .mockImplementationOnce(() => Promise.reject(new TypeError('Network request failed')));
    await api.envoyerOuDifferer('/premiere', {}, '1');
    await api.envoyerOuDifferer('/seconde', {}, '2');
    (global.fetch as jest.Mock).mockImplementation(() => reponse(201, { ok: true }));
    expect(await api.synchroniser()).toEqual({ envoyees: 2, restantes: 0 });
    const appels = (global.fetch as jest.Mock).mock.calls.map((c) => String(c[0])).filter((u) => !u.endsWith('/connexion'));
    expect(appels.slice(-2)).toEqual(['https://erp.test/api/premiere', 'https://erp.test/api/seconde']);
  });
});

describe('lien d\'invitation reçu par e-mail', () => {
  const j = 'Ab3'.repeat(16);
  it('reconnaît le jeton dans le lien de l\'application et dans le lien web', () => {
    expect(api.jetonInvitation(`ekengepilote://invitation/${j}`)).toBe(j);
    expect(api.jetonInvitation(`https://app.shalomekenge.com/espace-client/invitation/${j}`)).toBe(j);
    expect(api.jetonInvitation(`https://app.shalomekenge.com/espace-client/invitation/${j}?x=1`)).toBe(j);
  });
  it('ignore les autres liens et les jetons mal formés', () => {
    expect(api.jetonInvitation(null)).toBeNull();
    expect(api.jetonInvitation('ekengepilote://messagerie/3')).toBeNull();
    expect(api.jetonInvitation(`ekengepilote://invitation/${j}x`)).toBeNull();
    expect(api.jetonInvitation('https://ailleurs.cd/invitation/' + j)).toBeNull();
  });
});
