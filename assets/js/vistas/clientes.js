/* vistas/clientes.js — listado de clientes y ficha completa. */

import {tarjetaInstalacion, panelDineroCliente} from './ficha-instalacion.js';
import {tarjetaDocumentacion} from './doc-tramite.js';
import {veVisor} from './visor3d.js';
import {veCotizador} from './cotizador.js';
import {h, poner, txt, num, eur, eur2, miles, pct, fechaCorta, fechaLarga, haceDias,
        normal, telHref, waHref, mapsHref, comoLlegarHref, destinoDe, suma, hoyISO,
        etiquetaCliente, recortar} from '../util.js';
import * as api from '../api.js';
import {tarjeta, tabla, kpi, kpis, etiquetaEstado, marca, ventanaFormulario, ventana,
        aviso, avisoError, confirmar, filtros} from '../ui.js';
import {editorOperacion, tarjetaOperacion} from './operaciones.js';
import {panelProyecto, abrirArchivo} from './proyecto.js';
import {panelInstaladores, veSubcontratas} from './subcontratas.js';
import {panelFicha} from './ficha.js';
import {avisoDuplicadoVivo, ventanaYaExiste, duplicadoLocal, faltaPorMeter, menuApuntar, panelHistorial, panelCambios,
        panelCitas, sucesosDe, ventanaRepetidos, CAMPOS_VIVIENDA, CAMPOS_CONTACTO} from './ficha-cliente.js';

/* ---------- campos del formulario de cliente ---------- */
export const camposCliente = () => [
  {separador: 'Quién es'},
  {id: 'nombre', et: 'Nombre y apellidos', requerido: true, ancho: 2},
  {id: 'dni', et: 'DNI / NIE'},
  {id: 'fecha_nacimiento', et: 'Fecha de nacimiento', tipo: 'fecha', ayuda: 'Para felicitarle el cumpleaños (aviso a Rubén 3 días antes).'},
  {id: 'cotitular', et: 'Cotitular'},
  {id: 'telefono', et: 'Teléfono', tipo: 'tel'},
  {id: 'email', et: 'Correo', tipo: 'email'},

  {separador: 'Dónde vive'},
  {id: 'direccion', et: 'Dirección', ancho: 2},
  {id: 'municipio', et: 'Municipio'},
  {id: 'cp', et: 'Código postal'},
  {id: 'coordenadas', et: 'Coordenadas (lat,lng)', ayuda: 'Se copian de Google Maps'},
  {id: 'tipo_vivienda', et: 'Tipo de vivienda', tipo: 'select',
   opciones: ['Chalet', 'Adosado', 'Pareado', 'Piso', 'Casa de pueblo', 'Nave', 'Local', 'Otro']},
  {id: 'regimen', et: 'Régimen', tipo: 'select', opciones: ['Propietario', 'Inquilino', 'En venta']},
  {id: 'm2', et: 'Superficie (m²)', tipo: 'numero'},
  {id: 'personas', et: 'Personas en casa', tipo: 'numero'},
  {id: 'anyo', et: 'Año de construcción'},

  {separador: 'Qué gasta hoy'},
  {id: 'calefaccion', et: 'Calefacción actual', tipo: 'select',
   opciones: ['Gasóleo', 'Gas natural', 'Propano', 'Eléctrica', 'Biomasa', 'Bomba de calor', 'Sin calefacción']},
  {id: 'gasto_combustible', et: 'Gasto en combustible (€)', tipo: 'euro'},
  {id: 'periodo_combustible', et: 'Periodo', tipo: 'select', opciones: ['al año', 'al mes', 'por depósito']},
  {id: 'gasto_luz_mes', et: 'Gasto de luz (€/mes)', tipo: 'euro'},
  {id: 'comercializadora', et: 'Comercializadora'},
  {id: 'cups', et: 'CUPS'},
  {id: 'potencia_contratada', et: 'Potencia contratada (kW)', tipo: 'numero', paso: '0.01'},
  {id: 'ya_fv', et: '¿Tiene ya fotovoltaica?', tipo: 'select',
   opciones: ['No', 'Sí, quiere ampliar', 'Sí, completa']},

  {separador: 'Comercial'},
  {id: 'estado', et: 'Estado', tipo: 'select', opciones: api.opciones('estadosCliente'), vacio: false},
  {id: 'origen', et: 'Origen', tipo: 'select', opciones: api.opciones('origenes')},
  {id: 'interes', et: 'Interés (1-10)', tipo: 'numero', min: 1, max: 10},
  {id: 'proxima_accion', et: 'Próxima acción'},
  {id: 'proxima_fecha', et: 'Fecha de la próxima acción', tipo: 'fecha'},
  {id: 'perfil', et: 'Perfil del cliente', tipo: 'area', ancho: 3},
  {id: 'otros', et: 'Otros datos de interés', tipo: 'area', ancho: 3}
];

/* 30/11/2026 (Nando): al dar de alta un cliente se elige su comercial de una lista. */
const opcionesComercial = () => api.estado.usuarios.filter(u => api.esComercialU(u)).map(u => [u.id, u.nombre]);
const campoComercialAlta = () => [
  {separador: 'Comercial'},
  {id: 'comercial_id', et: 'Comercial que lleva el cliente', tipo: 'select', opciones: opcionesComercial(), ancho: 3}
];

const camposAsignacion = () => api.puede('editarTodo') ? [
  {separador: 'Asignación'},
  {id: 'comercial_id', et: 'Comercial', tipo: 'select', opciones: opcionesComercial()},
  /* 01/12/2026 (Nando): otro comercial que también ve y trabaja la ficha (p. ej. Machichaco 20, Nando y Rober). */
  {id: 'comerciales_extra', et: 'Otro comercial que también la lleva', tipo: 'select', vacio: '— nadie más —', opciones: opcionesComercial()},
  {id: 'captador_id', et: 'Captador', tipo: 'select',
   opciones: api.estado.usuarios.filter(u => u.rol === 'captador').map(u => [u.id, u.nombre])}
] : [];

/* Un solo formulario de cliente para todo; `solo` lo recorta a una parte
   (contacto, vivienda…) para no tener que bajar por cuarenta campos. */
export function editorCliente(cliente, alTerminar, {solo, titulo, ir} = {}) {
  const esAlta = !(cliente && cliente.id);
  /* En el alta, el comercial va arriba y lo elige cualquiera; después solo dirección puede cambiarlo. */
  let campos = esAlta
    ? campoComercialAlta().concat(camposCliente(), camposAsignacion().filter(x => x.id !== 'comercial_id'))
    : camposCliente().concat(camposAsignacion());
  if (solo) {
    campos = campos.filter(x => !x.separador && solo.includes(x.id));
  }
  const extra = h('div');
  let vf;
  const guardar = async (datos, forzar) => {
    if (cliente && cliente.id) datos.id = cliente.id;
    if (forzar) datos.forzar = true;
    const r = await api.guardarCliente(datos);
    aviso('Cliente guardado.');
    if (r.duplicado) aviso((r.duplicado.posible ? 'Ojo: puede que ya exista (' : 'Ojo: con ese ' + r.duplicado.por + ' ya hay otra ficha (') +
      (r.duplicado.posible ? r.duplicado.por + ': ' : '') + r.duplicado.etiqueta + ', ' +
      r.duplicado.id + '). Dirección puede fusionarlas desde Clientes › Fichas repetidas.', 'error');
    await alTerminar(r.cliente);
    /* 28/11/2026 (mejora 6): en propuesta, negociando o ganado tiene que haber una operación con importe. */
    if (r.falta_operacion && r.cliente) {
      aviso('Falta registrar la operación con su importe (IVA incl.). Rellénala ahora; si no, queda una tarea pendiente.', 'error');
      editorOperacion(null, r.cliente, async () => { if (typeof alTerminar === 'function') await alTerminar(r.cliente); });
    }
  };
  vf = ventanaFormulario({
    titulo: titulo || (cliente && cliente.id ? 'Editar ' + etiquetaCliente(cliente) : 'Nuevo cliente'),
    ancha: !solo || solo.length > 6,
    campos,
    valores: cliente || {estado: 'nuevo', periodo_combustible: 'al año', municipio: '',
      comercial_id: api.esComercialU(api.estado.usuario) ? String(api.estado.usuario.id) : ''},
    extra,
    alGuardar: async datos => {
      try { await guardar(datos); }
      catch (e) {
        if (ventanaYaExiste(e, {ir, forzar: async () => { await guardar(datos, true); vf.ventana.cerrar(); }})) {
          const err = new Error('No guardado: ese cliente ya existe.'); throw err;
        }
        throw e;
      }
    }
  });
  if (!solo || solo.includes('telefono') || solo.includes('direccion')) {
    /* Arriba del todo, que se vea en cuanto se escribe el teléfono. */
    vf.formulario.nodo.prepend(avisoDuplicadoVivo(vf.formulario, {salvoId: cliente && cliente.id,
      alAbrir: ir ? id => { vf.ventana.cerrar(); ir('cliente/' + id); } : null}));
  }
  return vf;
}

/* ---------- gasto anual estimado ---------- */
export function gastoAnual(c) {
  const luz = num(c.gasto_luz_mes) * 12;
  const comb = num(c.gasto_combustible);
  const p = normal(c.periodo_combustible);
  const anual = p === 'al mes' ? comb * 12 : (p.startsWith('por dep') ? comb * 2 : comb);
  return Math.round(luz + anual);
}

/* ---------- lo que se mira de la última instalación ---------- */

