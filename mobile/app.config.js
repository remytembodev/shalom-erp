// Configuration dynamique : reprend app.json, ajoute le fichier Firebase des notifications push s'il est présent et, pour l'APK de test seulement, autorise les serveurs en http://
// (ordinateur du réseau local avec « php artisan serve »). La version de production n'accepte que https://.
const fs = require('fs');
const path = require('path');

module.exports = ({ config }) => {
  const plugins = [...(config.plugins ?? [])];
  // Notifications push Android : fichier Firebase (google-services.json) pris en compte dès qu'il est placé dans mobile/
  const firebase = path.join(process.cwd(), 'google-services.json');
  if (fs.existsSync(firebase)) {
    config.android = { ...config.android, googleServicesFile: './google-services.json' };
  }
  if (process.env.AUTORISER_HTTP === '1') {
    plugins.push(['expo-build-properties', { android: { usesCleartextTraffic: true } }]);
  }
  return { ...config, plugins };
};
