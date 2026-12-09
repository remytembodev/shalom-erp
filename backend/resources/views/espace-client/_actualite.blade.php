{{-- Une actualité du chantier (texte + photos) dans l'espace client. --}}
<article class="ec-actu">
  <p class="ec-actu-date"><x-icone nom="calendrier" taille="14" /> {{ $a->created_at->translatedFormat('l j F Y') }}</p>
  <p>{!! nl2br(e($a->texte)) !!}</p>
  @if ($a->photos->count())
  <div class="ec-photos n{{ min($a->photos->count(), 4) }}">
    @foreach ($a->photos as $ph)
      <a href="/espace-client/photos/{{ $ph->id }}" target="_blank" rel="noopener" data-ec-photo><img src="/espace-client/photos/{{ $ph->id }}" alt="Photo du chantier" loading="lazy"></a>
    @endforeach
  </div>
  @endif
</article>
