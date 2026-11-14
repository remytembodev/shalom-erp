// Petits comportements sans dépendance : impression et confirmation
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-imprimer]');
  if (b) { e.preventDefault(); window.print(); }
});
document.addEventListener('submit', function (e) {
  var m = e.target.getAttribute('data-confirmer');
  if (m && !window.confirm(m)) e.preventDefault();
});

// Pipeline : glisser une carte d'une colonne à l'autre change l'étape de l'opportunité
(function () {
  var pipeline = document.querySelector('[data-pipeline]');
  if (!pipeline) return;
  var jeton = (document.querySelector('meta[name="csrf-token"]') || {}).content;
  var dialogue = document.getElementById('dialogue-etape');
  var carte = null;

  pipeline.addEventListener('dragstart', function (e) {
    carte = e.target.closest('[data-opportunite]');
    if (!carte) return;
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', carte.dataset.opportunite);
    carte.classList.add('en-deplacement');
  });
  pipeline.addEventListener('dragend', function () {
    if (carte) carte.classList.remove('en-deplacement');
    pipeline.querySelectorAll('.cible').forEach(function (c) { c.classList.remove('cible'); });
  });
  pipeline.addEventListener('dragover', function (e) {
    var col = e.target.closest('[data-etape]');
    if (!carte || !col || col.contains(carte)) return;
    e.preventDefault();
    pipeline.querySelectorAll('.cible').forEach(function (c) { if (c !== col) c.classList.remove('cible'); });
    col.classList.add('cible');
  });
  pipeline.addEventListener('drop', function (e) {
    var col = e.target.closest('[data-etape]');
    if (!carte || !col || col.contains(carte)) return;
    e.preventDefault();
    col.classList.remove('cible');
    var etape = col.dataset.etape, id = carte.dataset.opportunite, titre = carte.dataset.titre;
    if (etape === 'Gagné' || etape === 'Perdu') {
      // Étapes de clôture : on demande confirmation (et le motif si l'opportunité est perdue)
      dialogue.querySelector('h2').textContent = etape === 'Gagné' ? 'Marquer comme gagnée ?' : 'Marquer comme perdue ?';
      dialogue.querySelector('[data-texte]').textContent = etape === 'Gagné'
        ? '« ' + titre + ' » : le prospect deviendra client et le projet sera créé avec ses jalons de facturation.'
        : '« ' + titre + ' » sera clôturée. Indiquez pourquoi, pour vos rapports commerciaux.';
      dialogue.querySelector('[data-motif]').hidden = etape !== 'Perdu';
      dialogue.returnValue = '';
      dialogue.onclose = function () {
        if (dialogue.returnValue === 'confirmer') envoyer(id, etape, dialogue.querySelector('[name=motif_perte]').value);
      };
      dialogue.showModal();
    } else {
      envoyer(id, etape, null);
    }
  });

  function envoyer(id, etape, motif) {
    var corps = new FormData();
    corps.append('etape', etape);
    if (motif) corps.append('motif_perte', motif);
    fetch('/opportunites/' + id + '/etape', { method: 'POST', body: corps, headers: { 'X-CSRF-TOKEN': jeton, 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (!res.ok) throw new Error((res.d && (res.d.message || (res.d.errors && Object.values(res.d.errors)[0][0]))) || 'Changement refusé.');
        window.location.reload();
      })
      .catch(function (err) {
        var aide = document.getElementById('aide-glisser');
        aide.textContent = err.message || 'Le changement d\'étape a échoué. Réessayez depuis la fiche de l\'opportunité.';
        aide.style.color = '#B42318';
      });
  }
})();
