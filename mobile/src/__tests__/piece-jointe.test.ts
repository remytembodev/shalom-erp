/// <reference types="jest" />
/// <reference types="node" />
// Pièces jointes (photo, document, vocal) : le corps envoyé doit être lisible par le fetch d'Expo, qui remplace
// celui de React Native sur le téléphone et refuse une pièce décrite par sa seule adresse { uri }.
import { convertFormDataAsync } from 'expo/src/winter/fetch/convertFormData';
// FormData du téléphone : celui de React Native ; Expo lui ajoute entries(), qui renvoie les parties telles
// qu'ajoutées (expo/src/winter/FormData.ts). Reproduit ici, ce correctif étant remplacé sous Jest.
const FormDataTelephone = require('react-native/Libraries/Network/FormData').default;
(globalThis as any).FormData = FormDataTelephone;
const commeSurLeTelephone = (f: any) => ({ entries: () => f._parts[Symbol.iterator]() }) as unknown as FormData;

jest.mock('@react-native-async-storage/async-storage', () => require('@react-native-async-storage/async-storage/jest/async-storage-mock'));
jest.mock('expo-secure-store', () => ({ getItemAsync: jest.fn(async () => null), setItemAsync: jest.fn(), deleteItemAsync: jest.fn() }));
jest.mock('expo-crypto', () => ({ getRandomBytes: (n: number) => Uint8Array.from(require('crypto').randomBytes(n)), randomUUID: () => require('crypto').randomUUID() }));
// Fichier du téléphone simulé : expo-file-system lit son contenu
jest.mock('expo-file-system', () => ({
  File: class { chemin: string; constructor(c: string) { this.chemin = c; } async bytes() { return new TextEncoder().encode(`contenu de ${this.chemin}`); } },
}));

test('le vocal part en multipart avec son contenu, son nom et son type', async () => {
  process.env.EXPO_PUBLIC_SERVEUR = 'https://erp.test';
  const corps: FormData[] = [];
  global.fetch = jest.fn(async (_u: string, o: RequestInit) => {
    corps.push(o.body as FormData);
    return { ok: true, status: 201, json: async () => ({ id: 1 }) } as Response;
  }) as any;
  const api = require('../api');
  // Session de test
  (global.fetch as jest.Mock).mockImplementationOnce(async () => ({ ok: true, status: 200, json: async () => ({ token: 'jeton', utilisateur: { id: 1, nom: 'U', email: 'u@test.cd', role: 'commercial', role_libelle: 'Commercial', droits: {} }, entreprise: 'Test' }) }));
  await api.connecter('u@test.cd', 'motdepasse1');
  corps.length = 0;
  await api.api.post('/messagerie/7/messages', await api.formulairePourTest({ genre: 'vocal', duree: 3 }, { uri: 'file:///cache/rec.m4a', nom: 'vocal.m4a', type: 'audio/mp4' }));

  const { body, boundary } = await convertFormDataAsync(commeSurLeTelephone(corps[0]));
  const texte = new TextDecoder().decode(body);
  expect(texte).toContain(`--${boundary}`);
  expect(texte).toContain('name="genre"\r\n\r\nvocal');
  expect(texte).toContain('name="justificatif"; filename="vocal.m4a"');
  expect(texte).toContain('content-type: audio/mp4');
  expect(texte).toContain('contenu de file:///cache/rec.m4a');
});

test("une pièce décrite par sa seule adresse est refusée par le fetch d'Expo (cause de la panne)", async () => {
  const f = new FormData();
  f.append('justificatif', { uri: 'file:///cache/rec.m4a', name: 'vocal.m4a', type: 'audio/mp4' } as any);
  await expect(convertFormDataAsync(commeSurLeTelephone(f))).rejects.toThrow('Unsupported FormDataPart implementation');
});
