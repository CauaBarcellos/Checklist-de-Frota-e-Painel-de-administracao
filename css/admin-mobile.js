// Envolve toda <table> do painel admin numa div com rolagem horizontal,
// para não espremer o conteúdo em telas de celular. Funciona em qualquer
// página, sem precisar editar o HTML de cada tabela manualmente.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('table').forEach(function (table) {
    var pai = table.parentElement;
    if (pai && pai.classList.contains('table-scroll')) return; // já envolvida
    var wrap = document.createElement('div');
    wrap.className = 'table-scroll';
    pai.insertBefore(wrap, table);
    wrap.appendChild(table);
  });
});
