{{-- Programme de prospection d'un commercial : le mois en semaines et en jours, objectifs, actions en retard. ProspectionController::index. --}}
@extends('layouts.app')
@section('titre', 'Programme de prospection')
@use('App\Support\Prospection')
@php
  $precedent = $mois->copy()->subMonth()->format('Y-m');
  $suivant = $mois->copy()->addMonth()->format('Y-m');
  $lien = fn ($m) => '/prospection?'.http_build_query(array_filter(['commercial' => $commercial->id !== auth()->id() ? $commercial->id : null, 'mois' => $m]));
  $mien = $commercial->id === auth()->id();
  $jauge = fn ($fait, $objectif) => $objectif > 0 ? min(100, (int) round($fait * 100 / $objectif)) : 0;
  $badge = fn ($a) => $a->statut === 'Faite' ? 'ok' : ($a->statut === 'Annulée' ? '' : ($a->enRetard() ? 'danger' : 'marque'));
  $valeurs = fn ($a) => ['action' => '/prospection/actions/'.$a->id, 'date' => $a->date->toDateString(), 'heure' => $a->heure, 'type' => $a->type,
      'tiers_id' => $a->tiers_id, 'cible' => $a->cible, 'objectif' => $a->objectif, 'resume' => $a->resume().' — '.Prospection::libelleJour($a->date)];
@endphp
@section('contenu')
<div class="entete">
  <div>
    <h1>Programme de prospection</h1>
    <p>{{ $mien ? 'Votre programme' : 'Programme de '.$commercial->name }} pour {{ Prospection::libelleMois($mois) }}, semaine par semaine. Un rappel du programme du jour et du lendemain est envoyé chaque matin à 7 h.</p>
  </div>
  <div class="actions">
    @if ($commerciaux->count() > 1)
      <form class="ligne" method="get"><input type="hidden" name="mois" value="{{ $mois->format('Y-m') }}">
        <label class="etroit" style="flex-basis:220px">Commercial<select name="commercial" onchange="this.form.submit()">@foreach ($commerciaux as $c)<option value="{{ $c->id }}" @selected($c->id === $commercial->id)>{{ $c->name }}</option>@endforeach</select></label>
        <noscript><button class="btn clair">Afficher</button></noscript>
      </form>
    @endif
  </div>
</div>

<nav class="actions" aria-label="Changer de mois" style="margin-bottom:16px;align-items:center">
  <a class="btn clair petit" href="{{ $lien($precedent) }}" aria-label="Mois précédent">‹ {{ Prospection::MOIS[$mois->copy()->subMonth()->month - 1] }}</a>
  <strong style="font-family:var(--titres);font-size:1.1rem;min-width:150px;text-align:center">{{ Prospection::libelleMois($mois) }}</strong>
  <a class="btn clair petit" href="{{ $lien($suivant) }}" aria-label="Mois suivant">{{ Prospection::MOIS[$mois->copy()->addMonth()->month - 1] }} ›</a>
  @unless ($mois->isSameMonth(today()))<a class="lien-discret" href="{{ $lien(null) }}">Revenir à ce mois</a>@endunless
</nav>

<section class="kpis" aria-label="Objectifs du mois">
  @foreach (['visites' => 'Visites et rendez-vous faits', 'appels' => 'Appels et relances faits', 'prospects' => 'Nouveaux prospects enregistrés'] as $cle => $titre)
    <div class="kpi">
      <p class="etiquette">{{ $titre }}</p>
      <div class="chiffre">{{ $bilan[$cle]['fait'] }} @if ($bilan[$cle]['objectif'])<small>/ {{ $bilan[$cle]['objectif'] }}</small>@endif</div>
      @if ($bilan[$cle]['objectif'])
        <div class="barre-av" style="margin-top:8px" role="img" aria-label="{{ $jauge($bilan[$cle]['fait'], $bilan[$cle]['objectif']) }} % de l'objectif"><span style="width:{{ $jauge($bilan[$cle]['fait'], $bilan[$cle]['objectif']) }}%"></span></div>
      @else
        <span class="tendance neutre">Pas d'objectif fixé</span>
      @endif
    </div>
  @endforeach
  <div class="kpi">
    <p class="etiquette">Actions du mois</p>
    <div class="chiffre">{{ $bilan['actions']['faites'] }} <small>/ {{ $bilan['actions']['prevues'] }} faites</small></div>
    <span class="tendance {{ $bilan['actions']['en_retard'] ? 'mauvais' : 'neutre' }}">{{ $bilan['actions']['en_retard'] ? pluriel($bilan['actions']['en_retard'], 'action(s) en retard') : 'Aucune action en retard' }}</span>
  </div>
</section>

<div class="carte" style="margin-bottom:16px">
  <div class="carte-tete">
    <h2>Orientations du mois</h2>
    @if ($modifiable)<button type="button" class="btn clair petit" data-ouvrir="objectifs"><x-icone nom="crayon" taille="16" /> Objectifs et orientations</button>@endif
  </div>
  @if ($programme->orientations)
    <p style="white-space:pre-line;margin:0">{{ $programme->orientations }}</p>
  @else
    <p class="note" style="margin:0">Aucune orientation notée. Indiquez les quartiers, les secteurs ou les offres à travailler ce mois-ci{{ $modifiable ? '' : ' (la direction ou le commercial peuvent les noter)' }}.</p>
  @endif
</div>

@if ($retard->isNotEmpty())
  <div class="carte" style="margin-bottom:16px;border-color:var(--danger)">
    <div class="carte-tete"><h2>En retard des mois précédents <span class="badge danger">{{ $retard->count() }}</span></h2></div>
    @include('prospection._actions', ['liste' => $retard, 'avecDate' => true])
  </div>
@endif

@foreach ($semaines as $s)
  @php
    $nb = collect($s['jours'])->sum(fn ($j) => ($actions[$j->toDateString()] ?? collect())->count());
    $encours = today()->between($s['debut'], $s['fin']);
    // Jours passés sans rien, et week-ends vides quand on ne peut rien y ajouter : masqués
    $vides = fn ($j) => ($actions[$j->toDateString()] ?? collect())->isEmpty() && ($relances[$j->toDateString()] ?? collect())->isEmpty();
    $affiches = collect($s['jours'])->reject(fn ($j) => $vides($j) && ($j->lt(today()) || ($j->isWeekend() && ! $modifiable)));
  @endphp
  <section class="carte" style="margin-bottom:16px" aria-labelledby="sem-{{ $s['numero'] }}" @if ($encours) data-semaine-courante @endif>
    <div class="carte-tete">
      <h2 id="sem-{{ $s['numero'] }}">Semaine {{ $s['numero'] }} <span class="note" style="font-weight:500">· du {{ $s['debut']->day }} au {{ $s['fin']->day }} {{ Prospection::MOIS[$s['fin']->month - 1] }}</span> @if ($encours)<span class="badge marque">Cette semaine</span>@endif</h2>
      <span class="note">{{ $nb ? pluriel($nb, 'action(s)') : 'Rien de prévu' }}</span>
    </div>
    <div class="jours-prospection">
      @if ($affiches->isEmpty())<p class="note" style="margin:0">Rien n'était prévu cette semaine.</p>@endif
      @foreach ($affiches as $j)
        @php
          $cle = $j->toDateString();
          $liste = $actions[$cle] ?? collect();
          $rel = $relances[$cle] ?? collect();
          $weekend = $j->isWeekend();
          $passe = $j->lt(today());
        @endphp
        <div class="jour-prospection {{ $j->isToday() ? 'aujourdhui' : '' }} {{ $weekend ? 'weekend' : '' }}" id="j-{{ $cle }}">
          <div class="jour-tete">
            <h3>{{ ucfirst(Prospection::libelleJour($j)) }} @if ($j->isToday())<span class="badge marque">Aujourd'hui</span>@elseif ($j->isTomorrow())<span class="badge">Demain</span>@endif</h3>
            @if ($modifiable && ! $passe)
              <button type="button" class="btn clair petit" data-ouvrir="ajouter" data-valeurs='@json(['date' => $cle, 'resume' => ucfirst(Prospection::libelleJour($j))])'><x-icone nom="plus" taille="16" /> Ajouter</button>
            @endif
          </div>
          @if ($liste->isEmpty() && $rel->isEmpty())
            <p class="note" style="margin:4px 0 0">{{ $weekend ? 'Week-end' : 'Rien de prévu pour l\'instant.' }}</p>
          @else
            @include('prospection._actions', ['liste' => $liste, 'avecDate' => false])
            @foreach ($rel as $x)
              <div class="action-prospection">
                <span class="action-heure"></span>
                <div class="action-texte">
                  <span class="badge alerte">Relance</span> <b>{{ $x->libelle }}</b>
                  @if ($x->tiers)<a href="/prospects/{{ $x->tiers_id }}">{{ $x->tiers->nom }}</a>@endif
                  <span class="note">· planifiée depuis la fiche du prospect</span>
                </div>
              </div>
            @endforeach
          @endif
        </div>
      @endforeach
    </div>
  </section>
@endforeach

@if ($modifiable)
<x-panneau id="ajouter" titre="Ajouter au programme">
  <form method="post" action="/prospection/actions">@csrf<input type="hidden" name="_panneau" value="ajouter"><input type="hidden" name="commercial" value="{{ $commercial->id }}">
    <p class="note" data-valeur="resume" style="margin-top:0"></p>
    <div class="champs-panneau">
      @include('prospection._champs', ['min' => today()->toDateString()])
      <label>Répéter<select name="repeter">@foreach (Prospection::REPETITIONS as $k => $l)<option value="{{ $k }}" @selected(old('repeter') === $k)>{{ $l }}</option>@endforeach</select>
        <span class="note">Pour une tournée régulière : chaque jour ouvré de la semaine choisie, ou le même jour chaque semaine du mois.</span></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Ajouter</button></div>
  </form>
</x-panneau>

<x-panneau id="modifier-action" titre="Modifier ou reporter">
  <form method="post" action="{{ old('_action', '/prospection') }}">@csrf<input type="hidden" name="_panneau" value="modifier-action"><input type="hidden" name="_action" value="{{ old('_action') }}">
    <p class="note" data-valeur="resume" style="margin-top:0"></p>
    <div class="champs-panneau">@include('prospection._champs', ['min' => today()->toDateString()])</div>
    <p class="note">Changer la date compte comme un report : le nombre de reports est suivi.</p>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>

<x-panneau id="faite" titre="Action faite">
  <form method="post" action="{{ old('_action', '/prospection') }}">@csrf<input type="hidden" name="_panneau" value="faite"><input type="hidden" name="_action" value="{{ old('_action') }}">
    <p class="note" data-valeur="resume" style="margin-top:0"></p>
    <div class="champs-panneau">
      <label>Compte rendu<textarea name="compte_rendu" rows="6" placeholder="Qui avez-vous rencontré, ce qui a été dit, la suite à donner…" required>{{ old('compte_rendu') }}</textarea>
        <span class="note">Si l'action vise un prospect enregistré, le compte rendu est aussi noté dans les échanges de sa fiche.</span></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Marquer comme faite</button></div>
  </form>
</x-panneau>

<x-panneau id="objectifs" titre="Objectifs de {{ Prospection::libelleMois($mois) }}">
  <form method="post" action="/prospection/objectifs">@csrf<input type="hidden" name="_panneau" value="objectifs"><input type="hidden" name="commercial" value="{{ $commercial->id }}"><input type="hidden" name="mois" value="{{ $mois->format('Y-m') }}">
    <div class="champs-panneau">
      <div class="champs">
        <label>Visites et rendez-vous<input type="number" name="objectif_visites" min="0" max="999" value="{{ old('objectif_visites', $programme->objectif_visites ?: '') }}" placeholder="0"></label>
        <label>Appels et relances<input type="number" name="objectif_appels" min="0" max="999" value="{{ old('objectif_appels', $programme->objectif_appels ?: '') }}" placeholder="0"></label>
        <label>Nouveaux prospects<input type="number" name="objectif_prospects" min="0" max="999" value="{{ old('objectif_prospects', $programme->objectif_prospects ?: '') }}" placeholder="0"></label>
      </div>
      <label>Orientations<textarea name="orientations" rows="6" placeholder="Ex. : semaine 1 Gombe et Limete, hôtels et banques ; mettre en avant la vidéosurveillance…">{{ old('orientations', $programme->orientations) }}</textarea></label>
    </div>
    <div class="panneau-pied"><button type="button" class="btn clair" data-fermer>Annuler</button><button class="btn">Enregistrer</button></div>
  </form>
</x-panneau>
@endif
@endsection
