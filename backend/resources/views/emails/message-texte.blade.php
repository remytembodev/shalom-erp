{{ $sujet }}

{{ $intro }}
@foreach ($blocs as $titre => $lignes)

{{ $titre }}
@foreach ($lignes as $l)
- {{ $l }}
@endforeach
@endforeach
@if ($lien)

{{ $texteLien ?? "Ouvrir l'ERP" }} : {{ $lien }}
@endif

-- 
{{ \App\Support\Erp::param('entreprise') }}
