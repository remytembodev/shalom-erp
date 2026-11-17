{{-- Pastille ronde avec les initiales d'une personne ou d'un client (<x-initiales>). --}}
@props(['nom', 'taille' => 'moyen'])
@php
  $i = collect(preg_split('/[\s\-]+/u', trim((string) $nom)))->filter(fn ($m) => mb_strlen($m) > 1 || ctype_alpha($m))->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('');
  // Teinte stable par nom, dans les nuances de la charte
  $teintes = ['#EEF2F8', '#FFF4E5', '#E3F4EA', '#EEF0F3', '#E6ECF5'];
  $fond = $teintes[crc32((string) $nom) % count($teintes)];
@endphp
<span class="initiales {{ $taille }}" style="background: {{ $fond }}" aria-hidden="true">{{ $i ?: '?' }}</span>
