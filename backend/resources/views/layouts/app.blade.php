<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B1F3A">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="inactivite" content="{{ \App\Http\Middleware\DeconnexionInactivite::minutes() }}">
<title>@yield('titre', 'Tableau de bord') — {{ \App\Support\Erp::APPLICATION }}</title>
<meta name="application-name" content="{{ \App\Support\Erp::APPLICATION }}">
<meta name="apple-mobile-web-app-title" content="{{ \App\Support\Erp::APPLICATION }}">
<link rel="icon" type="image/svg+xml" href="/img/pilote.svg">
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="preload" href="/fonts/open-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/css/app.css?v=43">
<script @nonce>try { if (localStorage.getItem('menu-reduit') === '1') document.documentElement.classList.add('menu-reduit'); } catch (e) {}</script>
<script @nonce>try { if (!sessionStorage.getItem('lancement') && !matchMedia('(prefers-reduced-motion: reduce)').matches) { sessionStorage.setItem('lancement', '1'); document.documentElement.classList.add('avec-lancement'); } } catch (e) {}</script>
</head>
<body>
<x-lancement />
@php
  $u = auth()->user();
  $initiales = collect(preg_split('/\s+/', trim($u->name)))->filter()->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('');
  $aValider = $u->peut('valider') ? \App\Models\Demande::where('statut', 'En attente')->count() : 0;
  $notifications = \App\Support\Notifications::pour($u);
  // Le compteur ne montre que les nouveautés depuis la dernière ouverture de la cloche
  $nouvelles = array_flip(array_map([\App\Support\Notifications::class, 'cle'], \App\Support\Notifications::nouvelles($u, $notifications)));
  $nbNouvelles = count($nouvelles);

  // Menu regroupé : une entrée par module, les sous-écrans sont des onglets dans la page
  $sections = [];
  $sections[] = ['cle' => 'general', 'titre' => null, 'liens' => [
    ['/', 'tableau', 'Tableau de bord', request()->is('/')],
    ['/calendrier', 'calendrier', 'Calendrier', request()->is('calendrier')],
    ['/messagerie', 'message', 'Messagerie', request()->is('messagerie', 'messagerie/*'), \App\Support\Messagerie::nonLus($u), 'non lu(s)'],
    ['/reunions', 'micro', 'Réunions', request()->is('reunions', 'reunions/*'), \App\Models\Reunion::ouvertesPour($u), 'en cours'],
  ]];
  // Mes tâches : pour qui reçoit des tâches (le technicien n'a accès qu'à celles-là)
  $mesTachesOuvertes = \App\Models\Tache::where('responsable_id', $u->id)->where('statut', '!=', 'Terminé')->count();
  if ($u->role === 'technicien' || $mesTachesOuvertes || ! $u->peut('projets') && \App\Models\Tache::where('responsable_id', $u->id)->exists()) {
    $sections[0]['liens'][] = ['/mes-taches', 'liste', 'Mes tâches', request()->is('mes-taches') || (! $u->peut('projets') && request()->is('taches/*')), $mesTachesOuvertes, 'ouvertes'];
  }
  if ($u->peut('prospects')) {
    $sections[] = ['cle' => 'commercial', 'titre' => 'Commercial', 'liens' => [
      ['/prospects', 'personnes', 'Prospects et clients', request()->is('prospects', 'prospects/*') && ! request()->is('prospects/rapports')],
      ['/pipeline', 'pipeline', 'Pipeline', request()->is('pipeline', 'opportunites/*', 'devis/*')],
      ['/prospection', 'calendrier', 'Programme de prospection', request()->is('prospection')],
    ]];
  }
  if ($u->peut('rapports_commerciaux')) {
    if (! $u->peut('prospects')) $sections[] = ['cle' => 'commercial', 'titre' => 'Commercial', 'liens' => []];
    $sections[count($sections) - 1]['liens'][] = ['/prospects/rapports', 'graphique', 'Rapports commerciaux', request()->is('prospects/rapports')];
  }
  if ($u->peut('tresorerie') || $u->peut('demandes')) {
    $liens = [];
    if ($u->peut('tresorerie')) {
      $liens[] = ['/tresorerie', 'portefeuille', 'Trésorerie', request()->is('tresorerie', 'tresorerie/*')];
      $liens[] = ['/factures', 'facture', 'Factures', request()->is('factures', 'factures/*', 'recus/*')];
    }
    if ($u->peut('demandes')) {
      $liens[] = ['/demandes', 'billet', 'Dépenses', request()->is('demandes'), $aValider];
    }
    $sections[] = ['cle' => 'finances', 'titre' => 'Finances', 'liens' => $liens];
  }
  if ($u->peut('achats')) {
    $aRecevoir = \App\Models\BonCommande::whereIn('statut', \App\Models\BonCommande::A_RECEVOIR)->whereDate('livraison_prevue', '<', today())->count();
    $lienAchats = ['/achats', 'chariot', 'Achats et fournisseurs', request()->is('achats', 'achats/*'), $aRecevoir, 'livraison en retard'];
    if (($sections[count($sections) - 1]['cle'] ?? null) === 'finances') $sections[count($sections) - 1]['liens'][] = $lienAchats;
    else $sections[] = ['cle' => 'finances', 'titre' => 'Finances', 'liens' => [$lienAchats]];
  }
  $liens = [];
  if ($u->peut('projets')) {
    $liens[] = ['/projets', 'mallette', 'Projets', request()->is('projets', 'projets/*', 'taches/*') && ! request()->is('projets/charge')];
    if ($u->peut('charge')) $liens[] = ['/projets/charge', 'charge', 'Charge par personne', request()->is('projets/charge')];
  }
  // Maintenance : tout le module avec le droit, sinon les seules interventions confiées (technicien)
  $mesInterventions = \App\Models\Intervention::where('technicien_id', $u->id)->whereIn('statut', \App\Models\Intervention::OUVERTES)->count();
  if ($u->peut('maintenance') || $mesInterventions || \App\Models\Intervention::where('technicien_id', $u->id)->exists()) {
    $liens[] = ['/maintenance', 'outil', 'Maintenance', request()->is('maintenance', 'maintenance/*', 'interventions/*'), $mesInterventions, 'à faire'];
  }
  if ($u->peut('stock')) {
    $alerteStock = $u->peut('stock', 'w') ? \App\Models\Article::where('actif', true)->where('seuil', '>', 0)->whereColumn('quantite', '<=', 'seuil')->count() : 0;
    $liens[] = ['/stock', 'boite', 'Stock', request()->is('stock', 'stock/*'), $alerteStock, 'sous le seuil'];
  }
  if ($liens) $sections[] = ['cle' => 'operations', 'titre' => 'Opérations', 'liens' => $liens];
  if ($u->peut('courrier')) {
    $courriersAMoi = \App\Models\Courrier::where('affecte_a', $u->id)->whereIn('statut', ['À traiter', 'En cours'])->count();
    $sections[] = ['cle' => 'secretariat', 'titre' => 'Secrétariat', 'liens' => [
      ['/courriers', 'courriel', 'Courrier', request()->is('courriers', 'courriers/*'), $courriersAMoi, 'à traiter'],
    ]];
  }
  if ($u->peut('admin')) {
    $sections[] = ['cle' => 'administration', 'titre' => 'Administration', 'liens' => [
      ['/admin', 'reglages', 'Utilisateurs et paramètres', request()->is('admin')],
      ['/admin/droits', 'cadenas', "Droits d'accès", request()->is('admin/droits')],
      ['/admin/journal', 'journal', "Journal d'audit", request()->is('admin/journal')],
    ]];
  }
  // Pour la palette de commandes (Ctrl K)
  $destinations = collect($sections)->flatMap(fn ($s) => collect($s['liens'])->map(fn ($l) => ['url' => $l[0], 'libelle' => $l[2], 'groupe' => $s['titre'] ?? 'Général']))
    ->merge($u->peut('tresorerie') ? [
      ['url' => '/tresorerie/operations', 'libelle' => 'Journal des opérations', 'groupe' => 'Finances'],
      ['url' => '/tresorerie/echeancier', 'libelle' => 'Échéancier', 'groupe' => 'Finances'],
      ['url' => '/tresorerie/clotures', 'libelle' => 'Clôtures de caisse', 'groupe' => 'Finances'],
      ['url' => '/tresorerie/rapprochement', 'libelle' => 'Rapprochement bancaire', 'groupe' => 'Finances'],
      ['url' => '/tresorerie/previsionnel', 'libelle' => 'Prévisionnel', 'groupe' => 'Finances'],
      ['url' => '/tresorerie/prevu-realise', 'libelle' => 'Prévu / réalisé', 'groupe' => 'Finances'],
      ['url' => '/tresorerie/rapports', 'libelle' => 'Rapports financiers', 'groupe' => 'Finances'],
    ] : [])
    ->merge($u->peut('prospects', 'w') ? [['url' => '/prospects/nouveau', 'libelle' => 'Créer un prospect', 'groupe' => 'Actions']] : [])
    ->merge($u->peut('demandes') ? [['url' => '/demandes#nouvelle-demande', 'libelle' => 'Faire une demande de dépense', 'groupe' => 'Actions']] : [])
    ->merge($u->peut('courrier', 'w') ? [['url' => '/courriers#courrier-entrant', 'libelle' => 'Enregistrer un courrier reçu', 'groupe' => 'Actions'], ['url' => '/courriers#courrier-sortant', 'libelle' => 'Enregistrer un courrier envoyé', 'groupe' => 'Actions']] : [])
    ->merge($u->peut('stock', 'w') && $u->peut('couts_stock') ? [['url' => '/stock#entree-globale', 'libelle' => 'Entrée en stock', 'groupe' => 'Actions']] : [])
    ->merge($u->peut('stock', 'w') ? [['url' => '/stock#sortie-globale', 'libelle' => 'Sortie de stock', 'groupe' => 'Actions'], ['url' => '/stock/mouvements', 'libelle' => 'Mouvements de stock', 'groupe' => 'Opérations']] : [])
    ->push(['url' => '/securite', 'libelle' => 'Ma sécurité (double authentification)', 'groupe' => 'Compte'])
    ->values();
