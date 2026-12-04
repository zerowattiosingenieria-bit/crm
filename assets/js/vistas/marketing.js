/* vistas/marketing.js — Pestaña «Marketing» de la ficha del cliente (04/12/2026, Nando).
   «Los captadores recogen fotos y vídeos para marketing: aerotermia antes, aerotermia después,
   fotovoltaica antes y fotovoltaica después. Varios archivos por cada uno.»
   Los vídeos se suben por trozos (pueden pesar cientos de MB) y se ven aquí mismo. */

import {h, poner, txt, fechaCorta} from '../util.js';
import * as api from '../api.js';
import {aviso, avisoError, cargando, confirmar} from '../ui.js';

const ICONO = {aero_antes: '🔥', aero_despues: '🌿', fv_antes: '🏠', fv_despues: '☀️'};
const COLOR = {aero_antes: '#F2C27A', aero_despues: '#5E8C00', fv_antes: '#BDBDB6', fv_despues: '#B4FA1E'};

const mb = b => b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1048576).toFixed(b < 10485760 ? 1 : 0).replace('.', ',') + ' MB';
const aBase64 = blob => new Promise((ok, mal) => {
  const r = new FileReader();
  r.onload = () => ok(String(r.result).split(',')[1] || '');
  r.onerror = () => mal(new Error('No se ha podido leer el archivo.'));
  r.readAsDataURL(blob);
});

/** Sube un archivo por trozos y avisa del avance. */
async function subirUno(cliente_id, cat, archivo, alAvanzar) {
  const mime = archivo.type || (/\.(mov|mp4|m4v|3gp)$/i.test(archivo.name) ? 'video/mp4' : 'image/jpeg');
  const ini = await api.pedir('marketingInicio', {cliente_id, cat, nombre: archivo.name, mime, bytes: archivo.size});
  const tam = ini.trozo || 4 * 1024 * 1024;
  let n = 0;
  for (let desde = 0; desde < archivo.size; desde += tam) {
    const datos = await aBase64(archivo.slice(desde, desde + tam));
    let intentos = 0;
    for (;;) {
      try { await api.pedir('marketingTrozo', {subida: ini.subida, n, datos}); break; }
      catch (e) { if (++intentos >= 3 || /fuera de orden|no existe/i.test(e.message)) throw e; await new Promise(r => setTimeout(r, 1500 * intentos)); }
    }
    n++;
    alAvanzar(Math.min(1, (desde + tam) / archivo.size));
  }
  return api.pedir('marketingFin', {subida: ini.subida});
}

