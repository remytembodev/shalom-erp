{{-- Administration : utilisateurs, services internes, paramètres, catalogue de services, catégories. AdminController::index. --}}
@extends('layouts.app')
@section('titre', 'Administration')
@section('contenu')
<div class="entete"><div><h1>Administration</h1><p>WhatsApp : @if (\App\Support\WhatsApp::configure())<span class="badge ok">branché</span>@else<span class="badge alerte">non branché (mode journal)</span>@endif · {{ pluriel($utilisateurs->where('notifications_whatsapp', true)->count(), 'utilisateur(s)') }} abonné(s)</p></div>
  <div class="actions">
    <form method="post" action="/admin/email-test">@csrf<button class="btn clair">Envoyer un e-mail de test</button></form>
    <a class="btn clair" href="/admin/sauvegardes">Sauvegardes</a>
  </div></div>
{{-- Version de PHP du serveur : alerte si des correctifs de sécurité manquent --}}
@if ($alertePhp = \App\Support\VersionPhp::alerte())<div class="message danger" role="alert"><x-icone nom="alerte" taille="18" /><span>{{ $alertePhp }}</span></div>@endif
<div class="carte defile">
  <h2>Utilisateurs</h2>
  <table><tr><th>Nom</th><th>E-mail</th><th>Profil</th><th>Service</th><th>Actif</th><th>Nouveau mot de passe</th><th></th><th>Double authentification</th></tr>
  @foreach ($utilisateurs as $x)
  <tr><form method="post" action="/admin/utilisateurs/{{ $x->id }}" data-compte-admin="{{ $x->role === 'admin' ? 1 : 0 }}" data-role="{{ $x->role }}" data-actif="{{ $x->actif ? 1 : 0 }}">@csrf
    <td><input name="name" value="{{ $x->name }}" required placeholder="Prénom et nom"></td><td>{{ $x->email }}<br>@if (\App\Support\Confidentialite::acceptee($x))<span class="note" style="font-size:.75rem">Confidentialité acceptée le {{ $x->confidentialite_acceptee_le->format('d/m/Y') }}</span>@else<span class="badge alerte" style="font-size:.7rem">Confidentialité à accepter</span>@endif</td>
    <td><select name="role">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($x->role === $k)>{{ $v }}</option>@endforeach</select></td>
    <td><select name="departement_id"><option value="">—</option>@foreach ($departements as $dep)<option value="{{ $dep->id }}" @selected($x->departement_id === $dep->id)>{{ $dep->nom }}</option>@endforeach</select></td>
    <td><input type="checkbox" name="actif" value="1" @checked($x->actif)></td>
    <td><input type="password" name="password" placeholder="Inchangé" autocomplete="new-password" minlength="10"></td>
    <td><button class="btn clair petit">Enregistrer</button></td></form>
    <td>@if ($x->deux_facteurs_actif_le)<span class="badge ok">Active</span>
      @if ($x->id !== auth()->id())<form method="post" action="/admin/utilisateurs/{{ $x->id }}/reinitialiser-2fa" data-confirmer="Réinitialiser la double authentification de {{ $x->name }} (téléphone perdu) ?">@csrf<button class="btn danger petit">Réinitialiser</button></form>@endif
      @elseif (in_array($x->role, \App\Support\DeuxFacteurs::OBLIGATOIRE))<span class="badge alerte">À activer</span>@else<span class="note">Facultative</span>@endif</td></tr>
  @endforeach
  </table>
  <h3>Ajouter un utilisateur</h3>
  <form class="ligne" method="post" action="/admin/utilisateurs" data-compte-admin="0" data-role="" data-actif="1" data-creation>@csrf
    <label>Nom<input name="name" required placeholder="Prénom et nom"></label><label>E-mail<input type="email" name="email" required placeholder="prenom.nom@exemple.cd"></label>
    <label>Profil<select name="role">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
    <label>Service<select name="departement_id"><option value="">—</option>@foreach ($departements as $dep)<option value="{{ $dep->id }}">{{ $dep->nom }}</option>@endforeach</select></label>
    <label>Mot de passe (10 caractères min., lettres et chiffres)<input type="password" name="password" required minlength="10" autocomplete="new-password" placeholder="10 caractères, lettres et chiffres"></label><button class="btn clair">Créer</button>
  </form>
