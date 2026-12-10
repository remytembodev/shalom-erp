import { registerRootComponent } from 'expo';

import { installer } from './src/reunion/plateforme';

import App from './App';

// registerRootComponent calls AppRegistry.registerComponent('main', () => App);
// It also ensures that whether you load the app in Expo Go or in a native build,
// the environment is set up appropriately
// Réunions : WebRTC branché sur React Native avant le premier écran (sans effet dans le navigateur)
installer();
registerRootComponent(App);