@endphp
<a class="aller-contenu" href="#contenu">Aller au contenu</a>
<div class="app">
<nav class="menu" id="menu" aria-label="Menu principal">
  <div class="menu-tete">
    <a href="/" class="logo marque-pilote" aria-label="{{ \App\Support\Erp::APPLICATION }}, accueil"><img src="/img/pilote.svg" alt="" width="44" height="44"><span class="mot" aria-hidden="true"><b>EKENGE</b><i>PILOTE</i></span></a>
    <button type="button" class="btn-replier" data-replier-menu aria-label="Réduire le menu" title="Réduire le menu" aria-controls="menu"><x-icone nom="replier" taille="18" /></button>
  </div>

  @foreach ($sections as $s)
  @php $actif = collect($s['liens'])->contains(fn ($l) => $l[3]); @endphp
  <div class="groupe" data-section="{{ $s['cle'] }}" @if ($actif) data-actif @endif>
    @if ($s['titre'])
      <button type="button" class="titre" aria-expanded="true" aria-controls="sec-{{ $s['cle'] }}">{{ $s['titre'] }}<x-icone nom="chevron" taille="14" trait="2" /></button>
    @endif
    <div class="liens" id="sec-{{ $s['cle'] }}">
      @foreach ($s['liens'] as $l)
        <a href="{{ $l[0] }}" class="lien {{ $l[3] ? 'actif' : '' }}" @if ($l[3]) aria-current="page" @endif title="{{ $l[2] }}"><x-icone :nom="$l[1]" /><span class="texte">{{ $l[2] }}</span>@if (! empty($l[4]))<span class="pastille" aria-label="{{ $l[4] }} {{ $l[5] ?? 'à valider' }}">{{ $l[4] }}</span>@endif</a>
      @endforeach
    </div>
  </div>
  @endforeach
