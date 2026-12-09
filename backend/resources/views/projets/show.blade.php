{{-- Fiche projet : tâches, documents, jalons, budget, matériel prélevé ; montants selon les droits. ProjetController::show ($p, $fin). --}}
@extends('layouts.app')
@section('titre', $p->nom)
@section('contenu')
@php $u = auth()->user(); $voirFinances = $u->peut('finances_projets'); $retards = $p->taches->filter->enRetard(); @endphp
<div class="entete">
  <div><h1>{{ $p->nom }} <span class="badge {{ ['En cours' => 'marque', 'Terminé' => 'ok', 'Suspendu' => 'alerte', 'Annulé' => 'danger'][$p->statut] ?? '' }}">{{ $p->statut }}</span></h1>
    <p>@if ($p->tiers)@if ($p->tiers->visiblePar($u))<a href="/prospects/{{ $p->tiers_id }}">{{ $p->tiers->nom }}</a>@else{{ $p->tiers->nom }}@endif · @endif Chef de projet : {{ $p->chef?->name ?? 'non désigné' }} · {{ jour($p->debut) }} → {{ jour($p->fin) }}</p></div>
  <div class="actions"><a class="btn clair" href="/projets/{{ $p->id }}/gantt"><x-icone nom="calendrier" taille="18" />Gantt</a><a class="btn clair" href="/projets/{{ $p->id }}/kanban">Tableau des tâches</a><a class="btn clair" href="/projets/{{ $p->id }}/rapport">Rapport d'avancement</a></div>
</div>
@if ($fin['alerte'] === 'depasse')<div class="message danger">Le budget du projet est dépassé : {{ fmt($fin['depenses'], $p->devise) }} dépensés pour {{ fmt($fin['budget'], $p->devise) }} prévus.</div>
@elseif ($fin['alerte'])<div class="message alerte">80 % du budget est consommé : {{ fmt($fin['depenses'], $p->devise) }} sur {{ fmt($fin['budget'], $p->devise) }}.</div>@endif
@if ($retards->isNotEmpty())<div class="message alerte">{{ $retards->count() }} {{ $retards->count() > 1 ? 'tâches' : 'tâche' }} en retard : {{ $retards->pluck('titre')->unique()->take(4)->implode(', ') }}{{ $retards->pluck('titre')->unique()->count() > 4 ? '…' : '' }}</div>@endif

@if ($voirFinances)
<div class="grille">
  <div class="carte"><div class="etiquette">Contrat</div><div class="chiffre">{{ fmt($p->montant) }} <small>{{ $p->devise }}</small></div></div>
  <div class="carte"><div class="etiquette">Facturé</div><div class="chiffre">{{ fmt($fin['facture']) }} <small>{{ $p->devise }}</small></div></div>
  <div class="carte"><div class="etiquette">Encaissé</div><div class="chiffre">{{ fmt($fin['encaisse']) }} <small>{{ $p->devise }}</small></div></div>
  <div class="carte"><div class="etiquette">Coûts engagés</div><div class="chiffre">{{ fmt($fin['couts']) }} <small>{{ $p->devise }}</small></div>
    <div class="note">Décaissé {{ fmt($fin['depenses']) }}@if ($fin['a_payer'] > 0) · à payer {{ fmt($fin['a_payer']) }}@endif · budget {{ $fin['budget'] > 0 ? fmt($fin['budget']) : 'non saisi' }}</div></div>
  <div class="carte"><div class="etiquette">Marge prévue</div>
    @if ($fin['marge_prevue'] !== null)<div class="chiffre {{ $fin['marge_prevue'] < 0 ? 'negatif' : '' }}">{{ fmt($fin['marge_prevue']) }} <small>{{ $p->devise }}</small></div>
      <div class="note">contrat − budget @if ($p->montant > 0) · {{ round(100 * $fin['marge_prevue'] / $p->montant) }} %@endif</div>
    @else<div class="chiffre">—</div><div class="note">Saisissez le budget pour la calculer</div>@endif</div>
  <div class="carte"><div class="etiquette">Marge estimée à la fin</div><div class="chiffre {{ $fin['marge_finale'] < 0 ? 'negatif' : '' }}">{{ fmt($fin['marge_finale']) }} <small>{{ $p->devise }}</small></div>
    <div class="note">{{ $fin['couts'] > $fin['budget'] ? 'contrat − coûts engagés (budget dépassé)' : 'contrat − budget, tant que les coûts restent dans le budget' }}</div></div>
  <div class="carte"><div class="etiquette">Résultat à date</div><div class="chiffre {{ $fin['resultat'] < 0 ? 'negatif' : '' }}">{{ fmt($fin['resultat']) }} <small>{{ $p->devise }}</small></div>
    <div class="note">facturé − coûts engagés, à lire avec l'avancement ({{ $p->avancement() }} %)</div></div>
