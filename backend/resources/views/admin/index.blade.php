@extends('layouts.app')
@section('titre', 'Administration')
@section('contenu')
<div class="entete"><div><h1>Administration</h1><p>WhatsApp : @if (\App\Support\WhatsApp::configure())<span class="badge ok">branché</span>@else<span class="badge alerte">non branché (mode journal)</span>@endif · {{ $utilisateurs->where('notifications_whatsapp', true)->count() }} utilisateur(s) abonné(s)</p></div>
  <div class="actions">
    <form method="post" action="/admin/email-test">@csrf<button class="btn clair">Envoyer un e-mail de test</button></form>
    @if (config('database.default') === 'sqlite')<a class="btn clair" href="/admin/sauvegarde">Télécharger une sauvegarde</a>@endif
  </div></div>
<div class="carte defile">
  <h2>Utilisateurs</h2>
  <table><tr><th>Nom</th><th>E-mail</th><th>Profil</th><th>Actif</th><th>Nouveau mot de passe</th><th></th><th>Double authentification</th></tr>
  @foreach ($utilisateurs as $x)
  <tr><form method="post" action="/admin/utilisateurs/{{ $x->id }}">@csrf
    <td><input name="name" value="{{ $x->name }}" required></td><td>{{ $x->email }}</td>
    <td><select name="role">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($x->role === $k)>{{ $v }}</option>@endforeach</select></td>
    <td><input type="checkbox" name="actif" value="1" @checked($x->actif)></td>
    <td><input type="password" name="password" placeholder="Inchangé" autocomplete="new-password" minlength="8"></td>
    <td><button class="btn clair petit">Enregistrer</button></td></form>
    <td>@if ($x->deux_facteurs_actif_le)<span class="badge ok">Active</span>
      @if ($x->id !== auth()->id())<form method="post" action="/admin/utilisateurs/{{ $x->id }}/reinitialiser-2fa" data-confirmer="Réinitialiser la double authentification de {{ $x->name }} (téléphone perdu) ?">@csrf<button class="btn danger petit">Réinitialiser</button></form>@endif
      @elseif (in_array($x->role, \App\Support\DeuxFacteurs::OBLIGATOIRE))<span class="badge alerte">À activer</span>@else<span class="note">Facultative</span>@endif</td></tr>
  @endforeach
  </table>
  <h3>Ajouter un utilisateur</h3>
  <form class="ligne" method="post" action="/admin/utilisateurs">@csrf
    <label>Nom<input name="name" required></label><label>E-mail<input type="email" name="email" required></label>
    <label>Profil<select name="role">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
    <label>Mot de passe (8 caractères min.)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label><button class="btn">Créer</button>
  </form>
</div>
<div class="deux">
  <div class="carte">
    <h2>Paramètres de l'entreprise</h2>
    <form method="post" action="/admin/parametres">@csrf
      <div class="champs">
        <label class="large">Nom de l'entreprise<input name="entreprise" value="{{ $params['entreprise'] }}" required></label>
        <label class="large">Adresse<input name="adresse" value="{{ $params['adresse'] }}"></label>
        <label>Téléphone<input name="telephone" value="{{ $params['telephone'] }}"></label>
        <label>E-mail<input type="email" name="email" value="{{ $params['email'] }}"></label>
        <label>Seuil de validation des dépenses (USD)<input name="seuil_validation_usd" value="{{ $params['seuil_validation_usd'] }}" required></label>
        <label>Taux par défaut (1 USD en CDF)<input name="taux_defaut" value="{{ $params['taux_defaut'] }}" required></label>
        <label>Délai de paiement des factures (jours)<input type="number" name="delai_paiement_jours" value="{{ $params['delai_paiement_jours'] }}" required></label>
        <label class="large">Mentions légales en bas des devis et factures (RCCM, numéro d'impôt, coordonnées bancaires)<textarea name="mentions" rows="3">{{ $params['mentions'] }}</textarea></label>
      </div><p><button class="btn">Enregistrer les paramètres</button></p>
    </form>
  </div>
  <div>
    <div class="carte">
      <h2>Catalogue de services</h2>
      <table>@forelse ($services as $s)<tr><td>{{ $s->nom }}</td><td class="n">{{ fmt($s->prix, $s->devise) }}</td></tr>@empty <tr><td class="note">Catalogue vide.</td></tr>@endforelse</table>
      <form class="ligne" method="post" action="/admin/services" style="margin-top:10px">@csrf
        <label>Service<input name="nom" required></label><label class="etroit">Prix<input name="prix" inputmode="decimal" required></label><label class="etroit">Devise<select name="devise"><option>USD</option><option>CDF</option></select></label><button class="btn clair">Ajouter</button></form>
    </div>
    <div class="carte">
      <h2>Catégories de recettes et de dépenses</h2>
      <p>@foreach ($categories as $c)<span class="badge {{ $c->sens === 'recette' ? 'ok' : '' }}">{{ $c->nom }}</span> @endforeach</p>
      <form class="ligne" method="post" action="/admin/categories">@csrf
        <label>Nom<input name="nom" required></label><label class="etroit">Sens<select name="sens"><option value="depense">Dépense</option><option value="recette">Recette</option></select></label><button class="btn clair">Ajouter</button></form>
    </div>
  </div>
</div>
@endsection
