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
@php
  // État de chaque compte : sert aux filtres de la liste et à la colonne « À la prochaine connexion »
  $actifs = $utilisateurs->where('actif', true);
  $afaire = $utilisateurs->mapWithKeys(fn ($x) => [$x->id => $x->actif ? array_values(array_filter([
    ! $x->deux_facteurs_actif_le && \App\Support\DeuxFacteurs::obligatoire($x) ? 'Activer la double authentification' : null,
    ! \App\Support\Confidentialite::acceptee($x) ? 'Accepter la confidentialité' : null,
  ])) : []]);
  $nbAFaire = $afaire->filter()->count();
  $nbInactifs = $utilisateurs->count() - $actifs->count();
@endphp
<section class="carte liste equipe-carte" aria-labelledby="titre-utilisateurs" data-liste-filtrable>
  <div class="equipe-tete">
    <div>
      <h2 id="titre-utilisateurs">Utilisateurs</h2>
      <p class="note">{{ pluriel($actifs->count(), 'compte(s) actif(s)') }}@if ($nbInactifs), {{ pluriel($nbInactifs, 'désactivé(s)') }}@endif</p>
    </div>
    <button type="button" class="btn" data-ouvrir="nouvel-utilisateur"><x-icone nom="plus" taille="17" />Ajouter un utilisateur</button>
  </div>
  <div class="equipe-outils">
    <label class="recherche-liste"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher un utilisateur</span>
      <input type="search" data-filtre-texte placeholder="Rechercher par nom, e-mail, profil ou service" autocomplete="off"></label>
    <div class="segments filtres-etat" role="group" aria-label="Afficher">
      <button type="button" data-filtre-etat="" aria-pressed="true">Tous <span>{{ $utilisateurs->count() }}</span></button>
      @if ($nbAFaire)<button type="button" data-filtre-etat="a-faire" aria-pressed="false">À compléter <span>{{ $nbAFaire }}</span></button>@endif
      @if ($nbInactifs)<button type="button" data-filtre-etat="inactif" aria-pressed="false">Désactivés <span>{{ $nbInactifs }}</span></button>@endif
    </div>
  </div>
  <div class="defile">
    <table class="en-cartes equipe">
      <thead><tr><th>Utilisateur</th><th>Profil et service</th><th>Double authentification</th><th>À la prochaine connexion</th><th>Statut</th><th><span class="visuellement-cache">Actions</span></th></tr></thead>
      <tbody>
      @foreach ($utilisateurs as $x)
      @php $service = $departements->firstWhere('id', $x->departement_id)?->nom; @endphp
      <tr @class(['inactif' => ! $x->actif]) data-ouvrir="utilisateur-{{ $x->id }}"
          data-etats="{{ $x->actif ? 'actif' : 'inactif' }}{{ $afaire[$x->id] ? ' a-faire' : '' }}"
          data-texte="{{ mb_strtolower($x->name.' '.$x->email.' '.$x->libelleRole().' '.$service) }}">
        <td>
          <div class="personne">
            <x-initiales :nom="$x->name" />
            <span><b>{{ $x->name }}@if ($x->id === auth()->id()) <span class="badge marque">Vous</span>@endif</b><small>{{ $x->email }}</small></span>
          </div>
        </td>
        <td data-etiquette="Profil"><span class="empile"><span>{{ $x->libelleRole() }}</span><small>{{ $service ?? 'Sans service' }}</small></span></td>
        <td data-etiquette="Double authentification">
          @if ($x->deux_facteurs_actif_le)<span class="indicateur ok"><x-icone nom="bouclier" taille="15" />Active</span>
          @elseif (\App\Support\DeuxFacteurs::obligatoire($x))<span class="indicateur alerte"><x-icone nom="bouclier" taille="15" />Obligatoire, pas encore active</span>
          @else<span class="indicateur"><x-icone nom="bouclier" taille="15" />Facultative</span>@endif
        </td>
        <td data-etiquette="Prochaine connexion">
          @forelse ($afaire[$x->id] as $etape)<span class="etape-attendue">{{ $etape }}</span>
          @empty<span class="note">{{ $x->actif ? 'Rien à faire' : '—' }}</span>@endforelse
        </td>
        <td data-etiquette="Statut">@if ($x->actif)<span class="statut-point actif">Actif</span>@else<span class="statut-point">Désactivé</span>@endif</td>
        <td class="actions-ligne"><button type="button" class="btn-icone" data-ouvrir="utilisateur-{{ $x->id }}" aria-label="Modifier le compte de {{ $x->name }}" title="Modifier"><x-icone nom="crayon" taille="17" /></button></td>
      </tr>
      @endforeach
      <tr class="aucun-resultat" hidden><td colspan="6"><span class="note">Aucun utilisateur ne correspond à votre recherche.</span></td></tr>
      </tbody>
    </table>
  </div>
