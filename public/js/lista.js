// Pase de lista: cada marca se guarda primero en el celular y luego se envía.
// Si no hay conexión, espera en localStorage y sale al recuperarla o al volver a abrir las listas.
(function () {
  const raiz = document.querySelector('[data-marcas]');
  if (!raiz) return;
  const { lista, usuario, csrf } = raiz.dataset;
  const CLAVE = 'cronodev:marcas:' + usuario; // { lista: { alumno: { e: estado, t: hora } } }
  const cola = document.getElementById('cola');
  const REINTENTO = 15000;
  let memoria = {};
  let enviando = null;
  let problema = '';

  const leer = () => {
    try { return JSON.parse(localStorage.getItem(CLAVE)) || {}; } catch { return memoria; }
  };
  const guardar = datos => {
    Object.keys(datos).forEach(k => { if (!Object.keys(datos[k]).length) delete datos[k]; });
    memoria = datos;
    try { localStorage.setItem(CLAVE, JSON.stringify(datos)); } catch { /* sin almacenamiento, queda en memoria */ }
  };
  const esperan = () => Object.values(leer()).reduce((n, l) => n + Object.keys(l).length, 0);

  const avisar = () => {
    const n = esperan();
    cola.hidden = !n || !problema;
    if (cola.hidden) return;
    const marcas = n === 1 ? '1 marca' : n + ' marcas';
    cola.textContent = {
      red: `Sin conexión: ${marcas} de este celular se ${n === 1 ? 'enviará' : 'enviarán'} al recuperarla.`,
      sesion: `Tu sesión venció. Tienes ${marcas} sin enviar: `,
      cerrada: `Una lista ya se cerró y ${marcas} de este celular no se ${n === 1 ? 'guardó' : 'guardaron'}. Pide a la junta de carrera que la reabra y vuelve a entrar aquí.`,
    }[problema];
    if (problema === 'sesion') {
      const a = document.createElement('a');
      a.href = 'login.php';
      a.textContent = 'ingresa otra vez en este celular.';
      cola.append(a);
    }
    if (problema === 'cerrada') {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = 'Descartar esas marcas';
      b.addEventListener('click', () => { guardar({}); problema = ''; avisar(); });
      cola.append(' ', b);
    }
  };

  const pintar = estados => {
    const mias = leer()[lista] || {};
    raiz.querySelectorAll('[data-alumno]').forEach(fila => {
      const id = fila.dataset.alumno;
      if (!mias[id] && !(estados && id in estados)) return;
      const estado = mias[id] ? mias[id].e : estados[id];
      fila.querySelectorAll('.opcion-marca').forEach(b => b.setAttribute('aria-pressed', String(b.value === estado)));
    });
    const filas = [...raiz.querySelectorAll('[data-alumno]')];
    const actual = f => (f.querySelector('.opcion-marca[aria-pressed=true]') || { value: '' }).value;
    document.querySelectorAll('[data-cuenta]').forEach(c => {
      c.textContent = filas.filter(f => actual(f) === c.dataset.cuenta).length;
    });
  };

  const enviarLista = async id => {
    const marcas = leer()[id];
    const cuerpo = new URLSearchParams({ csrf, json: '1' });
    Object.entries(marcas).forEach(([alumno, m]) => {
      cuerpo.append(`marcas[${alumno}]`, m.e);
      cuerpo.append(`hace[${alumno}]`, Math.max(0, Math.round((Date.now() - m.t) / 1000)));
    });
    let r;
    try {
      r = await fetch('lista.php?id=' + id, { method: 'POST', body: cuerpo });
    } catch {
      return 'red';
    }
    if (r.status >= 500) return 'red';
    const esJson = (r.headers.get('Content-Type') || '').includes('json');
    if (!esJson && r.status !== 404) return 'sesion';
    const datos = esJson ? await r.json() : {};
    if (r.status === 409) return 'cerrada';
    // Se retiran solo las marcas enviadas: si alguien volvió a marcar mientras tanto, esa queda.
    const ahora = leer();
    Object.entries(marcas).forEach(([alumno, m]) => {
      if (ahora[id] && ahora[id][alumno] && ahora[id][alumno].t === m.t) delete ahora[id][alumno];
    });
    guardar(ahora);
    if (id === lista && datos.estados) {
      pintar(datos.estados);
      document.getElementById('ultima').textContent = datos.ultima;
    }
    return '';
  };

  const enviar = () => {
    enviando = enviando || (async () => {
      let peor = '';
      for (const id of Object.keys(leer())) {
        const r = await enviarLista(id);
        peor = r || peor;
        if (r === 'red' || r === 'sesion') break;
      }
      problema = peor;
      enviando = null;
      avisar();
      // Una marca hecha durante el envío sale en seguida.
      if (!problema && esperan()) return enviar();
    })();
    return enviando;
  };

  if (lista) {
    raiz.addEventListener('submit', e => {
      const b = e.submitter;
      if (!b) return;
      e.preventDefault();
      const datos = leer();
      const mias = datos[lista] = datos[lista] || {};
      const marcar = (fila, estado) => { mias[fila.dataset.alumno] = { e: estado, t: Date.now() }; };
      if (b.id === 'todos') {
        raiz.querySelectorAll('[data-alumno]').forEach(f => { if (!f.querySelector('.opcion-marca[aria-pressed=true]')) marcar(f, 'Asistió'); });
      } else if (b.getAttribute('aria-pressed') !== 'true') {
        marcar(b.closest('[data-alumno]'), b.value);
      }
      guardar(datos);
      pintar();
      enviar();
    });
    document.getElementById('cerrar').addEventListener('click', async e => {
      if (!esperan()) return;
      e.preventDefault();
      await enviar();
      if (!(leer()[lista])) location.href = e.target.href;
      else cola.scrollIntoView({ block: 'center' });
    });
    pintar();
  }
  window.addEventListener('online', enviar);
  setInterval(() => { if (esperan()) enviar(); }, REINTENTO);
  if (esperan()) enviar();
})();
