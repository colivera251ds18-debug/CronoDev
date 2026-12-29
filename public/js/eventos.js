// Mejoras del formulario de eventos. Las reglas se validan siempre en el servidor.
(function () {
  const form = document.getElementById('form-evento');
  if (!form) return;

  const mostrar = (selector, visible) => form.querySelectorAll(selector).forEach(n => { n.hidden = !visible; });
  const tipo = () => {
    const soloFecha = ['FER', 'CONM'].includes(form.elements.etiqueta.value);
    mostrar('[data-con-lista]', !soloFecha);
    mostrar('[data-solo-fecha]', soloFecha);
  };
  form.addEventListener('change', tipo);
  tipo();

  form.addEventListener('submit', e => {
    const pregunta = e.submitter && e.submitter.dataset.confirmar;
    if (pregunta && !window.confirm(pregunta)) e.preventDefault();
  });

  const aviso = document.getElementById('cambio');
  if (!aviso) return;
  const boton = form.querySelector('button[value="publicar"]');
  const campos = [...form.querySelectorAll('[data-avisa]')];
  const revisar = () => {
    const cambio = campos.some(c => c.value !== c.defaultValue);
    boton.textContent = cambio ? 'Guardar y avisar' : 'Guardar cambios';
    aviso.classList.toggle('destacado', cambio);
  };
  form.addEventListener('input', revisar);
  revisar();
})();