</section>

{{-- Modification d'un compte : un panneau par utilisateur, rouvert automatiquement si l'enregistrement est refusé --}}
@foreach ($utilisateurs as $x)
<x-panneau id="utilisateur-{{ $x->id }}" titre="Modifier le compte">
  <form method="post" action="/admin/utilisateurs/{{ $x->id }}" data-compte-admin="{{ $x->role === 'admin' ? 1 : 0 }}" data-role="{{ $x->role }}" data-actif="{{ $x->actif ? 1 : 0 }}">@csrf<input type="hidden" name="_panneau" value="utilisateur-{{ $x->id }}">
    <div class="champs-panneau">
      <div class="personne grande">
        <x-initiales :nom="$x->name" taille="grand" />
        <span><b>{{ $x->name }}</b><small>{{ $x->email }}</small></span>
      </div>
      <label>Prénom et nom<input name="name" value="{{ $x->name }}" required></label>
      <div class="champs">
        <label>Profil<select name="role">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($x->role === $k)>{{ $v }}</option>@endforeach</select></label>
        <label>Service<select name="departement_id"><option value="">Aucun</option>@foreach ($departements as $dep)<option value="{{ $dep->id }}" @selected($x->departement_id === $dep->id)>{{ $dep->nom }}</option>@endforeach</select></label>
      </div>
      <label class="option encadree"><span class="option-texte"><b>Compte actif</b><small>Désactivé, le compte ne peut plus se connecter et la personne est déconnectée de tous ses appareils. Son historique est conservé.</small></span><input type="checkbox" class="interrupteur" name="actif" value="1" @checked($x->actif)></label>
      <label>Nouveau mot de passe<input type="password" name="password" autocomplete="new-password" minlength="10" placeholder="Laisser vide pour ne pas le changer"><small class="note">10 caractères minimum, avec des lettres et des chiffres. La personne devra se reconnecter.</small></label>
      <div class="bloc-panneau">
        <h3>Double authentification</h3>
        @if ($x->deux_facteurs_actif_le)
          <p class="note">Active depuis le {{ $x->deux_facteurs_actif_le->format('d/m/Y') }}.</p>
          @if ($x->id !== auth()->id())
          <p class="note">Si la personne a perdu son téléphone, réinitialisez-la : elle la configurera de nouveau à sa prochaine connexion.</p>
          <button class="btn danger petit" form="reinitialiser-2fa-{{ $x->id }}">Réinitialiser la double authentification</button>
          @endif
        @elseif (\App\Support\DeuxFacteurs::obligatoire($x))
          <p class="note">Obligatoire pour ce profil : elle sera demandée à la prochaine connexion.</p>
        @else
          <p class="note">Facultative pour ce profil. La personne peut l'activer depuis sa page Ma sécurité.</p>
        @endif
      </div>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer les modifications</button></div>
  </form>
  @if ($x->deux_facteurs_actif_le && $x->id !== auth()->id())
  <form id="reinitialiser-2fa-{{ $x->id }}" method="post" action="/admin/utilisateurs/{{ $x->id }}/reinitialiser-2fa" data-confirmer="Réinitialiser la double authentification de {{ $x->name }} (téléphone perdu) ?" hidden>@csrf</form>
  @endif
</x-panneau>
@endforeach

