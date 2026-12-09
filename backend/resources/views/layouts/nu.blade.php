{{-- Gabarit des pages sans menu (connexion, installation, code 2FA) : panneau de marque à gauche, formulaire à droite. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B1F3A">
<title>@yield('titre') — {{ \App\Support\Erp::APPLICATION }}</title>
<meta name="application-name" content="{{ \App\Support\Erp::APPLICATION }}">
<link rel="icon" type="image/svg+xml" href="/img/pilote.svg">
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="stylesheet" href="/css/app.css?v=32">
<script @nonce>try { if (!sessionStorage.getItem('lancement') && !matchMedia('(prefers-reduced-motion: reduce)').matches) { sessionStorage.setItem('lancement', '1'); document.documentElement.classList.add('avec-lancement'); } } catch (e) {}</script>
</head>
<body>
<x-lancement />
<div class="ecran-partage">
  <section class="marque" aria-label="{{ \App\Support\Erp::param('entreprise') }}">
    <div class="marque-pilote grand"><img src="/img/pilote.svg" alt="" width="72" height="72"><span class="mot"><b>EKENGE</b><i>PILOTE</i></span></div>
    <div class="accroche">
      @hasSection('accroche')
      @yield('accroche')
      @else
      <p class="surtitre">Gestion intégrée</p>
      <h2>Protéger aujourd'hui,<br><span>sécuriser demain.</span></h2>
      @endif
    </div>
    <p class="par-entreprise">Une application de <img src="/img/logo.png?v=2" alt="{{ \App\Support\Erp::param('entreprise') }}" width="120" height="55"></p>
    <img class="filigrane" src="/img/pilote.svg" alt="" aria-hidden="true">
  </section>
  <section class="formulaire">
    <div>
      @yield('contenu')
      <p class="pied">© {{ date('Y') }} {{ \App\Support\Erp::param('entreprise') }} · <a href="/confidentialite">Politique de confidentialité</a></p>
    </div>
  </section>
</div>
<script src="/js/app.js?v=28"></script>
</body>
</html>
