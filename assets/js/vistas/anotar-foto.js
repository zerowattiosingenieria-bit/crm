/* vistas/anotar-foto.js — Marcar sobre una foto dónde va cada cosa (30/12/2026, Nando).
   «Todas las fotos con anotaciones, indicaciones de dónde se pone la máquina, por dónde se pasan los tubos.»
   Se elige qué se marca, se toca (sitio) o se arrastra (recorrido) y se guarda como foto nueva: la original no se toca.
   Las notas llevan la lista de marcas: con ellas el servidor sabe qué falta (INST_MARCAS, api/hojainstalacion.php). */

import {h, poner, txt} from '../util.js';
import * as api from '../api.js';
import {ventana, tarjeta, marca, aviso, avisoError} from '../ui.js';

export const MARCAS = [
  {n: 'Máquina exterior', c: '#0B7A75'}, {n: 'Tubos de aerotermia', c: '#E4572E', linea: true}, {n: 'Depósitos', c: '#1D4E89'},
  {n: 'Inversor', c: '#5E8C00'}, {n: 'Batería', c: '#7B2D8B'}, {n: 'Cable solar', c: '#F2B705', linea: true},
  {n: 'Cuadro eléctrico', c: '#B00020'}, {n: 'Línea eléctrica', c: '#00A6FB', linea: true}, {n: 'Termostato', c: '#8A5A00'}
];
const LADO = 1600;

/** Pinta foto + marcas en el lienzo. marcas: [{n, c, linea, p: [[x, y]…]}] con x, y de 0 a 1. */
export function pintarMarcas(ctx, img, marcas) {
  const W = ctx.canvas.width, H = ctx.canvas.height, u = Math.max(W, H) / 1000;
  ctx.drawImage(img, 0, 0, W, H);
  ctx.lineCap = ctx.lineJoin = 'round';
  for (const m of marcas.filter(x => x.linea)) {
    for (const [grosor, color] of [[13, '#fff'], [8, m.c]]) {
      ctx.lineWidth = grosor * u; ctx.strokeStyle = color; ctx.beginPath();
      m.p.forEach(([x, y], i) => i ? ctx.lineTo(x * W, y * H) : ctx.moveTo(x * W, y * H)); ctx.stroke();
    }
  }
  const t = 24 * u; ctx.font = '700 ' + t + 'px Arial, sans-serif'; ctx.textBaseline = 'middle';
  for (const m of marcas) {
    const [x0, y0] = m.linea ? m.p[Math.floor(m.p.length / 2)] : m.p[0];
    const x = x0 * W, y = y0 * H, an = ctx.measureText(m.n).width + t, al = t * 1.6;
    if (!m.linea) { ctx.beginPath(); ctx.arc(x, y, 13 * u, 0, 7); ctx.fillStyle = m.c; ctx.fill(); ctx.lineWidth = 4 * u; ctx.strokeStyle = '#fff'; ctx.stroke(); }
    const bx = Math.min(Math.max(4 * u, x - an / 2), W - an - 4 * u), arriba = y - al - 22 * u, by = arriba > 4 * u ? arriba : y + 22 * u;
    ctx.fillStyle = m.c; ctx.fillRect(bx, by, an, al); ctx.lineWidth = 2.5 * u; ctx.strokeStyle = '#fff'; ctx.strokeRect(bx, by, an, al);
    ctx.fillStyle = m.c === '#F2B705' ? '#242422' : '#fff'; ctx.fillText(m.n, bx + t / 2, by + al / 2);
  }
}

const abrir = src => new Promise((ok, mal) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => mal(new Error('No se ha podido abrir la foto.')); i.src = src; });

