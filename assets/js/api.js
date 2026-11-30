/* api.js — conversación con el servidor (Google Apps Script).
 *
 * Se envía siempre un POST con el JSON en el cuerpo y tipo text/plain:
 * así el navegador no hace la petición previa de CORS, que Apps Script
 * no sabe responder.
 */

/* Dirección del servidor del CRM. Desde el 02/11/2026 el CRM vive en
   crm.zerowattios.com (PHP + MySQL en IONOS). Allí mismo el servidor
   cambia esta línea por '/api/' al desplegar; la copia de GitHub Pages
   llama a la dirección completa. */
const ENDPOINT_POR_DEFECTO = 'https://crm.zerowattios.com/api/';

const K_ENDPOINT = 'zw.crm.endpoint';
const K_TOKEN = 'zw.crm.token';
const K_USUARIO = 'zw.crm.usuario';

export const estado = {
  usuario: null,
  permisos: null,
  catalogo: null,
  config: {},
  usuarios: [],
  clientes: [],
  operaciones: [],
  seguimiento: [],
  captaciones: [],
  cobros: [],
  facturas: [],
  gastos: [],
  cargado: false
};

/* Los equipos que tenían guardada la dirección del Apps Script de antes
   pasan solos al servidor nuevo: esa dirección ya no se usa. */
try {
  if (/^https:\/\/script\.google\.com\//.test(localStorage.getItem(K_ENDPOINT) || '')) {
    localStorage.removeItem(K_ENDPOINT);
  }
} catch (e) { /* modo incógnito */ }
/* Nunca se vuelve a usar el Apps Script como servidor, aunque venga de un
   marcador antiguo con ?srv=…, de otra pestaña abierta o se teclee a mano. */
const esViejo_ = url => /script\.google(usercontent)?\.com/i.test(String(url || ''));
export const endpoint = () => {
  let e = '';
  try { e = localStorage.getItem(K_ENDPOINT) || ''; } catch (x) { /* sin almacenamiento */ }
  if (esViejo_(e)) { try { localStorage.removeItem(K_ENDPOINT); } catch (x) { /* nada */ } e = ''; }
  return e || ENDPOINT_POR_DEFECTO;
};
export const guardarEndpoint = url => {
  const u = String(url || '').trim();
  if (!u || esViejo_(u)) { localStorage.removeItem(K_ENDPOINT); return; }
  localStorage.setItem(K_ENDPOINT, u);
};
export const token = () => localStorage.getItem(K_TOKEN) || '';

export function guardarSesion(t, usuario) {
  localStorage.setItem(K_TOKEN, t);
  localStorage.setItem(K_USUARIO, JSON.stringify(usuario || {}));
}
export function olvidarSesion() {
  localStorage.removeItem(K_TOKEN);
  localStorage.removeItem(K_USUARIO);
}
export function usuarioGuardado() {
  try { return JSON.parse(localStorage.getItem(K_USUARIO) || 'null'); } catch (e) { return null; }
}

let alCaducar = null;
export const cuandoCaduque = fn => { alCaducar = fn; };

/** Llamada al servidor. Devuelve el objeto de respuesta o lanza un error. */
export async function pedir(accion, params = {}) {
  const url = endpoint();
  if (!url) throw new Error('Falta la dirección del servidor. Configúrala en la pantalla de entrada.');
  const cuerpo = Object.assign({accion, token: token(), conexion: conexion()}, params);

  let r;
  try {
    r = await fetch(url, {
      method: 'POST',
      headers: {'Content-Type': 'text/plain;charset=utf-8'},
      body: JSON.stringify(cuerpo),
      redirect: 'follow'
    });
  } catch (e) {
    throw new Error('No hay conexión con el servidor. Comprueba la red.');
  }
  if (!r.ok) throw new Error('El servidor ha respondido ' + r.status + '.');

  let d;
  const texto = await r.text();
  try { d = JSON.parse(texto); }
  catch (e) {
    throw new Error('Respuesta ilegible del servidor. Revisa que la aplicación web esté publicada con acceso "cualquier usuario".');
  }

  if (d && d.sesion === false) { olvidarSesion(); if (alCaducar) alCaducar(); }
  if (!d || d.ok === false) {
    const e = new Error((d && d.error) || 'Error desconocido.');
    /* La respuesta entera viaja con el error: hay casos, como el código de
       verificación, en los que «no ok» no es un fallo sino un paso más. */
    e.datos = d || {};
    throw e;
  }
  return d;
}

