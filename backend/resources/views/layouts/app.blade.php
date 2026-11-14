<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B1F3A">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('titre', 'Tableau de bord') — {{ \App\Support\Erp::param('entreprise') }}</title>
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="preload" href="/fonts/open-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/css/app.css?v=5">
</head>
<body>
@php
  $u = auth()->user();
  $ici = fn (...$motifs) => request()->is(...$motifs) ? 'actif' : '';
  $initiales = collect(preg_split('/\s+/', trim($u->name)))->filter()->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('');
  $aValider = $u->peut('valider') ? \App\Models\Demande::where('statut', 'En attente')->count() : 0;
@endphp
<div class="app">
<nav class="menu" aria-label="Menu principal">
  <a href="/" class="logo"><img src="/img/logo.png" alt="{{ \App\Support\Erp::param('entreprise') }}" width="168" height="77"></a>

  <div class="groupe">
    <a href="/" class="lien {{ $ici('/') }}" @if (request()->is('/')) aria-current="page" @endif><x-icone nom="tableau" />Tableau de bord</a>
    <a href="/calendrier" class="lien {{ $ici('calendrier') }}"><x-icone nom="calendrier" />Calendrier</a>
  </div>

  @if ($u->peut('prospects'))
  <div class="groupe">
    <span class="titre">Commercial</span>
    <a href="/prospects" class="lien {{ request()->is('prospects', 'prospects/*') && ! request()->is('prospects/rapports') ? 'actif' : '' }}"><x-icone nom="personnes" />Prospects et clients</a>
    <a href="/pipeline" class="lien {{ $ici('pipeline', 'opportunites/*', 'devis/*') }}"><x-icone nom="pipeline" />Pipeline</a>
    <a href="/prospects/rapports" class="lien {{ $ici('prospects/rapports') }}"><x-icone nom="graphique" />Rapports commerciaux</a>
  </div>
  @endif

  @if ($u->peut('tresorerie') || $u->peut('demandes'))
  <div class="groupe">
    <span class="titre">Finances</span>
    @if ($u->peut('tresorerie'))
      <a href="/tresorerie" class="lien {{ $ici('tresorerie') }}"><x-icone nom="portefeuille" />Trésorerie</a>
      <a href="/tresorerie/operations" class="lien {{ $ici('tresorerie/operations') }}"><x-icone nom="liste" />Journal des opérations</a>
      <a href="/factures" class="lien {{ $ici('factures', 'factures/*', 'recus/*') }}"><x-icone nom="facture" />Factures</a>
      <a href="/tresorerie/echeancier" class="lien {{ $ici('tresorerie/echeancier') }}"><x-icone nom="horloge" />Échéancier</a>
    @endif
    @if ($u->peut('demandes'))
      <a href="/demandes" class="lien {{ $ici('demandes') }}"><x-icone nom="billet" />Dépenses @if ($aValider)<span class="pastille" aria-label="{{ $aValider }} à valider">{{ $aValider }}</span>@endif</a>
    @endif
    @if ($u->peut('tresorerie'))
      <a href="/tresorerie/clotures" class="lien {{ $ici('tresorerie/clotures') }}"><x-icone nom="coche" />Clôtures de caisse</a>
      <a href="/tresorerie/rapprochement" class="lien {{ $ici('tresorerie/rapprochement') }}"><x-icone nom="banque" />Rapprochement</a>
      <a href="/tresorerie/previsionnel" class="lien {{ $ici('tresorerie/previsionnel') }}"><x-icone nom="prevision" />Prévisionnel</a>
      <a href="/tresorerie/prevu-realise" class="lien {{ $ici('tresorerie/prevu-realise') }}"><x-icone nom="balance" />Prévu / réalisé</a>
      <a href="/tresorerie/rapports" class="lien {{ $ici('tresorerie/rapports') }}"><x-icone nom="graphique" />Rapports financiers</a>
    @endif
  </div>
  @endif

  @if ($u->peut('projets'))
  <div class="groupe">
    <span class="titre">Opérations</span>
    <a href="/projets" class="lien {{ request()->is('projets', 'projets/*', 'taches/*') && ! request()->is('projets/charge') ? 'actif' : '' }}"><x-icone nom="mallette" />Projets</a>
    @if ($u->role !== 'commercial')<a href="/projets/charge" class="lien {{ $ici('projets/charge') }}"><x-icone nom="charge" />Charge par personne</a>@endif
  </div>
  @endif

  @if ($u->peut('admin'))
  <div class="groupe">
    <span class="titre">Administration</span>
    <a href="/admin" class="lien {{ $ici('admin') }}"><x-icone nom="reglages" />Utilisateurs et paramètres</a>
    <a href="/admin/journal" class="lien {{ $ici('admin/journal') }}"><x-icone nom="journal" />Journal d'audit</a>
  </div>
  @endif

  <div class="moi">
    <span class="avatar" aria-hidden="true">{{ $initiales }}</span>
    <span class="qui"><b>{{ $u->name }}</b><span>{{ $u->libelleRole() }}</span></span>
    <a href="/securite" title="Ma sécurité" aria-label="Ma sécurité"><x-icone nom="bouclier" taille="18" /></a>
    <form method="post" action="/deconnexion">@csrf<button type="submit" title="Se déconnecter" aria-label="Se déconnecter"><x-icone nom="sortie" taille="18" /></button></form>
  </div>
</nav>

<div class="contenu">
  <header class="haut-page">
    <form class="rech" method="get" action="/recherche" role="search">
      <x-icone nom="recherche" taille="18" />
      <label for="recherche-globale" class="visuellement-cache">Rechercher dans l'ERP</label>
      <input id="recherche-globale" name="q" type="search" placeholder="Rechercher un client, une facture, une tâche…" value="{{ request()->is('recherche') ? request('q') : '' }}">
    </form>
    <div class="droite">
      @if ($aValider)
        <a class="btn clair petit" href="/demandes"><x-icone nom="horloge" taille="16" />{{ $aValider }} à valider</a>
      @endif
      <a class="btn clair petit" href="/securite" title="Ma sécurité"><x-icone nom="bouclier" taille="16" />{{ $u->libelleRole() }}</a>
    </div>
  </header>
  <main>
    @if (session('ok'))<div class="message ok" role="status"><x-icone nom="coche" taille="18" /><span>{{ session('ok') }}</span></div>@endif
    @if (session('alerte'))<div class="message alerte" role="status"><x-icone nom="alerte" taille="18" /><span>{{ session('alerte') }}</span></div>@endif
    @if ($errors->any())
      <div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    @yield('contenu')
  </main>
</div>
</div>
<script src="/js/app.js?v=2"></script>
</body>
</html>
