{{-- « Ma sécurité » : double authentification (QR code), codes de secours, mot de passe, notifications. SecuriteController::index. --}}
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
    <p>Elle protège votre compte même si votre mot de passe est découvert. @if ($obligatoire)<b>Votre profil ne peut pas utiliser Ekenge Pilote sans elle.</b>@endif</p>
    <ol>
      <li>Installez sur votre téléphone une application d'authentification : <b>Google Authenticator</b> ou <b>Microsoft Authenticator</b> (gratuites).</li>
      <li>Dans l'application, ajoutez un compte et scannez ce QR code :<br>
        <div style="margin:10px 0;background:#fff;display:table;padding:6px;border:1px solid var(--trait);border-radius:6px">{!! $qr !!}</div>
        <div class="note">Impossible de scanner ? Saisissez cette clé : <code style="user-select:all;word-break:break-all">{{ trim(chunk_split($secret, 4, ' ')) }}</code></div></li>
      <li>Saisissez le code à 6 chiffres que l'application affiche :
        <form class="ligne" method="post" action="/securite/activer" style="margin-top:6px">@csrf
          <label class="etroit">Code<input name="code" inputmode="numeric" autocomplete="one-time-code" required placeholder="123 456"></label><button class="btn">Activer</button></form></li>
    </ol>
  @endif
</div>
<div>
  <div class="carte">
    <h2>Mot de passe</h2>
    <form method="post" action="/securite/mot-de-passe">@csrf
      <div class="champs">
        <label class="large">Mot de passe actuel<input type="password" name="actuel" required autocomplete="current-password" placeholder="Votre mot de passe actuel"></label>
        <label>Nouveau (10 caractères min., lettres et chiffres)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
        <label>Confirmer<input type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Le même mot de passe"></label>
      </div><p><button class="btn clair">Changer le mot de passe</button></p>
    </form>
  </div>
  <div class="carte">
    <h2>Notifications</h2>
    <p class="note">Récapitulatif quotidien (relances, tâches et factures en retard), demandes de dépense à valider, décisions sur mes demandes, commentaires sur mes tâches.</p>
    <form method="post" action="/securite/notifications">@csrf
      <label style="font-weight:400"><input type="checkbox" name="notifications_email" value="1" @checked(old('notifications_email', $u->notifications_email))>Les recevoir par e-mail ({{ $u->email }})</label>
      <label style="font-weight:400;margin-top:8px"><input type="checkbox" name="notifications_whatsapp" value="1" @checked(old('notifications_whatsapp', $u->notifications_whatsapp))>Les recevoir sur WhatsApp</label>
      <label style="font-weight:400;margin-top:8px"><input type="checkbox" name="notifications_push" value="1" @checked(old('notifications_push', $u->notifications_push))>Les recevoir en notification push (ce navigateur, mon téléphone)</label>
      <label style="margin-top:8px">Mon numéro WhatsApp (format international)<input name="telephone" value="{{ old('telephone', $u->telephone ? '+'.$u->telephone : '') }}" inputmode="tel" placeholder="+243 81 000 0000"></label>
      <p><button class="btn clair">Enregistrer</button></p>
    </form>
    {{-- Notifications push de ce navigateur : l'abonnement se fait ici, avec l'accord du navigateur --}}
    @php try { $clePush = \App\Support\Push::clePublique(); } catch (\Throwable) { $clePush = null; } @endphp
    @if ($clePush)
    <div id="push-navigateur" data-cle="{{ $clePush }}" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--trait-fin)">
      <p style="margin:0 0 8px"><b>Sur ce navigateur</b> · <span data-etat class="note">vérification…</span></p>
      <div class="ligne" style="gap:8px">
        <button type="button" class="btn clair petit" data-activer hidden>Activer les notifications ici</button>
        <button type="button" class="btn clair petit" data-desactiver hidden>Les désactiver ici</button>
        <form method="post" action="/notifications/push/essai" style="margin:0">@csrf<button class="btn clair petit">M'envoyer une notification d'essai</button></form>
      </div>
    </div>
    @endif
    @if ($u->telephone)
    <form method="post" action="/securite/whatsapp-test">@csrf<button class="btn clair petit">M'envoyer un WhatsApp de test</button>
      @if (\App\Support\WhatsApp::mode() !== 'meta')<span class="note">WhatsApp n'est pas encore branché : les messages sont seulement écrits dans le journal du serveur.</span>@endif</form>
    @endif
  </div>
</div>
</div>
@endsection
