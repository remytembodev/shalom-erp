// Configuration dynamique : reprend app.json et, pour l'APK de test seulement, autorise les serveurs en http://
// (ordinateur du réseau local avec « php artisan serve »). La version de production n'accepte que https://.
module.exports = ({ config }) => {
  const plugins = [...(config.plugins ?? [])];
  if (process.env.AUTORISER_HTTP === '1') {
    plugins.push(['expo-build-properties', { android: { usesCleartextTraffic: true } }]);
  }
  return { ...config, plugins };
};
