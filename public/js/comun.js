// Buscador de listas y confirmación de botones, para varias páginas.
(function () {
  const simple = t => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  document.querySelectorAll('[data-buscar]').forEach(campo => {
    const lista = document.querySelector(campo.dataset.buscar);
    const vacio = lista.querySelector('[data-sin-resultados]');
    const filas = [...lista.querySelectorAll('[data-texto]')];
    campo.addEventListener('input', () => {
      const palabras = simple(campo.value).split(/\s+/).filter(Boolean);
      let hay = false;
      filas.forEach(f => {
        const t = simple(f.dataset.texto);
        f.hidden = !palabras.every(p => t.includes(p));
        hay = hay || !f.hidden;
      });
      vacio.hidden = hay || !filas.length;
    });
    campo.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
  });
  document.querySelectorAll('form[data-confirma]').forEach(form => form.addEventListener('submit', e => {
    const pregunta = e.submitter && e.submitter.dataset.confirmar;
    if (pregunta && !window.confirm(pregunta)) e.preventDefault();
  }));
})();
