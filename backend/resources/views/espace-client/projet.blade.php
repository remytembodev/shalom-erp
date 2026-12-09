{{-- Un projet vu par le client : avancement par étapes, actualités du chantier, documents et factures, échanges avec l'équipe.
     Aucune donnée interne (tâches, coûts, collègues) : seulement ce que EspaceClientController::projet prépare. --}}
@extends('layouts.client')
@section('titre', $p->nom)
@section('contenu')
@php $etats = ['terminee' => 'Terminée', 'en_cours' => 'En cours', 'a_venir' => 'À venir']; @endphp
@if ($autres)<a class="ec-retour" href="/espace-client?tous=1"><x-icone nom="retour" taille="16" /> Mes projets</a>@endif
<section class="ec-entete carte">
  <div class="ec-ligne"><h1>{{ $p->nom }}</h1><span class="badge {{ $p->statut === 'Terminé' ? 'ok' : 'marque' }}">{{ $p->statut }}</span></div>
  @if ($p->lieu ?? null)<p class="note"><x-icone nom="lieu" taille="14" /> {{ $p->lieu }}</p>@endif
  <div class="ec-avancement">
    <div class="ec-anneau" style="--v: {{ $p->avancement() }}" role="img" aria-label="Avancement {{ $p->avancement() }} %"><b>{{ $p->avancement() }}<small>%</small></b></div>
    <div>
      @if ($actuelle)<p class="ec-surtitre">{{ $actuelle['etat'] === 'terminee' ? 'Dernière étape' : ($actuelle['etat'] === 'en_cours' ? 'Étape en cours' : 'Prochaine étape') }}</p>
      <p class="ec-etape-actuelle">{{ $actuelle['nom'] }}</p>@endif
      <p class="note">@if ($p->debut)Début : {{ jour($p->debut) }}@endif @if ($p->fin) · Fin prévue : {{ jour($p->fin) }}@endif</p>
      @if ($p->chef)<p class="note"><x-icone nom="utilisateur" taille="14" /> Chef de projet : <b>{{ $p->chef->name }}</b></p>@endif
    </div>
  </div>
</section>

<nav class="onglets ec-onglets" aria-label="Sections du projet">
  @foreach (['avancement' => ['Avancement', 'graphique'], 'actualites' => ['Actualités', 'image'], 'documents' => ['Documents', 'facture'], 'echanges' => ['Échanges', 'message']] as $cle => [$libelle, $icone])
  <a href="/espace-client/projets/{{ $p->id }}{{ $cle === 'avancement' ? '' : '/'.$cle }}" @class(['actif' => $onglet === $cle]) @if ($onglet === $cle) aria-current="page" @endif><x-icone :nom="$icone" taille="16" /> {{ $libelle }}@if ($cle === 'echanges' && $nonLus > 0) <span class="pastille">{{ $nonLus }}</span>@endif</a>
  @endforeach
</nav>