</nav>

<div class="voile-menu" data-fermer-menu aria-hidden="true"></div>
<div class="contenu">
  <header class="haut-page">
    <button type="button" class="btn-icone btn-menu" data-ouvrir-menu aria-controls="menu" aria-expanded="false" aria-label="Ouvrir le menu"><x-icone nom="menu" /></button>
    <form class="rech" method="get" action="/recherche" role="search" data-palette-ouvrir>
      <x-icone nom="recherche" taille="18" />
      <label for="recherche-globale" class="visuellement-cache">Rechercher dans {{ \App\Support\Erp::APPLICATION }}</label>
      <input id="recherche-globale" name="q" type="search" placeholder="Rechercher…" aria-label="Rechercher ou aller à une page" value="{{ request()->is('recherche') ? request('q') : '' }}" autocomplete="off">
      <kbd aria-hidden="true">Ctrl K</kbd>
    </form>
    <div class="droite">
      <details class="deroulant notifications" @if ($nbNouvelles) data-marquer-vues="/notifications/vues" @endif>
        <summary class="btn-icone" aria-label="Notifications{{ $nbNouvelles ? ', '.$nbNouvelles.' nouvelle(s)' : '' }}">
          <x-icone nom="cloche" />@if ($nbNouvelles)<span class="compteur">{{ min($nbNouvelles, 9) }}{{ $nbNouvelles > 9 ? '+' : '' }}</span>@endif
        </summary>
        <div class="deroulant-panneau" role="region" aria-label="Notifications">
          <div class="deroulant-tete"><b>Notifications</b>
            @if (collect($notifications)->contains('groupe', 'Pour vous'))
              <form method="post" action="/avis/tout-lu">@csrf<button class="lien-discret">Tout marquer comme lu</button></form>
            @endif
          </div>
          @forelse (collect($notifications)->groupBy('groupe') as $groupe => $items)
            <div class="notif-groupe">{{ $groupe }}</div>
            @foreach ($items as $n)
              <a class="notif{{ isset($nouvelles[\App\Support\Notifications::cle($n)]) ? ' nouvelle' : '' }}" href="{{ $n['url'] }}">
                <span class="notif-icone {{ $n['ton'] }}"><x-icone :nom="$n['icone']" taille="17" /></span>
                <span class="notif-texte"><span>{{ $n['titre'] }}</span><small>{{ $n['sous'] }}</small></span>
              </a>
            @endforeach
          @empty
            <x-vide icone="cloche" titre="Rien en attente" texte="Ce qui vous est confié, les validations, relances et retards apparaîtront ici." />
          @endforelse
        </div>
      </details>
      <span class="separateur" aria-hidden="true"></span>
      <details class="deroulant compte">
        <summary class="moi" aria-label="Menu du compte : {{ $u->name }}">
          <span class="avatar" aria-hidden="true">{{ $initiales }}</span>
          <span class="qui"><b>{{ $u->name }}</b><span>{{ $u->libelleRole() }}</span></span>
          <x-icone nom="chevron" taille="16" trait="2" />
        </summary>
        <div class="deroulant-panneau etroit">
          <a class="deroulant-lien" href="/securite"><x-icone nom="bouclier" taille="18" />Ma sécurité</a>
          <form method="post" action="/deconnexion" id="form-deconnexion">@csrf<input type="hidden" name="inactif" value="0"><button type="submit" class="deroulant-lien"><x-icone nom="sortie" taille="18" />Se déconnecter</button></form>
        </div>
      </details>
    </div>
  </header>
  <main id="contenu" tabindex="-1">
    @hasSection('fil')
      <nav class="fil" aria-label="Fil d'Ariane">@yield('fil')</nav>
    @endif
    @if (session('alerte'))<div class="message alerte" role="status"><x-icone nom="alerte" taille="18" /><span>{{ session('alerte') }}</span></div>@endif
    @if ($errors->any() && ! old('_panneau'))
      <div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    @yield('contenu')
  </main>