/** Editor de una foto ya subida. */
export async function marcarFoto(cliente, archivo, alGuardar) {
  const r = await api.descargarArchivo(archivo.id);
  const img = await abrir('data:' + (r.mime || 'image/jpeg') + ';base64,' + r.datos);
  const k = Math.min(1, LADO / Math.max(img.width, img.height));
  const lienzo = h('canvas', {estilo: {display: 'block', maxWidth: '100%', maxHeight: '58vh', margin: '0 auto', touchAction: 'none', cursor: 'crosshair', borderRadius: '8px'}});
  lienzo.width = Math.round(img.width * k); lienzo.height = Math.round(img.height * k);
  const ctx = lienzo.getContext('2d'), marcas = []; let elegida = MARCAS[0], trazo = null;
  const pinta = () => pintarMarcas(ctx, img, trazo ? marcas.concat(trazo) : marcas);
  const chips = h('div', {estilo: {display: 'flex', flexWrap: 'wrap', gap: '6px', margin: '0 0 8px'}}), ayuda = h('p.nota', {estilo: {margin: '0 0 8px'}});
  const pintaChips = () => {
    poner(chips, MARCAS.map(m => h('button.btn.mini', {type: 'button', 'aria-pressed': String(m === elegida),
      estilo: m === elegida ? {background: m.c, color: m.c === '#F2B705' ? '#242422' : '#fff', borderColor: m.c} : {borderColor: m.c},
      onclick: () => { elegida = m; pintaChips(); }}, (m.linea ? '〰 ' : '● ') + m.n)));
    ayuda.textContent = elegida.linea ? 'Arrastra el dedo por la foto para dibujar por dónde van: ' + elegida.n.toLowerCase() + '.' : 'Toca en la foto el sitio exacto: ' + elegida.n.toLowerCase() + '.';
  };
  const punto = e => { const b = lienzo.getBoundingClientRect(); return [(e.clientX - b.left) / b.width, (e.clientY - b.top) / b.height].map(v => Math.min(1, Math.max(0, v))); };
  lienzo.addEventListener('pointerdown', e => {
    e.preventDefault(); try { lienzo.setPointerCapture(e.pointerId); } catch (x) { /* sin captura */ }
    if (elegida.linea) trazo = {...elegida, p: [punto(e)]}; else marcas.push({...elegida, p: [punto(e)]});
    pinta();
  });
  lienzo.addEventListener('pointermove', e => { if (trazo) { trazo.p.push(punto(e)); pinta(); } });
  const fin = () => { if (trazo && trazo.p.length > 2) marcas.push(trazo); trazo = null; pinta(); };
  lienzo.addEventListener('pointerup', fin); lienzo.addEventListener('pointercancel', () => { trazo = null; pinta(); });
  const nota = h('textarea', {placeholder: 'Indicaciones para el instalador: por qué pared, qué hay que taladrar, metros aproximados…', estilo: {width: '100%', minHeight: '64px', marginTop: '10px'}});
  const guardar = h('button.btn.primario', {onclick: async () => {
    if (!marcas.length) return aviso('Marca algo en la foto antes de guardar.', 'error');
    guardar.disabled = true;
    try {
      const url = lienzo.toDataURL('image/jpeg', 0.86), mini = document.createElement('canvas'), q = 220 / Math.max(lienzo.width, lienzo.height);
      mini.width = Math.round(lienzo.width * q); mini.height = Math.round(lienzo.height * q); mini.getContext('2d').drawImage(lienzo, 0, 0, mini.width, mini.height);
      const res = await api.subirArchivo({cliente_id: cliente.id, clase: 'foto', tipo_doc: 'foto_anotada', mime: 'image/jpeg',
        nombre: 'Indicaciones - ' + txt(archivo.nombre).replace(/\.\w+$/, '') + '.jpg', datos: url.slice(url.indexOf(',') + 1), miniatura: mini.toDataURL('image/jpeg', 0.55),
        notas: 'Indicaciones: ' + [...new Set(marcas.map(m => m.n))].join(', ') + (txt(nota.value) ? ' · ' + txt(nota.value) : '')});
      if (res && res.ok === false) throw new Error(res.error);
      aviso('Indicaciones guardadas.'); v.cerrar(); if (alGuardar) await alGuardar();
    } catch (e) { avisoError(e); guardar.disabled = false; }
  }}, 'Guardar indicaciones');
  pintaChips(); pinta();
  const v = ventana({titulo: 'Marcar indicaciones', ancha: true, cuerpo: h('div', chips, ayuda, lienzo, nota),
    acciones: [h('button.btn', {onclick: () => { marcas.pop(); pinta(); }}, '↶ Deshacer'), guardar]});
}

