{{-- « Ma sécurité » : bilan de protection, double authentification (QR code), codes de secours, mot de passe, notifications. SecuriteController::index. --}}
@extends('layouts.app')
@section('titre', 'Ma sécurité')
@section('contenu')
@php
  $codesBas = $actif && $restants <= 2;
  $protege = $actif && ! $codesBas;
@endphp
<div class="entete"><div><h1>Ma sécurité</h1><p>Connexion, codes de secours et notifications de votre compte {{ $u->email }}.</p></div></div>

{{-- Bilan : ce qui protège le compte aujourd'hui, et la seule action à faire s'il en manque une --}}
<section @class(['bilan', 'a-faire' => ! $protege]) aria-labelledby="titre-bilan">
  <span class="bilan-sceau" aria-hidden="true"><x-icone nom="{{ $protege ? 'bouclier' : 'alerte' }}" taille="28" /></span>
  <div class="bilan-texte">
    <h2 id="titre-bilan">
      @if ($protege) Votre compte est bien protégé
      @elseif ($actif) Il vous reste peu de codes de secours
      @else Activez la double authentification
      @endif
    </h2>
    <p>
      @if ($protege) Un code de votre téléphone est demandé à chaque connexion, en plus du mot de passe.
      @elseif ($actif) Sans code de secours, la perte de votre téléphone vous bloquerait hors de votre compte.
      @elseif ($obligatoire) Elle est obligatoire pour votre profil : Ekenge Pilote la demandera à votre prochaine connexion. Comptez deux minutes.
      @else Aujourd'hui, votre mot de passe suffit pour entrer dans votre compte. Un code de votre téléphone le protégerait même s'il était découvert.
      @endif
    </p>
  </div>
  <ul class="bilan-points">
    <li @class(['ok' => $actif])><x-icone nom="{{ $actif ? 'coche' : 'croix' }}" taille="16" /><span>Double authentification {{ $actif ? 'active' : 'inactive' }}</span></li>
    <li @class(['ok' => $actif && ! $codesBas])><x-icone nom="{{ $actif && ! $codesBas ? 'coche' : 'croix' }}" taille="16" /><span>{{ $actif ? $restants.' code'.($restants > 1 ? 's' : '').' de secours sur 8' : 'Aucun code de secours' }}</span></li>
  </ul>
  @unless ($protege)
  <a class="btn bilan-action" href="#double-authentification">{{ $actif ? 'Générer de nouveaux codes' : 'Activer maintenant' }}</a>
  @endunless
</section>

@if ($codes)
<section class="carte codes-secours" aria-labelledby="titre-codes">
  <div class="codes-tete">
    <div>
      <h2 id="titre-codes">Vos codes de secours</h2>
      <p>Chaque code ouvre <b>une seule</b> connexion si vous n'avez plus votre téléphone. Imprimez-les ou notez-les maintenant : ils ne seront plus jamais affichés.</p>
    </div>
    <div class="actions no-print">
      <button type="button" class="btn clair" data-copier="{{ implode("\n", $codes) }}"><x-icone nom="liste" taille="17" />Copier</button>
      <button type="button" class="btn" data-imprimer><x-icone nom="telecharger" taille="17" />Imprimer</button>
    </div>
  </div>
  <ul class="codes">@foreach ($codes as $c)<li>{{ $c }}</li>@endforeach</ul>
</section>
@endif

