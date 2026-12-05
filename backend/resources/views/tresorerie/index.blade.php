{{-- Trésorerie : soldes, flux, à recouvrer, dernières opérations, panneaux de saisie. TresorerieController::index. --}}
@extends('layouts.app')
@section('titre', 'Trésorerie')
@section('fil')<span>Finances</span><span class="sep" aria-hidden="true">›</span><span aria-current="page">Trésorerie</span>@endsection
@section('contenu')
@php
  $ecrire = auth()->user()->peut('tresorerie', 'w');
  // Évolution par rapport au mois précédent ; $hausseBonne indique si une hausse est une bonne nouvelle
  $tendance = function ($actuel, $avant, $hausseBonne = true) use ($precedent) {
    if ($avant <= 0.005) return ['neutre', $actuel > 0 ? 'nouveau ce mois' : 'aucun mouvement'];
    $pct = round(100 * ($actuel - $avant) / $avant);
    if ($pct === 0) return ['neutre', '= stable vs mois dernier'];
    $bon = ($pct > 0) === $hausseBonne;
    return [$bon ? 'bon' : 'mauvais', ($pct > 0 ? '▲ ' : '▼ ').abs($pct).' % vs '.$precedent['libelle']];
  };
  [$tE, $xE] = $tendance($courant['entrees'], $precedent['entrees']);
  [$tS, $xS] = $tendance($courant['sorties'], $precedent['sorties'], false);
  [$tT, $xT] = $tendance($courant['solde'], $precedent['solde']);
@endphp
<div class="entete">
  <div><h1>Trésorerie</h1><p>Taux appliqué : 1 USD = {{ fmt($taux) }} CDF @if ($tauxSaisi)(saisi le {{ jour($tauxSaisi->date) }})@else (taux par défaut)@endif</p></div>
  @if ($ecrire)
  <div class="actions">
    <button type="button" class="btn clair" data-ouvrir="transfert"><x-icone nom="transfert" taille="17" />Transfert</button>
    <details class="deroulant">
      <summary class="btn clair icone-seule" aria-label="Plus d'actions"><x-icone nom="points" taille="18" trait="2" /></summary>
      <div class="deroulant-panneau etroit">
        <button type="button" class="deroulant-lien" data-ouvrir="taux"><x-icone nom="balance" taille="17" />Taux de change du jour</button>
        <button type="button" class="deroulant-lien" data-ouvrir="nouveau-compte"><x-icone nom="plus" taille="17" />Créer un compte</button>
        <a class="deroulant-lien" href="/tresorerie/operations?format=csv"><x-icone nom="telecharger" taille="17" />Exporter le journal</a>
      </div>
    </details>
    <button type="button" class="btn or" data-ouvrir="nouvelle-operation"><x-icone nom="plus" taille="17" trait="2.25" />Nouvelle opération</button>
  </div>
  @endif
</div>
@include('tresorerie._onglets')

<div class="kpis">
  <div class="kpi sombre"><p class="etiquette">Trésorerie totale</p><div class="chiffre">{{ fmt($total) }} <small>USD</small></div><span class="tendance {{ $tT }}">{{ $xT }}</span></div>
  <div class="kpi"><p class="etiquette">Encaissé · {{ $courant['libelle'] }}</p><div class="chiffre">{{ fmt($courant['entrees']) }} <small>USD</small></div><span class="tendance {{ $tE }}">{{ $xE }}</span></div>
  <div class="kpi"><p class="etiquette">Décaissé · {{ $courant['libelle'] }}</p><div class="chiffre">{{ fmt($courant['sorties']) }} <small>USD</small></div><span class="tendance {{ $tS }}">{{ $xS }}</span></div>
  <a class="kpi" href="/tresorerie/echeancier" style="text-decoration:none;color:inherit"><p class="etiquette" title="Les factures en CDF sont converties au taux du jour">À recouvrer · équivalent au taux du jour</p><div class="chiffre">{{ fmt($aRecouvrer) }} <small>USD</small></div><span class="tendance {{ $enRetard > 0 ? 'mauvais' : 'neutre' }}">{{ $enRetard > 0 ? 'dont '.fmt($enRetard).' USD en retard' : 'aucune facture en retard' }}</span></a>
</div>

