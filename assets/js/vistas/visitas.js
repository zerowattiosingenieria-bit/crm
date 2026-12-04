/* vistas/visitas.js — «Mis visitas» (12/11/2026, petición de Nando).
 *
 * Las visitas de los últimos 30 días, de la más nueva a la más antigua.
 * En cada una, de un vistazo y con un toque: ¿hubo sentada?, ¿proyecto
 * hecho?, ¿proyecto enviado? Y debajo, qué ha dicho el cliente (con fecha),
 * la siguiente acción y el estado de la operación. Pulsando en el cliente o
 * en la dirección se abre su ficha. Muy sencillo, pensado para el móvil.
 *
 * El proyecto, en la misma tarjeta: si ya está hecho, se descarga con un
 * toque; si no, se describe (con fotos) y se pide al ingeniero desde aquí.
 */

import {h, poner, txt, hoyISO, telHref} from '../util.js';
import * as api from '../api.js';
import {cargando, avisoError, aviso} from '../ui.js';
import {prepara, abrirArchivo} from './proyecto.js';
import {panelFotosIngenieroCliente} from './fotos-ingeniero.js';

const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
const K_VER = 'zw.crm.visitas.ver';

function cabeceraDia(iso) {
  const hoy = hoyISO();
  const d = new Date(iso + 'T12:00:00');
  const ayer = new Date(hoy + 'T12:00:00'); ayer.setDate(ayer.getDate() - 1);
  if (iso === hoy) return 'Hoy';
  if (iso === ayer.toLocaleDateString('sv-SE')) return 'Ayer';
  return DIAS[d.getDay()][0].toUpperCase() + DIAS[d.getDay()].slice(1) + ' ' + d.getDate() + ' ' + MESES[d.getMonth()];
}
/* WhatsApp del cliente (12/11/2026, Nando): abre el chat con un saludo ya escrito. */
function waHref(tel, nombre) {
  let n = String(tel || '').replace(/\D/g, '');
  if (n.startsWith('00')) n = n.slice(2);
  if (n.length === 9) n = '34' + n;
  if (n.length < 11) return '';
  const yo = ((api.estado.usuario || {}).nombre || '').split(' ')[0];
  const nom = String(nombre || '').split(/[ ,(]/)[0];
  const txt = 'Hola' + (nom ? ' ' + nom : '') + ', soy ' + (yo || 'tu asesor') + ' de Zero Wattios.';
  return 'https://wa.me/' + n + '?text=' + encodeURIComponent(txt);
}
const fCorta = f => /^\d{4}-\d{2}-\d{2}/.test(f || '') ? f.slice(8, 10) + '/' + f.slice(5, 7) : '';

function tecnologias(t) {
  const n = String(t || '').toLowerCase();
  const out = [];
  if (n.includes('aero')) out.push(h('span.vis-tec.aero', 'Aerotermia'));
  if (n.includes('foto') || n.includes('fv')) out.push(h('span.vis-tec.fv', 'Fotovoltaica'));
  if (n.includes('bat')) out.push(h('span.vis-tec.bat', 'Baterías'));
  return out;
}

/* Un paso del recorrido: hecho (verde), no (rojo, solo la sentada) o pendiente (gris). */
function paso(et, ico, valor, alPulsar, {auto, titulo} = {}) {
  const clase = valor === true ? 'si' : valor === false ? 'no' : 'pte';
  return h('button.vis-paso.' + clase + (auto ? '.auto' : ''), {type: 'button', title: titulo || '', onclick: alPulsar},
    h('span.vis-paso-ico', valor === true ? '✓' : valor === false ? '✕' : ico),
    h('span.vis-paso-et', et));
}

export async function vistaVisitas({ir}) {
  const caja = h('div.visitas', cargando('Cargando tus visitas…'));
  const direccion = api.esDireccion();
  let ver = 'todas';
  try { ver = localStorage.getItem(K_VER) || 'todas'; } catch (e) { /* sin almacenamiento */ }
  let comercial = '';
  let lista = [];

  async function cargar() {
    try {
      const r = await api.visitasRecientes(30, comercial);
      lista = r.visitas || [];
      pinta();
    } catch (e) { poner(caja, h('p.nota', 'No se han podido cargar las visitas: ' + e.message)); }
  }

  const sinApunte = v => !v.ultimo || txt(v.ultimo.fecha) < txt(v.fecha);
  const FILTROS = [
    ['todas', 'Todas', () => true],
    ['sentada', 'Sin marcar sentada', v => v.sentada === null],
    ['proyecto', 'Sin proyecto', v => v.sentada !== false && !v.proyecto],
    ['enviar', 'Sin enviar', v => v.proyecto && !v.enviado],
    ['venta', 'Sin venta', v => v.sentada !== false && !v.venta],
    ['apunte', 'Sin apunte del cliente', v => v.sentada !== false && sinApunte(v)]
  ];

  function resumen() {
    const n = lista.length;
    const sent = lista.filter(v => v.sentada === true).length;
    const proy = lista.filter(v => v.proyecto).length;
    const env = lista.filter(v => v.enviado).length;
    const vent = lista.filter(v => v.venta).length;
    const pend = lista.filter(v => v.sentada !== false && sinApunte(v)).length;
    const tarj = (valor, et, total, clase) => {
      const p = total ? Math.round(valor / total * 100) : 0;
      return h('div.vis-kpi' + (clase ? '.' + clase : ''),
        h('div.vis-kpi-num', String(valor), total !== null ? h('small', ' / ' + total) : null),
        h('div.vis-kpi-et', et),
        total !== null ? h('div.vis-barra', h('i', {estilo: {width: p + '%'}})) : null);
    };
    return h('div.vis-kpis',
      tarj(n, 'visitas en 30 días', null),
      tarj(sent, 'sentadas', n),
      tarj(proy, 'proyectos hechos', sent || n),
      tarj(env, 'proyectos enviados', proy || n),
      tarj(vent, 'ventas', sent || n, vent ? 'bien' : ''),
      tarj(pend, 'sin apuntar qué dijo el cliente', null, pend ? 'alerta' : 'bien'));
  }

  function tarjetaVisita(v) {
    const c = v.cliente;
    const irFicha = () => ir('cliente/' + encodeURIComponent(c.id));
    const cuerpo = h('div.vis-card' + (v.sentada === false ? '.caida' : ''));

    async function marcar(campo, valor) {
      try {
        const r = await api.visitaMarcar(v.id, campo, valor);
        Object.assign(v, r.visita);
        poner(cuerpo, ...contenido());
        refrescarCabecera();
      } catch (e) { avisoError(e); }
    }

    /* ---- el proyecto: descargarlo o pedirlo ---- */
    let abierto = false;
    function bloqueProyecto() {
      const pr = v.proy || {};
      const est = txt(v.proyecto_estado);
      if (pr.pdf) {
        return h('div.vis-proy.listo',
          h('div.vis-proy-txt', h('b', '📄 Proyecto listo'), h('small', pr.pdf.nombre + (pr.pdf.subido ? ' · ' + fCorta(pr.pdf.subido) : ''))),
          h('button.btn.lima.vis-proy-btn', {type: 'button', onclick: async e => {
            const b = e.currentTarget; b.disabled = true; const t = b.textContent; b.textContent = 'Descargando…';
            try { await abrirArchivo({id: pr.pdf.id}); } catch (err) { avisoError(err); }
            b.disabled = false; b.textContent = t;
          }}, '⤓ Descargar proyecto'));
      }
      if (est === 'pedido' || est === 'en_curso') {
        return h('div.vis-proy.pedido',
          h('div.vis-proy-txt', h('b', '⏳ ' + (est === 'en_curso' ? 'El ingeniero lo está preparando' : 'Pedido al ingeniero') + (pr.pedido ? ' el ' + fCorta(pr.pedido) : '')),
            pr.descripcion ? h('small', pr.descripcion.length > 140 ? pr.descripcion.slice(0, 140) + '…' : pr.descripcion) : null),
          h('span.vis-proy-n', '📷 ' + (pr.fotos || 0)));
      }
      if (v.sentada === false) return null;
      if (v.proyecto && est !== 'faltan_datos') {
        return h('div.vis-proy.fuera', h('div.vis-proy-txt', h('b', 'Proyecto hecho fuera del CRM'),
          h('small', 'Para descargarlo desde aquí, pide a dirección que lo suba a la ficha del cliente.')));
      }
      const falta = est === 'faltan_datos';
      if (!abierto && !falta) {
        return h('button.vis-proy-pedir', {type: 'button', onclick: () => { abierto = true; poner(cuerpo, ...contenido()); }},
          h('span', '✎'), ' Describir el proyecto y pedírselo al ingeniero');
      }
      /* el formulario */
      const desc = h('textarea.vis-nota.vis-proy-desc', {rows: 4,
        placeholder: 'Qué quiere el cliente y qué has visto: m², calefacción y gasto actual, gasto de luz, monofásica o trifásica, tejado y orientación, nº de placas, batería, lo que haga falta…'});
      desc.value = pr.descripcion || '';
      let nuevos = [];
      const lista = h('span.vis-proy-n');
      const cuenta = () => { lista.textContent = '📷 ' + ((pr.fotos || 0) + nuevos.length) + ' foto(s)' + (nuevos.length ? ' · ' + nuevos.length + ' por subir' : ''); };
      const camara = h('input', {type: 'file', accept: 'image/*', capture: 'environment', hidden: true});
      const galeria = h('input', {type: 'file', accept: 'image/*,application/pdf', multiple: true, hidden: true});
      [camara, galeria].forEach(inp => inp.addEventListener('change', () => { nuevos = nuevos.concat(Array.from(inp.files || [])); inp.value = ''; cuenta(); }));
      cuenta();
      /* 04/12/2026 (Nando): qué fotos necesita el ingeniero, una a una; las que se suban aquí cuentan para pedir. */
      const fotosIng = panelFotosIngenieroCliente(c.id, a => { if (a.clase === 'foto') { pr.fotos = (pr.fotos || 0) + 1; cuenta(); } }, {compacto: true});
      const pedirBtn = h('button.btn.lima.vis-proy-btn', {type: 'button', onclick: async () => {
        if (!txt(desc.value)) return aviso('Describe el proyecto para que el ingeniero sepa qué hacer.');
        const fotosNuevas = nuevos.filter(f => /^image\//.test(f.type)).length;
        if (!(pr.fotos || 0) && !fotosNuevas) return aviso('Añade al menos una foto de la casa (tejado, caldera, cuadro eléctrico) para que el ingeniero pueda hacerlo.');
        pedirBtn.disabled = true;
        try {
          let i = 0;
          for (const f of nuevos) {
            pedirBtn.textContent = 'Subiendo ' + (++i) + ' de ' + nuevos.length + '…';
            const listo = await prepara(f);
            await api.subirArchivo(Object.assign({cliente_id: c.id}, listo));
          }
          pedirBtn.textContent = 'Pidiendo…';
          const r = await api.visitaProyecto(v.id, desc.value);
          Object.assign(v, r.visita);
          abierto = false;
          aviso(r.pedido ? 'Proyecto pedido. Al ingeniero le llega el aviso.' : 'Descripción guardada.');
          poner(cuerpo, ...contenido());
          refrescarCabecera();
        } catch (e) { avisoError(e); pedirBtn.disabled = false; pedirBtn.textContent = falta ? 'Completar y volver a pedir' : 'Pedir al ingeniero'; }
      }}, falta ? 'Completar y volver a pedir' : 'Pedir al ingeniero');
      return h('div.vis-proy.form' + (falta ? '.falta' : ''),
        falta ? h('div.vis-proy-aviso', h('b', '⚠ El ingeniero necesita: '), pr.faltan || 'más datos') : h('b.vis-proy-tit', 'Pedir el proyecto al ingeniero'),
        desc,
        h('div', {estilo: {margin: '8px 0'}}, fotosIng),
        h('div.vis-fila.fin',
          h('div.vis-proy-fotos',
            h('button.btn.vis-proy-foto', {type: 'button', onclick: () => camara.click()}, '📷 Hacer foto'),
            h('button.btn.vis-proy-foto', {type: 'button', onclick: () => galeria.click()}, '🖼 Subir fotos o PDF'),
            lista, camara, galeria),
          h('div.vis-proy-fotos',
            falta ? null : h('button.btn.plano', {type: 'button', onclick: () => { abierto = false; poner(cuerpo, ...contenido()); }}, 'Cancelar'),
            pedirBtn)));
    }

    function contenido() {
      const sentadaSig = v.sentada === null ? true : v.sentada === true ? false : null;
      const pasos = h('div.vis-pasos',
        paso('Sentada', '?', v.sentada, () => marcar('sentada', sentadaSig),
          {titulo: 'Pulsa para cambiar: sin marcar → sí → no llegó a sentarse'}),
        h('span.vis-linea' + (v.proyecto ? '.ok' : '')),
        paso('Proyecto hecho', '▤', v.proyecto ? true : null, () => {
          if (v.proyecto_auto) return aviso('El proyecto está hecho en el CRM: no hace falta marcarlo.');
          marcar('proyecto', !v.proyecto);
        }, {auto: v.proyecto_auto, titulo: v.proyecto_auto ? 'Hecho en el CRM' : 'Márcalo si el proyecto ya está hecho'}),
        h('span.vis-linea' + (v.enviado ? '.ok' : '')),
        paso('Enviado al cliente', '✉', v.enviado ? true : null, () => {
          /* 23/11/2026: el comercial también lo puede quitar si no está enviado. */
          marcar('enviado', !v.enviado);
        }, {auto: v.enviado_auto, titulo: v.enviado ? 'Enviado. Pulsa si en realidad no se le ha mandado' : 'Márcalo cuando le hayas mandado el proyecto al cliente'}),
        h('span.vis-linea' + (v.venta ? '.ok' : '')),
        paso('Venta', '€', v.venta ? true : null,
          () => aviso(v.venta ? 'Venta: la financiera la ha aprobado o el cliente ya ha pagado.' : 'La venta se marca sola cuando la financiera la aprueba o el cliente paga.'),
          {auto: true, titulo: 'Automática: cuando la financiera la aprueba o el cliente paga'}));

      const ops = api.opciones('estadosOperacion');
      const sel = h('select.vis-sel', h('option', {value: ''}, v.operacion ? '— sin cambiar —' : '— elige —'),
        ops.map(([val, et]) => h('option', {value: val, selected: v.operacion && v.operacion.estado === val ? true : null}, et)));
      const nota = h('textarea.vis-nota', {rows: 2, placeholder: '¿Qué te ha dicho el cliente?'});
      const fNota = h('input.vis-fecha', {type: 'date', valor: hoyISO()});
      const accion = h('input.vis-accion', {type: 'text', placeholder: 'Siguiente acción (llamar, firma, segunda visita…)'});
      const fAcc = h('input.vis-fecha', {type: 'date'});
      const guardar = h('button.btn.lima.vis-guardar', {type: 'button', onclick: async () => {
        const estado = sel.value && (!v.operacion || sel.value !== v.operacion.estado) ? sel.value : '';
        if (!txt(nota.value) && !txt(accion.value) && !estado) return aviso('Escribe qué te ha dicho el cliente, la siguiente acción o cambia el estado.');
        guardar.disabled = true;
        try {
          const r = await api.visitaApunte({id: v.id, nota: nota.value, fecha: fNota.value, siguiente: accion.value, siguiente_fecha: fAcc.value, estado});
          Object.assign(v, r.visita);
          aviso((r.cambios && r.cambios.length) ? 'Apuntado. Según tu comentario: ' + r.cambios.join(' · ') : 'Apuntado en la ficha del cliente.');
          poner(cuerpo, ...contenido());
          refrescarCabecera();
        } catch (e) { avisoError(e); guardar.disabled = false; }
      }}, 'Guardar');

      const proyBloque = bloqueProyecto();
      const ult = v.ultimo;
      return [
        h('div.vis-cab',
          h('div.vis-hora', h('b', v.hora || '—'), h('small', fCorta(v.fecha))),
          h('div.vis-quien',
            h('a.vis-nombre', {href: '#cliente/' + encodeURIComponent(c.id), onclick: e => { e.preventDefault(); irFicha(); }}, c.nombre || 'Sin nombre'),
            h('a.vis-dir', {href: '#cliente/' + encodeURIComponent(c.id), onclick: e => { e.preventDefault(); irFicha(); }},
              [c.direccion, c.municipio].filter(Boolean).join(' · ') || 'Sin dirección'),
            /* 28/11/2026: el email del cliente, visible para todos (Nando). */
            c.email ? h('a.vis-dir', {href: 'mailto:' + c.email, title: 'Escribirle un correo'}, '✉ ' + c.email) : null,
            h('div.vis-tecs', tecnologias(v.tecnologia),
              direccion ? h('span.vis-com', api.nombrePersona(v.comercial_id)) : null)),
          c.telefono ? h('div.vis-contacto',
            h('a.btn.vis-tel', {href: telHref(c.telefono), title: 'Llamar'}, '☎'),
            waHref(c.telefono) ? h('a.btn.vis-wa', {href: waHref(c.telefono, c.nombre), target: '_blank', rel: 'noopener', title: 'Escribirle por WhatsApp'},
              h('span.vis-wa-ico', {html: '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.3-.4.7-1.3a.5.5 0 0 0 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7a2.8 2.8 0 0 0 1.8-1.3 2.3 2.3 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3z"/></svg>'})) : null) : null),
        pasos,
        proyBloque,
        ult ? h('div.vis-ultimo',
          h('span.vis-ult-f', fCorta(ult.fecha)), ' ', ult.nota || '—',
          ult.proximo_paso ? h('div.vis-ult-acc', '→ ' + ult.proximo_paso + (ult.proxima_fecha ? ' · ' + fCorta(ult.proxima_fecha) : '')) : null) : null,
        h('div.vis-form',
          h('div.vis-fila', nota, h('label.vis-lbl', 'Fecha', fNota)),
          h('div.vis-fila', accion, h('label.vis-lbl', 'Para el', fAcc)),
          h('div.vis-fila.fin', h('label.vis-lbl.ancho', 'Estado de la operación', sel), guardar))
      ];
    }
    poner(cuerpo, ...contenido());
    return cuerpo;
  }

  let cab = null;
  function refrescarCabecera() { if (cab) cab.replaceWith(cab = resumen()); }

  function pinta() {
    const filtro = (FILTROS.find(f => f[0] === ver) || FILTROS[0])[2];
    const vis = lista.filter(filtro);
    cab = resumen();
    const chips = h('div.vis-filtros', FILTROS.map(([id, et, fn]) => {
      const n = lista.filter(fn).length;
      return h('button.vis-chip' + (ver === id ? '.activo' : ''), {type: 'button', onclick: () => {
        ver = id; try { localStorage.setItem(K_VER, id); } catch (e) { /* nada */ } pinta();
      }}, et, h('span', String(n)));
    }));
    let selCom = null;
    if (direccion) {
      const comerciales = (api.estado.usuarios || []).filter(u => ['comercial', 'admin', 'superadmin'].includes(u.rol) || u.rol === 'comercial');
      selCom = h('select.vis-sel.com', {onchange: e => { comercial = e.target.value; poner(caja, cargando('Cargando visitas…')); cargar(); }},
        h('option', {value: ''}, 'Todos los comerciales'),
        comerciales.map(u => h('option', {value: u.id, selected: String(u.id) === String(comercial) ? true : null}, u.nombre)));
    }
    const grupos = [];
    let dia = null;
    vis.forEach(v => {
      const d = txt(v.fecha).slice(0, 10);
      if (d !== dia) { dia = d; grupos.push(h('h3.vis-dia', cabeceraDia(d))); }
      grupos.push(tarjetaVisita(v));
    });
    poner(caja,
      h('p.nota.vis-intro', 'Tus visitas de los últimos 30 días, la más nueva arriba. Marca con un toque si hubo sentada, si el proyecto está hecho y si se lo has enviado, y apunta qué te ha dicho el cliente. La venta se marca sola cuando la financiera la aprueba o el cliente paga. Pulsa en el nombre o en la dirección para abrir su ficha.'),
      cab,
      h('div.vis-barra-filtros', chips, selCom),
      vis.length ? h('div.vis-lista', grupos) : h('p.nota.vis-vacio', lista.length ? 'Nada pendiente en este filtro. ¡Bien!' : 'No tienes visitas en los últimos 30 días.'));
  }

  cargar();
  return caja;
}