/* ---------- sesión ---------- */

/* Una marca de este navegador, para no pedir el código cada vez que se
   entra desde el equipo de siempre. No identifica a nadie: es un número al
   azar que vive solo en este dispositivo. */
const K_EQUIPO = 'zw.crm.equipo';
export function equipo() {
  let e = '';
  try { e = localStorage.getItem(K_EQUIPO) || ''; } catch (x) { /* modo incógnito */ }
  if (!e) {
    e = (crypto.randomUUID ? crypto.randomUUID() : String(Math.random()) + Date.now()).replace(/-/g, '');
    try { localStorage.setItem(K_EQUIPO, e); } catch (x) { /* se pedirá el código cada vez */ }
  }
  return e;
}

/* ---------- desde dónde se conecta cada uno ---------- */

/* El registro de conexiones quiere saber la IP y el lugar, y el servidor
   de Google no ve la IP de quien llama. Así que la pregunta el navegador
   a un servicio gratuito, sin clave y que admite llamadas desde otra web
   (GeoJS; si no contesta, ipapi.co). Es una pregunta por hora como mucho:
   la respuesta se guarda en la pestaña. Si está bloqueado, se manda vacío
   y no pasa nada. No se usa la ubicación del aparato: no sale ningún
   permiso que aceptar, y lo que se sabe es la ciudad de la conexión. */
const K_CONEXION = 'zw.crm.conexion';
const HORA = 3600000;
const SERVICIOS_IP = [
  {url: 'https://get.geojs.io/v1/ip/geo.json',
   leer: d => ({ip: d.ip, lugar: [d.city, d.region, d.country]})},
  {url: 'https://ipapi.co/json/',
   leer: d => ({ip: d.ip, lugar: [d.city, d.region, d.country_name]})}
];
let red = null;               // {ip, lugar} ya sabido
let preguntando = null;       // la pregunta en marcha, para no lanzar dos

function redGuardada() {
  if (red) return red;
  try {
    const g = JSON.parse(sessionStorage.getItem(K_CONEXION) || 'null');
    if (g && Date.now() - g.t < HORA) red = {ip: g.ip || '', lugar: g.lugar || ''};
  } catch (e) { /* sin almacenamiento: se preguntará otra vez */ }
  return red;
}

const limpio = (v, n) => String(v ?? '').replace(/[\u0000-\u001f<>]/g, '').trim().slice(0, n);

async function preguntarRed() {
  for (const s of SERVICIOS_IP) {
    try {
      const ctl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      const t = ctl ? setTimeout(() => ctl.abort(), 3500) : null;
      const r = await fetch(s.url, {signal: ctl ? ctl.signal : undefined, cache: 'no-store'});
      if (t) clearTimeout(t);
      if (!r.ok) continue;
      const x = s.leer(await r.json());
      const lugar = [...new Set((x.lugar || []).map(v => limpio(v, 40)).filter(Boolean))].join(', ');
      const ip = limpio(x.ip, 45);
      if (!ip) continue;
      red = {ip, lugar};
      try { sessionStorage.setItem(K_CONEXION, JSON.stringify(Object.assign({t: Date.now()}, red))); }
      catch (e) { /* da igual */ }
      return red;
    } catch (e) { /* bloqueado o sin red: se prueba el siguiente */ }
  }
  red = {ip: '', lugar: ''};   // no se vuelve a preguntar en esta pestaña hasta recargar
  return red;
}

/** Lo que viaja con cada petición. Nunca espera: si la IP aún no se sabe,
    va vacía y se pregunta por detrás para las siguientes. */
function conexion() {
  const c = redGuardada();
  if (!c && !preguntando) preguntando = preguntarRed().finally(() => { preguntando = null; });
  return {equipo: equipo(), ip: c ? c.ip : '', lugar: c ? c.lugar : ''};
}

/* Al entrar sí se espera un momento, que la entrada es la fila que más
   interesa que diga desde dónde. Como mucho segundo y medio. */
async function esperarRed() {
  if (redGuardada()) return;
  conexion();
  if (preguntando) await Promise.race([preguntando, new Promise(r => setTimeout(r, 1500))]);
}

function guardarEntrada(d) {
  guardarSesion(d.token, d.usuario);
  estado.usuario = d.usuario;
  estado.permisos = d.permisos;
  estado.catalogo = d.catalogo;
  estado.config = d.config || {};
  return d;
}