<section class="carte">
  <div class="graphique-tete">
    <h2>Entrées et sorties · 6 derniers mois</h2>
    <div class="legende"><span><i style="background:#0B1F3A"></i>Entrées</span><span><i style="background:#F28705"></i>Sorties</span><span><i style="height:0;border-top:2px dashed #157347;border-radius:0;width:16px"></i>Solde fin de mois</span></div>
  </div>
  <x-graphique-flux :mois="$mois" />
</section>

<div class="carte-tete" style="margin-top:8px"><h2>Comptes</h2></div>
<div class="comptes">
  @forelse ($comptes as $c)
  <a class="compte-carte" href="/tresorerie/operations?compte={{ $c->id }}">
    <span class="etiquette" style="margin:0">{{ \App\Models\Compte::TYPES[$c->type] }}</span>
    <b>{{ $c->nom }}</b>
    <span class="chiffre">{{ fmt($c->solde()) }} <small>{{ $c->devise }}</small></span>
    <span class="bas">@if ($c->sousSeuil())<span class="badge danger">Sous le seuil de {{ fmt($c->seuil, $c->devise) }}</span>@else<span>Voir le relevé</span>@endif<x-icone nom="droite" taille="16" /></span>
  </a>
  @empty
  <div class="carte" style="grid-column:1/-1"><x-vide icone="portefeuille" titre="Aucun compte de trésorerie" texte="Créez vos caisses, comptes bancaires et comptes mobile money pour commencer.">@if ($ecrire)<button type="button" class="btn clair petit" data-ouvrir="nouveau-compte">Créer un compte</button>@endif</x-vide></div>
  @endforelse
</div>

<div class="carte liste">
  <div class="outils" style="justify-content:space-between"><h2 style="margin:0">Dernières opérations</h2><a class="btn clair petit" href="/tresorerie/operations">Tout le journal<x-icone nom="fleche" taille="15" /></a></div>
  <div class="defile">@include('tresorerie._operations', ['ops' => $recentes])</div>
</div>

