{{-- Administration : utilisateurs, services internes, paramètres, catalogue de services, catégories. AdminController::index. --}}
@extends('layouts.app')
@section('titre', 'Administration')
@section('contenu')
@php $alertePhp = \App\Support\VersionPhp::alerte(); @endphp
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
<div class="entete"><div><h1>Administration</h1><p>Comptes, organisation et réglages de {{ $params['entreprise'] ?: "l'entreprise" }}.</p></div></div>
{{-- Version de PHP du serveur : un rappel discret ici, le détail dans l'onglet Système --}}
@if ($alertePhp)<div class="message danger rappel-systeme" role="alert" data-masque-sur-onglet="systeme"><x-icone nom="alerte" taille="18" /><span>Le serveur utilise une version de PHP qui a des failles de sécurité connues. <a href="#systeme" data-aller-onglet="systeme">Voir le détail</a></span></div>@endif

{{-- Onglets : une seule page, chaque sujet affiché à part ; le dernier onglet ouvert est rouvert après un enregistrement --}}
<nav class="onglets onglets-admin" aria-label="Sections de l'administration">
  <a href="#utilisateurs" data-onglet-lien="utilisateurs">Utilisateurs <span class="badge">{{ $utilisateurs->count() }}</span></a>
  <a href="#services" data-onglet-lien="services">Services internes <span class="badge">{{ $departements->count() }}</span></a>
  <a href="#entreprise" data-onglet-lien="entreprise">Entreprise</a>
  <a href="#catalogue" data-onglet-lien="catalogue">Catalogue et catégories</a>
  <a href="#systeme" data-onglet-lien="systeme">Système @if ($alertePhp)<span class="point-alerte"><span class="visuellement-cache">(un point à corriger)</span></span>@endif</a>
</nav>

<section class="carte liste equipe-carte" aria-labelledby="titre-utilisateurs" data-liste-filtrable data-onglet="utilisateurs">
  <h2 id="titre-utilisateurs" class="visuellement-cache">Utilisateurs</h2>
  <div class="equipe-outils">
    <label class="recherche-liste"><x-icone nom="recherche" taille="17" /><span class="visuellement-cache">Rechercher un utilisateur</span>
      <input type="search" data-filtre-texte placeholder="Rechercher par nom, e-mail, profil ou service" autocomplete="off"></label>
    <div class="segments filtres-etat" role="group" aria-label="Afficher">
      <button type="button" data-filtre-etat="" aria-pressed="true">Tous <span>{{ $utilisateurs->count() }}</span></button>
      @if ($nbAFaire)<button type="button" data-filtre-etat="a-faire" aria-pressed="false">À compléter <span>{{ $nbAFaire }}</span></button>@endif
      @if ($nbInactifs)<button type="button" data-filtre-etat="inactif" aria-pressed="false">Désactivés <span>{{ $nbInactifs }}</span></button>@endif
    </div>
    <button type="button" class="btn" data-ouvrir="nouvel-utilisateur"><x-icone nom="plus" taille="17" />Ajouter un utilisateur</button>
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
<section class="carte liste equipe-carte" aria-labelledby="titre-services" data-onglet="services">
  <div class="equipe-tete">
    <div>
      <h2 id="titre-services">Services de l'entreprise</h2>
      <p class="note">Un courrier transmis à un service revient à son chef, qui l'annote et le confie à un membre. Les services vendus aux clients sont dans l'onglet Catalogue.</p>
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

{{-- Paramètres de l'entreprise : un seul formulaire, présenté en sections (explication à gauche, champs à droite) --}}
<form method="post" action="/admin/parametres" class="parametres" data-suivi-modifs aria-labelledby="titre-parametres" data-onglet="entreprise">@csrf
  <div class="titre-bloc"><h2 id="titre-parametres">Paramètres de l'entreprise</h2><p class="note">Valables pour toute l'équipe, sur le web et dans l'application mobile.</p></div>
  <div class="reglages">
    <section class="reglage" aria-labelledby="titre-identite">
      <div class="reglage-intro"><h3 id="titre-identite">Identité</h3><p>Coordonnées imprimées en tête et en pied des devis, factures et reçus.</p></div>
      <div class="reglage-carte"><div class="reglage-corps champs">
        <label class="large">Nom de l'entreprise<input name="entreprise" value="{{ $params['entreprise'] }}" required placeholder="Ex. : Shalom Ekenge Services"></label>
        <label class="large">Adresse<input name="adresse" value="{{ $params['adresse'] }}" placeholder="Avenue, numéro, quartier, ville"></label>
        <label>Téléphone<input name="telephone" value="{{ $params['telephone'] }}" inputmode="tel" placeholder="+243 81 000 0000"></label>
        <label>E-mail<input type="email" name="email" value="{{ $params['email'] }}" placeholder="contact@exemple.cd"></label>
        <label class="large">Mentions légales<textarea name="mentions" rows="3" placeholder="RCCM, numéro d'impôt, coordonnées bancaires">{{ $params['mentions'] }}</textarea><small class="note">En bas de chaque devis et facture.</small></label>
      </div></div>
    </section>

    <section class="reglage" aria-labelledby="titre-espace-client">
      <div class="reglage-intro"><h3 id="titre-espace-client">Espace client</h3><p>Vos clients suivent leurs projets uniquement dans l'application mobile.</p></div>
      <div class="reglage-carte"><div class="reglage-corps champs">
        <label class="large">Lien de téléchargement de l'application<input type="url" name="lien_application" value="{{ $params['lien_application'] }}" placeholder="https://… (Play Store ou fichier APK)">
          <small class="note">Donné aux clients dans l'e-mail d'invitation et sur la page « Espace client » du site.</small></label>
      </div></div>
    </section>

    <section class="reglage" aria-labelledby="titre-facturation">
      <div class="reglage-intro"><h3 id="titre-facturation">Devis et factures</h3><p>Valeurs proposées à la création d'un document. Le délai et l'acompte se changent aussi client par client.</p></div>
      <div class="reglage-carte"><div class="reglage-corps champs">
        <label>Délai de paiement<span class="champ-unite"><input type="number" name="delai_paiement_jours" value="{{ $params['delai_paiement_jours'] }}" min="0" max="365" required><span>jours</span></span></label>
        <label>Validité des devis<span class="champ-unite"><input type="number" name="validite_devis_jours" value="{{ $params['validite_devis_jours'] }}" min="1" max="365" required><span>jours</span></span></label>
        <label>Acompte à la commande<span class="champ-unite"><input type="number" name="acompte_pct" value="{{ $params['acompte_pct'] }}" min="0" max="100" step="any" required><span>%</span></span>
          <small class="note">Facturé quand une affaire est gagnée, le solde à la livraison. 0 : tout à la livraison.</small></label>
        <label>Taux de change par défaut<span class="champ-unite"><span class="avant">1 USD =</span><input name="taux_defaut" value="{{ $params['taux_defaut'] }}" required><span>CDF</span></span></label>
        <label class="large">Catégorie des paiements de factures<select name="categorie_encaissement">
          @foreach ($categories->where('sens', 'recette') as $c)<option value="{{ $c->id }}" @selected((int) $params['categorie_encaissement'] === $c->id || (! $params['categorie_encaissement'] && $c->id === \App\Support\Caisse::categorieEncaissement()))>{{ $c->nom }}</option>@endforeach
        </select><small class="note">Classe dans les rapports les encaissements enregistrés depuis une facture.</small></label>
      </div></div>
    </section>

    <section class="reglage" aria-labelledby="titre-depenses">
      <div class="reglage-intro"><h3 id="titre-depenses">Dépenses</h3><p>Par défaut, celui qui demande une dépense ne la valide pas et ne la décaisse pas ; celui qui l'approuve ne la décaisse pas. N'assouplissez que si l'équipe est trop petite.</p></div>
      <div class="reglage-carte">
        <div class="reglage-corps"><label class="champ-court">Seuil de validation<span class="champ-unite"><input name="seuil_validation_usd" value="{{ $params['seuil_validation_usd'] }}" required><span>USD</span></span>
          <small class="note">Au-delà de ce montant, une demande de dépense doit être approuvée.</small></label></div>
        <div class="interrupteurs">
          <label class="option"><span class="option-texte"><b>Le caissier peut décaisser sa propre demande</b><small>Une fois approuvée par quelqu'un d'autre. Pour une entreprise à un seul caissier.</small></span>
            <input type="checkbox" class="interrupteur" name="caissier_decaisse_sa_demande" value="1" @checked($params['caissier_decaisse_sa_demande'] === '1')></label>
          <label class="option"><span class="option-texte"><b>Celui qui approuve peut aussi décaisser</b><small>La même personne valide puis paie la dépense.</small></span>
            <input type="checkbox" class="interrupteur" name="valideur_peut_decaisser" value="1" @checked($params['valideur_peut_decaisser'] === '1')></label>
          <label class="option"><span class="option-texte"><b>Justificatif obligatoire pour les décaissements directs</b><small>Facture, reçu ou photo pour toute sortie saisie en trésorerie hors demande. Ces sorties figurent chaque matin dans le récapitulatif de la direction.</small></span>
            <input type="checkbox" class="interrupteur" name="justificatif_sorties_directes" value="1" @checked($params['justificatif_sorties_directes'] === '1')></label>
        </div>
      </div>
    </section>

    <section class="reglage" aria-labelledby="titre-comptes">
      <div class="reglage-intro"><h3 id="titre-comptes">Sécurité des comptes</h3><p>S'applique à tous les utilisateurs, sur le web et dans l'application mobile.</p></div>
      <div class="reglage-carte">
        <div class="reglage-corps"><label class="champ-court">Déconnexion après inactivité<span class="champ-unite"><input type="number" name="inactivite_minutes" min="5" max="480" value="{{ $params['inactivite_minutes'] }}" required><span>minutes</span></span></label></div>
        <div class="interrupteurs">
          <label class="option"><span class="option-texte"><b>Double authentification pour tous les profils</b><small>Sinon, elle n'est obligatoire que pour la direction, la caisse et l'administration.</small></span>
            <input type="checkbox" class="interrupteur" name="deux_facteurs_tous" value="1" @checked($params['deux_facteurs_tous'] === '1')></label>
        </div>
      </div>
    </section>
  </div>
  <div class="barre-enregistrement">
    <span data-etat-modifs data-repos="Les paramètres s'appliquent dès l'enregistrement.">Les paramètres s'appliquent dès l'enregistrement.</span>
    <button class="btn">Enregistrer les paramètres</button>
  </div>
</form>

<div class="deux" data-onglet="catalogue">
  <section class="carte liste equipe-carte" aria-labelledby="titre-catalogue">
    <div class="equipe-tete"><div><h2 id="titre-catalogue">Catalogue de services</h2><p class="note">Proposés sur les devis et factures, avec leur prix habituel.</p></div></div>
    <table class="equipe">
      <tbody>@forelse ($services as $s)<tr><td>{{ $s->nom }}</td><td class="n">{{ fmt($s->prix, $s->devise) }}</td></tr>@empty <tr><td><span class="note">Catalogue vide : ajoutez votre premier service ci-dessous.</span></td></tr>@endforelse</tbody>
    </table>
    <form class="ajout-ligne" method="post" action="/admin/services">@csrf
      <label class="large">Service<input name="nom" required placeholder="Ex. : Installation réseau"></label>
      <label>Prix<input name="prix" inputmode="decimal" required placeholder="0,00"></label>
      <label>Devise<select name="devise"><option>USD</option><option>CDF</option></select></label>
      <button class="btn clair"><x-icone nom="plus" taille="17" />Ajouter</button>
    </form>
  </section>
  <section class="carte liste equipe-carte" aria-labelledby="titre-categories">
    <div class="equipe-tete"><div><h2 id="titre-categories">Catégories de recettes et de dépenses</h2><p class="note">Classent les opérations de trésorerie dans les rapports.</p></div></div>
    <div class="categories">
      <div><h3>Recettes</h3><p>@foreach ($categories->where('sens', 'recette') as $c)<span class="badge ok">{{ $c->nom }}</span> @endforeach</p></div>
      <div><h3>Dépenses</h3><p>@foreach ($categories->where('sens', '!=', 'recette') as $c)<span class="badge">{{ $c->nom }}</span> @endforeach</p></div>
    </div>
    <form class="ajout-ligne" method="post" action="/admin/categories">@csrf
      <label class="large">Nouvelle catégorie<input name="nom" required placeholder="Ex. : Carburant"></label>
      <label>Sens<select name="sens"><option value="depense">Dépense</option><option value="recette">Recette</option></select></label>
      <button class="btn clair"><x-icone nom="plus" taille="17" />Ajouter</button>
    </form>
  </section>
</div>
{{-- Système : état du serveur et des envois --}}
<section class="carte liste equipe-carte" aria-labelledby="titre-systeme" data-onglet="systeme">
  <div class="equipe-tete"><div><h2 id="titre-systeme" class="visuellement-cache">Système</h2><p class="note">État du serveur et des envois. À vérifier après chaque changement chez l'hébergeur.</p></div></div>
  <div class="rangee">
    <span @class(['rangee-icone', 'danger' => $alertePhp, 'ok' => ! $alertePhp])><x-icone nom="{{ $alertePhp ? 'alerte' : 'bouclier' }}" taille="20" /></span>
    <div class="rangee-texte"><b>Version de PHP</b><small>{{ $alertePhp ?? 'PHP '.PHP_VERSION.' : aucune faille de sécurité connue.' }}</small></div>
    @if ($alertePhp)<span class="badge danger">À mettre à jour</span>@else<span class="badge ok">À jour</span>@endif
  </div>
  <div class="rangee">
    <span @class(['rangee-icone', 'ok' => \App\Support\WhatsApp::configure()])><x-icone nom="message" taille="20" /></span>
    <div class="rangee-texte"><b>WhatsApp</b><small>@if (\App\Support\WhatsApp::configure())Branché : les notifications partent sur WhatsApp.@else Pas encore branché : les messages sont seulement écrits dans le journal du serveur.@endif {{ pluriel($utilisateurs->where('notifications_whatsapp', true)->count(), 'utilisateur(s) abonné(s)') }}.</small></div>
    @if (\App\Support\WhatsApp::configure())<span class="badge ok">Branché</span>@else<span class="badge alerte">Mode journal</span>@endif
  </div>
  <div class="rangee">
    <span class="rangee-icone"><x-icone nom="courriel" taille="20" /></span>
    <div class="rangee-texte"><b>E-mails</b><small>Un message d'essai part vers votre adresse, pour vérifier que les e-mails sortent bien du serveur.</small></div>
    <form method="post" action="/admin/email-test">@csrf<button class="btn clair petit">Envoyer un e-mail de test</button></form>
  </div>
  <div class="rangee">
    <span class="rangee-icone"><x-icone nom="telecharger" taille="20" /></span>
    <div class="rangee-texte"><b>Sauvegardes</b><small>Copies de la base de données et des pièces jointes, à télécharger et à garder hors du serveur.</small></div>
    <a class="btn clair petit" href="/admin/sauvegardes">Gérer les sauvegardes</a>
  </div>
</section>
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
