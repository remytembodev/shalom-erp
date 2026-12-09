{{-- Gabarit de l'espace client : pensé d'abord pour le téléphone (en-tête simple, contenu centré, aucune donnée interne). --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B1F3A">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex">
<title>@yield('titre') — Espace client {{ \App\Support\Erp::param('entreprise') }}</title>
<link rel="icon" type="image/svg+xml" href="/img/pilote.svg">
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="stylesheet" href="/css/app.css?v=32">
<link rel="stylesheet" href="/css/client.css?v=1">
</head>
<body class="espace-client">
<header class="ec-haut">
  <div class="ec-barre">
    <a class="ec-logo" href="/espace-client?tous=1" aria-label="Mes projets"><img src="/img/logo.png?v=2" alt="{{ \App\Support\Erp::param('entreprise') }}" width="110" height="50"></a>
    <span class="ec-titre">Espace client</span>
    <nav class="ec-actions" aria-label="Mon compte">
      <a href="/espace-client/compte" class="ec-moi" title="Mon compte"><span class="avatar">{{ mb_strtoupper(mb_substr(auth('client')->user()->name, 0, 1)) }}</span><span class="ec-nom">{{ auth('client')->user()->name }}</span></a>
      <form method="post" action="/espace-client/deconnexion">@csrf<button type="submit" class="ec-sortie" title="Se déconnecter" aria-label="Se déconnecter"><x-icone nom="sortie" taille="20" /></button></form>
    </nav>
  </div>
</header>
<main class="ec-page">
  @if (session('ok'))<div class="message ok" role="status"><x-icone nom="coche" taille="18" /><span>{{ session('ok') }}</span></div>@endif
  @if ($errors->any())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $errors->first() }}</span></div>@endif
  @yield('contenu')
</main>
<footer class="ec-pied">© {{ date('Y') }} {{ \App\Support\Erp::param('entreprise') }} · <a href="/confidentialite">Confidentialité</a></footer>
<script src="/js/app.js?v=28"></script>
</body>
</html>