<div class="reglages">
  <section class="reglage" id="double-authentification" aria-labelledby="titre-2fa">
    <div class="reglage-intro">
      <h2 id="titre-2fa">Double authentification</h2>
      <p>Un code à 6 chiffres, généré par une application sur votre téléphone, est demandé en plus du mot de passe.</p>
    </div>
    <div class="reglage-carte">
    @if ($actif)
      <div class="rangee">
        <span class="rangee-icone ok"><x-icone nom="telephone" taille="20" /></span>
        <div class="rangee-texte"><b>Application d'authentification</b><small>Activée le {{ $u->deux_facteurs_actif_le->format('d/m/Y') }}</small></div>
        <span class="badge ok">Active</span>
      </div>
      <details class="rangee repliable" @if ($codesBas) open @endif>
        <summary>
          <span @class(['rangee-icone', 'alerte' => $codesBas])><x-icone nom="cadenas" taille="20" /></span>
          <span class="rangee-texte"><b>Codes de secours</b><small>{{ $restants }} code{{ $restants > 1 ? 's' : '' }} sur 8 encore utilisable{{ $restants > 1 ? 's' : '' }}</small></span>
          <span class="btn clair petit" aria-hidden="true">Régénérer</span>
        </summary>
        <form class="rangee-formulaire" method="post" action="/securite/codes">@csrf
          <p class="note">Huit nouveaux codes remplacent les anciens, qui cesseront de fonctionner. Confirmez avec votre mot de passe.</p>
          <div class="ligne-champ">
            <label>Mot de passe actuel<input type="password" name="password" required autocomplete="current-password"></label>
            <button class="btn">Générer les codes</button>
          </div>
        </form>
      </details>
      @unless ($obligatoire)
      <details class="rangee repliable">
        <summary>
          <span class="rangee-icone"><x-icone nom="croix" taille="20" /></span>
          <span class="rangee-texte"><b>Désactiver la double authentification</b><small>Votre mot de passe suffira de nouveau pour vous connecter.</small></span>
          <span class="btn danger petit" aria-hidden="true">Désactiver</span>
        </summary>
        <form class="rangee-formulaire" method="post" action="/securite/desactiver">@csrf
          <div class="ligne-champ">
            <label>Mot de passe actuel<input type="password" name="password" required autocomplete="current-password"></label>
            <button class="btn danger">Désactiver</button>
          </div>
        </form>
      </details>
      @endunless
    @else
      <ol class="etapes-2fa">
        <li>
          <b>Installez une application d'authentification</b>
          <span class="note">Google Authenticator ou Microsoft Authenticator, gratuites sur Android et iPhone.</span>
        </li>
        <li>
          <b>Scannez ce QR code avec l'application</b>
          <span class="qr-bloc">
            <span class="qr">{!! $qr !!}</span>
            <span class="qr-manuel">
              <span class="note">Impossible de scanner ? Dans l'application, choisissez « Saisir une clé » et recopiez :</span>
              <span class="cle-ligne"><code class="cle" id="cle-2fa">{{ trim(chunk_split($secret, 4, ' ')) }}</code>
                <button type="button" class="btn clair petit" data-copier="{{ $secret }}">Copier</button></span>
            </span>
          </span>
        </li>
        <li>
          <b>Saisissez le code à 6 chiffres affiché</b>
          <form class="code-activation" method="post" action="/securite/activer">@csrf
            <label><span class="visuellement-cache">Code à 6 chiffres</span><input class="code-otp" name="code" inputmode="numeric" autocomplete="one-time-code" required placeholder="000 000" maxlength="7"></label>
            <button class="btn">Activer</button>
          </form>
        </li>
      </ol>
    @endif
    </div>
  </section>

  <section class="reglage" id="mot-de-passe" aria-labelledby="titre-mdp">
    <div class="reglage-intro">
      <h2 id="titre-mdp">Mot de passe</h2>
      <p>Choisissez un mot de passe que vous n'utilisez nulle part ailleurs. Vos autres appareils seront déconnectés.</p>
    </div>
    <form class="reglage-carte" method="post" action="/securite/mot-de-passe">@csrf
      <div class="reglage-corps champs-colonne">
        <label>Mot de passe actuel
          <span class="champ-mdp"><input type="password" name="actuel" required autocomplete="current-password">
            <button type="button" class="voir-mdp" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><x-icone nom="oeil" taille="18" /></button></span></label>
        <label>Nouveau mot de passe
          <span class="champ-mdp"><input type="password" name="password" required minlength="10" autocomplete="new-password" aria-describedby="aide-mdp">
            <button type="button" class="voir-mdp" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><x-icone nom="oeil" taille="18" /></button></span>
          <small class="note" id="aide-mdp">10 caractères minimum, avec des lettres et des chiffres.</small></label>
        <label>Confirmer le nouveau mot de passe
          <span class="champ-mdp"><input type="password" name="password_confirmation" required autocomplete="new-password">
            <button type="button" class="voir-mdp" data-voir-mdp aria-label="Afficher le mot de passe" aria-pressed="false"><x-icone nom="oeil" taille="18" /></button></span></label>
      </div>
      <div class="reglage-pied"><button class="btn">Changer le mot de passe</button></div>
    </form>
  </section>

  <section class="reglage" id="notifications" aria-labelledby="titre-notif">
    <div class="reglage-intro">
      <h2 id="titre-notif">Notifications</h2>
      <p>Ce qui vous est confié (tâche, projet, client, affaire, relance, courrier, intervention…), décisions sur vos demandes, paiements reçus, commentaires et récapitulatif quotidien. Tout reste aussi visible sous la cloche, rubrique « Pour vous ».</p>
    </div>
    <div class="reglage-carte">
      <form method="post" action="/securite/notifications">@csrf
        <fieldset class="interrupteurs">
          <legend class="visuellement-cache">Canaux de notification</legend>
          <label class="option"><span class="option-texte"><b>E-mail</b><small>À l'adresse {{ $u->email }}</small></span>
            <input type="checkbox" class="interrupteur" name="notifications_email" value="1" @checked(old('notifications_email', $u->notifications_email))></label>
          <div class="option-groupe">
            <label class="option"><span class="option-texte"><b>WhatsApp</b><small>Au numéro indiqué ci-dessous</small></span>
              <input type="checkbox" class="interrupteur" name="notifications_whatsapp" value="1" @checked(old('notifications_whatsapp', $u->notifications_whatsapp))></label>
            <label class="champ-telephone">Numéro WhatsApp<input name="telephone" value="{{ old('telephone', $u->telephone ? '+'.$u->telephone : '') }}" inputmode="tel" autocomplete="tel" placeholder="+243 81 000 0000" aria-describedby="aide-tel"><small class="note" id="aide-tel">Au format international, avec l'indicatif du pays.</small></label>
          </div>
          <label class="option"><span class="option-texte"><b>Notifications push</b><small>Sur ce navigateur et sur l'application mobile</small></span>
            <input type="checkbox" class="interrupteur" name="notifications_push" value="1" @checked(old('notifications_push', $u->notifications_push))></label>
        </fieldset>
        <div class="reglage-pied"><button class="btn">Enregistrer mes préférences</button></div>
      </form>

      {{-- Essais : notifications push de ce navigateur (abonnement avec l'accord du navigateur) et message WhatsApp --}}
      @php try { $clePush = \App\Support\Push::clePublique(); } catch (\Throwable) { $clePush = null; } @endphp
      @if ($clePush || $u->telephone)
      <div class="essais">
        <h3>Vérifier la réception</h3>
        @if ($clePush)
        <div id="push-navigateur" class="essai" data-cle="{{ $clePush }}">
          <span class="essai-texte"><b>Push sur ce navigateur</b><small data-etat>vérification…</small></span>
          <span class="essai-actions">
            <button type="button" class="btn clair petit" data-activer hidden>Activer ici</button>
            <button type="button" class="btn tertiaire petit" data-desactiver hidden>Désactiver ici</button>
            <form method="post" action="/notifications/push/essai">@csrf<button class="btn clair petit">Envoyer un essai</button></form>
          </span>
        </div>
        @endif
        @if ($u->telephone)
        <div class="essai">
          <span class="essai-texte"><b>WhatsApp</b><small>Au +{{ $u->telephone }}@if (\App\Support\WhatsApp::mode() !== 'meta') — pas encore branché : le message sera seulement écrit dans le journal du serveur.@endif</small></span>
          <span class="essai-actions"><form method="post" action="/securite/whatsapp-test">@csrf<button class="btn clair petit">Envoyer un essai</button></form></span>
        </div>
        @endif
      </div>
      @endif
    </div>
  </section>
</div>
@endsection