</div>
<div class="carte">
  <h2>Services de l'entreprise</h2>
  <p class="note" style="margin-top:-6px">L'organigramme sert à orienter le courrier : un courrier transmis à un service revient à son chef, qui peut l'annoter et le confier à un membre. À ne pas confondre avec le catalogue des services vendus aux clients, plus bas.</p>
  <div class="defile"><table>
    <thead><tr><th>Service</th><th>Chef de service</th><th class="n">Membres</th><th>Actif</th><th></th></tr></thead>
    <tbody>
    @forelse ($departements as $dep)
    <tr><form method="post" action="/admin/departements/{{ $dep->id }}">@csrf
      <td><input name="nom" value="{{ $dep->nom }}" required></td>
      <td><select name="responsable_id"><option value="">—</option>@foreach ($utilisateurs->where('actif', true) as $x)<option value="{{ $x->id }}" @selected($dep->responsable_id === $x->id)>{{ $x->name }}</option>@endforeach</select></td>
      <td class="n">{{ $dep->membres_count }}</td>
      <td><input type="checkbox" name="actif" value="1" @checked($dep->actif)></td>
      <td><button class="btn clair petit">Enregistrer</button></td></form></tr>
    @empty
    <tr><td colspan="5" class="note">Aucun service. Créez par exemple Direction générale, Commercial, Technique, Finances, Secrétariat.</td></tr>
    @endforelse
    </tbody>
  </table></div>
  <form class="ligne" method="post" action="/admin/departements" style="margin-top:14px">@csrf
    <label>Nouveau service<input name="nom" placeholder="Technique" required></label>
    <label>Chef de service<select name="responsable_id"><option value="">—</option>@foreach ($utilisateurs->where('actif', true) as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select></label>
    <button class="btn clair">Créer le service</button>
  </form>
  <p class="note">Rattachez ensuite chaque utilisateur à son service dans le tableau des utilisateurs ci-dessus.</p>
</div>
<div class="deux">
  <div class="carte">
    <h2>Paramètres de l'entreprise</h2>
    <form method="post" action="/admin/parametres">@csrf
      <div class="champs">
        <label class="large">Nom de l'entreprise<input name="entreprise" value="{{ $params['entreprise'] }}" required placeholder="Ex. : Shalom Ekenge Services"></label>
        <label class="large">Adresse<input name="adresse" value="{{ $params['adresse'] }}" placeholder="Avenue, numéro, quartier, ville"></label>
        <label>Téléphone<input name="telephone" value="{{ $params['telephone'] }}" placeholder="+243 81 000 0000"></label>
        <label>E-mail<input type="email" name="email" value="{{ $params['email'] }}" placeholder="prenom.nom@exemple.cd"></label>
        <label>Seuil de validation des dépenses (USD)<input name="seuil_validation_usd" value="{{ $params['seuil_validation_usd'] }}" required></label>
        <label>Taux par défaut (1 USD en CDF)<input name="taux_defaut" value="{{ $params['taux_defaut'] }}" required></label>
        <label>Délai de paiement des factures (jours)<input type="number" name="delai_paiement_jours" value="{{ $params['delai_paiement_jours'] }}" min="0" max="365" required></label>
        <label>Acompte facturé à la commande (%)<input type="number" name="acompte_pct" value="{{ $params['acompte_pct'] }}" min="0" max="100" step="any" required>
          <small class="note">Échéancier créé quand une affaire est gagnée : acompte, puis solde à la livraison. 0 = tout à la livraison. Modifiable client par client.</small></label>
        <label>Validité des devis (jours)<input type="number" name="validite_devis_jours" value="{{ $params['validite_devis_jours'] }}" min="1" max="365" required></label>
        <label>Catégorie des paiements de factures<select name="categorie_encaissement">
          @foreach ($categories->where('sens', 'recette') as $c)<option value="{{ $c->id }}" @selected((int) $params['categorie_encaissement'] === $c->id || (! $params['categorie_encaissement'] && $c->id === \App\Support\Caisse::categorieEncaissement()))>{{ $c->nom }}</option>@endforeach
        </select><small class="note">Classe dans les rapports les encaissements enregistrés depuis une facture.</small></label>
        <label class="large">Mentions légales en bas des devis et factures (RCCM, numéro d'impôt, coordonnées bancaires)<textarea name="mentions" rows="3">{{ $params['mentions'] }}</textarea></label>
      </div>
      <h3>Séparation des tâches sur les dépenses</h3>
      <p class="note" style="margin-top:0">Règle appliquée : celui qui demande une dépense ne la valide pas et ne la décaisse pas ; celui qui l'approuve ne la décaisse pas. Ne cochez ces assouplissements que si l'équipe est trop petite pour l'appliquer.</p>
      <label style="display:flex;align-items:flex-start;font-weight:400;margin-bottom:8px"><input type="checkbox" name="caissier_decaisse_sa_demande" value="1" @checked($params['caissier_decaisse_sa_demande'] === '1') style="margin-top:4px">Un caissier peut décaisser sa propre demande, une fois qu'elle a été approuvée par quelqu'un d'autre (entreprise à un seul caissier)</label>
      <label style="display:flex;align-items:flex-start;font-weight:400"><input type="checkbox" name="valideur_peut_decaisser" value="1" @checked($params['valideur_peut_decaisser'] === '1') style="margin-top:4px">La personne qui a approuvé une demande peut aussi la décaisser</label>
      <h3>Contrôle des décaissements directs</h3>
      <p class="note" style="margin-top:0">Les décaissements saisis directement en trésorerie (hors demande de dépense) sont listés chaque matin dans le récapitulatif de la direction.</p>
      <label style="display:flex;align-items:flex-start;font-weight:400"><input type="checkbox" name="justificatif_sorties_directes" value="1" @checked($params['justificatif_sorties_directes'] === '1') style="margin-top:4px">Exiger une pièce justificative (facture, reçu, photo) pour tout décaissement direct</label>
      <h3>Sécurité des comptes</h3>
      <label style="max-width:360px">Déconnexion automatique après (minutes sans activité, web et mobile)<input type="number" name="inactivite_minutes" min="5" max="480" value="{{ $params['inactivite_minutes'] }}" required></label>
      <label style="display:flex;align-items:flex-start;font-weight:400"><input type="checkbox" name="deux_facteurs_tous" value="1" @checked($params['deux_facteurs_tous'] === '1') style="margin-top:4px">Double authentification obligatoire pour tous les profils (sinon : direction, caisse et administration seulement)</label>
      <p><button class="btn">Enregistrer les paramètres</button></p>
    </form>
  </div>
  <div>
    <div class="carte">
      <h2>Catalogue de services</h2>
      <table>@forelse ($services as $s)<tr><td>{{ $s->nom }}</td><td class="n">{{ fmt($s->prix, $s->devise) }}</td></tr>@empty <tr><td class="note">Catalogue vide.</td></tr>@endforelse</table>
      <form class="ligne" method="post" action="/admin/services" style="margin-top:10px">@csrf
        <label>Service<input name="nom" required></label><label class="etroit">Prix<input name="prix" inputmode="decimal" required placeholder="0,00"></label><label class="etroit">Devise<select name="devise"><option>USD</option><option>CDF</option></select></label><button class="btn clair">Ajouter</button></form>
    </div>
    <div class="carte">
      <h2>Catégories de recettes et de dépenses</h2>
      <p>@foreach ($categories as $c)<span class="badge {{ $c->sens === 'recette' ? 'ok' : '' }}">{{ $c->nom }}</span> @endforeach</p>
      <form class="ligne" method="post" action="/admin/categories">@csrf
        <label>Nom<input name="nom" required></label><label class="etroit">Sens<select name="sens"><option value="depense">Dépense</option><option value="recette">Recette</option></select></label><button class="btn clair">Ajouter</button></form>
    </div>
  </div>
</div>
{{-- Confirmation par mot de passe : activer, désactiver, créer ou modifier un compte administrateur --}}
<dialog class="dialogue" id="confirmer-mdp" aria-labelledby="confirmer-mdp-titre">
  <form method="dialog">
    <h2 id="confirmer-mdp-titre">Confirmez avec votre mot de passe</h2>
    <p class="note" style="margin-top:0">Ce changement concerne un compte administrateur.</p>
    <label>Votre mot de passe<input type="password" name="mdp" autocomplete="current-password"></label>
    <p style="display:flex;gap:8px;justify-content:flex-end;margin-bottom:0"><button type="button" class="btn clair" data-annuler>Annuler</button><button class="btn" value="ok">Confirmer</button></p>
  </form>
</dialog>
@endsection