@if ($ecrire)
<x-panneau id="nouvelle-operation" titre="Nouvelle opération">
  <form method="post" action="/tresorerie/operations" enctype="multipart/form-data">@csrf<input type="hidden" name="_panneau" value="nouvelle-operation">
    <div class="champs-panneau">
      <fieldset class="choix-segment"><legend>Sens</legend>
        <label><input type="radio" name="sens" value="entree" @checked(old('sens') === 'entree')><span>↓ Encaissement</span></label>
        <label><input type="radio" name="sens" value="sortie" @checked(old('sens', 'sortie') === 'sortie')><span>↑ Décaissement</span></label>
      </fieldset>
      <label>Montant (dans la devise du compte)<input name="montant" value="{{ old('montant') }}" inputmode="decimal" placeholder="0,00" required style="font-size:1.1rem;font-weight:700"></label>
      <label>Libellé<input name="libelle" value="{{ old('libelle') }}" placeholder="Location nacelle · chantier Hôtel" required></label>
      <div class="champs">
        <label>Compte<select name="compte_id" required>@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected(old('compte_id') == $c->id)>{{ $c->nom }} ({{ $c->devise }})</option>@endforeach</select></label>
        <label>Catégorie<select name="categorie_id" required>@foreach ($categories->groupBy('sens') as $sens => $liste)<optgroup label="{{ $sens === 'recette' ? 'Recettes' : 'Dépenses' }}">@foreach ($liste as $c)<option value="{{ $c->id }}" @selected(old('categorie_id') == $c->id)>{{ $c->nom }}</option>@endforeach</optgroup>@endforeach</select></label>
      </div>
      <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" data-raccourcis required></label>
      <label>Justificatif (PDF ou photo){{ \App\Support\Erp::param('justificatif_sorties_directes') === '1' ? ' · obligatoire pour un décaissement' : '' }}<input type="file" name="justificatif" accept=".pdf,image/*" data-aide="Facture, reçu ou photo · 10 Mo max."></label>
      {{-- Projet bien visible : l'opération est imputée au projet (dépenses réelles, marge, budget par poste) --}}
      <div class="champs">
        <label>Projet concerné<select name="projet_id"><option value="">Aucun projet (frais généraux)</option>@foreach ($projets as $p)<option value="{{ $p->id }}" @selected(old('projet_id') == $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
        <label>Poste budgétaire du projet<select name="poste"><option value="">—</option>@foreach (\App\Models\Projet::POSTES as $po)<option @selected(old('poste') === $po)>{{ $po }}</option>@endforeach</select></label>
      </div>
      <details @if (old('tiers_id') || old('mode')) open @endif><summary>Mode de paiement et tiers</summary>
        <div class="champs">
          <label>Mode de paiement<select name="mode"><option value="">—</option>@foreach (\App\Models\Operation::MODES as $m)<option @selected(old('mode') === $m)>{{ $m }}</option>@endforeach</select></label>
          <label>Tiers<x-choix-distant name="tiers_id" liste="tiers" :valeur="old('tiers_id')" :libelle="old('tiers_id') ? \App\Models\Tiers::find(old('tiers_id'))?->nom : null" placeholder="Tapez le nom d'un client ou d'un fournisseur" /></label>
        </div>
      </details>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer l'opération</button></div>
  </form>
</x-panneau>

<x-panneau id="transfert" titre="Transfert entre comptes">
  <form method="post" action="/tresorerie/transferts">@csrf<input type="hidden" name="_panneau" value="transfert">
    <div class="champs-panneau">
      <label>Du compte<select name="de_id">@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected(old('de_id') == $c->id)>{{ $c->nom }} ({{ $c->devise }}) · {{ fmt($c->solde(), $c->devise) }}</option>@endforeach</select></label>
      <label>Vers le compte<select name="vers_id">@foreach ($comptes as $c)<option value="{{ $c->id }}" @selected(old('vers_id') == $c->id)>{{ $c->nom }} ({{ $c->devise }})</option>@endforeach</select></label>
      <div class="champs">
        <label>Montant sorti<input name="montant" value="{{ old('montant') }}" inputmode="decimal" required placeholder="0,00"></label>
        <label>Montant reçu (si change)<input name="montant_recu" value="{{ old('montant_recu') }}" inputmode="decimal" placeholder="Calculé au taux du jour"></label>
      </div>
      <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" data-raccourcis required></label>
      <label>Libellé<input name="libelle" value="{{ old('libelle') }}" placeholder="Approvisionnement de la caisse"></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Transférer</button></div>
  </form>
</x-panneau>

<x-panneau id="taux" titre="Taux de change du jour">
  <form method="post" action="/tresorerie/taux">@csrf<input type="hidden" name="_panneau" value="taux">
    <div class="champs-panneau">
      <label>Date<input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" @unless (auth()->user()->estAdmin()) min="{{ today()->toDateString() }}" @endunless data-raccourcis required></label>
      <label>1 USD = … CDF<input name="usd_cdf" value="{{ old('usd_cdf', $taux) }}" inputmode="decimal" required placeholder="Ex. : 2 800"></label>
      @if (auth()->user()->estAdmin())
      <label class="large">Motif (obligatoire pour corriger une date passée)<input name="motif" value="{{ old('motif') }}" maxlength="250" placeholder="Ex. : taux BCC mal recopié le 3 décembre"></label>
      <p class="note large" style="margin:0">Corriger un taux passé ne change pas les écritures déjà enregistrées ; les rapports recalculés pour cette date l'utiliseront.</p>
      @endif
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer le taux</button></div>
  </form>
</x-panneau>

<x-panneau id="nouveau-compte" titre="Créer un compte de trésorerie">
  <form method="post" action="/tresorerie/comptes">@csrf<input type="hidden" name="_panneau" value="nouveau-compte">
    <div class="champs-panneau">
      <label>Nom<input name="nom" value="{{ old('nom') }}" placeholder="Caisse principale USD" required></label>
      <div class="champs">
        <label>Type<select name="type">@foreach (\App\Models\Compte::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label>Devise<select name="devise"><option>USD</option><option @selected(old('devise') === 'CDF')>CDF</option></select></label>
        <label>Solde d'ouverture<input name="solde_initial" value="{{ old('solde_initial', 0) }}" inputmode="decimal" placeholder="0,00"></label>
        <label>Seuil d'alerte (facultatif)<input name="seuil" value="{{ old('seuil') }}" inputmode="decimal" placeholder="Ex. : 500"></label>
      </div>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Créer le compte</button></div>
  </form>
</x-panneau>
@endif
@endsection