/* La operación que manda es la más reciente: firma, propuesta o alta. */
export function ultimaOperacion(c) {
  const fecha = o => txt(o.fecha_firma) || txt(o.fecha_propuesta) || txt(o.creado);
  return api.operacionesDe(c.id).slice()
    .sort((a, b) => fecha(b).localeCompare(fecha(a)))[0] || null;
}

const GRUPO_TIPO = {fv: 'fv', aero: 'aero', fv_aero: 'fv_aero'};
export const tipoInstalacion = c => {
  const o = ultimaOperacion(c);
  return o ? (GRUPO_TIPO[normal(o.tipo)] || 'otro') : '';
};

/* Firmada en adelante, la financiera ya ha dicho que sí; antes (propuesta
   o financiación en estudio) está pendiente de su respuesta. */
const ESTADOS_APROBADA = ['firmada', 'tramite', 'material', 'instalacion', 'instalada', 'legalizada', 'cerrada'];
export const PAGOS = [
  ['aprobada', 'Financiación aprobada', 'bien'],
  ['pendiente', 'Financiación pendiente', 'aviso'],
  ['contado', 'Contado', 'info'],
  ['sin_definir', 'Forma de pago sin definir', ''],
  ['sin', 'Sin operación', '']
];
export function pagoDe(c) {
  const o = ultimaOperacion(c);
  if (!o) return {clave: 'sin', texto: 'Sin operación', clase: ''};
  const forma = normal(o.forma_pago);
  const financiada = forma === 'financiado' || (!!txt(o.financiera) && forma !== 'contado');
  if (!financiada) return forma === 'contado'
    ? {clave: 'contado', texto: 'Contado', clase: 'info'}
    : {clave: 'sin_definir', texto: 'Sin definir', clase: ''};
  const fin = txt(o.financiera);
  const estado = normal(o.estado);
  if (estado === 'cancelada') return {clave: 'cancelada', texto: 'Financiación cancelada', clase: 'mal', financiera: fin};
  if (ESTADOS_APROBADA.includes(estado)) return {clave: 'aprobada', texto: 'Financiación aprobada', clase: 'bien', financiera: fin};
  return {clave: 'pendiente', texto: 'Financiación pendiente', clase: 'aviso', financiera: fin};
}

/* Una visita (cita de captación) de hoy en adelante que nadie ha confirmado. */
export const visitaSinConfirmar = c => api.estado.captaciones.some(k =>
  String(k.cliente_id) === String(c.id) && txt(k.fecha) >= hoyISO() &&
  normal(k.estado_cita) !== 'confirmada');

/* ---------- comentarios propios ---------- */
/* Cada comercial deja su comentario sobre el cliente y sale en el listado.
   Se guarda como un apunte de seguimiento con origen «comentario»: así no
   hace falta tocar el servidor, no pisa ningún campo del cliente y queda
   quién lo escribió y cuándo. Cada uno edita el suyo. */
export const comentariosDe = c => api.estado.seguimiento
  .filter(s => String(s.cliente_id) === String(c.id) && txt(s.origen) === 'comentario')
  .sort((a, b) => txt(b.fecha).localeCompare(txt(a.fecha)) ||
                  txt(b.creado).localeCompare(txt(a.creado)));
export const ultimoComentario = c => comentariosDe(c)[0] || null;
const miComentario = c => comentariosDe(c)
  .find(s => String(s.usuario_id) === String((api.estado.usuario || {}).id)) || null;

export function editarComentario(c, alTerminar) {
  const mio = miComentario(c);
  return ventanaFormulario({
    titulo: 'Tu comentario · ' + etiquetaCliente(c),
    campos: [{id: 'nota', et: 'Comentario', tipo: 'area', ancho: 3, requerido: true, filas: 4,
      pista: 'Lo que el equipo tiene que saber de este cliente, en dos líneas.',
      ayuda: 'Sale en el listado de clientes. Cada comercial tiene el suyo y lo puede cambiar cuando quiera.'}],
    valores: {nota: mio ? txt(mio.nota) : ''},
    textoBoton: mio ? 'Guardar cambios' : 'Guardar comentario',
    alGuardar: async datos => {
      const r = await api.guardarSeguimiento(mio
        ? {id: mio.id, cliente_id: c.id, nota: datos.nota, fecha: hoyISO()}
        : {cliente_id: c.id, canal: 'otro', origen: 'comentario', fecha: hoyISO(), nota: datos.nota});
      /* Se apunta en local para no recargar todo y perder los filtros. */
      const fila = Object.assign({}, mio || {}, r.seguimiento || {},
        {origen: 'comentario', nota: datos.nota, fecha: hoyISO()});
      const lista = api.estado.seguimiento;
      const i = lista.findIndex(s => String(s.id) === String(fila.id));
      if (i >= 0) lista[i] = fila; else lista.push(fila);
      aviso('Comentario guardado.');
      if (alTerminar) await alTerminar(fila);
    }
  });
}

/* En el listado sale el último comentario de cada persona (como mucho
   tres), el tuyo primero: así nadie tapa lo que ha escrito otro. */
/* Botón «Proyecto PDF» en la cabecera de la ficha (19/11/2026, pedido de
   Nando): si el cliente tiene un proyecto hecho, descarga el último PDF sin
   tener que entrar en la pestaña Proyecto. Si no hay ninguno, no sale. */
function botonProyectoPdf(c) {
  const hueco = h('span', {estilo: {display: 'contents'}});
  api.proyectoDe(c.id).then(d => {
    const pdfs = ((d && d.archivos) || []).filter(a => a.clase === 'proyecto' &&
      (/pdf/i.test(txt(a.mime)) || /\.pdf$/i.test(txt(a.nombre))));
    if (!pdfs.length || !hueco.isConnected) return;
    const a = pdfs[0]; // llegan ordenados del más nuevo al más antiguo
    const b = h('button.btn', {
      title: 'Descargar el último proyecto: ' + txt(a.nombre) + ' (' + fechaCorta(a.subido) + ')',
      onclick: async () => {
        const texto = b.textContent;
        b.disabled = true; b.textContent = 'Descargando…';
        try { await abrirArchivo(a); } catch (e) { avisoError(e); }
        finally { b.disabled = false; b.textContent = texto; }
      }}, '📄 Proyecto PDF');
    hueco.replaceWith(b);
  }).catch(() => {});
  return hueco;
}

/* ---------- Mandar el proyecto por correo (23/11/2026, Nando) ----------
   «Un botón para mandar el proyecto por mail, que adjunte el proyecto, y que solo le salte al
   comercial en sus borradores.» El CRM no envía nada: prepara un borrador con el PDF adjunto
   que se abre en el correo del comercial (Outlook) para que lo revise y lo mande él. */
