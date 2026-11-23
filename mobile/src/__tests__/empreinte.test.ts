/// <reference types="jest" />
/// <reference types="node" />
// Tests de src/empreinte.ts : connexion par empreinte, fenêtre annulée, empreintes modifiées, clé refusée
jest.mock('@react-native-async-storage/async-storage', () => require('@react-native-async-storage/async-storage/jest/async-storage-mock'));
jest.mock('expo-crypto', () => ({ getRandomBytes: (n: number) => new Uint8Array(n), randomUUID: () => '00000000-0000-4000-8000-000000000000' }));
jest.mock('expo-local-authentication', () => ({ hasHardwareAsync: async () => true, isEnrolledAsync: async () => true, authenticateAsync: async () => ({ success: true }) }));
// Coffre simulé : une valeur protégée ne se lit qu'avec l'option requireAuthentication (comme sur le téléphone)
const mockCoffre = new Map<string, string>();
const mockLecture = { refus: false };
jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async (k: string, o?: any) => {
    if (o?.requireAuthentication && mockLecture.refus) throw new Error('User canceled the authentication');
    return mockCoffre.get(k) ?? null;
  }),
  setItemAsync: jest.fn(async (k: string, v: string) => { mockCoffre.set(k, v); }),
  deleteItemAsync: jest.fn(async (k: string) => { mockCoffre.delete(k); }),
}));

const reponse = (statut: number, corps: unknown) => Promise.resolve({ ok: statut < 400, status: statut, json: async () => corps } as Response);
let e: typeof import('../empreinte');

beforeEach(() => {
  jest.resetModules();
  process.env.EXPO_PUBLIC_SERVEUR = 'https://erp.test';
  mockCoffre.clear();
  mockLecture.refus = false;
  global.fetch = jest.fn();
  e = require('../empreinte');
});

const session = { serveur: 'https://erp.test', token: 'jeton', entreprise: 'Test', utilisateur: { id: 1, nom: 'Tech', email: 'tech@test.cd', role: 'technicien', role_libelle: 'Technicien', droits: {} } };

test('activation puis connexion avec la clé du coffre', async () => {
  const api = require('../api');
  (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, { token: 'jeton', utilisateur: session.utilisateur, entreprise: 'Test' }));
  await api.connecter('tech@test.cd', 'motdepasse1');
  (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(201, { cle: 'c'.repeat(64), id: 9 }));
  await e.activerEmpreinte(session as any);
  expect(await e.compteEmpreinte()).toEqual({ id: 9, nom: 'Tech', email: 'tech@test.cd' });

  (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, { token: 'nouveau', utilisateur: session.utilisateur, entreprise: 'Test' }));
  const s = await e.connecterAvecEmpreinte();
  expect(s?.token).toBe('nouveau');
  const appel = (global.fetch as jest.Mock).mock.calls.at(-1);
  expect(appel[0]).toBe('https://erp.test/api/connexion/empreinte');
  expect(JSON.parse(appel[1].body).cle).toBe('c'.repeat(64));
});

test('fenêtre annulée : rien ne se passe ; empreintes modifiées ou clé refusée : l\'empreinte est retirée', async () => {
  mockCoffre.set('shalom_empreinte_cle', 'c'.repeat(64));
  mockCoffre.set('shalom_empreinte_compte', JSON.stringify({ id: 9, nom: 'Tech', email: 'tech@test.cd' }));
  mockLecture.refus = true;
  expect(await e.connecterAvecEmpreinte()).toBeNull();
  expect(await e.compteEmpreinte()).not.toBeNull();

  mockLecture.refus = false;
  (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(422, { message: "La connexion par empreinte n'est plus possible", empreinte_invalide: true }));
  await expect(e.connecterAvecEmpreinte()).rejects.toThrow("n'est plus possible");
  expect(await e.compteEmpreinte()).toBeNull();

  // Clé rendue illisible par le système (empreintes du téléphone changées)
  mockCoffre.set('shalom_empreinte_compte', JSON.stringify({ id: 9, nom: 'Tech', email: 'tech@test.cd' }));
  await expect(e.connecterAvecEmpreinte()).rejects.toThrow('ont changé');
  expect(await e.compteEmpreinte()).toBeNull();
});