/**
 * Entra con usuario y clave. Si el servidor no reconoce este equipo,
 * devuelve {requiere_codigo: true} en vez de lanzar error: entonces hay
 * que llamar a entrarConCodigo con lo que llegue al correo.
 */
export async function entrar(usuario, clave) {
  let d;
  await esperarRed();
  try {
    d = await pedir('login', {usuario, clave, agente: navigator.userAgent, equipo: equipo()});
  } catch (e) {
    if (e && e.datos && e.datos.requiere_codigo) return e.datos;
    throw e;
  }
  return guardarEntrada(d);
}

export async function entrarConCodigo(pendiente, codigo) {
  const d = await pedir('loginCodigo', {pendiente, codigo,
    agente: navigator.userAgent, equipo: equipo()});
  return guardarEntrada(d);
}

export async function salir() {
  try { await pedir('salir'); } catch (e) { /* da igual: la sesión se cierra en local */ }
  olvidarSesion();
  Object.assign(estado, {usuario: null, permisos: null, clientes: [], operaciones: [],
    seguimiento: [], captaciones: [], cobros: [], facturas: [], gastos: [], cargado: false});
}

/* ---------- foto de datos ---------- */

export async function cargarDatos() {
  const d = await pedir('datos');
  estado.usuario = d.usuario;
  estado.permisos = d.permisos;
  estado.catalogo = d.catalogo;
  estado.config = d.config || {};
  /* 29/11/2026: los desactivados (p. ej. Fernando, unificado en Nando) no salen en los desplegables,
     pero su nombre se sigue viendo en lo antiguo (persona()). */
  estado.usuariosTodos = d.usuarios || [];
  estado.usuarios = estado.usuariosTodos.filter(u => String(u.activo ?? 'si').toLowerCase() !== 'no');
  estado.etiquetas = d.etiquetas || [];
  estado.clientes = d.clientes || [];
  estado.operaciones = d.operaciones || [];
  estado.seguimiento = d.seguimiento || [];
  estado.captaciones = d.captaciones || [];
  estado.cobros = d.cobros || [];
  estado.facturas = d.facturas || [];
  estado.gastos = d.gastos || [];
  estado.cargado = true;
  return estado;
}

/* ---------- atajos de lectura ---------- */

export const cliente = id => estado.clientes.find(c => String(c.id) === String(id));
export const operacion = id => estado.operaciones.find(o => String(o.id) === String(id));
export const persona = id => (estado.usuariosTodos || estado.usuarios).find(u => String(u.id) === String(id));
export const nombrePersona = id => (persona(id) || {}).nombre || '—';
export const operacionesDe = idCliente =>
  estado.operaciones.filter(o => String(o.cliente_id) === String(idCliente));
export const seguimientoDe = idCliente =>
  estado.seguimiento.filter(s => String(s.cliente_id) === String(idCliente))
    .sort((a, b) => String(b.fecha).localeCompare(String(a.fecha)));
/* Todas las citas de un cliente, la última primero. */
const claveCita = c => String(c.fecha || '').slice(0, 10) + ' ' + String(c.hora_cita || '') + ' ' + String(c.creado || '');
export const captacionesDe = idCliente =>
  estado.captaciones.filter(c => String(c.cliente_id) === String(idCliente))
    .sort((a, b) => claveCita(b).localeCompare(claveCita(a)));
/* La cita que manda es la última (antes se cogía la primera que aparecía). */
export const captacionDe = idCliente => captacionesDe(idCliente)[0];
export const cobrosDe = idOperacion =>
  estado.cobros.filter(c => String(c.operacion_id) === String(idOperacion));
export const gastosDe = idOperacion =>
  estado.gastos.filter(g => String(g.operacion_id) === String(idOperacion));

/** Traduce un código del catálogo a su nombre en castellano. */
export function etiquetaCatalogo(lista, valor) {
  const l = (estado.catalogo || {})[lista] || [];
  const f = l.find(x => x[0] === String(valor));
  return f ? f[1] : (valor || '—');
}
export const opciones = lista => (estado.catalogo || {})[lista] || [];

/* 29/11/2026: comerciales y dirección que también vende (admin con área «comercial», como Nando). */
export const esComercialU = u => !!u && (u.rol === 'comercial' || (['admin', 'superadmin'].includes(u.rol) && String(u.area || '').toLowerCase() === 'comercial'));
export const puede = permiso => !!(estado.permisos || {})[permiso];
export const esDireccion = () => (estado.permisos || {}).alcance === 'todo';

/* ---------- guardados ---------- */

