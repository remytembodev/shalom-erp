@php $ecrire = auth()->user()->peut('tresorerie', 'w'); @endphp
<table>
  <tr><th>N°</th><th>Date</th><th>Compte</th><th>Libellé</th><th>Catégorie</th><th>Projet</th><th class="n">Entrée</th><th class="n">Sortie</th><th class="no-print"></th></tr>
  @forelse ($ops as $o)
  <tr class="{{ $o->annulee || $o->annule_de ? 'barre' : '' }}">
    <td>{{ $o->id }}</td><td>{{ jour($o->date) }}</td><td>{{ $o->compte->nom }}</td>
    <td>{{ $o->libelle }} @if ($o->transfert_id)<span class="badge">Transfert</span>@endif @if ($o->justificatif)<a href="/justificatifs/{{ $o->id }}" target="_blank" class="no-print">Justificatif</a>@endif</td>
    <td>{{ $o->categorie?->nom }}</td><td>{{ $o->projet?->nom }}</td>
    <td class="n">{{ $o->sens === 'entree' ? fmt($o->montant, $o->compte->devise) : '' }}</td><td class="n">{{ $o->sens === 'sortie' ? fmt($o->montant, $o->compte->devise) : '' }}</td>
    <td class="no-print">
      @if ($o->facture_id && ! $o->annulee && ! $o->annule_de)<a href="/recus/{{ $o->id }}/pdf" target="_blank">Reçu</a>@endif
      @if ($ecrire && ! $o->annulee && ! $o->annule_de)
      <details><summary style="font-weight:400;font-size:.82rem;margin:0">Annuler</summary>
        <form method="post" action="/tresorerie/operations/{{ $o->id }}/annuler" data-confirmer="Annuler cette écriture par une écriture inverse ?">@csrf
          <input name="motif" placeholder="Motif de l'annulation" required><button class="btn danger petit">Confirmer</button></form></details>
      @endif
    </td></tr>
  @empty <tr><td colspan="9" class="note">Aucune opération.</td></tr>
  @endforelse
</table>
