@extends('layouts.app')
@section('titre', 'Ma sécurité')
@section('contenu')
<div class="entete"><div><h1>Ma sécurité</h1><p>{{ $u->name }} · {{ $u->libelleRole() }} · {{ $u->email }}</p></div></div>

@if ($codes)
<div class="carte" style="border:2px solid var(--accent)">
  <h2>Vos codes de secours</h2>
  <p>Chaque code permet <b>une seule</b> connexion si vous n'avez plus votre téléphone. Notez-les ou imprimez-les maintenant et rangez-les en lieu sûr : ils ne seront plus jamais affichés.</p>
  <p style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:1.1rem;columns:2;max-width:420px">@foreach ($codes as $c){{ $c }}<br>@endforeach</p>
  <button class="btn clair no-print" data-imprimer>Imprimer les codes</button>
</div>
@endif

<div class="deux">
<div class="carte">
  <h2>Double authentification @if ($actif)<span class="badge ok">Active</span>@elseif ($obligatoire)<span class="badge danger">Obligatoire pour votre profil</span>@else<span class="badge">Inactive</span>@endif</h2>
  @if ($actif)
    <p>À chaque connexion, un code à 6 chiffres vous est demandé en plus du mot de passe. Activée le {{ $u->deux_facteurs_actif_le->format('d/m/Y') }}.</p>
    <p class="note">Codes de secours restants : <b>{{ $restants }}</b> sur 8.</p>
    <details><summary>Générer de nouveaux codes de secours</summary>
      <form class="ligne" method="post" action="/securite/codes">@csrf<label>Mot de passe actuel<input type="password" name="password" required autocomplete="current-password"></label><button class="btn clair">Générer</button></form>
    </details>
    @unless ($obligatoire)
    <details><summary>Désactiver la double authentification</summary>
      <form class="ligne" method="post" action="/securite/desactiver">@csrf<label>Mot de passe actuel<input type="password" name="password" required autocomplete="current-password"></label><button class="btn danger">Désactiver</button></form>
    </details>
    @endunless
  @else
    <p>Elle protège votre compte même si votre mot de passe est découvert. @if ($obligatoire)<b>Votre profil ne peut pas utiliser l'ERP sans elle.</b>@endif</p>
    <ol>
      <li>Installez sur votre téléphone une application d'authentification : <b>Google Authenticator</b> ou <b>Microsoft Authenticator</b> (gratuites).</li>
      <li>Dans l'application, ajoutez un compte et scannez ce QR code :<br>
        <div style="margin:10px 0;background:#fff;display:table;padding:6px;border:1px solid var(--trait);border-radius:6px">{!! $qr !!}</div>
        <div class="note">Impossible de scanner ? Saisissez cette clé : <code style="user-select:all;word-break:break-all">{{ trim(chunk_split($secret, 4, ' ')) }}</code></div></li>
      <li>Saisissez le code à 6 chiffres que l'application affiche :
        <form class="ligne" method="post" action="/securite/activer" style="margin-top:6px">@csrf
          <label class="etroit">Code<input name="code" inputmode="numeric" autocomplete="one-time-code" required></label><button class="btn">Activer</button></form></li>
    </ol>
  @endif
</div>
<div>
  <div class="carte">
    <h2>Mot de passe</h2>
    <form method="post" action="/securite/mot-de-passe">@csrf
      <div class="champs">
        <label class="large">Mot de passe actuel<input type="password" name="actuel" required autocomplete="current-password"></label>
        <label>Nouveau (8 caractères min.)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label>Confirmer<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
      </div><p><button class="btn clair">Changer le mot de passe</button></p>
    </form>
  </div>
  <div class="carte">
    <h2>Notifications par e-mail</h2>
    <form method="post" action="/securite/notifications">@csrf
      <label style="font-weight:400"><input type="checkbox" name="notifications_email" value="1" @checked($u->notifications_email)>Recevoir les e-mails de l'ERP : récapitulatif quotidien (relances, tâches et factures en retard), demandes de dépense à valider, décisions sur mes demandes.</label>
      <p><button class="btn clair">Enregistrer</button></p>
    </form>
  </div>
</div>
</div>
@endsection
