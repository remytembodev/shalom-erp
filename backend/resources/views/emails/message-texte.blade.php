{{ $sujet }}

{{ $intro }}
@foreach ($blocs as $titre => $lignes)

{{ $titre }}
@foreach ($lignes as $l)
- {{ $l }}
@endforeach
@endforeach
@if ($lien)

{{ $texteLien ?? 'Ouvrir Ekenge Pilote' }} : {{ $lien }}
@endif

-- 
{{ \App\Support\Erp::param('entreprise') }}
