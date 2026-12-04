/* vistas/doc-tramite.js — Documentación de trámites (03/12/2026, Nando).
   «Si falta el CIE, CITE o cualquier otro documento que necesitemos de forma normal, indícalo como que
   falta. Se encarga Rubén. Un apartado en la ficha para cada trámite donde Rubén pueda subir el archivo,
   y que le diga muy claro lo que falta. Solo lo sube dirección, o entra solo desde el correo o WhatsApp.»
   - En la ficha: una casilla por documento. Verde = está; ROJO = falta; gris = aún no toca.
   - «Documentos que faltan»: la lista de Rubén, cliente por cliente. */

import {h, poner, txt, fechaCorta} from '../util.js';
import * as api from '../api.js';
import {tarjeta, aviso, avisoError, cargando} from '../ui.js';
import {prepara} from './proyecto.js';
import {verArchivo} from './ficha-instalacion.js';

const COLOR = {
  ok:    {fondo: '#EAF7D6', borde: '#5E8C00', texto: '#2F4A00', chip: '#5E8C00', chipTx: '#fff', et: '✓ ESTÁ'},
  falta: {fondo: '#FDECEA', borde: '#D92D20', texto: '#7A1A12', chip: '#D92D20', chipTx: '#fff', et: '✕ FALTA'},
  luego: {fondo: '#F4F4F2', borde: '#D6D6D0', texto: '#6B6B66', chip: '#E3E3DE', chipTx: '#55554f', et: 'AÚN NO TOCA'},
  no_aplica: {fondo: '#F4F4F2', borde: '#BDBDB6', texto: '#55554f', chip: '#4A4A46', chipTx: '#fff', et: '— NO HACE FALTA'}
};

function elegirYSubir(cliente_id, d, despues) {
  const entrada = h('input', {type: 'file', accept: 'application/pdf,image/*', estilo: {display: 'none'}});
  entrada.onchange = async () => {
    const f = entrada.files && entrada.files[0];
    if (!f) return;
    try {
      aviso('Subiendo ' + d.nombre + '…');
      const listo = await prepara(f, 'documento');
      listo.clase = d.tipo_doc === 'factura_luz' ? 'factura_luz' : 'documento';  // la factura va con las demás facturas de luz
      listo.nombre = d.nombre.replace(/[\/()]/g, '').replace(/\s+/g, ' ').trim() + ' - ' + listo.nombre;
      await api.subirArchivo(Object.assign({cliente_id, tipo_doc: d.tipo_doc}, listo));
      aviso(d.nombre + ' subido ✓');
      despues && despues();
    } catch (e) { avisoError(e); }
  };
  document.body.appendChild(entrada);
  entrada.click();
  setTimeout(() => entrada.remove(), 60000);
}

function casilla(c, d, puede, recargar) {
  const k = COLOR[d.estado];
  const subir = (d.grupo === 'tramite' ? puede : true) && d.estado !== 'ok' && d.estado !== 'no_aplica';
  const botonNo = d.opcional && puede && d.estado !== 'ok' ? h('button.btn.mini', {class: 'doct-no', onclick: async () => {
    try { await api.pedir('noHaceFaltaTramite', {cliente_id: c.id, que: d.que || d.clave, no_hace_falta: d.estado !== 'no_aplica'});
      aviso(d.estado !== 'no_aplica' ? d.nombre + ': no hace falta' : d.nombre + ': vuelve a hacer falta'); recargar(); } catch (e) { avisoError(e); }
  }}, d.estado === 'no_aplica' ? '↩ Sí hace falta' : '🚫 No hace falta') : null;
  return h('div', {class: 'doct-casilla', 'data-clave': d.clave, estilo: {background: k.fondo, border: '2px solid ' + k.borde, borderRadius: '12px',
    padding: '12px', display: 'flex', flexDirection: 'column', gap: '6px', minWidth: '0'}},
    h('div', {estilo: {display: 'flex', alignItems: 'center', gap: '8px'}},
      h('span', {estilo: {fontSize: '24px', lineHeight: '1'}}, d.icono),
      h('b', {estilo: {fontSize: '14px', color: k.texto, flex: '1', minWidth: '0'}}, d.nombre)),
    h('span', {estilo: {alignSelf: 'flex-start', background: k.chip, color: k.chipTx, fontWeight: '800', fontSize: '12px',
      letterSpacing: '.06em', padding: '3px 9px', borderRadius: '999px'}}, k.et),
    h('div', {estilo: {fontSize: '12px', color: k.texto, opacity: '.85'}},
      d.estado === 'ok' ? 'Subido ' + fechaCorta(d.archivo.subido) + (d.archivo.por ? ' · ' + d.archivo.por : '')
        : d.estado === 'no_aplica' ? 'Este cliente no lo necesita'
        : (d.estado === 'falta' ? 'Lo consigue: ' + d.responsable : 'Se pide ' + d.cuando)),
    h('div', {estilo: {display: 'flex', gap: '6px', flexWrap: 'wrap', marginTop: 'auto'}},
      d.estado === 'ok' ? h('button.btn.mini', {onclick: () => verArchivo(d.archivo)}, '👁 Ver') : null,
      subir ? h('button.btn.mini' + (d.estado === 'falta' ? '.primario' : ''), {class: 'doct-subir', onclick: () => elegirYSubir(c.id, d, recargar)}, '⬆ Subir') : null,
      botonNo));
}

