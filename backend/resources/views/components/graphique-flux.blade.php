{{-- Graphique SVG des entrées et sorties de trésorerie par période (<x-graphique-flux>). --}}
@props(['mois'])
@php
  // Barres groupées (entrées / sorties) + courbe du solde de fin de mois, sur une échelle commune en USD
  $L = 1000; $H = 240; $g = 56; $d = 12; $haut = 16; $bas = 200;
  $max = max(100, collect($mois)->flatMap(fn ($m) => [$m['entrees'], $m['sorties'], max($m['solde'], 0)])->max());
  $pas = [1, 2, 2.5, 5, 10]; $mag = 10 ** floor(log10($max / 4)); $unite = $mag;
  foreach ($pas as $p) { if ($p * $mag * 4 >= $max) { $unite = $p * $mag; break; } }
  $plafond = $unite * 4;
  $y = fn ($v) => round($bas - ($bas - $haut) * max($v, 0) / $plafond, 1);
  $court = fn ($v) => $v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1, ',', ''), '0'), ',').' k' : number_format($v, 0, ',', ' ');
  $largeur = ($L - $g - $d) / count($mois);
  $points = [];
  $resume = collect($mois)->map(fn ($m) => $m['libelle'].' : entrées '.fmt($m['entrees']).' $, sorties '.fmt($m['sorties']).' $, solde '.fmt($m['solde']).' $')->implode(' ; ');
@endphp
<div class="graphique">
  <svg viewBox="0 0 {{ $L }} {{ $H }}" role="img" aria-label="Six derniers mois. {{ $resume }}">
    @for ($k = 0; $k <= 4; $k++)
      @php $v = $unite * $k; $yy = $y($v); @endphp
      <line x1="{{ $g }}" x2="{{ $L - $d }}" y1="{{ $yy }}" y2="{{ $yy }}" stroke="{{ $k === 0 ? '#C3CAD4' : '#EEF0F3' }}" />
      <text x="{{ $g - 10 }}" y="{{ $yy + 4 }}" text-anchor="end" font-size="12" fill="#5D6B7E">{{ $court($v) }}</text>
    @endfor
    @foreach ($mois as $i => $m)
      @php
        $cx = $g + $largeur * $i + $largeur / 2; $b = min(40, $largeur * .28);
        $points[] = round($cx, 1).','.$y($m['solde']);
        $dernier = $i === count($mois) - 1;
      @endphp
      <rect class="barre-g" x="{{ round($cx - $b - 2, 1) }}" y="{{ $y($m['entrees']) }}" width="{{ round($b, 1) }}" height="{{ round($bas - $y($m['entrees']), 1) }}" rx="4" fill="#0B1F3A"><title>{{ $m['libelle'] }} — entrées : {{ fmt($m['entrees']) }} USD</title></rect>
      <rect class="barre-g" x="{{ round($cx + 2, 1) }}" y="{{ $y($m['sorties']) }}" width="{{ round($b, 1) }}" height="{{ round($bas - $y($m['sorties']), 1) }}" rx="4" fill="#F28705"><title>{{ $m['libelle'] }} — sorties : {{ fmt($m['sorties']) }} USD</title></rect>
      <text x="{{ round($cx, 1) }}" y="{{ $bas + 22 }}" text-anchor="middle" font-size="13" fill="{{ $dernier ? '#0B1F3A' : '#475467' }}" @if ($dernier) font-weight="700" @endif>{{ ucfirst($m['libelle']) }}</text>
    @endforeach
    <polyline points="{{ implode(' ', $points) }}" fill="none" stroke="#157347" stroke-width="2.5" stroke-dasharray="6 5" stroke-linejoin="round" />
    @foreach ($points as $i => $p)
      @php [$px, $py] = explode(',', $p); @endphp
      <circle cx="{{ $px }}" cy="{{ $py }}" r="{{ $i === count($points) - 1 ? 5 : 3.5 }}" fill="#157347" stroke="#fff" stroke-width="2"><title>Solde fin {{ $mois[$i]['libelle'] }} : {{ fmt($mois[$i]['solde']) }} USD</title></circle>
    @endforeach
  </svg>
</div>
