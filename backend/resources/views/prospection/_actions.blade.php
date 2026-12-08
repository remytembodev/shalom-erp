{{-- Liste d'actions de prospection d'un jour (ou en retard, avec la date) et leurs boutons. Variables de prospection/index : $liste, $avecDate, $modifiable, $badge, $valeurs. --}}
@foreach ($liste as $a)
  <div class="action-prospection {{ $a->statut === 'Annulée' ? 'annulee' : '' }}">
    <span class="action-heure">{{ $avecDate ? $a->date->format('d/m') : ($a->heure ?? '') }}</span>
    <div class="action-texte">
      <span class="badge {{ $badge($a) }}">{{ $a->enRetard() ? 'En retard' : $a->statut }}</span>
      <b>{{ $a->type }}</b>
      @if ($a->tiers)<a href="/prospects/{{ $a->tiers_id }}">{{ $a->tiers->nom }}</a>@elseif ($a->cible)<span>{{ $a->cible }}</span>@endif
      @if ($avecDate && $a->heure)<span class="note">· {{ $a->heure }}</span>@endif
      @if ($a->reports)<span class="note">· reportée {{ $a->reports }} fois</span>@endif
      @if ($a->objectif)<div class="note">{{ $a->objectif }}</div>@endif
      @if ($a->statut === 'Faite' && $a->compte_rendu)<div class="note" style="white-space:pre-line"><b>Compte rendu :</b> {{ $a->compte_rendu }}</div>@endif
    </div>
    @if ($modifiable)
      <div class="action-boutons">
        @if ($a->statut === 'Prévue')
          @unless ($a->date->isFuture())<button type="button" class="btn petit" data-ouvrir="faite" data-valeurs='@json(['action' => '/prospection/actions/'.$a->id.'/faite', 'resume' => $valeurs($a)['resume']])'><x-icone nom="coche" taille="16" /> Faite</button>@endunless
          <button type="button" class="btn clair petit" data-ouvrir="modifier-action" data-valeurs='@json($valeurs($a))'>{{ $a->enRetard() ? 'Reporter' : 'Modifier' }}</button>
          <form method="post" action="/prospection/actions/{{ $a->id }}/annuler" data-confirmer="L'action restera visible, barrée, dans le programme." data-confirmer-titre="Annuler cette action ?" data-confirmer-bouton="Annuler l'action">@csrf<button class="btn clair petit">Annuler</button></form>
        @else
          <form method="post" action="/prospection/actions/{{ $a->id }}/rouvrir">@csrf<button class="btn tertiaire petit">Remettre au programme</button></form>
        @endif
      </div>
    @endif
  </div>
@endforeach
