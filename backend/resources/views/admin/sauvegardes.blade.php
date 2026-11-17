{{-- Sauvegardes : archives disponibles, création immédiate et téléchargement. AdminController::sauvegardes ($archives). --}}
@extends('layouts.app')
@section('titre', 'Sauvegardes')
@section('contenu')
<div class="entete">
  <div><h1>Sauvegardes</h1><p>La base chaque nuit, la base et les pièces jointes chaque semaine.</p></div>
  <div class="actions">
    <form method="post" action="/admin/sauvegardes">@csrf<input type="hidden" name="complete" value="1"><button class="btn clair">Sauvegarde complète</button></form>
    <form method="post" action="/admin/sauvegardes">@csrf<button class="btn">Sauvegarder la base maintenant</button></form>
  </div>
</div>
<div class="message alerte"><x-icone nom="alerte" taille="18" /><span>Téléchargez régulièrement une sauvegarde complète et gardez-la hors du serveur, en lieu sûr : elle contient toutes les données de l'entreprise.</span></div>
<div class="carte liste"><div class="defile"><table>
  <thead><tr><th>Date</th><th>Contenu</th><th class="n">Taille</th><th></th></tr></thead><tbody>
  @forelse ($archives as $a)
    <tr><td>{{ date('d/m/Y H:i', $a['date']) }}</td><td><span class="badge {{ $a['type'] === 'complete' ? 'marque' : '' }}">{{ $a['type'] === 'complete' ? 'Base et pièces jointes' : 'Base' }}</span></td>
      <td class="n">{{ number_format($a['taille'] / 1048576, 1, ',', ' ') }} Mo</td>
      <td class="n"><a class="btn tertiaire petit" href="/admin/sauvegardes/{{ $a['nom'] }}"><x-icone nom="telecharger" taille="16" />Télécharger</a></td></tr>
  @empty
    <tr><td colspan="4"><x-vide icone="boite" titre="Aucune sauvegarde pour l'instant" /></td></tr>
  @endforelse
</tbody></table></div></div>
@endsection
