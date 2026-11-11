// Petits comportements sans dépendance : impression et confirmation
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-imprimer]');
  if (b) { e.preventDefault(); window.print(); }
});
document.addEventListener('submit', function (e) {
  var m = e.target.getAttribute('data-confirmer');
  if (m && !window.confirm(m)) e.preventDefault();
});