/** Tarjeta «Hoja de instalación»: qué falta, los datos de la luz y el botón de marcar. Solo en ventas firmadas. */
export function tarjetaInstalacion(cliente, fotos, refrescar) {
  const caja = h('div', {'data-zona': 'instalacion'});
  api.pedir('faltaInstalacion', {cliente_id: cliente.id}).then(r => poner(caja, (r.obras || []).map(o => obra(o)))).catch(() => {});
  const elegir = () => {
    const lista = fotos.filter(f => f.miniatura && f.tipo_doc !== 'foto_anotada');
    if (!lista.length) return aviso('Primero sube las fotos de la casa.', 'error');
    const v = ventana({titulo: '¿Qué foto quieres marcar?', cuerpo: h('.zw-fotos', lista.map(f => h('.zw-foto', {estilo: {cursor: 'pointer'}, onclick: () => { v.cerrar(); marcarFoto(cliente, f, refrescar).catch(avisoError); }},
      h('img', {src: f.miniatura, alt: txt(f.tipo_doc_nombre || f.nombre)}))))});
  };
  const obra = o => {
    const sel = (k, ops) => h('select', {name: k}, ops.map(([v, t]) => h('option', {value: v, selected: v === o[k]}, t)));
    const inp = (k, ph, n) => h('input', {name: k, value: o[k], placeholder: ph, inputmode: n ? 'decimal' : 'text'});
    const campo = (et, c) => h('label', {estilo: {display: 'block', fontSize: '12.5px', minWidth: '0'}}, h('div', {estilo: {marginBottom: '3px'}}, et), c);
    const form = h('div', {estilo: {display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: '10px', margin: '10px 0'}},
      campo('Suministro', sel('suministro_fase', [['', 'Por confirmar'], ['mono', 'Monofásico'], ['tri', 'Trifásico']])),
      campo('Potencia del cuadro', inp('cuadro_potencia', 'Ej.: IGA 40 A')),
      campo('Contratada (kW)', inp('potencia_contratada', 'kW', true)), campo('Recomendada (kW)', inp('potencia_recomendada', 'kW', true)),
      o.aero ? campo('Termostato', sel('termostato', [['', 'Por confirmar'], ['no', 'No hace falta'], ['inalambrico', 'Inalámbrico'], ['cableado', 'Cableado']])) : null);
    return tarjeta('Hoja de instalación', h('div',
      o.enviada ? marca('Hoja enviada', 'bien') : o.faltan.length ? h('div', h('b', 'Falta por meter:'), h('ul.zw-faltan', o.faltan.map(x => h('li', x)))) : marca('Está todo: la hoja sale sola', 'bien'),
      o.choques.map(x => h('p', {estilo: {color: 'var(--mal)', fontWeight: '700'}}, 'Revisar: ' + x)), form,
      h('.acciones', h('button.btn.lima', {onclick: elegir}, '✎ Marcar indicaciones'),
        h('button.btn', {onclick: async e => {
          const b = e.currentTarget; b.disabled = true;
          try {
            const d = {operacion_id: o.operacion_id}; form.querySelectorAll('[name]').forEach(c => { d[c.name] = c.value; });
            const r = await api.pedir('guardarDatosInstalacion', d); if (r.ok === false) throw new Error(r.error);
            aviso('Datos guardados.'); await refrescar();
          } catch (x) { avisoError(x); b.disabled = false; }
        }}, 'Guardar datos'))), {subtitulo: 'Lo que se llevan los instaladores: dónde va cada cosa, la luz y el material'});
  };
  return caja;
}
