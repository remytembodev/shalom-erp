{{-- Gabarit commun des pages d'erreur, aux couleurs de la charte, sans dépendance au reste de l'interface. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B1F3A">
<title>@yield('titre') — {{ \App\Support\Erp::APPLICATION }}</title>
<link rel="icon" type="image/svg+xml" href="/img/pilote.svg">
<style>
  body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #F4F6F9; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #0B1F3A; padding: 24px; box-sizing: border-box; }
  main { text-align: center; max-width: 440px; }
  img { width: 64px; height: 64px; }
  h1 { font-size: 1.5rem; margin: 18px 0 8px; }
  p { color: #475467; margin: 0 0 22px; line-height: 1.5; }
  a { display: inline-block; padding: 12px 20px; border-radius: 10px; background: #F28705; color: #0B1F3A; text-decoration: none; font-weight: 700; }
  a:focus-visible { outline: 2px solid #F28705; outline-offset: 2px; }
</style>
</head>
<body>
<main>
  <img src="/img/pilote.svg" alt="">
  <h1>@yield('titre')</h1>
  <p>@yield('message')</p>
  <a href="/">Retour à l'accueil</a>
</main>
</body>
</html>
