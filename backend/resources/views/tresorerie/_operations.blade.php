{{-- Tableau d'opérations de trésorerie (réutilisé par l'accueil de la trésorerie et le journal). --}}
@php
  // Corrections (annuler, rétablir, changer le projet) : administrateur seulement ; les autres profils lui signalent l'erreur
  $admin = auth()->user()->estAdmin();
  $listeProjets = $admin ? \App\Models\Projet::orderBy('nom')->get(['id', 'nom']) : collect();
@endphp
<table data-triable>
  <thead><tr><th>N°</th><th>Date</th><th>Libellé</th><th>Compte</th><th>Catégorie</th><th>Projet</th><th class="n">Entrée</th><th class="n">Sortie</th><th data-sans-tri class="no-print"><span class="visuellement-cache">Actions</span></th></tr></thead>
  <tbody>
  @forelse ($ops as $o)
  @php $barre = $o->annulee || $o->annule_de; @endphp
  <tr class="{{ $barre ? 'barre' : '' }}">
    <td class="note">{{ $o->id }}</td><td data-valeur="{{ $o->date->format('Ymd') }}{{ str_pad($o->id, 8, '0', STR_PAD_LEFT) }}" style="white-space:nowrap">{{ jour($o->date) }}</td>
    <td><b style="font-weight:600">{{ $o->libelle }}</b>
      @if ($o->transfert_id)<span class="badge">Transfert</span>@endif
      @if ($o->annulee)<span class="badge danger">Annulée</span>@elseif ($o->annule_de)<span class="badge">Écriture d'annulation</span>@endif
      @if ($o->justificatif)<span class="badge ok no-print">Pièce jointe</span>@elseif ($o->sens === 'sortie' && ! $barre && ! $o->transfert_id)<span class="badge alerte no-print">Sans pièce</span>@endif</td>
    <td>{{ $o->compte->nom }}</td><td>{{ $o->categorie?->nom }}</td><td>{{ $o->projet?->nom }}</td>
    <td class="n {{ $barre ? '' : 'montant-entree' }}">{{ $o->sens === 'entree' ? '+ '.fmt($o->montant, $o->compte->devise) : '' }}</td>
    <td class="n {{ $barre ? '' : 'montant-sortie' }}">{{ $o->sens === 'sortie' ? '− '.fmt($o->montant, $o->compte->devise) : '' }}</td>
    <td class="actions-ligne no-print">
      @php $recu = $o->facture_id && ! $barre; $annulable = $admin && ! $barre; $imputable = $annulable && ! $o->transfert_id && ! $o->facture_id; $retablissable = $admin && $o->annulee && ! $o->annule_de; @endphp
      @if ($o->justificatif || $recu || $annulable || $retablissable)
      <details class="deroulant">
        <summary class="btn-icone" aria-label="Actions pour l'opération {{ $o->id }}"><x-icone nom="points" taille="18" trait="2" /></summary>
        <div class="deroulant-panneau" style="width:260px">
          @if ($o->justificatif)<a class="deroulant-lien" href="/justificatifs/{{ $o->id }}" target="_blank"><x-icone nom="oeil" taille="17" />Voir le justificatif</a>@endif
          @if ($recu)<a class="deroulant-lien" href="/recus/{{ $o->id }}/pdf" target="_blank"><x-icone nom="facture" taille="17" />Reçu PDF</a>@endif
          @if ($imputable)
          {{-- Imputation à un projet après coup (le montant, lui, ne se modifie pas : on annule et on ressaisit) --}}
          <form method="post" action="/tresorerie/operations/{{ $o->id }}/projet" style="padding:6px 6px 4px;border-top:1px solid var(--trait-fin);margin-top:4px">@csrf
            <label style="font-size:.76rem">Projet concerné<select name="projet_id" style="min-height:36px"><option value="">Aucun projet</option>@foreach ($listeProjets as $p)<option value="{{ $p->id }}" @selected($o->projet_id === $p->id)>{{ $p->nom }}</option>@endforeach</select></label>
            <label style="font-size:.76rem">Poste<select name="poste" style="min-height:36px"><option value="">—</option>@foreach (\App\Models\Projet::POSTES as $po)<option @selected($o->poste === $po)>{{ $po }}</option>@endforeach</select></label>
            <button class="btn clair petit" style="width:100%;margin-top:6px">Changer le projet</button>
          </form>
          @endif
          @if ($retablissable)
          {{-- Annulation faite par erreur : l'écriture d'annulation est annulée à son tour --}}
          <form method="post" action="/tresorerie/operations/{{ $o->id }}/retablir" style="padding:6px 6px 4px;border-top:1px solid var(--trait-fin);margin-top:4px">@csrf
            <label style="font-size:.76rem">Rétablir l'écriture<input name="motif" placeholder="Pourquoi la rétablir ?" required style="min-height:36px"></label>
            <button class="btn clair petit" style="width:100%;margin-top:6px">Rétablir l'écriture</button>
          </form>
          @endif
          @if ($annulable)
          <form method="post" action="/tresorerie/operations/{{ $o->id }}/annuler" data-confirmer="Une écriture inverse sera créée : l'opération reste visible dans le journal, barrée." data-confirmer-titre="Annuler l'opération n° {{ $o->id }} ?" data-confirmer-bouton="Annuler l'écriture" data-danger style="padding:6px 6px 4px;border-top:1px solid var(--trait-fin);margin-top:4px">@csrf
            <label style="font-size:.76rem">Annuler l'écriture<input name="motif" placeholder="Motif de l'annulation" required style="min-height:36px"></label>
            <button class="btn danger petit" style="width:100%;margin-top:6px">Annuler l'écriture</button>
          </form>
          @endif
        </div>
      </details>
      @endif
    </td></tr>
  @empty <tr data-fixe><td colspan="9"><x-vide icone="liste" titre="Aucune opération" texte="Les encaissements et décaissements apparaîtront ici." /></td></tr>
  @endforelse
  </tbody>
</table>
@if (! $admin && auth()->user()->peut('tresorerie', 'w'))
<p class="note no-print">Une opération erronée ? Seul l'administrateur peut l'annuler ou changer son projet : signalez-lui son numéro (colonne N°) et l'erreur.</p>
@endif