export const guardarCliente = cliente => pedir('guardarCliente', {cliente});
export const guardarOperacion = operacion => pedir('guardarOperacion', {operacion});
export const guardarSeguimiento = seguimiento => pedir('guardarSeguimiento', {seguimiento});
export const guardarParte = parte => pedir('guardarParte', {parte});
export const guardarCaptacion = captacion => pedir('guardarCaptacion', {captacion});
export const duplicados = () => pedir('duplicados');
export const fusionarClientes = (origen, destino) => pedir('fusionarClientes', {origen, destino});
export const borrarCliente = id => pedir('borrarCliente', {id});
export const borrarCaptacion = ids => pedir('borrarCaptacion', Array.isArray(ids) ? {ids} : {id: ids});

/* La carpeta del cliente: fotos, documentos y el PDF del proyecto. */
export const proyectoDe = cliente_id => pedir('proyecto', {cliente_id});
export const cotizacionesDe = cliente_id => pedir('cotizaciones', {cliente_id});
export const guardarCotizacion = datos => pedir('guardarCotizacion', datos);
export const guardarProyecto = datos => pedir('guardarProyecto', datos);
export const subirArchivo = datos => pedir('subirArchivo', datos);
export const descargarArchivo = id => pedir('descargarArchivo', {id});
export const borrarArchivo = id => pedir('borrarArchivo', {id});
export const entregarProyecto = datos => pedir('entregarProyecto', datos);
export const estadoProyecto = (cliente_id, estado, faltan) =>
  pedir('estadoProyecto', {cliente_id, estado, faltan});
export const proyectosPendientes = estado => pedir('proyectosPendientes', {estado});
/* «Enviado al cliente»: solo apunta que el comercial ya lo mandó; no manda nada. */
/* 30/11/2026: «Firmado según proyecto» desde la ficha. */
export const firmarSegunProyecto = (cliente_id, datos = {}) => pedir('firmarSegunProyecto', {cliente_id, ...datos});
export const enviadoProyecto = (cliente_id, deshacer) =>
  pedir('enviadoProyecto', deshacer ? {cliente_id, deshacer: true} : {cliente_id});
export const proyectosEnviados = dias => pedir('proyectosPendientes', {estado: 'enviado', dias});
export const guardarCobro = cobro => pedir('guardarCobro', {cobro});
export const guardarFactura = factura => pedir('guardarFactura', {factura});
export const guardarGasto = gasto => pedir('guardarGasto', {gasto});
export const guardarUsuario = usuario => pedir('guardarUsuario', {usuario});
export const guardarConfig = config => pedir('guardarConfig', {config});
export const guardarJornada = jornada => pedir('guardarJornada', {jornada});
export const guardarNomina = nomina => pedir('guardarNomina', {nomina});

/* El tablero de cada uno: las cifras del Centro de Mando y las tareas. */
export const cifras = hasta => pedir('cifras', hasta ? {hasta} : {});
export const guardarCifras = lista => pedir('guardarCifras', {cifras: lista});
export const tareas = (opciones = {}) => pedir('tareas', opciones);
export const guardarTarea = tarea => pedir('guardarTarea', {tarea});
export const estadoTarea = (id, estado) => pedir('estadoTarea', {id, estado});
export const borrarTarea = id => pedir('borrarTarea', {id});

/* Mejoras del 02/11/2026 */
export const agendaHuecos = (desde, hasta) => pedir('agendaHuecos', {desde, hasta});
export const comprobarCita = datos => pedir('comprobarCita', datos);
export const pedirCambios = (cliente_id, texto) => pedir('pedirCambios', {cliente_id, texto});
export const casarAuto = simular => pedir('casarAuto', {simular: !!simular});
export const alertasBanco = () => pedir('alertasBanco', {});
export const catastro = datos => pedir('catastro', datos);
export const llaveServicio = (usuario_id, nota) => pedir('llaveServicio', {usuario_id, nota});
export const revocarLlaves = usuario_id => pedir('revocarLlaves', {usuario_id});
export const reagendarCita = datos => pedir('reagendarCita', datos);
export const cancelarCita = datos => pedir('cancelarCita', datos);
export const estadisticas = hoy => pedir('estadisticas', hoy ? {hoy} : {});
/* Incidencias para Rubén y dirección (03/11/2026). */
export const incidencias = ({ver, orden} = {}) => pedir('incidencias', {ver: ver || 'abiertas', orden: orden || 'urgencia'});
export const guardarIncidencia = incidencia => pedir('guardarIncidencia', {incidencia});
export const resolverIncidencia = (id, solucion) => pedir('resolverIncidencia', {id, solucion});
export const avisarIncidencia = incidencia => pedir('guardarAvisoIncidencia', {incidencia});
export const historialCambios = cliente_id => pedir('historialCambios', {cliente_id});

