{{--
  Salle de réunion (audio + partage d'écran), en plein écran. ReunionController::salle.
  Toute la logique temps réel est dans public/js/reunion.js (bibliothèque LiveKit hébergée sur le site).
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0B1F3A">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $reunion->titre }} — Réunion — {{ \App\Support\Erp::APPLICATION }}</title>
<link rel="icon" type="image/svg+xml" href="/img/pilote.svg">
<link rel="stylesheet" href="/css/app.css?v=43">
</head>
<body class="salle-page">
<script type="application/json" id="donnees-reunion">@json($donnees + ['moi' => ['id' => auth()->id(), 'nom' => auth()->user()->name, 'identite' => \App\Support\Visio::identite(auth()->user())]])</script>

<div class="salle" data-salle>
  <header class="salle-tete">
    <a class="salle-retour" href="/reunions/{{ $reunion->id }}" aria-label="Retour à la fiche de la réunion"><x-icone nom="retour" taille="20" /></a>
    <div class="salle-titre">
      <h1>{{ $reunion->titre }}</h1>
      <p><span data-etat-connexion>Pas encore connecté</span> · <span data-chrono>00:00</span></p>
    </div>
    <button type="button" class="salle-bouton-tete" data-basculer-participants aria-expanded="false" aria-controls="salle-participants">
      <x-icone nom="personnes" taille="18" /> <span data-nb-participants>1</span>
    </button>
  </header>

  {{-- Avant d'entrer : choix et essai du micro --}}
  <section class="salle-accueil" data-accueil aria-labelledby="titre-accueil">
    <div class="salle-accueil-carte">
      <p class="surtitre">Réunion audio · partage d'écran</p>
      <h2 id="titre-accueil">Prêt à rejoindre ?</h2>
      <p class="salle-note">{{ $reunion->horaire() }} · organisée par {{ $reunion->organisateur->name }}</p>
      <label class="salle-champ">Micro
        <select data-choix-micro><option value="">Micro par défaut</option></select>
      </label>
      <div class="salle-vumetre" aria-hidden="true"><span data-vumetre></span></div>
      <p class="salle-note" data-aide-micro>Parlez : la barre bouge si le micro vous entend.</p>
      <label class="salle-case"><input type="checkbox" data-entrer-muet> Entrer avec le micro coupé</label>
      <p class="salle-erreur" data-erreur-accueil role="alert" hidden></p>
      <button type="button" class="btn salle-rejoindre" data-rejoindre><x-icone nom="micro" taille="18" /> Rejoindre la réunion</button>
    </div>
  </section>

  {{-- Pendant la réunion --}}
  <main class="salle-scene" data-scene hidden>
    <div class="salle-bandeau" data-bandeau role="status" hidden></div>
    <section class="salle-presentation" data-presentation hidden aria-label="Écran partagé">
      <div class="salle-presentation-tete">
        <span data-presentateur></span>
        <div class="salle-presentation-choix" data-choix-ecrans></div>
        <button type="button" class="salle-bouton-tete" data-plein-ecran aria-label="Afficher l'écran partagé en plein écran"><x-icone nom="deplier" taille="18" /> Plein écran</button>
      </div>
      <div class="salle-video" data-video></div>
    </section>
    <section class="salle-mosaique" data-mosaique aria-label="Participants"></section>
  </main>

  <aside class="salle-participants" id="salle-participants" data-panneau-participants hidden aria-label="Participants">
    <div class="salle-participants-tete"><h2>Participants</h2><button type="button" class="salle-bouton-tete" data-basculer-participants aria-label="Fermer la liste"><x-icone nom="croix" taille="18" /></button></div>
    <ul data-liste-presents></ul>
    <h3 data-titre-absents hidden>Pas encore arrivés</h3>
    <ul data-liste-absents></ul>
  </aside>

  <footer class="salle-commandes" data-commandes hidden>
    <button type="button" class="salle-commande" data-micro aria-pressed="true"><x-icone nom="micro" taille="22" class="si-actif" /><x-icone nom="micro-coupe" taille="22" class="si-inactif" /><span>Micro</span></button>
    <button type="button" class="salle-commande" data-partager aria-pressed="false"><x-icone nom="ecran-partage" taille="22" /><span>Présenter</span></button>
    <button type="button" class="salle-commande" data-main aria-pressed="false"><x-icone nom="main" taille="22" /><span>Main levée</span></button>
    <button type="button" class="salle-commande quitter" data-quitter><x-icone nom="raccrocher" taille="22" /><span>Quitter</span></button>
    @if ($donnees['gere'])
      <button type="button" class="salle-commande terminer" data-terminer><x-icone nom="croix" taille="22" /><span>Terminer pour tous</span></button>
    @endif
  </footer>

  {{-- Fin : quitté, réunion terminée, retiré, connexion impossible --}}
  <section class="salle-fin" data-fin hidden aria-live="polite">
    <div class="salle-accueil-carte">
      <h2 data-fin-titre>Vous avez quitté la réunion</h2>
      <p class="salle-note" data-fin-texte></p>
      <div class="salle-fin-actions">
        <button type="button" class="btn clair" data-revenir>Rejoindre à nouveau</button>
        <a class="btn" href="/reunions">Retour aux réunions</a>
      </div>
    </div>
  </section>

  <div class="salle-toasts" data-toasts aria-live="polite"></div>
  <div data-sons hidden></div>
</div>

<dialog class="dialogue" id="confirmation-salle" aria-labelledby="confirmation-salle-titre">
  <form method="dialog">
    <h2 id="confirmation-salle-titre">Terminer la réunion pour tous ?</h2>
    <p>La salle sera fermée et tous les participants seront déconnectés.</p>
    <div class="actions"><button class="btn clair" value="non">Annuler</button><button class="btn danger" value="oui">Terminer pour tous</button></div>
  </form>
</dialog>

<script src="/js/bibliotheques/livekit-client-2.26.3.umd.js"></script>
<script src="/js/reunion.js?v=2"></script>
</body>
</html>
