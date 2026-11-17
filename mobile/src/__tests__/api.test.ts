// Tests de src/api.ts : formatage, session et file des saisies hors ligne (isolée par compte, reprise après une panne)
import AsyncStorage from '@react-native-async-storage/async-storage';

jest.mock('@react-native-async-storage/async-storage', () => require('@react-native-async-storage/async-storage/jest/async-storage-mock'));
jest.mock('expo-secure-store', () => {
  const coffre = new Map<string, string>();
  return {
    getItemAsync: jest.fn(async (k: string) => coffre.get(k) ?? null),
    setItemAsync: jest.fn(async (k: string, v: string) => { coffre.set(k, v); }),
    deleteItemAsync: jest.fn(async (k: string) => { coffre.delete(k); }),
  };
});

// Réponse simulée du serveur
const reponse = (statut: number, corps: unknown) => Promise.resolve({ ok: statut < 400, status: statut, json: async () => corps } as Response);
const profil = (id: number) => ({ id, nom: `Utilisateur ${id}`, email: `u${id}@test.cd`, role: 'commercial', role_libelle: 'Commercial', droits: { prospects: 'rw' } });

let api: typeof import('../api');

beforeEach(async () => {
  jest.resetModules();
  await AsyncStorage.clear();
  global.fetch = jest.fn();
  api = require('../api');
});

/** Connecte l'utilisateur n° id sur le serveur de test. */
async function connecter(id: number) {
  (global.fetch as jest.Mock).mockImplementationOnce(() => reponse(200, { token: `jeton-${id}`, utilisateur: profil(id), entreprise: 'Test' }));
  return api.connecter('https://erp.test', `u${id}@test.cd`, 'motdepasse1');
}

describe('formatage', () => {
  test('montants à la française', () => {
    expect(api.fmt(1234.5)).toBe('1 234,50');
    expect(api.fmt(1234567.891, 'USD')).toBe('1 234 567,89 USD');
    expect(api.fmt(null)).toBe('0,00');
  });
  test('adresse du serveur : https ajouté, / final retiré', () => {
    expect(api.normaliserServeur('app.exemple.cd/')).toBe('https://app.exemple.cd');
    expect(api.normaliserServeur(' http://192.168.1.25:8000 ')).toBe('http://192.168.1.25:8000');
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
    await expect(api.connecter('https://autre.test', 'a@b.cd', 'x')).rejects.toThrow('Adresse du serveur incorrecte');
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