</div>
</div>

{{-- Confirmation à l'écran (remplace la fenêtre du navigateur) --}}
<dialog class="dialogue" id="confirmation" aria-labelledby="confirmation-titre">
  <form method="dialog">
    <h2 id="confirmation-titre">Confirmer</h2>
    <p data-texte></p>
    <div class="actions fin"><button class="btn clair" value="annuler">Annuler</button><button class="btn" value="ok" data-valider>Confirmer</button></div>
  </form>
</dialog>

{{-- Palette de commandes --}}
<dialog class="palette" id="palette" aria-label="Rechercher ou aller à">
  <form method="get" action="/recherche" role="search">
    <div class="palette-champ"><x-icone nom="recherche" taille="20" /><input name="q" type="search" placeholder="Tapez une page, un client, une facture…" autocomplete="off" aria-label="Rechercher ou aller à" aria-controls="palette-liste" aria-autocomplete="list"><kbd>Échap</kbd></div>
    <ul id="palette-liste" role="listbox" aria-label="Résultats"></ul>
    <p class="palette-pied"><kbd>↑</kbd><kbd>↓</kbd> pour choisir · <kbd>Entrée</kbd> pour ouvrir · sinon recherche dans toutes les données</p>
  </form>
  <script type="application/json" id="palette-destinations">@json($destinations)</script>
</dialog>

{{-- Messages de confirmation --}}
<div class="toasts" aria-live="polite">
  @if (session('ok'))
    <div class="toast" role="status"><span class="toast-icone"><x-icone nom="coche" taille="14" trait="3" /></span><span>{{ session('ok') }}</span><button type="button" class="toast-fermer" aria-label="Fermer le message"><x-icone nom="croix" taille="16" /></button></div>
  @endif
</div>
<script src="/js/app.js?v=33"></script>
</body>
</html>
