/// <reference types="jest" />
/// <reference types="node" />
// Tests de src/notifications.ts : écran ouvert quand on touche une notification
jest.mock('@react-native-async-storage/async-storage', () => require('@react-native-async-storage/async-storage/jest/async-storage-mock'));
jest.mock('expo-secure-store', () => ({ getItemAsync: jest.fn(async () => null), setItemAsync: jest.fn(), deleteItemAsync: jest.fn() }));
jest.mock('expo-crypto', () => ({ getRandomBytes: (n: number) => new Uint8Array(n), randomUUID: () => '00000000-0000-4000-8000-000000000000' }));
jest.mock('expo-device', () => ({ isDevice: false }));
jest.mock('expo-constants', () => ({ __esModule: true, default: {} }));
jest.mock('expo-notifications', () => ({ setNotificationHandler: jest.fn(), getLastNotificationResponse: () => null, addNotificationResponseReceivedListener: () => ({ remove: jest.fn() }) }));

import { ecranDeNotification } from '../notifications';

const reponse = (data: unknown) => ({ notification: { request: { content: { data } } } }) as any;

test('une notification de tâche ouvre la tâche, une autre ouvre la liste des notifications', () => {
  expect(ecranDeNotification(reponse({ cible: { nom: 'tache', id: 7 } }))).toEqual({ nom: 'tache', id: 7 });
  expect(ecranDeNotification(reponse({ cible: { nom: 'courrier', id: 3 } }))).toEqual({ nom: 'courrier', id: 3 });
  expect(ecranDeNotification(reponse({ cible: null }))).toEqual({ nom: 'notifications' });
  // Données inattendues : jamais d'écran inconnu
  expect(ecranDeNotification(reponse({ cible: { nom: 'admin', id: 1 } }))).toEqual({ nom: 'notifications' });
  expect(ecranDeNotification(reponse({ cible: { nom: 'tache', id: '7; x' } }))).toEqual({ nom: 'notifications' });
});

test('une notification de message ouvre la conversation', () => {
  expect(ecranDeNotification(reponse({ cible: { nom: 'conversation', id: 12 } }))).toEqual({ nom: 'conversation', id: 12 });
  expect(ecranDeNotification(reponse({ cible: { nom: 'conversation', id: 'x' } }))).toEqual({ nom: 'notifications' });
});

test('une notification de réunion ouvre la fiche de la réunion', () => {
  expect(ecranDeNotification(reponse({ cible: { nom: 'reunion', id: 4 } }))).toEqual({ nom: 'reunion', id: 4 });
  expect(ecranDeNotification(reponse({ cible: { nom: 'reunion', id: '4' } }))).toEqual({ nom: 'notifications' });
});
