import { lireNombre } from '../api';

jest.mock('@react-native-async-storage/async-storage', () => require('@react-native-async-storage/async-storage/jest/async-storage-mock'));
// Coffre sécurisé simulé, conservé d'un rechargement de module à l'autre (comme sur un vrai téléphone)
const mockCoffre = new Map<string, string>();
jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async (k: string) => mockCoffre.get(k) ?? null),
  setItemAsync: jest.fn(async (k: string, v: string) => { mockCoffre.set(k, v); }),
  deleteItemAsync: jest.fn(async (k: string) => { mockCoffre.delete(k); }),
}));

jest.mock('expo-crypto', () => ({ getRandomBytes: (n: number) => Uint8Array.from(require('crypto').randomBytes(n)), randomUUID: () => require('crypto').randomUUID() }));


// Même règle que le serveur (Erp::nombre) : jamais d'erreur d'un facteur 1 000 silencieuse.
describe('lireNombre', () => {
  it('lit les écritures courantes', () => {
    const cas: [string, number][] = [
      ['1234,56', 1234.56], ['1 234,56', 1234.56], ['1 234,56', 1234.56], ['1.234,56', 1234.56], ['1,234.56', 1234.56],
      ['1.234.567', 1234567], ['12.5', 12.5], ['12,5', 12.5], ['0,5', 0.5], ['-3,5', -3.5], ['1.500,00', 1500], ['2 850', 2850],
    ];
    for (const [saisie, attendu] of cas) expect(lireNombre(saisie).n).toBe(attendu);
    expect(lireNombre('')).toEqual({ n: 0, vide: true });
  });

  it('refuse les montants ambigus ou illisibles', () => {
    for (const saisie of ['1.500', '1,500', 'abc', '12a', '1.23.4', '.5', '5.', '1.234,5.6']) {
      expect(lireNombre(saisie).erreur).toBeDefined();
    }
    expect(lireNombre('1.500').erreur).toContain('1500');
  });

  it('lit les quantités en mode souple (trois décimales)', () => {
    expect(lireNombre('1,500', false).n).toBe(1.5);
    expect(lireNombre('1.250', false).n).toBe(1.25);
  });
});
