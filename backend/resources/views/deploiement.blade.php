{{-- Mise à jour de la base après l'envoi d'un paquet (hébergement mutualisé). DeploiementController::installer.
     La phrase secrète est tapée ici et envoyée en POST : elle n'apparaît ni dans l'adresse, ni dans l'historique. --}}
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Mise à jour — Ekenge Pilote</title>
<style>
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #F4F6F9; color: #0B1F3A; font: 16px/1.5 system-ui, sans-serif; padding: 16px; box-sizing: border-box; }
  main { background: #fff; border: 1px solid #E5E5E5; border-radius: 16px; padding: 28px; width: 100%; max-width: 460px; box-sizing: border-box; }
  h1 { font-size: 1.3rem; margin: 0 0 8px; }
  p { color: #475467; margin: 0 0 16px; }
  label { display: block; font-weight: 600; margin-bottom: 6px; }
  input { width: 100%; box-sizing: border-box; min-height: 46px; border: 1px solid #C3CAD4; border-radius: 10px; padding: 0 12px; font: inherit; }
  button { margin-top: 16px; width: 100%; min-height: 46px; border-radius: 10px; border: 1px solid #C96F00; background: #F28705; color: #0B1F3A; font: inherit; font-weight: 700; cursor: pointer; }
  .ok { background: #E3F4EA; color: #157347; border-radius: 10px; padding: 12px 14px; font-weight: 600; }
  .alerte { background: #FFF4E5; color: #8A4600; border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; }
  ul { padding-left: 18px; color: #475467; font-size: .9rem; }
</style>
</head>
<body>
<main>
@isset($resultat)
  <h1>Mise à jour terminée</h1>
  <p class="ok">La base est à jour.</p>
  <ul>
    @foreach (array_filter($resultat['migrations']) as $ligne)<li>{{ $ligne }}</li>@endforeach
    @if ($resultat['cle_creee'])<li>Clé de chiffrement créée.</li>@endif
    <li>PHP {{ $resultat['php'] }} · base {{ $resultat['base'] }}</li>
  </ul>
  <p><a href="/">Ouvrir l'application</a></p>
@else
  <h1>Mettre à jour la base</h1>
  @if ($ancienneAdresse)
    <p class="alerte">La phrase secrète ne se met plus dans l'adresse : elle resterait dans l'historique du navigateur. Tapez-la ci-dessous.</p>
  @else
    <p>Après l'envoi d'un nouveau paquet, tapez la phrase secrète (DEPLOY_TOKEN du fichier .env).</p>
  @endif
  <form method="post" action="/api/deploiement" autocomplete="off">
    <label for="jeton">Phrase secrète</label>
    <input id="jeton" name="jeton" type="password" required autofocus>
    <button>Lancer la mise à jour</button>
  </form>
@endisset
</main>
</body>
</html>
