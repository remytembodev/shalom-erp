{{-- Avatar rond, teinte stable d'après le nom. Variables : $nom, $taille (32, 40, 44), $icone (facultatif : remplace les initiales), $classe. --}}
@php
  $i = collect(preg_split('/[\s\-]+/u', trim((string) $nom)))->filter(fn ($m) => mb_strlen($m) > 1 || ctype_alpha($m))->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('');
@endphp
<span class="av av-{{ \App\Support\Messagerie::teinte($nom) }} {{ $classe ?? '' }}" style="--t: {{ $taille ?? 40 }}px" aria-hidden="true">@if (! empty($icone))<x-icone :nom="$icone" taille="18" />@else{{ $i ?: '?' }}@endif</span>
