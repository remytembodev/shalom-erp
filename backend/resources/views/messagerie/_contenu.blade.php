{{-- Corps d'un message : texte, vocal, photo, document, fiche, sondage. Variables : $m, $moi. --}}
@if ($m->estSupprime())
  <p class="msg-supprime"><x-icone nom="croix" taille="14" /> Message supprimé</p>
@else
  @if ($m->estVocal())
    @php $barres = collect(range(0, 27))->map(fn ($i) => 25 + (crc32($m->id.'-'.$i) % 75)); @endphp
    <div class="vocal" data-vocal>
      <button type="button" class="vocal-jouer" data-vocal-jouer aria-label="Écouter le message vocal"><x-icone nom="lecture" taille="16" class="i-lecture" /><x-icone nom="pause" taille="16" class="i-pause" /></button>
      <span class="vocal-onde" aria-hidden="true">@foreach ($barres as $h)<i style="height: {{ $h }}%"></i>@endforeach</span>
      <span class="vocal-duree" data-vocal-duree data-total="{{ (int) $m->duree }}">{{ $m->dureeLisible() }}</span>
      <audio preload="none" src="/messagerie/messages/{{ $m->id }}/fichier?voir=1"></audio>
    </div>
  @endif
  @if ($m->genre === 'sondage' && $m->sondage)
    @include('messagerie._sondage', ['s' => $m->sondage, 'res' => \App\Support\Messagerie::resultats($m->sondage, $moi)])
  @endif
  @if ($m->fichier && $m->estImage())
    <a href="/messagerie/messages/{{ $m->id }}/fichier?voir=1" target="_blank" rel="noopener" class="msg-image" data-visionneuse><img src="/messagerie/messages/{{ $m->id }}/fichier?voir=1" alt="Photo : {{ $m->fichier_nom }}" loading="lazy"></a>
  @elseif ($m->fichier && ! $m->estVocal())
    @php $ext = strtolower(pathinfo((string) $m->fichier_nom, PATHINFO_EXTENSION)); @endphp
    <a class="msg-doc" href="/messagerie/messages/{{ $m->id }}/fichier">
      <span class="doc-ext doc-{{ in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx'], true) ? substr($ext, 0, 3) : 'autre' }}">{{ strtoupper(mb_substr($ext ?: 'doc', 0, 4)) }}</span>
      <span class="doc-texte"><b>{{ $m->fichier_nom }}</b><small>{{ $m->fichier_taille >= 1048576 ? number_format($m->fichier_taille / 1048576, 1, ',', ' ').' Mo' : number_format(max(1, ($m->fichier_taille ?? 0) / 1024), 0, ',', ' ').' Ko' }} · Télécharger</small></span>
      <x-icone nom="telecharger" taille="18" />
    </a>
  @endif
  @if ($m->texte)<p class="msg-texte">{!! nl2br(e($m->texte)) !!}</p>@endif
  @if ($m->lien)
    <a class="msg-fiche" href="{{ $m->lien }}"><span class="fiche-icone"><x-icone nom="lien" taille="16" /></span><span class="doc-texte"><b>{{ $m->lien_titre }}</b><small>Ouvrir la fiche</small></span><x-icone nom="droite" taille="16" /></a>
  @endif
@endif