/* ---------- próximos pasos que de verdad tocan (02/11/2026) ----------
   Fuera de «Llamadas y próximos pasos», la agenda y los atrasados: los
   clientes que ya han comprado (operación firmada o más adelante, o cita
   con venta), los ganados o perdidos, y la «Sentada concertada» que se pone
   sola al dar una cita: esa visita ya sale en las visitas, no es una llamada. */
const OPERACION_VENDIDA = ['firmada', 'tramite', 'material', 'instalacion', 'instalada', 'legalizada', 'cerrada'];
const _norm = v => String(v ?? '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
export function yaCompro(c) {
  if (!c) return false;
  if (_norm(c.estado) === 'ganado') return true;
  return operacionesDe(c.id).some(o => OPERACION_VENDIDA.includes(_norm(o.estado))) ||
    captacionesDe(c.id).some(k => _norm(k.resultado) === 'venta');
}
/** «Llamar y agendar visita», «Volver a llamar para agendar», «Reagendar», «Llamar para dar cita»,
 *  «Confirmar la visita», «Reprogramar», «Recontactar», «Nueva fecha»… (23/11/2026) */
export const RE_AGENDAR = /agend|dar (la |una )?(cita|fecha|visita)|concertar|nueva (cita|fecha|visita)|confirmar (la )?(cita|visita)|reprogram|recontact|cambiar (la )?(cita|visita|fecha)|pendiente de (fecha|cita)/;
export const esLlamadaDeAgendar = a => RE_AGENDAR.test(_norm(a));
/* El captador del cliente: el de la ficha o, si la ficha no lo tiene (pasa con las que vinieron de Trello), el de sus citas. */
export const captadorDe = c => String(c.captador_id ?? '').trim() ||
  String((estado.captaciones.find(k => String(k.cliente_id) === String(c.id) && String(k.captador_id ?? '').trim()) || {}).captador_id ?? '').trim();
/* ¿Este próximo paso es del captador? Llamadas para dar o cambiar cita, o el cliente tiene una cita sin fecha por reagendar. */
export const esPasoDelCaptador = c => !!captadorDe(c) && (esLlamadaDeAgendar(c.proxima_accion) ||
  captacionesDe(c.id).some(k => _norm(k.estado_cita) === 'recontactar' && !String(k.fecha ?? '').trim() && _norm(k.resultado || 'pendiente') === 'pendiente'));
export function pasoPendiente(c) {
  if (!c || !String(c.proxima_fecha ?? '').trim()) return false;
  if (['ganado', 'perdido', 'ko'].includes(_norm(c.estado))) return false;
  if (_norm(c.proxima_accion) === 'sentada concertada') return false;
  /* 23/11/2026: agendar y reagendar es cosa del captador del cliente; al comercial no le llega. */
  if ((estado.usuario || {}).rol === 'comercial' && esPasoDelCaptador(c)) return false;
  return !yaCompro(c);
}

/* CAEs (Novawatt) y WIXER (09/11/2026): solo dirección; importes solo finanzas. */
export const tramites = (tipo = '') => pedir('tramites', {tipo});
export const guardarTramite = tramite => pedir('guardarTramite', {tramite});
export const seguimientoOperaciones = (forzar = false) => pedir('seguimientoOperaciones', {forzar});
export const visitasRecientes = (dias = 14, comercial_id = '') => pedir('visitasRecientes', {dias, comercial_id});
export const visitaMarcar = (id, campo, valor) => pedir('visitaMarcar', {id, campo, valor});
export const visitaProyecto = (id, descripcion) => pedir('visitaProyecto', {id, descripcion});
export const visitaApunte = datos => pedir('visitaApunte', datos);
export const seguimientoCambiar = (clave, bloque, check, estado) => pedir('seguimientoCambiar', {clave, bloque, check, estado});
export const importarTramites = (tramites, opciones = {}) => pedir('importarTramites', {tramites, ...opciones});
/* Estado de la sincronización de la contabilidad con BankTrack y Drive › FACTURACIÓN. */
export const syncContabilidad = guardar => pedir('syncContabilidad', guardar ? {guardar} : {});
