{{-- Bloc « client » des PDF (nom, contact, adresse). --}}
<div class="cadre" style="margin-top:10px"><b>{{ $t->nom }}</b>@if ($t->contact)<br>{{ $t->contact }}@endif @if ($t->adresse)<br>{{ $t->adresse }}@endif @if ($t->telephone)<br>{{ $t->telephone }}@endif @if ($t->email)<br>{{ $t->email }}@endif</div>
