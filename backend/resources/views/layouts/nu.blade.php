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
<link rel="stylesheet" href="/css/app.css?v=13">
</head>
<body>
<div class="ecran-partage">
  <section class="marque" aria-label="{{ \App\Support\Erp::param('entreprise') }}">
    <div class="marque-pilote grand"><img src="/img/pilote.svg" alt="" width="72" height="72"><span class="mot"><b>EKENGE</b><i>PILOTE</i></span></div>
    <div class="accroche">
      <p class="surtitre">{{ \App\Support\Erp::APPLICATION }} · gestion intégrée</p>
      <h2>Protéger aujourd'hui,<br><span>sécuriser demain.</span></h2>
      <p>Prospects, trésorerie, projets, courrier et stock réunis dans un seul outil, au bureau comme sur le terrain.</p>
    </div>
    <ul>
      <li><x-icone nom="bouclier" taille="18" style="color:#F28705" />Double authentification</li>
      <li><x-icone nom="cadenas" taille="18" style="color:#F28705" />Connexion chiffrée</li>
      <li><x-icone nom="journal" taille="18" style="color:#F28705" />Journal de chaque action</li>
    </ul>
    <p class="par-entreprise">Une application de <img src="/img/logo.png" alt="{{ \App\Support\Erp::param('entreprise') }}" width="120" height="55"></p>
    <img class="filigrane" src="/img/pilote.svg" alt="" aria-hidden="true">
  </section>
  <section class="formulaire">
    <div>
      @yield('contenu')
      <p class="pied">{{ \App\Support\Erp::APPLICATION }}, l'application de {{ \App\Support\Erp::param('entreprise') }} · Matadi, RDC</p>
    </div>
  </section>
</div>
<script src="/js/app.js?v=1"></script>
</body>
</html>
