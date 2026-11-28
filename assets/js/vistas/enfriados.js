/* vistas/enfriados.js — Clientes en frío (28/11/2026, Nando).
   «Todo lo que lleve más de 3 meses pendiente sin contactar ni dar novedad pasarlo a enfriado,
   y que los pueda recuperar de una lista.» El CRM los pasa solo cada mañana (enfriar.php);
   aquí se ven con su último contacto y se recuperan al estado que tenían. */
import {h, poner, txt, fechaCorta, normal} from '../util.js';
import * as api from '../api.js';
import {tabla, kpi, kpis, cargando, filtros, aviso} from '../ui.js';

const ESTADOS = {nuevo: 'Nuevo', captado: 'Captado', cita: 'Cita', sentada: 'Sentada', propuesta: 'Propuesta', negociando: 'Negociando'};
const hoy = () => new Date().toLocaleDateString('sv-SE');

export async function vistaEnfriados({refrescar}) {
  const caja = h('div', cargando('Cargando los clientes en frío…'));
  let datos = null;
  const est = {q: '', persona: '', previo: ''};
  const arriba = h('div'), hueco = h('div'), abajo = h('div');
  let barraNodo = null;

  async function cargar() {
    try { datos = await api.pedir('clientesEnfriados'); } catch (e) { return poner(caja, h('p.nota', 'No se ha podido cargar: ' + e.message)); }
    pinta();
  }

  async function recuperar(c, boton) {
    boton.disabled = true;
    try {
      const r = await api.pedir('recuperarFrio', {cliente_id: c.id});
      aviso('Recuperado: vuelve a «' + (ESTADOS[r.estado] || r.estado) + '» con una llamada para hoy.');
      if (refrescar) await refrescar();
      await cargar();
    } catch (e) { boton.disabled = false; aviso(e.message, 'error'); }
  }

  function pinta() {
    const todos = datos.clientes || [];
    const personas = [...new Map(todos.flatMap(c => [[c.comercial_id, c.comercial], [c.captador_id, c.captador]]).filter(x => x[0])).entries()];
    if (!barraNodo) barraNodo = filtros([
      {id: 'q', et: 'Buscar por dirección, nombre, teléfono o email…', valor: est.q},
      {id: 'previo', tipo: 'select', valor: est.previo, opciones: [['', 'Cualquier estado anterior']].concat(Object.entries(ESTADOS))},
      personas.length > 1 ? {id: 'persona', tipo: 'select', valor: est.persona, opciones: [['', 'Todas las personas']].concat(personas)} : null
    ].filter(Boolean), v => { Object.assign(est, v); pinta(); }).nodo;
    const q = normal(est.q);
    const l = todos.filter(c => (!est.previo || c.previo === est.previo)
      && (!est.persona || c.comercial_id === est.persona || c.captador_id === est.persona)
      && (!q || normal([c.direccion, c.nombre, c.municipio, c.telefono, c.email].join(' ')).includes(q)));
    const auto = todos.filter(c => c.automatico).length;
    if (!arriba.isConnected) poner(caja, arriba, hueco, abajo);
    if (hueco.firstChild !== barraNodo) poner(hueco, barraNodo);
    poner(arriba,
      h('div', {estilo: {margin: '0 0 12px'}},
        h('h2', {estilo: {margin: 0}}, '❄ Clientes en frío'),
        h('p.nota', {estilo: {margin: '2px 0 0'}}, 'Clientes pendientes (nuevo, captado, cita, sentada o propuesta) sin contacto ni novedades en ' + (datos.dias || 90) +
          ' días. El CRM los pasa solo cada mañana; los que están negociando no se enfrían, se le recuerdan al comercial. Nunca se enfría a quien ha firmado.')),
      kpis(kpi('En frío', String(l.length), l.length === todos.length ? 'en total' : 'con estos filtros, de ' + todos.length),
        kpi('Enfriados por el CRM', String(auto), 'el resto se puso en frío a mano'),
        kpi('Última revisión', datos.ultima ? fechaCorta(String(datos.ultima).slice(0, 10)) : '—', 'cada día a las 06:40')));
    poner(abajo, tabla([
      {clave: 'direccion', et: 'Cliente', valor: c => [c.direccion, c.nombre].filter(Boolean).join(' · '),
        pinta: c => h('a', {href: '#cliente/' + c.id}, h('b', c.direccion || c.nombre), c.direccion ? h('div.nota', c.nombre) : null)},
      {clave: 'telefono', et: 'Contacto', pinta: c => h('div', c.telefono ? h('a', {href: 'tel:' + c.telefono.replace(/\s/g, '')}, c.telefono) : '—',
        c.email ? h('div.nota', h('a', {href: 'mailto:' + c.email}, c.email)) : null)},
      {clave: 'previo', et: 'Estaba en', valor: c => ESTADOS[c.previo] || c.previo || '—'},
      {clave: 'ultimo', et: 'Último contacto', valor: c => c.ultimo || '', pinta: c => c.ultimo ? fechaCorta(c.ultimo) : '—'},
      {clave: 'fecha', et: 'En frío desde', valor: c => c.fecha, pinta: c => h('div', fechaCorta(c.fecha), h('div.nota', {estilo: {maxWidth: '260px'}}, c.motivo))},
      {clave: 'comercial', et: 'Comercial'},
      {clave: 'captador', et: 'Captador'},
      {clave: 'id', et: '', noOrden: true, pinta: c => { const b = h('button.btn.mini', {onclick: e => { e.stopPropagation(); recuperar(c, b); }}, '↺ Recuperar'); return b; }}
    ], l, {vacio: 'No hay clientes en frío.', ordenInicial: {clave: 'fecha', desc: true}, csv: 'clientes-en-frio-' + hoy() + '.csv'}));
  }

  cargar();
  return caja;
}
