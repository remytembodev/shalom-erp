// Vérification du code de l'application mobile : npm run lint
const { defineConfig } = require('eslint/config');
const expoConfig = require('eslint-config-expo/flat');

module.exports = defineConfig([
  expoConfig,
  { ignores: ['dist/*', 'node_modules/*', '.expo/*'] },
  {
    rules: {
      // Règle pensée pour le HTML : les apostrophes du français sont normales dans les textes React Native
      'react/no-unescaped-entities': 'off',
      // Règles du React Compiler, que l'application n'utilise pas : elles signalent à tort le modèle standard
      // des animations React Native (useRef(new Animated.Value(0)).current). À réactiver si le compilateur est activé.
      'react-hooks/refs': 'off',
      'react-hooks/purity': 'off',
      'react-hooks/set-state-in-effect': 'off',
      'react-hooks/use-memo': 'off',
    },
  },
]);
