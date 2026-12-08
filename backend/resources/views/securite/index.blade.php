{{-- « Ma sécurité » : double authentification (QR code), codes de secours, mot de passe, notifications. SecuriteController::index. --}}
@extends('layouts.app')
@section('titre', 'Ma sécurité')
@section('contenu')
@php
  $initiales = collect(preg_split('/\s+/', trim($u->name)))->filter()->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('');
  $canaux = array_keys(array_filter(['E-mail' => $u->notifications_email, 'WhatsApp' => $u->notifications_whatsapp, 'Push' => $u->notifications_push]));
@endphp
<div class="entete">
  <div class="personne grande">
    <span class="avatar" aria-hidden="true">{{ $initiales }}</span>
    <span><h1>Ma sécurité</h1><small>{{ $u->name }}, {{ $u->libelleRole() }} — {{ $u->email }}</small></span>
  </div>
</div>

{{-- État du compte en un coup d'œil : chaque tuile mène à la section concernée --}}
<nav class="etats" aria-label="État de mon compte">
  <a class="etat {{ $actif ? 'bon' : ($obligatoire ? 'mauvais' : '') }}" href="#double-authentification">
    <span class="etat-icone"><x-icone nom="bouclier" taille="20" /></span>
    <span><small>Double authentification</small><b>{{ $actif ? 'Active' : ($obligatoire ? 'À activer maintenant' : 'Inactive') }}</b></span>
  </a>
  <a class="etat {{ ! $actif ? '' : ($restants <= 2 ? 'mauvais' : 'bon') }}" href="#double-authentification">
    <span class="etat-icone"><x-icone nom="cadenas" taille="20" /></span>
    <span><small>Codes de secours</small><b>{{ $actif ? $restants.' sur 8 restants' : 'Après activation' }}</b></span>
  </a>
  <a class="etat {{ $canaux ? 'bon' : '' }}" href="#notifications">
    <span class="etat-icone"><x-icone nom="cloche" taille="20" /></span>
    <span><small>Notifications</small><b>{{ $canaux ? implode(', ', $canaux) : 'Aucune' }}</b></span>
  </a>
</nav>

@if ($codes)
<section class="carte codes-secours" aria-labelledby="titre-codes">
  <h2 id="titre-codes">Vos codes de secours</h2>
  <p>Chaque code permet <b>une seule</b> connexion si vous n'avez plus votre téléphone. Notez-les ou imprimez-les maintenant et rangez-les en lieu sûr : ils ne seront plus jamais affichés.</p>
  <ul class="codes">@foreach ($codes as $c)<li>{{ $c }}</li>@endforeach</ul>
  <button class="btn clair no-print" data-imprimer><x-icone nom="telecharger" taille="17" />Imprimer les codes</button>
</section>
@endif

<section class="carte reglage" id="double-authentification" aria-labelledby="titre-2fa">
  <div class="reglage-intro">
    <h2 id="titre-2fa">Double authentification</h2>
    <p>Un code à 6 chiffres, généré par votre téléphone, est demandé en plus du mot de passe. Votre compte reste protégé même si quelqu'un découvre votre mot de passe.</p>
    @if ($actif)<span class="badge ok">Active</span>@elseif ($obligatoire)<span class="badge danger">Obligatoire pour votre profil</span>@else<span class="badge">Inactive</span>@endif
  </div>
  <div class="reglage-contenu">
  @if ($actif)
    <p class="etat-ligne"><x-icone nom="coche" taille="18" /><span>Activée le {{ $u->deux_facteurs_actif_le->format('d/m/Y') }}. Il vous reste <b>{{ $restants }} code{{ $restants > 1 ? 's' : '' }} de secours</b> sur 8.</span></p>
    @if ($restants <= 2)<div class="message alerte"><x-icone nom="alerte" taille="18" /><span>Il vous reste peu de codes de secours. Générez-en de nouveaux pour ne pas risquer de perdre l'accès à votre compte.</span></div>@endif
    <details class="action-repliee" @if ($restants <= 2) open @endif>
      <summary>Générer de nouveaux codes de secours</summary>
      <p class="note">Les anciens codes ne fonctionneront plus.</p>
      <form class="ligne" method="post" action="/securite/codes">@csrf<label>Mot de passe actuel<input type="password" name="password" required autocomplete="current-password"></label><button class="btn clair">Générer les codes</button></form>
    </details>
    @unless ($obligatoire)
    <details class="action-repliee">
      <summary>Désactiver la double authentification</summary>
      <p class="note">Votre compte ne sera plus protégé que par votre mot de passe.</p>
      <form class="ligne" method="post" action="/securite/desactiver">@csrf<label>Mot de passe actuel<input type="password" name="password" required autocomplete="current-password"></label><button class="btn danger">Désactiver</button></form>
    </details>
    @endunless
  @else
    @if ($obligatoire)<div class="message alerte"><x-icone nom="alerte" taille="18" /><span>Votre profil ne peut pas utiliser Ekenge Pilote sans la double authentification. Comptez deux minutes.</span></div>@endif
    <ol class="etapes-2fa">
      <li><b>Installez une application d'authentification</b>
        <span class="note">Google Authenticator ou Microsoft Authenticator, gratuites sur Android et iPhone.</span></li>
      <li><b>Scannez ce QR code avec l'application</b>
        <span class="qr-bloc">
          <span class="qr">{!! $qr !!}</span>
          <span class="note">Impossible de scanner ? Ajoutez le compte à la main avec cette clé :<code class="cle">{{ trim(chunk_split($secret, 4, ' ')) }}</code></span>
        </span></li>
      <li><b>Saisissez le code à 6 chiffres affiché</b>
        <form class="ligne" method="post" action="/securite/activer">@csrf
          <label class="etroit">Code<input name="code" inputmode="numeric" autocomplete="one-time-code" required placeholder="123 456"></label><button class="btn">Activer</button></form></li>
    </ol>
  @endif
  </div>
</section>

<section class="carte reglage" id="mot-de-passe" aria-labelledby="titre-mdp">
  <div class="reglage-intro">
    <h2 id="titre-mdp">Mot de passe</h2>
    <p>Choisissez un mot de passe que vous n'utilisez nulle part ailleurs. Vos autres appareils seront déconnectés.</p>
  </div>
  <form class="reglage-contenu" method="post" action="/securite/mot-de-passe">@csrf
    <div class="champs">
      <label class="large">Mot de passe actuel<input type="password" name="actuel" required autocomplete="current-password"></label>
      <label>Nouveau mot de passe<input type="password" name="password" required minlength="10" autocomplete="new-password"><small class="note">10 caractères minimum, avec des lettres et des chiffres.</small></label>
      <label>Confirmer le nouveau mot de passe<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
    </div>
    <p class="reglage-pied"><button class="btn clair">Changer le mot de passe</button></p>
  </form>
</section>

<section class="carte reglage" id="notifications" aria-labelledby="titre-notif">
  <div class="reglage-intro">
    <h2 id="titre-notif">Notifications</h2>
    <p>Récapitulatif quotidien (relances, tâches et factures en retard), demandes de dépense à valider, décisions sur vos demandes et commentaires sur vos tâches.</p>
  </div>
  <div class="reglage-contenu">
    <form method="post" action="/securite/notifications">@csrf
      <fieldset class="choix-liste">
        <legend class="visuellement-cache">Canaux de notification</legend>
        <label class="choix"><input type="checkbox" name="notifications_email" value="1" @checked(old('notifications_email', $u->notifications_email))><span><b>Par e-mail</b><small>À l'adresse {{ $u->email }}</small></span></label>
        <label class="choix"><input type="checkbox" name="notifications_whatsapp" value="1" @checked(old('notifications_whatsapp', $u->notifications_whatsapp))><span><b>Sur WhatsApp</b><small>Au numéro indiqué ci-dessous</small></span></label>
        <label class="choix"><input type="checkbox" name="notifications_push" value="1" @checked(old('notifications_push', $u->notifications_push))><span><b>En notification push</b><small>Sur ce navigateur et sur votre téléphone</small></span></label>
      </fieldset>
      <label class="champ-telephone">Mon numéro WhatsApp<input name="telephone" value="{{ old('telephone', $u->telephone ? '+'.$u->telephone : '') }}" inputmode="tel" autocomplete="tel" placeholder="+243 81 000 0000"><small class="note">Au format international, avec l'indicatif du pays.</small></label>
      <p class="reglage-pied"><button class="btn clair">Enregistrer mes préférences</button></p>
    </form>

    {{-- Essais : notifications push de ce navigateur (abonnement avec l'accord du navigateur) et message WhatsApp --}}
    @php try { $clePush = \App\Support\Push::clePublique(); } catch (\Throwable) { $clePush = null; } @endphp
    @if ($clePush || $u->telephone)
    <div class="essais">
      <h3>Vérifier la réception</h3>
      @if ($clePush)
      <div id="push-navigateur" data-cle="{{ $clePush }}">
        <p class="note">Sur ce navigateur : <span data-etat>vérification…</span></p>
        <div class="ligne">
          <button type="button" class="btn clair petit" data-activer hidden>Activer les notifications ici</button>
          <button type="button" class="btn clair petit" data-desactiver hidden>Les désactiver ici</button>
          <form method="post" action="/notifications/push/essai">@csrf<button class="btn clair petit">M'envoyer une notification d'essai</button></form>
        </div>
      </div>
      @endif
      @if ($u->telephone)
      <form method="post" action="/securite/whatsapp-test">@csrf<button class="btn clair petit">M'envoyer un WhatsApp d'essai</button>
        @if (\App\Support\WhatsApp::mode() !== 'meta')<p class="note">WhatsApp n'est pas encore branché : les messages sont seulement écrits dans le journal du serveur.</p>@endif</form>
      @endif
    </div>
    @endif
  </div>
</section>
@endsection