function miniatura(a, puedeBorrar, recargar) {
  const esVideo = /^video\//.test(a.mime);
  const medio = a.url
    ? (esVideo
      ? h('video', {src: a.url, controls: true, preload: 'metadata', playsinline: true, estilo: {width: '100%', height: '150px', objectFit: 'cover', background: '#111', borderRadius: '8px', display: 'block'}})
      : h('a', {href: a.url, target: '_blank', rel: 'noopener'}, h('img', {src: a.url, loading: 'lazy', alt: a.nombre, estilo: {width: '100%', height: '150px', objectFit: 'cover', borderRadius: '8px', display: 'block'}})))
    : h('div.nota', {estilo: {height: '150px', display: 'grid', placeItems: 'center'}}, 'Sin vista previa');
  return h('div', {class: 'mk-archivo', estilo: {background: '#fff', border: '1px solid var(--borde, #e2e3dc)', borderRadius: '10px', padding: '6px', display: 'flex', flexDirection: 'column', gap: '4px', minWidth: '0'}},
    medio,
    h('div', {estilo: {fontSize: '12px', fontWeight: '600', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap'}, title: a.nombre}, (esVideo ? '🎬 ' : '📷 ') + a.nombre),
    h('div', {estilo: {fontSize: '11px', color: 'var(--tx-3, #888)', display: 'flex', justifyContent: 'space-between', gap: '4px', alignItems: 'center'}},
      h('span', mb(a.bytes) + ' · ' + fechaCorta(a.subido) + (a.subido_por ? ' · ' + a.subido_por : '')),
      puedeBorrar ? h('button.btn.mini.peligro', {title: 'Quitar', onclick: async () => {
        if (!await confirmar('Se quita «' + a.nombre + '» de Marketing.', {botón: 'Quitar'})) return;
        try { await api.pedir('marketingBorrar', {id: a.id}); aviso('Quitado.'); recargar(); } catch (e) { avisoError(e); }
      }}, '✕') : null));
}

function caja(c, cat, datos, recargar) {
  const lista = h('div', {estilo: {display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(150px, 1fr))', gap: '8px'}});
  const avance = h('div', {estilo: {display: 'none', fontSize: '12px'}});
  const barra = h('div', {estilo: {height: '6px', background: 'var(--lima, #B4FA1E)', width: '0%', borderRadius: '3px', transition: 'width .2s'}});
  const pista = h('div', {estilo: {height: '6px', background: '#e6e6e0', borderRadius: '3px', overflow: 'hidden'}}, barra);
  const n = cat.archivos.length;
  cat.archivos.forEach(a => lista.appendChild(miniatura(a, datos.puede_borrar_todo || a.subido_por_id === datos.yo, recargar)));
  const entrada = h('input', {type: 'file', multiple: true, accept: 'image/*,video/*', estilo: {display: 'none'}});
  const boton = h('button.btn.primario.mk-subir', {onclick: () => entrada.click()}, '⬆ Subir fotos o vídeos');
  entrada.onchange = async () => {
    const archivos = [...(entrada.files || [])];
    if (!archivos.length) return;
    boton.disabled = true;
    avance.style.display = 'block';
    let hechos = 0;
    for (const f of archivos) {
      const txtAv = h('div', `Subiendo ${hechos + 1} de ${archivos.length}: ${f.name} (${mb(f.size)})…`);
      poner(avance, txtAv, pista);
      try {
        await subirUno(c.id, cat.clave, f, p => { barra.style.width = Math.round(p * 100) + '%'; });
        hechos++;
      } catch (e) { avisoError(f.name + ': ' + (e.message || e)); }
      barra.style.width = '0%';
    }
    aviso(hechos + ' de ' + archivos.length + ' subido' + (archivos.length > 1 ? 's' : '') + ' a ' + cat.nombre);
    boton.disabled = false; entrada.value = '';
    recargar();
  };
  return h('div', {class: 'mk-cat', 'data-cat': cat.clave, estilo: {border: '2px solid ' + (n ? COLOR[cat.clave] : '#e2e3dc'), borderRadius: '14px', padding: '14px',
      background: n ? '#fff' : '#fafaf7', display: 'flex', flexDirection: 'column', gap: '10px', minWidth: '0'}},
    h('div', {estilo: {display: 'flex', alignItems: 'center', gap: '10px', flexWrap: 'wrap'}},
      h('span', {estilo: {fontSize: '22px'}}, ICONO[cat.clave]),
      h('b', {estilo: {fontSize: '15px'}}, cat.nombre),
      h('span', {estilo: {background: n ? '#242422' : '#e3e3de', color: n ? '#B4FA1E' : '#55554f', borderRadius: '999px', padding: '2px 10px', fontSize: '12px', fontWeight: '800'}},
        n ? n + ' archivo' + (n > 1 ? 's' : '') : 'vacío'),
      h('span', {estilo: {marginLeft: 'auto'}}, boton, entrada)),
    avance,
    n ? lista : h('p.nota', {estilo: {margin: '0'}}, 'Todavía no hay nada. Sube fotos y vídeos del ' + (/antes/.test(cat.clave) ? 'estado antes de instalar.' : 'resultado ya instalado.')));
}

export function panelMarketing(c) {
  const contenedor = h('div', cargando());
  const recargar = async () => {
    try {
      const d = await api.pedir('marketing', {cliente_id: c.id});
      const total = d.categorias.reduce((s, k) => s + k.archivos.length, 0);
      poner(contenedor,
        h('div', {estilo: {display: 'flex', alignItems: 'center', gap: '10px', margin: '0 0 12px', flexWrap: 'wrap'}},
          h('h3', {estilo: {margin: '0'}}, '🎬 Marketing'),
          h('span.nota', total ? total + ' archivos · ' + d.categorias.filter(k => k.archivos.length).length + ' de 4 apartados con material'
            : 'Fotos y vídeos para redes: antes y después de la aerotermia y de la fotovoltaica.')),
        h('div', {estilo: {display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: '14px'}},
          d.categorias.map(k => caja(c, k, d, recargar))));
    } catch (e) { poner(contenedor, h('p.nota', 'No se ha podido cargar Marketing: ' + txt(e.message))); }
  };
  recargar();
  return contenedor;
}
