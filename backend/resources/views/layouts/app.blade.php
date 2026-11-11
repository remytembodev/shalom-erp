<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('titre', 'Tableau de bord') — {{ \App\Support\Erp::param('entreprise') }}</title>
<link rel="stylesheet" href="/css/app.css?v=3">
</head>
<body>
@php
  $u = auth()->user();
  $ici = fn ($p) => request()->is($p) ? 'actif' : '';
@endphp
<div class="app">
<nav class="menu">
  <div class="logo">{{ \App\Support\Erp::param('entreprise') }}<small>Gestion intégrée</small></div>
  <form class="rech" method="get" action="/recherche" role="search"><input name="q" placeholder="Rechercher…" aria-label="Rechercher dans l'ERP" value="{{ request()->is('recherche') ? request('q') : '' }}"></form>
  <a href="/" class="{{ $ici('/') }}">Tableau de bord</a>
  <a href="/calendrier" class="{{ $ici('calendrier') }}">Calendrier</a>
  @if ($u->peut('prospects'))
    <div class="titre">Prospects</div>
    <a href="/prospects" class="{{ request()->is('prospects') || request()->is('prospects/*') && ! request()->is('prospects/rapports') ? 'actif' : '' }}">Prospects et clients</a>
    <a href="/pipeline" class="{{ $ici('pipeline') }} {{ $ici('opportunites/*') }} {{ $ici('devis/*') }}">Pipeline commercial</a>
    <a href="/prospects/rapports" class="{{ $ici('prospects/rapports') }}">Rapports commerciaux</a>
  @endif
  @if ($u->peut('tresorerie') || $u->peut('demandes'))
    <div class="titre">Trésorerie</div>
  @endif
  @if ($u->peut('tresorerie'))
    <a href="/tresorerie" class="{{ $ici('tresorerie') }}">Comptes et soldes</a>
    <a href="/tresorerie/operations" class="{{ $ici('tresorerie/operations') }}">Journal des opérations</a>
    <a href="/factures" class="{{ $ici('factures') }} {{ $ici('factures/*') }}">Factures</a>
    <a href="/tresorerie/echeancier" class="{{ $ici('tresorerie/echeancier') }}">Échéancier</a>
  @endif
  @if ($u->peut('demandes'))
    <a href="/demandes" class="{{ $ici('demandes') }}">Demandes de dépense</a>
  @endif
  @if ($u->peut('tresorerie'))
    <a href="/tresorerie/clotures" class="{{ $ici('tresorerie/clotures') }}">Clôtures de caisse</a>
    <a href="/tresorerie/previsionnel" class="{{ $ici('tresorerie/previsionnel') }}">Prévisionnel</a>
    <a href="/tresorerie/rapprochement" class="{{ $ici('tresorerie/rapprochement') }}">Rapprochement bancaire</a>
    <a href="/tresorerie/prevu-realise" class="{{ $ici('tresorerie/prevu-realise') }}">Prévu / réalisé</a>
    <a href="/tresorerie/rapports" class="{{ $ici('tresorerie/rapports') }}">Rapports financiers</a>
  @endif
  @if ($u->peut('projets'))
    <div class="titre">Projets</div>
    <a href="/projets" class="{{ request()->is('projets', 'projets/*', 'taches/*') && ! request()->is('projets/charge') ? 'actif' : '' }}">Projets</a>
    @if ($u->role !== 'commercial')<a href="/projets/charge" class="{{ $ici('projets/charge') }}">Charge par personne</a>@endif
  @endif
  @if ($u->peut('admin'))
    <div class="titre">Administration</div>
    <a href="/admin" class="{{ $ici('admin') }}">Utilisateurs et paramètres</a>
    <a href="/admin/journal" class="{{ $ici('admin/journal') }}">Journal d'audit</a>
  @endif
  <div class="moi">
    {{ $u->name }}<br><span style="color:#a9c9c1">{{ $u->libelleRole() }}</span><br>
    <a href="/securite" class="{{ $ici('securite') }}" style="padding:4px 0">Ma sécurité</a>
    <form method="post" action="/deconnexion">@csrf<button>Se déconnecter</button></form>
  </div>
</nav>
<main>
  @if (session('ok'))<div class="message ok">{{ session('ok') }}</div>@endif
  @if (session('alerte'))<div class="message alerte">{{ session('alerte') }}</div>@endif
  @if ($errors->any())
    <div class="message danger"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
  @endif
  @yield('contenu')
</main>
</div>
<script src="/js/app.js?v=1"></script>
</body>
</html>