@if ($onglet === 'avancement')
  <section class="carte">
    <h2>Les étapes du projet</h2>
    @if (! count($etapes))
      <p class="note">Le planning détaillé sera bientôt disponible.</p>
    @else
    <ol class="ec-etapes">
      @foreach ($etapes as $e)
      <li class="ec-etape {{ $e['etat'] }}">
        <span class="ec-puce" aria-hidden="true">@if ($e['etat'] === 'terminee')<x-icone nom="coche" taille="14" trait="3" />@else{{ $loop->iteration }}@endif</span>
        <div class="ec-etape-corps">
          <div class="ec-ligne"><b>{{ $e['nom'] }}</b><span class="badge {{ ['terminee' => 'ok', 'en_cours' => 'alerte', 'a_venir' => ''][$e['etat']] }}">{{ $etats[$e['etat']] }}</span></div>
          @if ($e['etat'] !== 'a_venir')<div class="ec-jauge petite"><span style="width: {{ $e['avancement'] }}%"></span></div>@endif
          <p class="note">@if ($e['debut']){{ jour($e['debut']) }}@endif @if ($e['fin']) → {{ jour($e['fin']) }}@endif @if ($e['etat'] !== 'a_venir') · {{ $e['avancement'] }} %@endif</p>
        </div>
      </li>
      @endforeach
    </ol>
    @endif
  </section>
  @if ($p->jalons->count())
  <section class="carte">
    <h2>Les grandes dates</h2>
    <ul class="ec-jalons">
      @foreach ($p->jalons->sortBy('echeance') as $j)
      <li><span class="badge {{ $j->atteint ? 'ok' : '' }}">{{ $j->atteint ? 'Atteint' : 'Prévu' }}</span> <b>{{ $j->nom }}</b> <span class="note">{{ jour($j->echeance) }}</span></li>
      @endforeach
    </ul>
  </section>
  @endif
  <section class="carte">
    <div class="ec-ligne"><h2>Dernières nouvelles</h2><a href="/espace-client/projets/{{ $p->id }}/actualites">Tout voir</a></div>
    @forelse ($actualites as $a)
      @include('espace-client._actualite', ['a' => $a])
    @empty
      <p class="note">Les photos et nouvelles du chantier apparaîtront ici.</p>
    @endforelse
  </section>

@elseif ($onglet === 'actualites')
  @forelse ($actualites as $a)
    <section class="carte">@include('espace-client._actualite', ['a' => $a])</section>
  @empty
    <div class="carte vide"><p>Aucune actualité pour le moment. Vous serez prévenu dès que l'équipe en publiera.</p></div>
  @endforelse
  {{ $actualites->links() }}
  <dialog class="ec-visionneuse" data-ec-visionneuse><button type="button" class="ec-fermer" data-ec-fermer aria-label="Fermer"><x-icone nom="croix" taille="22" /></button><img alt=""></dialog>

@elseif ($onglet === 'documents')
  @php $f = $finances; @endphp
  <section class="carte">
    <h2>Situation financière</h2>
    <div class="ec-chiffres">
      @if ($f['contrat'] > 0)<div><span>Montant du contrat</span><b>{{ fmt($f['contrat'], $f['devise']) }}</b></div>@endif
      <div><span>Facturé</span><b>{{ fmt($f['facture'], $f['devise']) }}</b></div>
      <div class="ok"><span>Payé</span><b>{{ fmt($f['paye'], $f['devise']) }}</b></div>
      <div class="{{ $f['reste'] > 0 ? 'alerte' : 'ok' }}"><span>Reste à payer</span><b>{{ fmt($f['reste'], $f['devise']) }}</b></div>
    </div>
  </section>
  <section class="carte">
    <h2>Devis et factures</h2>
    <ul class="ec-fichiers">
      @if ($f['devis'])
      <li><x-icone nom="facture" taille="20" /><div><b>Devis {{ $f['devis']['numero'] }}</b><span class="note">{{ jour($f['devis']['date']) }} · {{ fmt($f['devis']['total'], $f['devise']) }} · {{ $f['devis']['statut'] }}</span></div>
        <a class="btn clair petit" href="/espace-client/devis/{{ $f['devis']['id'] }}/pdf" target="_blank" rel="noopener"><x-icone nom="telecharger" taille="16" /> PDF</a></li>
      @endif
      @foreach ($f['factures'] as $fa)
      <li><x-icone nom="facture" taille="20" /><div><b>Facture {{ $fa['numero'] }}</b>
          <span class="note">{{ jour($fa['date']) }} · {{ fmt($fa['montant'], $fa['devise']) }} · payé {{ fmt($fa['paye'], $fa['devise']) }}@if ($fa['reste'] > 0) · <b>reste {{ fmt($fa['reste'], $fa['devise']) }}</b>@endif</span>
          <span class="badge {{ $fa['reste'] <= 0 ? 'ok' : ($fa['en_retard'] ? 'danger' : 'alerte') }}">{{ $fa['reste'] <= 0 ? 'Payée' : ($fa['en_retard'] ? 'En retard (échéance '.jour($fa['echeance']).')' : 'À payer'.($fa['echeance'] ? ' avant le '.jour($fa['echeance']) : '')) }}</span></div>
        <a class="btn clair petit" href="/espace-client/factures/{{ $fa['id'] }}/pdf" target="_blank" rel="noopener"><x-icone nom="telecharger" taille="16" /> PDF</a></li>
      @endforeach
      @if (! $f['devis'] && ! count($f['factures']))<li class="note">Aucun devis ni facture pour le moment.</li>@endif
    </ul>
  </section>
  <section class="carte">
    <h2>Documents du projet</h2>
    <ul class="ec-fichiers">
      @forelse ($documents as $d)
      <li><x-icone nom="trombone" taille="20" /><div><b>{{ $d->nom }}</b><span class="note">Ajouté le {{ jour($d->created_at) }}</span></div>
        <a class="btn clair petit" href="/espace-client/documents/{{ $d->id }}"><x-icone nom="telecharger" taille="16" /> Télécharger</a></li>
      @empty
      <li class="note">Aucun document partagé pour le moment.</li>
      @endforelse
    </ul>
  </section>