</div>
@endif

<div class="deux">
<div>
  <div class="carte">
    <h2>Tâches <span class="note">— avancement {{ $p->avancement() }} %</span></h2>
    <div class="barre-av" style="margin-bottom:12px"><span style="width:{{ $p->avancement() }}%"></span></div>
    @foreach ($p->phases->push(null) as $phase)
      @php $taches = $p->taches->where('phase_id', $phase?->id)->sortBy('echeance'); @endphp
      @if ($phase || $taches->isNotEmpty())
      @if ($phase && $modifiable)
      {{-- Phase modifiable : renommer, ou supprimer (ses tâches passent « Sans phase ») --}}
      <div style="display:flex;align-items:center;gap:8px;margin-top:18px">
        <h3 style="margin:0">{{ $phase->nom }}</h3>
        <details class="deroulant">
          <summary class="btn-icone" aria-label="Modifier la phase {{ $phase->nom }}"><x-icone nom="crayon" taille="16" /></summary>
          <div class="deroulant-panneau" style="width:280px;padding:10px;left:0;right:auto">
            <form method="post" action="/phases/{{ $phase->id }}">@csrf
              <label style="font-size:.8rem">Nom de la phase<input name="nom" value="{{ $phase->nom }}" required maxlength="120" style="min-height:36px"></label>
              <button class="btn petit" style="width:100%;margin-top:6px">Renommer</button>
            </form>
            @if ($u->estAdmin())
            <form method="post" action="/phases/{{ $phase->id }}/supprimer" style="margin-top:8px;border-top:1px solid var(--trait-fin);padding-top:8px"
              data-confirmer="Ses tâches sont conservées et passent dans « Sans phase »." data-confirmer-titre="Supprimer la phase « {{ $phase->nom }} » ?" data-confirmer-bouton="Supprimer la phase" data-danger>@csrf
              <button class="btn danger petit" style="width:100%">Supprimer la phase</button>
            </form>
            @endif
          </div>
        </details>
      </div>
      @else
      <h3>{{ $phase?->nom ?? 'Sans phase' }}</h3>
      @endif
      @foreach ($taches as $t)
      <form method="post" action="/taches/{{ $t->id }}" class="ligne" style="margin-bottom:6px;align-items:center">@csrf
        <span style="flex:1 1 180px"><a href="/taches/{{ $t->id }}">{{ $t->titre }}</a>
          <span class="note">· {{ $t->responsable?->name ?? 'non attribuée' }}{{ $t->echeance ? ' · '.jour($t->echeance) : '' }}</span>
          @if ($t->enRetard())<span class="badge danger">En retard</span>@endif @if ($t->bloquee())<span class="badge">En attente d'une autre tâche</span>@endif @if ($t->priorite === 'Haute')<span class="badge alerte">Priorité haute</span>@endif</span>
        @if ($modifiable || $t->responsable_id === $u->id)
        <select name="statut" style="width:auto" data-enregistrer aria-label="Statut de « {{ $t->titre }} »">@foreach (\App\Models\Tache::STATUTS as $s)<option @selected($t->statut === $s)>{{ $s }}</option>@endforeach</select><noscript><button class="btn clair petit">Enregistrer</button></noscript>
        @else <span class="badge {{ $t->statut === 'Terminé' ? 'ok' : '' }}">{{ $t->statut }}</span>
        @endif
      </form>
      @endforeach
      @endif
    @endforeach
    @if ($p->taches->isEmpty())<p class="note">Aucune tâche.</p>@endif
    @if ($modifiable)
    <details style="margin-top:12px"><summary>Ajouter une tâche</summary>
      <form method="post" action="/projets/{{ $p->id }}/taches">@csrf
        <div class="champs">
          <label class="large">Titre<input name="titre" required placeholder="Ex. : Tirage des câbles"></label>
          <label>Phase<select name="phase_id"><option value="">—</option>@foreach ($p->phases->filter() as $ph)<option value="{{ $ph->id }}">{{ $ph->nom }}</option>@endforeach</select></label>
          <label>Responsable<select name="responsable_id"><option value="">—</option>@foreach ($utilisateurs as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select></label>
          <label>Début<input type="date" name="debut"></label>
          <label>Échéance<input type="date" name="echeance"></label>
          <label>Priorité<select name="priorite">@foreach (\App\Models\Tache::PRIORITES as $pr)<option @selected($pr === 'Normale')>{{ $pr }}</option>@endforeach</select></label>
        </div><p><button class="btn">Ajouter la tâche</button></p>
      </form></details>
    @php $phasesSupprimees = $u->estAdmin() ? \App\Models\Phase::onlyTrashed()->where('projet_id', $p->id)->get() : collect(); @endphp
    @if ($phasesSupprimees->isNotEmpty())
    {{-- Administrateur : phases supprimées, rétablissables avec leurs tâches --}}
    <p class="note" style="margin:14px 0 6px">Phases supprimées :</p>
    @foreach ($phasesSupprimees as $ph)<form class="ligne" method="post" action="/phases/{{ $ph->id }}/retablir" style="margin-bottom:6px;align-items:center">@csrf<span style="flex:1">{{ $ph->nom }} <span class="note">supprimée le {{ jour($ph->deleted_at) }}</span></span><button class="btn clair petit">Rétablir</button></form>@endforeach
    @endif
    <form class="ligne" method="post" action="/projets/{{ $p->id }}/phases">@csrf<label>Nouvelle phase<input name="nom" placeholder="Études, Réalisation, Livraison…" required></label><button class="btn clair">Ajouter la phase</button></form>
    @endif
  </div>

  <div class="carte">
    <h2>Documents</h2>
    @forelse ($p->documents as $d)<p style="margin:0 0 6px;display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px"><a href="/documents/{{ $d->id }}">{{ $d->nom }}</a> <span class="note">{{ jour($d->created_at) }} · {{ $d->user?->name }}</span>
      @if ($modifiable)<form method="post" action="/documents/{{ $d->id }}/visible-client" style="margin:0 0 0 auto">@csrf<input type="hidden" name="visible" value="{{ $d->visible_client ? 0 : 1 }}"><button class="badge {{ $d->visible_client ? 'ok' : '' }}" style="border:0;cursor:pointer" title="{{ $d->visible_client ? 'Le client voit ce document : cliquer pour le cacher' : 'Cliquer pour le partager avec le client' }}"><x-icone nom="oeil" taille="12" /> {{ $d->visible_client ? 'Visible du client' : 'Interne' }}</button></form>
      @elseif ($d->visible_client)<span class="badge ok">Visible du client</span>@endif</p>
    @empty <p class="note">Aucun document (contrat, plans, comptes rendus, photos, procès-verbal).</p>@endforelse
    @if ($modifiable)
    <form class="ligne" method="post" action="/projets/{{ $p->id }}/documents" enctype="multipart/form-data">@csrf<label>Ajouter un fichier (10 Mo max.)<input type="file" name="fichier" required></label><button class="btn clair">Joindre</button></form>
    @endif
  </div>
  @include('projets._espace_client')
</div>
<div>
  <div class="carte">
    <h2>Jalons de facturation</h2>
    <table>
    @forelse ($p->jalons as $j)
    <tr><td>{{ $j->nom }}<div class="note">{{ jour($j->echeance) }}</div></td>@if ($voirFinances)<td class="n">{{ fmt($j->montant, $p->devise) }}</td>@endif
      <td>
        @if ($j->facture)<a href="/factures/{{ $j->facture_id }}" class="badge ok">Facturé {{ $j->facture->numero }}</a>
        @elseif ($j->atteint)<span class="badge alerte">Atteint, à facturer</span>
          @if ($u->peut('tresorerie', 'w') && $j->montant > 0)<a class="btn clair petit" href="/factures/nouvelle?jalon={{ $j->id }}">Créer la facture</a>@endif
        @elseif ($modifiable)<form method="post" action="/jalons/{{ $j->id }}/atteint">@csrf<button class="btn clair petit">Marquer atteint</button></form>
        @else<span class="badge">À venir</span>@endif
      </td></tr>
    @empty <tr><td class="note">Aucun jalon.</td></tr>
    @endforelse
    </table>
    @if ($modifiable)
    <form class="ligne" method="post" action="/projets/{{ $p->id }}/jalons" style="margin-top:10px">@csrf
      <label>Jalon<input name="nom" required></label><label class="etroit">Échéance<input type="date" name="echeance"></label><label class="etroit">Montant<input name="montant" inputmode="decimal" placeholder="0,00"></label><button class="btn clair">Ajouter</button></form>
    @endif
  </div>

  @if ($voirFinances)
  <div class="carte">
    <h2>Budget et dépenses réelles</h2>
    <table><tr><th>Poste</th><th class="n">Budget</th><th class="n">Réel</th><th class="n">Écart</th></tr>
      @foreach ($fin['postes'] as $l)
      <tr><td>{{ $l['poste'] }}</td><td class="n">{{ fmt($l['budget']) }}</td><td class="n">{{ fmt($l['reel']) }}</td>
        <td class="n">@if ($l['reel'] > $l['budget'] && $l['reel'] > 0)<span class="badge danger">{{ fmt($l['budget'] - $l['reel']) }}</span>@else{{ fmt($l['budget'] - $l['reel']) }}@endif</td></tr>
      @endforeach
      <tfoot><tr><td>Total ({{ $p->devise }})</td><td class="n">{{ fmt($fin['budget']) }}</td><td class="n">{{ fmt($fin['depenses']) }}</td><td class="n">{{ fmt($fin['budget'] - $fin['depenses']) }}</td></tr></tfoot>
    </table>
    <p class="note">Les dépenses réelles viennent des décaissements de trésorerie rattachés au projet. @if ($u->peut('demandes'))<a href="/demandes">Faire une demande de dépense</a>@endif</p>
    @if ($modifiable)
    <form class="ligne" method="post" action="/projets/{{ $p->id }}/budgets">@csrf
      <label>Poste<select name="poste">@foreach (\App\Models\Projet::POSTES as $po)<option>{{ $po }}</option>@endforeach</select></label><label>Budget prévu<input name="montant" inputmode="decimal" required placeholder="0,00"></label><button class="btn clair">Définir</button></form>
    @endif
  </div>
  @endif

  @if ($u->peut('stock'))
  @php
    $materiel = \App\Models\MouvementStock::with('article')->where('projet_id', $p->id)->whereIn('type', ['sortie', 'retour'])->get()
      ->groupBy('article_id')->map(fn ($m) => ['article' => $m->first()->article, 'quantite' => -$m->sum('quantite'), 'valeur' => -$m->sum('valeur')])
      ->filter(fn ($x) => abs($x['quantite']) > 0.0005)->sortByDesc('valeur');
  @endphp
  <div class="carte">
    <div class="carte-tete"><h2>Matériel prélevé sur le stock</h2>@if ($materiel->isNotEmpty())<a class="btn clair petit" href="/stock/mouvements?projet={{ $p->id }}">Détail</a>@endif</div>
    @if ($materiel->isEmpty())
      <p class="note" style="margin:0">Aucune sortie de stock pour ce projet. @if ($u->peut('stock', 'w'))<a href="/stock#sortie-globale">Enregistrer une sortie</a>@endif</p>
    @else
      <table>
        @php $couts = $u->peut('couts_stock'); @endphp
        <tr><th>Article</th><th class="n">Quantité</th>@if ($couts)<th class="n">Valeur (USD)</th>@endif</tr>
        @foreach ($materiel as $x)
          <tr><td><a href="/stock/{{ $x['article']->id }}">{{ $x['article']->nom }}</a></td><td class="n">{{ \App\Support\Stock::qte($x['quantite']) }} {{ $x['article']->unite }}</td>@if ($couts)<td class="n">{{ fmt($x['valeur']) }}</td>@endif</tr>
        @endforeach
        @if ($couts)<tfoot><tr><td>Total</td><td></td><td class="n">{{ fmt($materiel->sum('valeur')) }}</td></tr></tfoot>@endif
      </table>
    @endif
  </div>
  @endif

  @if ($modifiable)
  <div class="carte"><details><summary>Modifier le projet</summary>
    <form method="post" action="/projets/{{ $p->id }}">@csrf @include('projets._champs')<p><button class="btn">Mettre à jour</button></p></form></details>
    <details><summary>Enregistrer ce projet comme modèle</summary>
      <p class="note">Les phases, tâches, dépendances, budgets et jalons seront repris pour les prochains projets du même type. Les dates sont recalculées à partir du début du nouveau projet.</p>
      <form class="ligne" method="post" action="/projets/{{ $p->id }}/modele">@csrf<label>Nom du modèle<input name="nom" value="{{ $p->description ?: $p->nom }}" required></label><button class="btn clair">Enregistrer le modèle</button></form></details></div>
  @endif
</div>
</div>
@endsection