const b64utf8 = t => btoa(unescape(encodeURIComponent(t)));
const partir76 = t => t.replace(/.{1,76}/g, m => m + '\r\n');
function emlBorrador({para, asunto, cuerpo, adjunto}) {
  const lim = '=_zw_' + Math.random().toString(36).slice(2);
  const nombre = adjunto.nombre || 'Proyecto.pdf';
  return ['X-Unsent: 1', 'To: ' + para, 'Subject: =?UTF-8?B?' + b64utf8(asunto) + '?=', 'MIME-Version: 1.0',
    'Content-Type: multipart/mixed; boundary="' + lim + '"', '', '--' + lim,
    'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: base64', '', partir76(b64utf8(cuerpo)),
    '--' + lim, 'Content-Type: ' + (adjunto.mime || 'application/pdf') + '; name="=?UTF-8?B?' + b64utf8(nombre) + '?="',
    'Content-Transfer-Encoding: base64', 'Content-Disposition: attachment; filename="=?UTF-8?B?' + b64utf8(nombre) + '?="', '',
    partir76(adjunto.datos.replace(/\s+/g, '')), '--' + lim + '--', ''].join('\r\n');
}
function textoCorreoProyecto(c) {
  const nombre = txt(c.nombre).split(/\s+/)[0] || '';
  const ops = api.operacionesDe(c.id).filter(o => normal(o.estado) !== 'cancelada');
  const op = ops[0];
  const tipo = op ? (api.etiquetaCatalogo('tiposOperacion', op.tipo) || '').toLowerCase() : '';
  const total = op ? num(op.total) : 0;
  const cuota = op && num(op.cuota) && normal(op.forma_pago) === 'financiado' ? num(op.cuota) : (total ? Math.round(total * 0.012894 * 100) / 100 : 0);
  const yo = api.estado.usuario || {};
  const asunto = 'Tu proyecto de ' + (tipo || 'instalación') + (txt(c.direccion) ? ' · ' + txt(c.direccion).replace(/,.*$/, '') : '');
  const cuerpo = 'Hola ' + nombre + ',\n\n' +
    'Te adjunto el proyecto de tu instalación' + (tipo ? ' de ' + tipo : '') + (txt(c.direccion) ? ' en ' + txt(c.direccion).replace(/,.*$/, '') : '') + ', con todo lo que incluye, el ahorro que vas a tener y las ayudas.\n\n' +
    (cuota ? 'Con la financiación a 10 años, la cuota queda en ' + cuota.toLocaleString('es-ES', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' € al mes, y puedes amortizar cuando quieras a coste 0 (por ejemplo, cuando lleguen las ayudas) para bajarla.\n\n' : '') +
    'Échale un vistazo con calma y cualquier duda me dices y lo vemos.\n\n' +
    'Un saludo,\n' + (txt(yo.nombre) || '') + '\nZero Wattios';
  return {asunto, cuerpo};
}
function botonCorreoProyecto(c) {
  const rol = (api.estado.usuario || {}).rol;
  if (rol === 'captador') return null;
  const hueco = h('span', {estilo: {display: 'contents'}});
  api.proyectoDe(c.id).then(d => {
    const pdfs = ((d && d.archivos) || []).filter(a => a.clase === 'proyecto' && (/pdf/i.test(txt(a.mime)) || /\.pdf$/i.test(txt(a.nombre))));
    if (!pdfs.length || !hueco.isConnected) return;
    hueco.replaceWith(h('button.btn', {title: 'Prepara un borrador de correo con el proyecto adjunto, para que lo revises y lo mandes tú', onclick: () => ventanaCorreoProyecto(c, pdfs[0])}, '✉ Proyecto por correo'));
  }).catch(() => {});
  return hueco;
}
function ventanaCorreoProyecto(c, archivo) {
  const t = textoCorreoProyecto(c);
  const para = h('input', {type: 'email', value: txt(c.email), placeholder: 'correo del cliente', estilo: {width: '100%'}});
  const asunto = h('input', {value: t.asunto, estilo: {width: '100%'}});
  const cuerpo = h('textarea', {rows: 10, estilo: {width: '100%'}}); cuerpo.value = t.cuerpo;
  const cargarPdf = async () => { const r = await api.descargarArchivo(archivo.id); return {nombre: r.nombre || archivo.nombre, mime: r.mime || 'application/pdf', datos: r.datos}; };
  const bajar = (contenido, nombre, tipo) => { const url = URL.createObjectURL(new Blob([contenido], {type: tipo})); const a = h('a', {href: url, download: nombre});
    document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(url), 30000); };
  const v = ventana({titulo: '✉ Proyecto por correo · ' + etiquetaCliente(c), ancha: true, cuerpo: h('div', {estilo: {display: 'grid', gap: '10px'}},
    h('p.nota', {estilo: {margin: 0}}, 'No se envía nada desde el CRM: se te abre como borrador en tu correo, con el proyecto adjunto (' + txt(archivo.nombre) + '), para que lo revises y lo mandes tú.'),
    h('label.campo', h('span', 'Para'), para), h('label.campo', h('span', 'Asunto'), asunto), h('label.campo', h('span', 'Texto'), cuerpo)),
    acciones: [
      h('button.btn', {onclick: async e => { e.currentTarget.disabled = true;
        try { await abrirArchivo(archivo); location.href = 'mailto:' + encodeURIComponent(para.value) + '?subject=' + encodeURIComponent(asunto.value) + '&body=' + encodeURIComponent(cuerpo.value);
          aviso('Se ha descargado el PDF: adjúntalo en el correo que se abre.', 'ok'); } catch (er) { avisoError(er); } e.currentTarget.disabled = false; }}, 'Abrir en mi correo y descargar el PDF'),
      h('button.btn.primario', {onclick: async e => { e.currentTarget.disabled = true;
        try {
          if (!txt(para.value)) throw new Error('Pon el correo del cliente.');
          const adj = await cargarPdf();
          bajar(emlBorrador({para: para.value.trim(), asunto: asunto.value, cuerpo: cuerpo.value, adjunto: adj}), 'Borrador - ' + asunto.value.replace(/[\\/:*?"<>|]+/g, '-').slice(0, 80) + '.eml', 'message/rfc822');
          aviso('Borrador descargado: ábrelo (doble clic) y se abre en Outlook con el proyecto adjunto, listo para revisar y enviar.', 'ok');
          v.cerrar();
        } catch (er) { avisoError(er); e.currentTarget.disabled = false; } }}, '✉ Crear borrador con el proyecto adjunto')
    ]});
}

export function comentariosPorPersona(c) {
  const yo = String((api.estado.usuario || {}).id);
  const vistos = new Set();
  return comentariosDe(c).filter(s => {
    const k = String(s.usuario_id);
    if (vistos.has(k)) return false;
    vistos.add(k);
    return true;
  }).sort((a, b) => (String(b.usuario_id) === yo) - (String(a.usuario_id) === yo));
}

const celdaComentario = (c, alCambiar) => {
  const lista = comentariosPorPersona(c);
  return h('div', {estilo: {minWidth: '170px', maxWidth: '280px'}},
    lista.length ? lista.slice(0, 3).map(u => h('div', {title: txt(u.nota), estilo: {marginBottom: '3px'}},
      h('span', recortar(u.nota, 90)),
      h('div.nota', api.nombrePersona(u.usuario_id) + ' · ' + fechaCorta(u.fecha))))
      : h('span.nota', 'Sin comentario'),
    lista.length > 3 ? h('div.nota', '+' + (lista.length - 3) + ' más en la ficha') : null,
    h('button.btn.mini.plano', {estilo: {padding: '2px 6px', marginTop: '2px'},
      onclick: e => { e.stopPropagation(); editarComentario(c, alCambiar); }}, '✎ Comentario'));
};

/* Lo que le falta a una ficha (los mismos datos clave que «Falta por meter» en la ficha). */
const nada = () => {};
const faltanDe = c => faltaPorMeter(c, {editarContacto: nada, editarVivienda: nada, irA: nada}).map(x => x[0]).filter(x => x !== 'Próximo paso con fecha');

/* ================= listado ================= */
export async function vistaClientes({ir, refrescar}) {
  const caja = h('div');
  const estado = {texto: '', estado: '', municipio: '', persona: '', tipo: '', pago: '', estado_op: '',
                  visita: '', orden: 'reciente'};

  const municipios = [...new Set(api.estado.clientes.map(c => txt(c.municipio)).filter(Boolean))]
    .sort((a, b) => a.localeCompare(b, 'es'));

  const f = filtros([
    {id: 'texto', et: 'Buscar por nombre, dirección, teléfono, comentario…'},
    {id: 'estado', tipo: 'select', opciones: [['', 'Todos los estados']].concat(api.opciones('estadosCliente'))},
    {id: 'municipio', tipo: 'select', opciones: [['', 'Todos los municipios']].concat(municipios)},
    ...(api.esDireccion() ? [{id: 'persona', tipo: 'select',
      opciones: [['', 'Todos los comerciales']].concat(api.estado.usuarios.map(u => [u.id, u.nombre]))}] : []),
    {id: 'tipo', tipo: 'select', opciones: [['', 'Cualquier instalación'], ['fv', 'Fotovoltaica'],
      ['aero', 'Aerotermia'], ['fv_aero', 'FV + aerotermia'], ['otro', 'Otra instalación'],
      ['ninguna', 'Sin instalación']]},
    {id: 'pago', tipo: 'select', opciones: [['', 'Cualquier forma de pago']]
      .concat(PAGOS.map(([v, e]) => [v, e]))},
    {id: 'estado_op', tipo: 'select', opciones: [['', 'Cualquier estado de operación']]
      .concat(api.opciones('estadosOperacion'))},
    {id: 'visita', tipo: 'select', opciones: [['', 'Todas las visitas'],
      ['sin_confirmar', 'Con visita sin confirmar']]},
    /* 21/11/2026: fichas a las que les faltan datos clave (gasto, m² del Catastro, teléfono…). */
    {id: 'incompletas', tipo: 'select', opciones: [['', 'Todas las fichas'], ['si', 'Solo fichas con datos que faltan']]},
    ...(api.puede('editarTodo') ? [{tipo: 'boton', et: '⧉ Fichas repetidas',
     accion: () => ventanaRepetidos({ir, refrescar})}] : []),
    {tipo: 'boton', et: '+ Nuevo cliente', clase: 'primario',
     accion: () => editorCliente(null, async c => { await refrescar(); ir('cliente/' + c.id); }, {ir})}
  ], v => { Object.assign(estado, v); pinta(); });

  const contenedor = h('div');

  function filtrar() {
    const q = normal(estado.texto);
    return api.estado.clientes.filter(c => {
      if (estado.estado && txt(c.estado) !== estado.estado) return false;
      if (estado.municipio && txt(c.municipio) !== estado.municipio) return false;
      if (estado.persona && txt(c.comercial_id) !== estado.persona && txt(c.captador_id) !== estado.persona && !txt(c.comerciales_extra).split(',').map(x => x.trim()).includes(estado.persona)) return false;
      if (estado.tipo) {
        const t = tipoInstalacion(c);
        if (estado.tipo === 'ninguna' ? t !== '' : t !== estado.tipo) return false;
      }
      if (estado.pago && pagoDe(c).clave !== estado.pago) return false;
      if (estado.estado_op) {
        const o = ultimaOperacion(c);
        if (!o || normal(o.estado) !== estado.estado_op) return false;
      }
      if (estado.visita === 'sin_confirmar' && !visitaSinConfirmar(c)) return false;
      if (estado.incompletas === 'si' && !faltanDe(c).length) return false;
      if (!q) return true;
      return [c.nombre, c.direccion, c.municipio, c.telefono, c.email, c.id, c.perfil,
              ...comentariosDe(c).map(s => s.nota)]
        .some(x => normal(x).includes(q));
    }).sort((a, b) => txt(b.modificado || b.creado).localeCompare(txt(a.modificado || a.creado)));
  }

  function pinta() {
    const lista = filtrar();
    const porEstado = {};
    lista.forEach(c => { porEstado[txt(c.estado)] = (porEstado[txt(c.estado)] || 0) + 1; });

    const t = tabla([
      {clave: 'nombre', et: 'Cliente', valor: c => etiquetaCliente(c), pinta: c => h('div',
        h('b', etiquetaCliente(c)),
        h('div.nota', [txt(c.municipio), txt(c.telefono)].filter(Boolean).join(' · ') || '—'),
        visitaSinConfirmar(c) ? h('div', {estilo: {marginTop: '3px'}}, marca('VISITA NO CONFIRMADA', 'mal')) : null,
        estado.incompletas === 'si' ? h('div', {estilo: {marginTop: '3px', color: '#9A5B00', fontSize: '12px'}}, 'Falta: ' + faltanDe(c).join(', ')) : null)},
      {clave: 'estado', et: 'Estado', pinta: c => etiquetaEstado(c.estado,
        api.etiquetaCatalogo('estadosCliente', c.estado))},
      {clave: 'interes', et: 'Interés', num: true, valor: c => num(c.interes),
       pinta: c => num(c.interes) ? num(c.interes) + '/10' : '—'},
      {clave: 'gasto', et: 'Gasto anual', num: true, valor: c => gastoAnual(c),
       pinta: c => gastoAnual(c) ? eur(gastoAnual(c)) : '—'},
      {clave: 'operacion', et: 'Instalación', valor: c => {
        const o = ultimaOperacion(c);
        return o ? api.etiquetaCatalogo('tiposOperacion', o.tipo) : '';
      }, pinta: c => {
        const o = ultimaOperacion(c);
        if (!o) return '—';
        return h('div', h('span', api.etiquetaCatalogo('tiposOperacion', o.tipo)),
          h('div.nota', eur(o.total) + ' · ' + api.etiquetaCatalogo('estadosOperacion', o.estado)));
      }},
      {clave: 'pago', et: 'Pago', valor: c => pagoDe(c).texto, pinta: c => {
        const p = pagoDe(c);
        if (p.clave === 'sin') return '—';
        return h('div', marca(p.texto, p.clase), p.financiera ? h('div.nota', p.financiera) : null);
      }},
      ...(api.esDireccion() ? [{clave: 'comercial', et: 'Comercial',
        valor: c => api.nombrePersona(c.comercial_id)}] : []),
      {clave: 'proxima', et: 'Próximo paso', valor: c => txt(c.proxima_fecha),
       pinta: c => txt(c.proxima_fecha)
         ? h('div', h('span', {estilo: txt(c.proxima_fecha) < hoyISO() ? {color: 'var(--mal)', fontWeight: '600'} : null},
             fechaCorta(c.proxima_fecha)), h('div.nota', txt(c.proxima_accion)))
         : '—'},
      {clave: 'comentario', et: 'Comentario', valor: c => comentariosPorPersona(c).map(s => txt(s.nota)).join(' | '),
       pinta: c => celdaComentario(c, () => pinta())},
      {clave: 'modificado', et: 'Actividad', valor: c => txt(c.modificado || c.creado),
       pinta: c => h('span.nota', haceDias(txt(c.modificado || c.creado).slice(0, 10)))}
    ], lista, {
      alPulsar: c => ir('cliente/' + c.id),
      vacio: 'No hay clientes con esos filtros.',
      csv: 'clientes_zerowattios.csv'
    });

    poner(contenedor,
      kpis(
        kpi('Clientes', miles(lista.length), api.esDireccion() ? 'en total' : 'tuyos'),
        kpi('En marcha', miles(lista.filter(c => !['ganado', 'perdido', 'ko'].includes(txt(c.estado))).length),
          'sin cerrar'),
        kpi('Ganados', miles(porEstado.ganado || 0), 'instalaciones vendidas', {estado: 'bien'}),
        kpi('Gasto medio', eur(lista.length ? suma(lista, gastoAnual) / lista.length : 0), 'energía al año'),
        kpi('Fichas incompletas', miles(lista.filter(c => faltanDe(c).length).length), 'pulsa para verlas',
          {estado: 'aviso', alPulsar: () => { const sel = [...f.nodo.querySelectorAll('select')].find(x => [...x.options].some(o => o.value === 'si' && /faltan/.test(o.textContent))); estado.incompletas = 'si'; if (sel) sel.value = 'si'; pinta(); }})
      ),
      tarjeta(miles(lista.length) + ' cliente(s)', t, {
        sinRelleno: true,
        acciones: [h('button.btn.mini', {onclick: () => t.exportar && t.exportar()}, 'Exportar CSV')]
      }));
  }

  pinta();
  return poner(caja, f.nodo, contenedor);
}

/* ================= ficha ================= */
/* ---------- KO (23/11/2026, Nando): el cliente no demuestra interés ----------
   Lo ponen el comercial o dirección, siempre con motivo. Sale en «Clientes KO». */
export const MOTIVOS_KO = [['sin_interes', 'No muestra interés'], ['no_contesta', 'No contesta / ilocalizable'], ['precio', 'Le parece caro'],
  ['no_financia', 'No quiere o no le aprueban la financiación'], ['otra_empresa', 'Lo ha hecho con otra empresa'], ['no_apta', 'La vivienda no es apta'],
  ['sin_fecha', 'Lo pospone sin fecha'], ['no_decide', 'No decide quien tiene que decidir'], ['otro', 'Otro motivo']];
/* 23/11/2026: también el captador (en sus clientes), siempre que el cliente no haya firmado. */
export const puedeKO = () => api.esDireccion() || ['comercial', 'captador'].includes((api.estado.usuario || {}).rol);
const motivoKO = k => (MOTIVOS_KO.find(m => m[0] === k) || [k, k || 'Sin motivo'])[1];

export function ponerKO(c, refrescar) {
  const citas = api.captacionesDe(c.id).filter(k => !['venta', 'sentada', 'cancelada', 'no_sentada', 'potencial'].includes(normal(k.resultado)));
  ventanaFormulario({
    titulo: '✕ Poner en KO · ' + etiquetaCliente(c),
    textoBoton: 'Poner en KO',
    campos: [
      {id: 'motivo', et: 'Motivo del KO', tipo: 'select', opciones: MOTIVOS_KO, requerido: true, vacio: 'Elige el motivo'},
      {id: 'detalle', et: 'Explícalo (qué ha dicho, desde cuándo…)', tipo: 'area', filas: 4},
      citas.length ? {id: 'cancelar_citas', et: 'Cancelar también sus ' + citas.length + (citas.length === 1 ? ' cita pendiente' : ' citas pendientes'), tipo: 'check'} : null
    ].filter(Boolean),
    valores: {cancelar_citas: 'si'},
    extra: h('p.nota', 'El cliente deja de salir en la agenda, en los avisos y en los próximos pasos, y pasa al listado «Clientes KO». Se puede quitar el KO cuando quieras.'),
    alGuardar: async d => {
      const r = await api.pedir('marcarKO', {cliente_id: c.id, motivo: d.motivo, detalle: d.detalle, cancelar_citas: d.cancelar_citas === true || d.cancelar_citas === 'si'});
      aviso('Cliente en KO' + (r.citas_canceladas ? ' · ' + r.citas_canceladas + ' cita(s) cancelada(s)' : ''), 'ok');
      await refrescar();
    }
  });
}
export function quitarKO(c, refrescar) {
  ventanaFormulario({
    titulo: '↺ Quitar el KO · ' + etiquetaCliente(c), textoBoton: 'Quitar el KO',
    campos: [{id: 'nota', et: '¿Por qué vuelve? (opcional)', tipo: 'area', filas: 3}],
    extra: h('p.nota', 'El cliente vuelve al estado que tenía antes del KO. Ponle después el próximo paso con fecha.'),
    alGuardar: async d => { await api.pedir('quitarKO', {cliente_id: c.id, nota: d.nota}); aviso('KO quitado', 'ok'); await refrescar(); }
  });
}
function botonKO(c, refrescar) {
  if (!puedeKO() || normal(c.estado) === 'ganado' || (normal(c.estado) !== 'ko' && api.yaCompro(c))) return null;
  return normal(c.estado) === 'ko'
    ? h('button.btn', {onclick: () => quitarKO(c, refrescar), title: 'El cliente vuelve a estar en marcha'}, '↺ Quitar KO')
    : h('button.btn', {onclick: () => ponerKO(c, refrescar), title: 'El cliente no demuestra interés: pasa al listado de clientes KO', estilo: {color: 'var(--mal, #c0392b)'}}, '✕ KO');
}
function bandaKO(c, refrescar) {
  if (normal(c.estado) !== 'ko') return null;
  return h('div', {estilo: {background: '#FBEDEA', border: '1px solid #f0c4bb', borderRadius: '10px', padding: '10px 14px', margin: '0 0 12px', display: 'flex', gap: '12px', alignItems: 'center', flexWrap: 'wrap'}},
    h('b', {estilo: {fontSize: '18px', color: '#b23a2a'}}, 'KO'),
    h('div', {estilo: {flex: 1, minWidth: '220px'}}, h('b', motivoKO(txt(c.ko_motivo))),
      txt(c.ko_detalle) ? h('div', txt(c.ko_detalle)) : null,
      h('div.nota', 'Puesto en KO el ' + fechaCorta(c.ko_fecha || c.fecha_estado) + (txt(c.ko_por) ? ' por ' + api.nombrePersona(c.ko_por) : ''))),
    h('a', {href: '#ko'}, 'Ver todos los KO'),
    puedeKO() ? h('button.btn.mini', {onclick: () => quitarKO(c, refrescar)}, '↺ Quitar KO') : null);
}

/* ---------- Reagendar (23/11/2026, Nando): lo mismo que el KO, pero la cita pasa al captador ----------
   La cita se queda sin fecha y le sale solo al captador del cliente («Por reagendar»). Cuando le
   pone fecha nueva, vuelve a la agenda del comercial. */
export const MOTIVOS_REAGENDAR = [['no_puede', 'Aún no puede dar fecha'], ['anula', 'Anula la visita y la quiere otro día'], ['no_contesta', 'No contesta para confirmar'],
  ['fuera', 'Está fuera o de viaje'], ['comercial', 'El comercial no puede ese día'], ['falta_decisor', 'Falta quien decide'], ['otro', 'Otro motivo']];
const citaPorReagendar = c => api.captacionesDe(c.id).find(k => normal(k.estado_cita) === 'recontactar' && !txt(k.fecha) && normal(k.resultado || 'pendiente') === 'pendiente');

export function ponerReagendar(c, refrescar) {
  const cap = api.nombrePersona(api.captadorDe(c));
  ventanaFormulario({
    titulo: '↻ Reagendar · ' + etiquetaCliente(c), textoBoton: 'Pasar a ' + cap + ' para reagendar',
    campos: [
      {id: 'motivo', et: 'Motivo', tipo: 'select', opciones: MOTIVOS_REAGENDAR, requerido: true, vacio: 'Elige el motivo'},
      {id: 'volver_llamar', et: 'Volver a llamar el (si se sabe)', tipo: 'date'},
      {id: 'detalle', et: 'Explícalo (qué ha dicho, qué días le vienen mejor…)', tipo: 'area', filas: 3}
    ],
    extra: h('p.nota', 'La cita se queda sin fecha y pasa a ' + cap + ', su captador/a, que es quien le llama para darle día. Cuando tenga fecha, vuelve a la agenda del comercial.'),
    alGuardar: async d => {
      const r = await api.pedir('marcarReagendar', {cliente_id: c.id, motivo: d.motivo, detalle: d.detalle, volver_llamar: d.volver_llamar});
      aviso('Pasada a ' + (r.captador || cap) + ' para reagendar', 'ok');
      await refrescar();
    }
  });
}
function botonReagendar(c, refrescar) {
  if (!api.captadorDe(c) || ['ganado', 'ko', 'perdido'].includes(normal(c.estado)) || citaPorReagendar(c)) return null;
  return h('button.btn', {onclick: () => ponerReagendar(c, refrescar), title: 'El cliente quiere otro día: la cita pasa a su captador para que le dé fecha'}, '↻ Reagendar');
}
function bandaReagendar(c, refrescar) {
  const k = citaPorReagendar(c);
  /* Al comercial no le llegan: las reagendadas están siempre en manos del captador. */
  if (!k || (api.estado.usuario || {}).rol === 'comercial') return null;
  const motivo = (MOTIVOS_REAGENDAR.find(m => m[0] === txt(k.reag_motivo)) || [])[1];
  const soyCap = txt((api.estado.usuario || {}).id) === txt(k.captador_id || api.captadorDe(c));
  return h('div', {estilo: {background: '#FFF4DE', border: '1px solid #f1d9a6', borderRadius: '10px', padding: '10px 14px', margin: '0 0 12px', display: 'flex', gap: '12px', alignItems: 'center', flexWrap: 'wrap'}},
    h('b', {estilo: {fontSize: '18px', color: '#9a6a00'}}, '↻'),
    h('div', {estilo: {flex: 1, minWidth: '220px'}}, h('b', 'Pendiente de reagendar' + (motivo ? ' · ' + motivo : '')),
      txt(k.reag_detalle) ? h('div', txt(k.reag_detalle)) : null,
      h('div.nota', 'Lo lleva ' + api.nombrePersona(k.captador_id || c.captador_id) + (txt(k.volver_llamar) ? ' · volver a llamar el ' + fechaCorta(k.volver_llamar) : '') +
        (txt(k.reag_fecha) ? ' · desde el ' + fechaCorta(k.reag_fecha) : ''))),
    soyCap || api.esDireccion() ? h('button.btn.mini.primario', {onclick: () => import('./citas-cambios.js').then(m => m.ventanaReagendar(k, refrescar))}, 'Dar fecha') : null,
    soyCap || api.esDireccion() ? h('a', {href: '#reagendar'}, 'Ver todas') : null);
}

/* ---------- ¿Está enviado el proyecto? (23/11/2026, Nando) ----------
   «Se tiene que ver claro en la ficha si el proyecto está enviado, y el comercial indicarlo con un
   botón si está enviado o no.» Se mira el proyecto del CRM y las visitas (Mis visitas). El botón lo
   tienen el comercial del cliente y dirección; el captador solo lo ve. No manda nada al cliente. */
function bandaProyecto(c, refrescar) {
  const hueco = h('div');
  const yo = api.estado.usuario || {};
  const puede = api.esDireccion() || (api.esComercialU(yo) && (txt(c.comercial_id) === txt(yo.id) || txt(c.comerciales_extra).split(',').map(x => x.trim()).includes(txt(yo.id))));
  const listo = async () => { for (let i = 0; i < 40 && !hueco.isConnected; i++) await new Promise(r => setTimeout(r, 50)); return hueco.isConnected; };
  api.proyectoDe(c.id).then(async d => {
    if (!(await listo())) return;
    const pr = (d && d.proyecto) || {};
    const est = normal(pr.estado);
    const pdfs = ((d && d.archivos) || []).filter(a => a.clase === 'proyecto');
    const enCita = api.captacionesDe(c.id).map(k => txt(k.proyecto_enviado)).filter(Boolean).sort().pop() || '';
    const enviado = est === 'enviado' ? (txt(pr.enviado) || enCita || 'sí') : enCita;
    const hecho = est === 'entregado' || est === 'enviado' || pdfs.length > 0;
    if (!hecho && !enviado && !['pedido', 'en_curso', 'faltan_datos'].includes(est)) return;
    const caja = (fondo, borde, ...hijos) => h('div', {estilo: {background: fondo, border: '1px solid ' + borde, borderRadius: '10px', padding: '10px 14px',
      margin: '0 0 12px', display: 'flex', gap: '12px', alignItems: 'center', flexWrap: 'wrap'}}, ...hijos);
    const marcar = deshacer => async e => {
      e.currentTarget.disabled = true;
      try {
        const r = await api.enviadoProyecto(c.id, deshacer);
        aviso(deshacer ? 'Marcado como NO enviado' : 'Marcado como enviado' + (r && r.llamada ? '. Te queda apuntado llamarle el ' + fechaCorta(r.llamada) : ''), 'ok');
        await refrescar();
      } catch (er) { avisoError(er); e.currentTarget.disabled = false; }
    };
    /* 30/11/2026 (Nando): el comercial marca la firma según proyecto desde aquí. */
    const opsVivas = api.operacionesDe(c.id).filter(o => normal(o.estado) !== 'cancelada' && num(o.total) > 0)
      .sort((a, b) => txt(b.modificado || b.creado).localeCompare(txt(a.modificado || a.creado)));
    const opFirmada = opsVivas.find(o => ESTADOS_APROBADA.includes(normal(o.estado)));
    const opFirmable = opsVivas.find(o => ['propuesta', 'financiacion'].includes(normal(o.estado)));
    if (opFirmada) {
      hueco.replaceWith(caja('#E3F5CF', '#a8d97a', h('b', {estilo: {fontSize: '20px', color: '#3d7a00'}}, '✍'),
        h('div', {estilo: {flex: 1, minWidth: '220px'}}, h('b', 'FIRMADO según proyecto'),
          h('div.nota', [txt(opFirmada.fecha_firma) ? 'el ' + fechaCorta(opFirmada.fecha_firma) : '',
            eur(num(opFirmada.total)) + ' IVA incl.', txt(opFirmada.forma_pago)].filter(Boolean).join(' · '))),
        puede && normal(opFirmada.estado) === 'firmada' ? h('button.btn.mini', {title: 'Si se marcó sin querer (solo si no se ha cobrado nada)', onclick: async e => {
          if (!(await confirmar('¿Deshacer la firma? La operación vuelve a propuesta y el cliente deja de estar ganado.'))) return;
          e.currentTarget.disabled = true;
          try { await api.firmarSegunProyecto(c.id, {deshacer: true, operacion_id: opFirmada.id}); aviso('Firma deshecha', 'ok'); await refrescar(); }
          catch (er) { avisoError(er); e.currentTarget.disabled = false; }
        }}, '↺ Deshacer firma') : null));
      return;
    }
    const botonFirma = puede && (hecho || enviado) ? h('button.btn.primario', {estilo: {background: '#3d7a00', borderColor: '#3d7a00'},
      onclick: () => ventanaFirma(c, opFirmable, refrescar)}, '✍ Firmado según proyecto') : null;
    let nodo;
    if (enviado) {
      nodo = caja('#EAF7DA', '#bfe3a0', h('b', {estilo: {fontSize: '20px', color: '#3d7a00'}}, '✓'),
        h('div', {estilo: {flex: 1, minWidth: '220px'}}, h('b', 'Proyecto ENVIADO al cliente'),
          h('div.nota', [/^\d{4}-/.test(enviado) ? 'el ' + fechaCorta(enviado.slice(0, 10)) : '', txt(pr.enviado_por) ? 'marcado por ' + api.nombrePersona(pr.enviado_por) : ''].filter(Boolean).join(' · ') || 'Marcado como enviado')),
        botonFirma,
        puede ? h('button.btn.mini', {onclick: marcar(true), title: 'Si se marcó sin querer o aún no le ha llegado'}, '↺ No está enviado') : null);
    } else if (hecho) {
      nodo = caja('#FFF4DE', '#f1d9a6', h('b', {estilo: {fontSize: '20px', color: '#9a6a00'}}, '✉'),
        h('div', {estilo: {flex: 1, minWidth: '220px'}}, h('b', 'Proyecto hecho · SIN ENVIAR al cliente'),
          h('div.nota', (txt(pr.entregado) ? 'Listo desde el ' + fechaCorta(txt(pr.entregado).slice(0, 10)) + '. ' : '') + (puede ? 'Cuando se lo mandes, márcalo aquí.' : 'Lo marca su comercial cuando se lo manda.'))),
        puede ? h('button.btn.primario', {onclick: marcar(false)}, '✓ Marcar como enviado') : null,
        botonFirma);
    } else {
      nodo = caja('var(--fondo-2, #f1f2ec)', 'var(--linea, #e4e7de)', h('b', {estilo: {fontSize: '18px'}}, '📐'),
        h('div', {estilo: {flex: 1}}, h('b', est === 'faltan_datos' ? 'Proyecto parado: faltan datos' : 'Proyecto pedido al ingeniero'),
          h('div.nota', est === 'faltan_datos' && txt(pr.faltan) ? 'Falta: ' + txt(pr.faltan) : (txt(pr.pedido) ? 'Pedido el ' + fechaCorta(txt(pr.pedido).slice(0, 10)) : 'Todavía no está hecho'))));
    }
    hueco.replaceWith(nodo);
  }).catch(() => {});
  return hueco;
}

/* Ventana de «Firmado según proyecto»: forma de pago, fecha y una nota. */
function ventanaFirma(c, op, refrescar) {
  if (!op) {
    aviso('Para marcar la firma hace falta la instalación con su importe (IVA incl.). Ábrela y pon el importe.', 'error');
    editorOperacion(null, c, async () => { await refrescar(); });
    return;
  }
  const hoy = new Date(); const iso = hoy.getFullYear() + '-' + String(hoy.getMonth() + 1).padStart(2, '0') + '-' + String(hoy.getDate()).padStart(2, '0');
  ventanaFormulario({
    titulo: '✍ Firmado según proyecto · ' + etiquetaCliente(c),
    campos: [
      {separador: 'Operación: ' + (api.etiquetaCatalogo('tiposOperacion', op.tipo) || op.tipo || '') + ' · ' + eur(num(op.total)) + ' IVA incl.'},
      {id: 'forma_pago', et: 'Forma de pago', tipo: 'select', opciones: [['financiado', 'Financiado'], ['contado', 'Contado']]},
      {id: 'fecha_firma', et: 'Fecha de firma', tipo: 'fecha'},
      {id: 'nota', et: 'Nota (opcional)', tipo: 'area', ancho: 3}
    ],
    valores: {forma_pago: normal(op.forma_pago) === 'contado' ? 'contado' : 'financiado', fecha_firma: iso, nota: ''},
    alGuardar: async datos => {
      await api.firmarSegunProyecto(c.id, {operacion_id: op.id, forma_pago: datos.forma_pago, fecha_firma: datos.fecha_firma, nota: datos.nota});
      aviso('¡Firmado! El cliente pasa a ganado y dirección tiene la tarea de preparar la obra.', 'ok');
      await refrescar();
    }
  });
}

export async function vistaCliente({id, ir, refrescar}) {
  const c = api.cliente(id);
  if (!c) return h('.tarjeta', h('.cuerpo', h('h2', 'Este cliente no está en tu cartera'),
    h('p.nota', 'O lo lleva otra persona, o se ha borrado.'),
    h('button.btn', {onclick: () => ir('clientes')}, 'Volver a clientes')));

  const ops = api.operacionesDe(c.id);
  const seg = api.seguimientoDe(c.id);
  const contactos = seg.filter(s => txt(s.origen) !== 'comentario');
  const citas = api.captacionesDe(c.id);
  const total = suma(ops, 'total');

  const pestanas = h('.pestanas');
  const panel = h('div');
  const botones = {};
  const abrir = clave => { if (botones[clave]) botones[clave].click(); };

  /* Todo lo que se apunta sale de aquí y vuelve a esta misma ficha. */
  const acc = {
    contacto: () => nuevoSeguimiento(c, refrescar),
    comentario: () => editarComentario(c, async () => { await refrescar(); }),
    cita: () => import('./citas.js').then(m => m.nuevaCita({refrescar, clienteId: c.id})),
    instalacion: () => editorOperacion(null, c, async () => { await refrescar(); }),
    visita: () => { location.hash = '#visita/' + c.id; },
    contactoDatos: () => editorCliente(c, async () => { await refrescar(); },
      {solo: CAMPOS_CONTACTO, titulo: 'Contacto y dirección · ' + etiquetaCliente(c), ir}),
    vivienda: () => editorCliente(c, async () => { await refrescar(); },
      {solo: CAMPOS_VIVIENDA, titulo: 'Vivienda y consumo · ' + etiquetaCliente(c), ir}),
    todo: () => editorCliente(c, async () => { await refrescar(); }, {ir})
  };
  const apuntar = () => menuApuntar(c, {contacto: acc.contacto, comentario: acc.comentario, cita: acc.cita,
    instalacion: acc.instalacion, visita: acc.visita});

  const cabecera = h('.cabecera-ficha',
    h('.quien',
      /* Primero la calle y debajo el nombre, como se nombra a los clientes en todo el CRM. */
      txt(c.direccion) ? h('div.senas', {estilo: {fontSize: '14px'}},
        [txt(c.direccion), txt(c.municipio)].filter(Boolean).join(', ')) : null,
      h('h1', c.nombre),
      h('div.acciones', {estilo: {marginTop: '6px'}},
        etiquetaEstado(c.estado, api.etiquetaCatalogo('estadosCliente', c.estado)),
        txt(c.municipio) ? marca(c.municipio) : null,
        txt(c.origen) ? marca(api.etiquetaCatalogo('origenes', c.origen)) : null,
        num(c.interes) ? marca('Interés ' + num(c.interes) + '/10',
          num(c.interes) >= 8 ? 'bien' : (num(c.interes) <= 4 ? 'mal' : 'aviso')) : null,
        h('span.nota', c.id + ' · alta ' + fechaCorta(c.creado)))),
    h('.acciones',
      botonProyectoPdf(c),
      botonCorreoProyecto(c),
      txt(c.telefono) ? h('a.btn', {href: telHref(c.telefono)}, '☎ Llamar') : null,
      txt(c.telefono) ? h('a.btn', {href: waHref(c.telefono), target: '_blank'}, 'WhatsApp') : null,
      txt(c.coordenadas) || txt(c.direccion)
        ? h('a.btn', {href: comoLlegarHref(destinoDe(c)), target: '_blank', rel: 'noopener'}, '🚗 Ir')
        : null,
      h('button.btn', {onclick: acc.visita}, '📋 Modo visita'),
      veVisor() && (txt(c.coordenadas) || txt(c.direccion))
        ? h('button.btn', {onclick: () => ir('visor/' + encodeURIComponent(c.id)), title: 'Casa en 3D con el tejado, las placas y la aerotermia'}, '⌂ Visor 3D')
        : null,
      h('button.btn', {onclick: () => ir('avisar/' + encodeURIComponent(c.id)), title: 'Avisar a dirección de un problema con este cliente'}, '⚠ Incidencia'),
      botonReagendar(c, refrescar),
      botonKO(c, refrescar),
      h('button.btn.primario', {onclick: apuntar}, '+ Apuntar')));

  const tabs = [
    ['resumen', 'Resumen', () => panelResumen(c, ops, seg, refrescar, {acc, abrir, ir})],
    ['historial', 'Historial (' + sucesosDe(c).length + ')', () => h('div', panelHistorial(c, {apuntar}), panelCambios(c))],
    ['citas', 'Citas (' + citas.length + ')', () => panelCitas(c, {refrescar, nuevaCita: acc.cita})],
    ['vivienda', 'Vivienda y consumo', () => panelVivienda(c, acc.vivienda)],
    ['dimensionado', 'Ficha de dimensionado', () => panelFicha(c)],
    ['proyecto', 'Proyecto, fotos y documentos', () => panelProyecto(c)],
    veCotizador() && ['cotizar', 'Cotizar', () => { const caja = h('div', h('p.nota', 'Cargando el cotizador…'));
      import('./cotizador.js').then(m => m.vistaCotizador({id: c.id})).then(n => poner(caja, n))
        .catch(e => poner(caja, h('p.nota', 'No se ha podido abrir el cotizador: ' + e.message))); return caja; }],
    veVisor() && ['simulacion', 'Simulación 3D', () => { const caja = h('div', h('p.nota', 'Cargando la simulación…'));
      import('./visor3d.js').then(m => m.vistaVisor3d({id: c.id, embebido: true})).then(n => poner(caja, n))
        .catch(e => poner(caja, h('p.nota', 'No se ha podido abrir la simulación: ' + e.message))); return caja; }],
    ['instalaciones', 'Instalaciones (' + ops.length + ')', () => panelOperaciones(c, ops, refrescar, acc.instalacion)],
    /* 04/12/2026 (Nando): fotos y vídeos de marketing, antes y después de cada instalación. */
    ['marketing', '🎬 Marketing', () => { const caja = h('div', h('p.nota', 'Cargando…'));
      import('./marketing.js').then(m => poner(caja, m.panelMarketing(c))).catch(e => poner(caja, h('p.nota', 'No se ha podido abrir Marketing: ' + e.message))); return caja; }],
    veSubcontratas() && ['instaladores', 'Instaladores', () => panelInstaladores(c, ir)],
    /* Solo dirección: facturas, gastos, cobros y estimado de este cliente (21/11/2026). */
    api.puede('finanzas') && ['dinero', '🔒 Dinero', () => panelDineroCliente(c, ops)]
  ].filter(Boolean);
  tabs.forEach(([clave, nombre, pinta], i) => {
    const b = h('button', {onclick: () => {
      pestanas.querySelectorAll('button').forEach(x => x.classList.remove('activa'));
      b.classList.add('activa');
      poner(panel, pinta());
    }}, nombre);
    botones[clave] = b;
    if (!i) { b.classList.add('activa'); poner(panel, pinta()); }
    pestanas.appendChild(b);
  });
  botones.apuntar = {click: apuntar};

  return h('div',
    h('button.btn.plano', {estilo: {marginBottom: '8px'}, onclick: () => ir('clientes')}, '← Clientes'),
    cabecera,
    bandaKO(c, refrescar),
    bandaReagendar(c, refrescar),
    bandaProyecto(c, refrescar),
    kpis(
      kpi('Instalaciones', miles(ops.length), ops.length ? api.etiquetaCatalogo('tiposOperacion', ops[0].tipo) : 'ninguna'),
      kpi('Importe', eur(total), 'IVA incluido'),
      kpi('Gasto energético', eur(gastoAnual(c)), 'al año, antes de instalar'),
      kpi('Último contacto', contactos.length ? haceDias(contactos[0].fecha) : '—',
        contactos.length ? api.etiquetaCatalogo('canales', contactos[0].canal) : 'sin apuntes'),
      /* 23/11/2026: si el próximo paso es reagendar y el cliente tiene captador, al comercial no le llega. */
      (api.estado.usuario || {}).rol === 'comercial' && api.esPasoDelCaptador(c)
        ? kpi('Próximo paso', '—', 'reagendar: lo lleva ' + api.nombrePersona(api.captadorDe(c)))
        : kpi('Próximo paso', txt(c.proxima_fecha) ? fechaCorta(c.proxima_fecha) : '—',
          txt(c.proxima_accion) || 'sin definir',
          {estado: txt(c.proxima_fecha) && txt(c.proxima_fecha) < hoyISO() ? 'mal' : null})
    ),
    pestanas, panel);
}

const dato = (et, v) => h('.dato', h('.et', et), h('.v', v === '' || v === null || v === undefined ? '—' : v));

function panelResumen(c, ops, seg, refrescar, {acc, abrir, ir}) {
  const falta = faltaPorMeter(c, {editarContacto: acc.contactoDatos, editarVivienda: acc.vivienda,
    irA: k => k === 'apuntar' ? acc.contacto() : abrir(k)});
  const dup = duplicadoLocal(c, c.id);
  return h('div',
    dup ? h('.aviso-duplicado', {estilo: {marginBottom: '12px'}},
      h('b', '⚠ Posible ficha repetida: '), 'mismo ' + dup.por + ' que ' + etiquetaCliente(dup.cliente) + ' (' + dup.cliente.id + ').',
      h('.acciones', {estilo: {marginTop: '6px'}},
        h('button.btn.mini', {onclick: () => ir('cliente/' + dup.cliente.id)}, 'Ver la otra'),
        api.puede('editarTodo') ? h('button.btn.mini', {onclick: () => ventanaRepetidos({ir, refrescar})}, 'Fusionar') : null,
        api.puede('editarTodo') ? null : h('span.nota', 'Avisa a dirección para que las fusione.'))) : null,
    tarjetaInstalacion(c, ops, {abrir}),
    tarjetaDocumentacion(c),
    falta.length ? tarjeta('Falta por meter (' + falta.length + ')', h('.acciones',
      falta.map(([et, fn]) => h('button.btn.mini', {onclick: fn}, '+ ' + et))),
      {subtitulo: 'Pulsa y se abre justo donde va. Con esto la propuesta sale sin pedir nada más.'}) : null,
    h('.doble',
    tarjeta('Datos de contacto', h('div',
      dato('Nombre', c.nombre),
      dato('DNI', c.dni),
      txt(c.fecha_nacimiento) ? dato('Fecha de nacimiento', String(c.fecha_nacimiento).slice(0, 10).split('-').reverse().join('/')) : null,
      dato('Cotitular', c.cotitular),
      dato('Teléfono', txt(c.telefono) ? h('a', {href: telHref(c.telefono)}, c.telefono) : ''),
      dato('Correo', txt(c.email) ? h('a', {href: 'mailto:' + c.email}, c.email) : ''),
      h('.dato', h('.et', 'Dirección'),
        h('.v', [c.direccion, c.municipio, c.cp].filter(Boolean).join(', ') || '—',
          txt(c.direccion) || txt(c.coordenadas)
            ? h('.acciones', {estilo: {marginTop: '8px'}},
                h('a.btn.mini.lima', {href: comoLlegarHref(destinoDe(c)), target: '_blank',
                  rel: 'noopener'}, '🚗 Ir en coche'),
                h('a.btn.mini', {href: mapsHref(destinoDe(c)), target: '_blank'}, 'Ver en el mapa'),
                veVisor() ? h('button.btn.mini', {onclick: () => ir('visor/' + encodeURIComponent(c.id))}, '⌂ Visor 3D') : null)
            : null)),
      dato('Coordenadas', txt(c.coordenadas)
        ? h('a', {href: mapsHref(c.coordenadas), target: '_blank'}, c.coordenadas) : ''),
      dato('Comercial', api.nombrePersona(c.comercial_id) + (txt(c.comerciales_extra) ? ' y ' + txt(c.comerciales_extra).split(',').map(x => api.nombrePersona(x.trim())).join(', ') : '')),
      dato('Captador', txt(c.captador_id) ? api.nombrePersona(c.captador_id) : '')),
      {acciones: [h('button.btn.mini', {onclick: acc.contactoDatos}, 'Editar'),
                  h('button.btn.mini.plano', {onclick: acc.todo, title: 'Todos los datos del cliente'}, 'Todo')]}),
    h('div',
      tarjetaComentarios(c, refrescar),
      tarjeta('Perfil y notas', h('div',
        h('p', txt(c.perfil) || h('span.nota', 'Sin perfil apuntado.')),
        txt(c.otros) ? h('p.nota', c.otros) : null)),
      tarjeta('Últimos movimientos', (() => {
        const todos = sucesosDe(c).filter(e => e.fecha <= hoyISO());
        const ev = todos.slice(0, 5);
        /* El captador (y por recomendación de quién) se queda siempre a la vista,
           con su fecha de inicio, aunque haya muchos movimientos después (12/11/2026). */
        todos.slice(5).filter(e => /^captador/i.test(txt(e.texto))).forEach(e => ev.push(e));
        return ev.length ? h('ul.linea-tiempo', ev.map(e => h('li',
          h('.cuando', fechaCorta(e.fecha) + ' · ' + e.titulo),
          e.texto ? h('.que', e.texto) : null, e.pie ? h('.nota', e.pie) : null)))
          : h('.vacio', 'Todavía no hay nada apuntado.');
      })(), {acciones: [h('button.btn.mini', {onclick: () => abrir('historial')}, 'Ver todo')]}),
      tarjetaMonitorizacion(c))));
}

/* Monitorización SolaX Cloud (13/11/2026): última lectura diaria de la planta del cliente,
   generación acumulada, estado e incidencias/recomendaciones. Se carga aparte y solo se
   enseña si el cliente tiene planta en SolaX. */
function tarjetaMonitorizacion(c) {
  const caja = h('div', h('.vacio', 'Cargando la monitorización…'));
  const t = tarjeta('Monitorización SolaX', caja);
  t.style.display = 'none';
  api.pedir('monitorizacionCliente', {cliente_id: c.id}).then(r => {
    const L = (r && r.lecturas) || [];
    if (!L.length) return;
    t.style.display = '';
    const u = L[0], n = v => (v === '' || v === null || v === undefined) ? null : Number(v);
    const fmt = v => n(v) === null ? '—' : num(n(v)).toLocaleString('es-ES', {maximumFractionDigits: 1});
    /* 13/11/2026 (Nando): 7 y 30 días salían igual que «hoy» porque solo había una lectura.
       Se calcula con lecturas reales: diferencia de la producción total de SolaX entre la
       última lectura y la de hace N días (o suma diaria si faltan totales). Si el histórico
       aún no cubre el periodo, se dice desde cuándo hay datos en vez de inventar la cifra. */
    const dia0 = L[L.length - 1].fecha;
    const periodo = dias => {
      const lim = new Date(new Date(u.fecha + 'T12:00:00').getTime() - dias * 864e5).toISOString().slice(0, 10);
      const ant = L.filter(x => x.fecha <= lim);
      if (!ant.length) {
        const nd = new Set(L.map(x => x.fecha)).size;
        return {v: null, txt: 'aún sin datos suficientes · ' + nd + (nd === 1 ? ' día registrado' : ' días registrados') + ' (desde ' + fechaCorta(dia0) + ')'};
      }
      const enVentana = L.filter(x => x.fecha > lim && n(x.gen_dia) !== null);
      if (new Set(enVentana.map(x => x.fecha)).size >= dias) return {v: enVentana.reduce((a, x) => a + n(x.gen_dia), 0)};
      /* Faltan días (planta caída o sin revisión): diferencia de la producción total. */
      const ref = ant[0];
      if (n(u.gen_total) !== null && n(ref.gen_total) !== null && n(u.gen_total) >= n(ref.gen_total))
        return {v: n(u.gen_total) - n(ref.gen_total)};
      return {v: enVentana.reduce((a, x) => a + n(x.gen_dia), 0)};
    };
    const p7 = periodo(7), p30 = periodo(30);
    const ok = /normal/i.test(u.estado);
    const kwp = n(u.kwp);
    const esp = kwp && p30.v !== null ? p30.v / kwp : null;
    const conBat = n(u.bat_kwh) || n(u.carga_dia) || n(u.descarga_dia) || (n(u.soc) !== null && n(u.soc) > 0);
    poner(caja, h('div',
      h('p', h('b', ok ? '✓ ' : '⚠ '), h('b', u.estado || 'sin estado'), u.red ? ' · ' + u.red : '',
        h('span.nota', ' · lectura del ' + fechaCorta(u.fecha) + (u.planta ? ' · planta «' + u.planta + '»' : ''))),
      dato('Generación hoy', fmt(u.gen_dia) + ' kWh'),
      dato('Últimos 7 días', p7.v === null ? p7.txt : fmt(p7.v) + ' kWh'),
      dato('Últimos 30 días', p30.v === null ? p30.txt : fmt(p30.v) + ' kWh' + (esp ? ' · ' + fmt(esp) + ' kWh/kWp' : '')),
      (n(u.carga_dia) || n(u.descarga_dia)) ? dato('Batería hoy', 'carga ' + fmt(u.carga_dia) + ' kWh · descarga ' + fmt(u.descarga_dia) + ' kWh') : null,
      dato('Instalación', [kwp ? fmt(kwp) + ' kWp' : 'kWp sin configurar en SolaX',
        n(u.bat_kwh) ? fmt(u.bat_kwh) + ' kWh de batería' : (conBat ? 'con batería (capacidad sin configurar en SolaX)' : 'sin batería')].join(' · ')),
      n(u.consumo_dia) !== null ? dato('Consumo hoy', fmt(u.consumo_dia) + ' kWh' + (n(u.importado_dia) !== null ? ' · de la red ' + fmt(u.importado_dia) + ' kWh' : '')) : null,
      n(u.importado_mes) !== null ? dato('Importado de la red este mes', fmt(u.importado_mes) + ' kWh') : null,
      n(u.autoconsumo_mes) !== null ? dato('Producción solar usada en casa (mes)', fmt(u.autoconsumo_mes) + ' %') : null,
      n(u.factura_mes_est) !== null ? dato('Factura de luz estimada este mes', fmt(u.factura_mes_est) + ' € (IVA incl.)' + (u.tarifa_luz ? ' · ' + u.tarifa_luz : '')) : null,
      n(u.gen_total) !== null ? dato('Producción total', fmt(u.gen_total) + ' kWh') : null,
      n(u.soc) !== null && conBat ? dato('Batería ahora', fmt(u.soc) + ' %') : null,
      equiposMon(u.datos),
      u.incidencia ? h('p', {estilo: {color: '#C0392B', margin: '8px 0 0'}}, '⚠ ' + u.incidencia) : null,
      u.recomendacion ? h('p.nota', {estilo: {margin: '6px 0 0'}}, '💡 ' + u.recomendacion) : null,
      L.filter(x => x.incidencia).length > 1 ? h('details', {estilo: {marginTop: '6px'}}, h('summary.nota', 'Incidencias anteriores'),
        h('ul.linea-tiempo', L.slice(1).filter(x => x.incidencia).slice(0, 8).map(x => h('li', h('.cuando', fechaCorta(x.fecha)), h('.que', x.incidencia))))) : null));
  }).catch(() => {});
  return t;
}

/* Equipos de la planta guardados desde SolaX: inversores, dongles y cargadores con modelo,
   número de serie, registro, potencia, estado y producción. */
function equiposMon(datos) {
  let d = null;
  try { d = typeof datos === 'string' ? JSON.parse(datos || 'null') : datos; } catch (e) { d = null; }
  if (!d) return null;
  const grupos = [['Inversores', d.inversores], ['Dongles', d.dongles], ['Cargadores EV', d.cargadores]].filter(g => g[1] && g[1].length);
  if (!grupos.length) return null;
  const linea = e => [e.modelo, e.sn ? 'SN ' + e.sn : '', e.registro ? 'registro ' + e.registro : '',
    e.potencia ? e.potencia + ' kW' : '', e.online, e.alarma ? 'alarma: ' + e.alarma : '',
    e.hoy !== undefined && e.hoy !== null && e.hoy !== '' ? 'hoy ' + e.hoy + ' kWh' : '',
    e.total !== undefined && e.total !== null && e.total !== '' ? 'total ' + e.total + ' kWh' : '',
    e.alta ? 'conectado desde ' + e.alta : ''].filter(Boolean).join(' · ');
  return h('details', {estilo: {marginTop: '8px'}}, h('summary.nota', 'Equipos instalados (SolaX)'),
    grupos.map(g => h('div', h('p', {estilo: {margin: '6px 0 2px'}}, h('b', g[0])),
      h('ul', {estilo: {margin: 0, paddingLeft: '18px'}}, g[1].map(e => h('li.nota', linea(e)))))));
}

function tarjetaComentarios(c, refrescar) {
  const lista = comentariosDe(c);
  return tarjeta('Comentarios del equipo',
    lista.length ? h('ul.linea-tiempo', lista.map(s => h('li',
      h('.cuando', api.nombrePersona(s.usuario_id) + ' · ' + fechaCorta(s.fecha)),
      h('.que', s.nota))))
      : h('.vacio', 'Nadie ha dejado todavía un comentario.'),
    {acciones: [h('button.btn.mini', {onclick: () => editarComentario(c, async () => { await refrescar(); })},
      '✎ Tu comentario')]});
}

function panelVivienda(c, editar) {
  return h('div',
    h('.acciones', {estilo: {marginBottom: '10px'}},
      h('button.btn.primario', {onclick: editar}, 'Editar vivienda y consumo'),
      h('span.nota', 'Son los mismos datos que usa la ficha de dimensionado: se cambian aquí o allí y se ven en los dos sitios.')),
    h('.doble',
    tarjeta('La vivienda', h('div',
      dato('Tipo', c.tipo_vivienda), dato('Régimen', c.regimen),
      dato('Superficie', num(c.m2) ? miles(c.m2) + ' m²' : ''),
      dato('Personas', c.personas), dato('Año', c.anyo),
      dato('¿Ya tiene fotovoltaica?', c.ya_fv))),
    tarjeta('Lo que gasta hoy', h('div',
      dato('Calefacción', c.calefaccion),
      dato('Combustible', num(c.gasto_combustible)
        ? eur(c.gasto_combustible) + ' ' + txt(c.periodo_combustible) : ''),
      dato('Luz', num(c.gasto_luz_mes) ? eur(c.gasto_luz_mes) + ' al mes' : ''),
      dato('Comercializadora', c.comercializadora),
      dato('CUPS', c.cups),
      dato('Potencia contratada', num(c.potencia_contratada) ? c.potencia_contratada + ' kW' : ''),
      h('.dato', h('.et', 'Gasto energético anual'),
        h('.v', h('b', {estilo: {fontSize: '17px'}}, eur(gastoAnual(c)))))))));
}

function panelOperaciones(c, ops, refrescar, nueva) {
  const boton = h('.acciones', {estilo: {marginBottom: '10px'}}, h('button.btn.primario', {onclick: nueva}, '+ Instalación'));
  if (!ops.length) return h('div', boton, h('.vacio', 'Este cliente no tiene ninguna instalación registrada.'));
  return h('div', boton, ops.map(o => tarjetaOperacion(o, c, refrescar)));
}

/* ---------- seguimiento ---------- */
export function nuevoSeguimiento(cliente, refrescar, operacionId) {
  return ventanaFormulario({
    titulo: 'Apuntar contacto con ' + cliente.nombre,
    campos: [
      {id: 'fecha', et: 'Fecha', tipo: 'fecha', requerido: true},
      {id: 'canal', et: 'Canal', tipo: 'select', opciones: api.opciones('canales'), vacio: false},
      {id: 'estado_resultante', et: 'Estado en el que queda', tipo: 'select',
       opciones: api.opciones('estadosCliente'), vacio: 'No cambiar'},
      {id: 'nota', et: '¿Qué ha pasado?', tipo: 'area', ancho: 3, requerido: true},
      {id: 'proximo_paso', et: 'Próximo paso', ancho: 2},
      {id: 'proxima_fecha', et: '¿Para cuándo?', tipo: 'fecha'}
    ],
    valores: {fecha: hoyISO(), canal: 'llamada', estado_resultante: '',
              proximo_paso: txt(cliente.proxima_accion)},
    alGuardar: async datos => {
      datos.cliente_id = cliente.id;
      if (operacionId) datos.operacion_id = operacionId;
      await api.guardarSeguimiento(datos);
      aviso('Contacto apuntado.');
      await refrescar();
    }
  });
}

function panelSeguimiento(c, seg, refrescar) {
  return tarjeta('Historial de contactos',
    seg.length ? h('ul.linea-tiempo', seg.map(s =>
      h('li',
        h('.cuando', fechaCorta(s.fecha) + ' · ' + api.etiquetaCatalogo('canales', s.canal) +
          ' · ' + api.nombrePersona(s.usuario_id) + (txt(s.origen) === 'parte' ? ' · desde el parte diario' : '') +
          (txt(s.origen) === 'comentario' ? ' · comentario' : '')),
        h('.que', s.nota),
        txt(s.proximo_paso) ? h('.nota', '→ ' + s.proximo_paso +
          (txt(s.proxima_fecha) ? ' · ' + fechaCorta(s.proxima_fecha) : '')) : null,
        txt(s.estado_resultante) ? h('div', {estilo: {marginTop: '4px'}},
          etiquetaEstado(s.estado_resultante, api.etiquetaCatalogo('estadosCliente', s.estado_resultante))) : null)))
      : h('.vacio', 'Sin contactos apuntados todavía.'),
    {acciones: [h('button.btn.mini.lima', {onclick: () => nuevoSeguimiento(c, refrescar)}, '+ Apuntar')]});
}