@else
  <section class="carte ec-fil" id="fil">
    <p class="note"><x-icone nom="info" taille="14" /> Vos messages arrivent à votre chef de projet{{ $p->chef ? ' ('.$p->chef->name.')' : '' }} et à la direction.</p>
    @forelse ($messages as $m)
      @php $moi = $m->compte_client_id !== null; @endphp
      <div @class(['ec-msg', 'moi' => $moi])>
        <span class="ec-auteur">{{ $moi ? $m->compteClient?->name : ($m->user?->name ?? 'L\'équipe') }} · {{ $m->created_at->translatedFormat('d M, H:i') }}</span>
        @if ($m->estSupprime())
          <div class="ec-bulle supprime">Message supprimé</div>
        @else
          <div class="ec-bulle">
            @if ($m->fichier)
              @if ($m->estImage())<a href="/espace-client/messages/{{ $m->id }}/fichier?voir=1" target="_blank" rel="noopener"><img src="/espace-client/messages/{{ $m->id }}/fichier?voir=1" alt="{{ $m->fichier_nom }}" loading="lazy"></a>
              @elseif ($m->estVocal())<audio controls preload="none" src="/espace-client/messages/{{ $m->id }}/fichier?voir=1"></audio>
              @else<a class="ec-pj" href="/espace-client/messages/{{ $m->id }}/fichier"><x-icone nom="trombone" taille="16" /> {{ $m->fichier_nom }}</a>@endif
            @endif
            @if ($m->texte)<p>{!! nl2br(e($m->texte)) !!}</p>@endif
            @if ($m->genre === 'sondage')<p class="note">(Sondage interne)</p>@endif
          </div>
        @endif
      </div>
    @empty
      <p class="note vide">Pas encore d'échange. Posez votre question, l'équipe vous répondra ici.</p>
    @endforelse
    <span id="bas"></span>
  </section>
  <form class="carte ec-ecrire" method="post" action="/espace-client/projets/{{ $p->id }}/echanges" enctype="multipart/form-data">
    @csrf
    <label class="visuellement-cache" for="texte">Votre message</label>
    <textarea id="texte" name="texte" rows="3" maxlength="5000" placeholder="Écrire à l'équipe…">{{ old('texte') }}</textarea>
    <div class="ec-ligne">
      <label class="btn clair petit ec-joindre"><x-icone nom="trombone" taille="16" /> <span data-ec-nom-fichier>Joindre une photo ou un fichier</span><input type="file" name="fichier" class="visuellement-cache" data-brut accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv" data-ec-fichier></label>
      <button class="btn" type="submit"><x-icone nom="envoyer" taille="18" /> Envoyer</button>
    </div>
  </form>
@endif
@endsection