/** La tarjeta de la ficha de cliente. Sale solo cuando hay venta firmada. */
export function tarjetaDocumentacion(c) {
  const cuerpo = h('div', cargando('Mirando qué documentos hay…'));
  const caja = h('div', {class: 'doct-tarjeta'});
  async function cargar() {
    let r;
    try { r = await api.pedir('docsTramite', {cliente_id: c.id}); } catch (e) { return poner(caja, null); }
    if (!r || !r.ok || !r.aplica) return poner(caja, null);
    const tram = r.docs.filter(d => d.grupo === 'tramite'), cli = r.docs.filter(d => d.grupo === 'cliente');
    const faltanT = tram.filter(d => d.estado === 'falta'), faltanC = cli.filter(d => d.estado === 'falta');
    const hay = r.docs.filter(d => d.estado === 'ok').length;
    const pct = Math.round(hay * 100 / Math.max(1, r.docs.length));
    const cabecera = r.faltan
      ? h('div', {estilo: {background: '#D92D20', color: '#fff', borderRadius: '12px', padding: '14px 16px', display: 'flex', gap: '14px', alignItems: 'center', flexWrap: 'wrap'}},
          h('div', {estilo: {fontSize: '34px', fontWeight: '800', lineHeight: '1'}}, String(r.faltan)),
          h('div', {estilo: {flex: '1', minWidth: '200px'}},
            h('div', {estilo: {fontWeight: '800', fontSize: '16px'}}, r.faltan === 1 ? 'FALTA 1 DOCUMENTO' : 'FALTAN ' + r.faltan + ' DOCUMENTOS'),
            h('div', {estilo: {fontSize: '13px', opacity: '.95'}}, r.nombres_faltan.join(' · '))),
          faltanT.length ? h('span', {estilo: {background: '#fff', color: '#D92D20', fontWeight: '800', padding: '5px 12px', borderRadius: '999px', fontSize: '13px'}}, '👤 Responsable: Rubén') : null)
      : h('div', {estilo: {background: '#5E8C00', color: '#fff', borderRadius: '12px', padding: '14px 16px', fontWeight: '800', fontSize: '16px'}},
          '✓ Documentación al día · no falta nada de lo que toca ahora');
    const barra = h('div', {estilo: {height: '10px', background: '#E3E6DC', borderRadius: '6px', overflow: 'hidden', margin: '12px 0 4px'}},
      h('div', {estilo: {height: '100%', width: pct + '%', background: '#B4FA1E', borderRight: pct < 100 ? '2px solid #5E8C00' : 'none'}}));
    const rejilla = lista => h('div', {estilo: {display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(190px, 1fr))', gap: '10px'}},
      lista.map(d => casilla(c, d, r.puede_subir_tramite, cargar)));
    poner(cuerpo, h('div',
      cabecera, barra,
      h('div.nota', {estilo: {marginBottom: '14px'}}, hay + ' de ' + r.docs.length + ' documentos · ' + (r.fv && r.aero ? 'Fotovoltaica + aerotermia' : r.fv ? 'Fotovoltaica' : 'Aerotermia') +
        ' · ' + (r.fase === 'instalada' ? 'instalada: ya toca la legalización' : 'firmada: lo legal se pide al terminar la instalación')),
      h('h4', {estilo: {margin: '4px 0 8px'}}, '📑 Trámites y legalización · los lleva Rubén'),
      rejilla(tram),
      r.puede_subir_tramite ? null : h('p.nota', {estilo: {margin: '8px 0 0'}}, '🔒 Estos documentos solo los sube dirección, o entran solos desde el correo o el WhatsApp.'),
      cli.length ? h('h4', {estilo: {margin: '18px 0 8px'}}, '🗂️ Del cliente · los consigue el comercial o el captador') : null,
      cli.length ? rejilla(cli) : null));
    poner(caja, tarjeta('Documentación de trámites', cuerpo, {subtitulo: 'Verde: está · Rojo: falta · Gris: aún no toca o no hace falta'}));
  }
  poner(caja, tarjeta('Documentación de trámites', cuerpo));
  cargar();
  return caja;
}

/** La lista de Rubén: qué falta, cliente por cliente. */
export async function vistaDocFaltan({ir}) {
  const caja = h('div', cargando('Buscando documentos que faltan…'));
  let r;
  try { r = await api.pedir('docsTramitePendientes', {}); } catch (e) { poner(caja, h('p.nota', e.message)); return caja; }
  if (!r.ok) { poner(caja, h('p.nota', r.error || 'No se ha podido cargar.')); return caja; }
  const filas = r.clientes || [];
  const nTram = filas.reduce((s, f) => s + f.faltan_tramite.length, 0), nCli = filas.reduce((s, f) => s + f.faltan_cliente.length, 0);
  const chip = (d, rojo) => h('span', {estilo: {display: 'inline-flex', alignItems: 'center', gap: '4px', background: rojo ? '#FDECEA' : '#FFF4E0',
    color: rojo ? '#B42318' : '#9A5B00', border: '1px solid ' + (rojo ? '#F3B4AE' : '#F5D29A'), fontWeight: '700', fontSize: '12.5px',
    padding: '3px 9px', borderRadius: '999px'}}, d.icono + ' ' + d.nombre);
  poner(caja, h('div',
    h('div', {estilo: {display: 'flex', gap: '10px', flexWrap: 'wrap', marginBottom: '14px'}},
      h('div', {estilo: {background: '#D92D20', color: '#fff', borderRadius: '12px', padding: '12px 18px'}},
        h('div', {estilo: {fontSize: '28px', fontWeight: '800'}}, String(nTram)), h('div', {estilo: {fontWeight: '700'}}, 'trámites por conseguir (Rubén)')),
      h('div', {estilo: {background: '#FFF4E0', color: '#9A5B00', borderRadius: '12px', padding: '12px 18px', border: '1px solid #F5D29A'}},
        h('div', {estilo: {fontSize: '28px', fontWeight: '800'}}, String(nCli)), h('div', {estilo: {fontWeight: '700'}}, 'documentos del cliente')),
      h('div', {estilo: {background: '#F1FADF', color: '#2F4A00', borderRadius: '12px', padding: '12px 18px'}},
        h('div', {estilo: {fontSize: '28px', fontWeight: '800'}}, String(filas.length)), h('div', {estilo: {fontWeight: '700'}}, 'clientes con algo pendiente'))),
    filas.length ? tarjeta('Qué falta, cliente por cliente', h('div', {estilo: {display: 'flex', flexDirection: 'column', gap: '10px'}},
      filas.map(f => h('div', {class: 'doct-fila', estilo: {border: '1px solid var(--borde, #e3e3e3)', borderLeft: '6px solid ' + (f.faltan_tramite.length ? '#D92D20' : '#F5A524'),
        borderRadius: '10px', padding: '10px 12px', display: 'flex', gap: '12px', alignItems: 'center', flexWrap: 'wrap'}},
        h('div', {estilo: {flex: '1', minWidth: '220px'}},
          h('b', f.cliente), h('div.nota', [f.direccion, f.fv && f.aero ? 'FV + aerotermia' : f.fv ? 'Fotovoltaica' : 'Aerotermia',
            f.fase === 'instalada' ? 'instalada' : 'firmada', f.hay + '/' + f.de + ' documentos'].filter(Boolean).join(' · ')),
          h('div', {estilo: {display: 'flex', gap: '6px', flexWrap: 'wrap', marginTop: '6px'}},
            f.faltan_tramite.map(d => chip(d, true)), f.faltan_cliente.map(d => chip(d, false)))),
        h('button.btn.primario', {onclick: () => ir('cliente/' + f.cliente_id)}, 'Abrir ficha y subir')))),
      {subtitulo: 'Rojo: trámite (lo consigue y lo sube Rubén) · Naranja: documento del cliente (lo pide el comercial)'})
      : tarjeta('Todo al día', h('p', '✓ No falta ningún documento en las ventas firmadas.'))));
  return caja;
}