<x-panneau id="nouvel-utilisateur" titre="Ajouter un utilisateur">
  <form method="post" action="/admin/utilisateurs" data-compte-admin="0" data-role="" data-actif="1" data-creation>@csrf<input type="hidden" name="_panneau" value="nouvel-utilisateur">
    <div class="champs-panneau">
      <label>Prénom et nom<input name="name" value="{{ old('_panneau') === 'nouvel-utilisateur' ? old('name') : '' }}" required placeholder="Ex. : Grâce Mbuyi"></label>
      <label>E-mail professionnel<input type="email" name="email" value="{{ old('_panneau') === 'nouvel-utilisateur' ? old('email') : '' }}" required placeholder="prenom.nom@exemple.cd"><small class="note">Sert d'identifiant de connexion.</small></label>
      <div class="champs">
        <label>Profil<select name="role">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected(old('_panneau') === 'nouvel-utilisateur' && old('role') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label>Service<select name="departement_id"><option value="">Aucun</option>@foreach ($departements as $dep)<option value="{{ $dep->id }}">{{ $dep->nom }}</option>@endforeach</select></label>
      </div>
      <label>Mot de passe provisoire<input type="password" name="password" required minlength="10" autocomplete="new-password"><small class="note">10 caractères minimum, avec des lettres et des chiffres. Transmettez-le en main propre ; la personne pourra le changer dans Ma sécurité.</small></label>
      <p class="note">La double authentification sera demandée à la première connexion @if ($params['deux_facteurs_tous'] === '1')pour tous les profils.@else pour les profils Direction, Caissier / Financier et Administrateur.@endif</p>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Créer le compte</button></div>
  </form>
</x-panneau>
{{-- Services internes (organigramme) : liste lisible, modification et création dans un panneau --}}
<section class="carte liste equipe-carte" aria-labelledby="titre-services">
  <div class="equipe-tete">
    <div>
      <h2 id="titre-services">Services de l'entreprise</h2>
      <p class="note">Un courrier transmis à un service revient à son chef, qui l'annote et le confie à un membre. À ne pas confondre avec le catalogue des services vendus, plus bas.</p>
    </div>
    <button type="button" class="btn clair" data-ouvrir="nouveau-service"><x-icone nom="plus" taille="17" />Nouveau service</button>
  </div>
  <div class="defile">
    <table class="en-cartes equipe">
      <thead><tr><th>Service</th><th>Chef de service</th><th class="n">Membres</th><th>Statut</th><th><span class="visuellement-cache">Actions</span></th></tr></thead>
      <tbody>
      @forelse ($departements as $dep)
      <tr @class(['inactif' => ! $dep->actif]) data-ouvrir="service-{{ $dep->id }}">
        <td><b class="nom-service">{{ $dep->nom }}</b></td>
        <td data-etiquette="Chef de service">
          @if ($dep->responsable)<span class="personne compacte"><x-initiales :nom="$dep->responsable->name" /><span>{{ $dep->responsable->name }}</span></span>
          @else<span class="note">Aucun chef désigné</span>@endif
        </td>
        <td class="n" data-etiquette="Membres">{{ $dep->membres_count }}</td>
        <td data-etiquette="Statut">@if ($dep->actif)<span class="statut-point actif">Actif</span>@else<span class="statut-point">Inactif</span>@endif</td>
        <td class="actions-ligne"><button type="button" class="btn-icone" data-ouvrir="service-{{ $dep->id }}" aria-label="Modifier le service {{ $dep->nom }}" title="Modifier"><x-icone nom="crayon" taille="17" /></button></td>
      </tr>
      @empty
      <tr><td colspan="5"><span class="note">Aucun service. Créez par exemple Direction générale, Commercial, Technique, Finances, Secrétariat.</span></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</section>

@foreach ($departements as $dep)
<x-panneau id="service-{{ $dep->id }}" titre="Modifier le service">
  <form method="post" action="/admin/departements/{{ $dep->id }}">@csrf<input type="hidden" name="_panneau" value="service-{{ $dep->id }}">
    <div class="champs-panneau">
      <label>Nom du service<input name="nom" value="{{ old('_panneau') === 'service-'.$dep->id ? old('nom') : $dep->nom }}" required></label>
      <label>Chef de service<select name="responsable_id"><option value="">Aucun</option>@foreach ($actifs as $x)<option value="{{ $x->id }}" @selected($dep->responsable_id === $x->id)>{{ $x->name }}</option>@endforeach</select>
        <small class="note">Il reçoit les courriers transmis au service. S'il n'a pas encore de service, il est rattaché à celui-ci.</small></label>
      <label class="option encadree"><span class="option-texte"><b>Service actif</b><small>Un service inactif n'est plus proposé pour transmettre un courrier. Ses membres restent rattachés.</small></span><input type="checkbox" class="interrupteur" name="actif" value="1" @checked($dep->actif)></label>
      <p class="note">{{ pluriel($dep->membres_count, 'membre(s)') }}. Le rattachement d'une personne se change dans sa fiche, liste des utilisateurs.</p>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>
@endforeach

<x-panneau id="nouveau-service" titre="Nouveau service">
  <form method="post" action="/admin/departements">@csrf<input type="hidden" name="_panneau" value="nouveau-service">
    <div class="champs-panneau">
      <label>Nom du service<input name="nom" value="{{ old('_panneau') === 'nouveau-service' ? old('nom') : '' }}" placeholder="Ex. : Technique" required></label>
      <label>Chef de service<select name="responsable_id"><option value="">Aucun pour l'instant</option>@foreach ($actifs as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select>
        <small class="note">Il reçoit les courriers transmis au service. Rattachez ensuite les autres membres depuis leur fiche.</small></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Créer le service</button></div>
  </form>
</x-panneau>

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
