/* global jest */
// Les modules natifs n'existent pas sous Jest : simulation fournie par la bibliothèque du clavier
jest.mock('react-native-keyboard-controller', () => require('react-native-keyboard-controller/jest'));
