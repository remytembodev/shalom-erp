{{--
  Gabarit commun des pages d'erreur, à la charte d'Ekenge Pilote (bouclier, bleu nuit, orange).
  Autonome : ni base de données ni menu, pour s'afficher même quand l'application est en panne.
  Sections : code, titre, message, conseils (liste <li>), actions (boutons) ; @section('rafraichir', secondes) facultatif.
  Règle : textes neutres, aucune information sur les fonctionnalités, les modules, les limites ou le fonctionnement interne.
--}}
@php
  $code = trim($__env->yieldContent('code')) ?: (isset($exception) && method_exists($exception, 'getStatusCode') ? (string) $exception->getStatusCode() : '500');
  // Adresse de retour et état de connexion : protégés, la session peut être indisponible pendant une panne
  try { $precedente = url()->previous(); } catch (\Throwable) { $precedente = null; }
  // Pas de « Page précédente » si elle se confond avec la page actuelle ou l'accueil
  if (in_array(rtrim((string) $precedente, '/'), [rtrim(url()->current(), '/'), rtrim(url('/'), '/')], true)) { $precedente = null; }
  // Erreur du serveur : une référence à donner à l'administrateur, retrouvable dans le journal
  $reference = null;
  if ((int) $code >= 500 && (int) $code !== 503) {
    $reference = now()->format('Ymd-His').'-'.strtoupper(\Illuminate\Support\Str::random(4));
    try { logger()->error("Page d'erreur {$code} affichée", ['reference' => $reference, 'adresse' => request()->path()]); } catch (\Throwable) {}
  }
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B1F3A">
<meta name="robots" content="noindex">
@hasSection('rafraichir')<meta http-equiv="refresh" content="@yield('rafraichir')">@endif
<title>@yield('titre') — {{ \App\Support\Erp::APPLICATION }}</title>
<link rel="icon" type="image/svg+xml" href="/img/pilote.svg">
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="preload" href="/fonts/montserrat-latin-800-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/css/erreurs.css?v=3">
</head>
<body>
<aside class="marque">
  <a class="logo" href="/" aria-label="{{ \App\Support\Erp::APPLICATION }} : accueil">
    {{-- Bouclier Pilote, chevrons animés --}}
    <svg width="56" height="56" viewBox="0 0 100 100" aria-hidden="true"><path d="M50 5 L86 16.5 V45 C86 69 71.5 85.5 50 95 C28.5 85.5 14 69 14 45 V16.5 Z" fill="#0B1F3A" stroke="#F28705" stroke-width="5" stroke-linejoin="round"/><g class="chevrons" fill="none" stroke-width="7.5" stroke-linecap="round" stroke-linejoin="round"><path d="M31 44 L50 29 L69 44" stroke="#F28705"/><path d="M31 57 L50 42 L69 57" stroke="#FFFFFF" stroke-opacity=".7"/><path d="M31 70 L50 55 L69 70" stroke="#FFFFFF" stroke-opacity=".35"/></g></svg>
    <span class="mot"><b>EKENGE</b><i>PILOTE</i></span>
  </a>
  <p class="code" aria-hidden="true">{{ substr($code, 0, 1) }}<span>{{ substr($code, 1, 1) }}</span>{{ substr($code, 2) }}</p>
  <p class="devise"><b>Protéger aujourd'hui, sécuriser demain.</b></p>
  <img class="filigrane" src="/img/pilote.svg" alt="">
</aside>
<main class="contenu">
  <div>
    <p class="surtitre">Erreur {{ $code }}</p>
    <h1>@yield('titre')</h1>
    <p class="message">@yield('message')</p>
    @hasSection('conseils')
    <section class="conseils" aria-labelledby="conseils-titre">
      <h2 id="conseils-titre">Que faire ?</h2>
      <ul>@yield('conseils')</ul>
    </section>
    @endif
    <div class="actions">
      @hasSection('actions')
        @yield('actions')
      @else
        <a class="btn or" href="/">Retour à l'accueil</a>
        @if ($precedente)<a class="btn clair" href="{{ $precedente }}">Page précédente</a>@endif
      @endif
    </div>
    @if ($reference)<p class="reference">Référence : <code>{{ $reference }}</code></p>@endif
    <p class="pied">© {{ date('Y') }} {{ \App\Support\Erp::APPLICATION }} · <a href="/confidentialite">Politique de confidentialité</a></p>
  </div>
</main>
</body>
</html>
