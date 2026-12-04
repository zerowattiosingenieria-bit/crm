/* vistas/presupuesto-ingenieria.js — Presupuesto de ejecución material de la fotovoltaica
   para la ingeniería (04/12/2026, Nando). Solo dirección.
   - Partidas reales de la instalación (materiales.js: módulos, estructura, optimizadores, inversor,
     baterías, pequeño material, mano de obra, transporte, legalización) más cableado y protecciones.
   - Los precios unitarios se reparten en proporción al coste de cada partida, de forma que el total
     es el PEM: sin IVA, sin gastos generales y sin beneficio industrial (0,70 × lo vendido en FV con IVA).
   - El documento no menciona el precio de venta ni ningún porcentaje. */

import {txt, num, hoyISO} from '../util.js';
import * as api from '../api.js';
import {catalogoCostes, materialesDe, esTrifasica} from '../materiales.js';
import {aviso} from '../ui.js';

const FACTOR_PEM = 0.70;
const e2 = v => { const [e, d] = (Math.round(v * 100) / 100).toFixed(2).split('.'); return e.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + d + ' €'; };

/* Descripción y peso de referencia (sin IVA) de cada partida, por si el catálogo de costes no la tiene:
   solo sirven para repartir el total entre partidas con lógica. */
const REF = {
  fv_modulo_630: ['Módulo fotovoltaico monocristalino 630 Wp, bifacial, doble vidrio', 'ud', 95],
  fv_wp: ['Módulo fotovoltaico monocristalino', 'ud', 95],
  estructura_modulo: ['Estructura coplanar de aluminio sobre teja (ganchos inoxidables, perfilería y fijaciones), por módulo', 'ud', 38],
  estructura_inclinada_modulo: ['Estructura inclinada de aluminio para cubierta plana con lastre o anclaje, por módulo', 'ud', 58],
  fv_optimizador: ['Optimizador de potencia para módulos con sombreado parcial', 'ud', 48],
  meter_tri: ['Vatímetro trifásico para control de vertido e inyección cero', 'ud', 160],
  fv_pequeno_material: ['Pequeño material eléctrico y de montaje (bridas, terminales, tornillería, sellados)', 'ud', 260],
  mo_fv_montaje: ['Mano de obra de montaje: estructura, módulos, inversor, cableado, conexionado y puesta en marcha', 'ud', 1150],
  transporte_material: ['Transporte y acopio de material en obra', 'ud', 150],
  legal_fv: ['Legalización: memoria técnica de diseño, CIE, registro de autoconsumo (RADNE) y tramitación con la distribuidora', 'ud', 650],
  bat_master: ['Batería de litio LFP, módulo principal con BMS', 'ud', 1750],
  bat_esclava: ['Batería de litio LFP, módulo de ampliación', 'ud', 1350]
};
const refInversor = (clave, modelo) => [(modelo ? 'Inversor híbrido ' + modelo + ', ' : '') + (/x3|tri/i.test(clave) ? 'trifásico' : 'monofásico') + ' con monitorización wifi', 'ud', /x3|tri/i.test(clave) ? 1650 : 1150];
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

/** Precio de venta de la parte fotovoltaica (con IVA): FV + baterías. */
export const ventaFV = o => num(o.importe_fv) + num(o.importe_bateria);
/* Solo dirección (superadmin/admin): ni comerciales, ni captadores, ni gestoría, ni agentes. */
export const esDireccion = () => ['superadmin', 'admin'].includes(String((api.estado.usuario || {}).rol || '').toLowerCase()) && api.puede('finanzas') && api.puede('editarTodo');
export const puedeIngenieria = o => esDireccion() && ventaFV(o) > 0;

function paneles(o) {
  if (num(o.paneles_num)) return num(o.paneles_num);
  /* Sin dato: por el escalón de tarifa (10-12 paneles 9.990 €, +4 paneles cada 1.000 €). */
  return Math.max(6, Math.min(40, Math.round(11 + (num(o.importe_fv) / 1.04 - 9990) / 250)));
}

function partidas(o) {
  const cat = catalogoCostes(api.estado.config);
  const op = Object.assign({}, o, {paneles_num: paneles(o), panel_wp: num(o.panel_wp) || 630, aero_kw: '', aero_modelo: '', cargador_modelo: '', importe_cargador: 0});
  const m = materialesDe(op, cat);
  const L = m.lineas.filter(x => !/aerotermia|cargador/i.test(x.grupo));
  const n = op.paneles_num, kwp = n * op.panel_wp / 1000, tri = esTrifasica(op);
  /* Partidas que el catálogo no separa (cableado, protecciones, tierras, medios auxiliares) con un peso razonable. */
  const todas = L.map(x => {
    const r = REF[x.clave] || (/^inv_/.test(x.clave) ? refInversor(x.clave, txt(o.inversor_modelo)) : null);
    const concepto = x.falta || x.concepto === x.clave ? (r ? r[0] : x.concepto) : x.concepto;
    const importe = x.importe > 0 ? x.importe : (r ? r[2] * x.cantidad : 0);
    return {grupo: x.grupo, concepto, unidad: x.falta ? (r ? r[1] : x.unidad) : x.unidad, cantidad: x.cantidad, importe};
  });
  const ref = todas.reduce((s, x) => s + x.importe, 0) || 1;
  const extra = [
    {grupo: 'Fotovoltaica', concepto: 'Cableado solar H1Z2Z2-K 1×6 mm², conectores MC4 y canalizaciones', unidad: 'm', cantidad: Math.round(40 + n * 4), importe: ref * 0.035},
    {grupo: 'Fotovoltaica', concepto: 'Cuadro de protecciones CC/CA (seccionador, fusibles gPV, sobretensiones, magnetotérmico ' + (tri ? '4P' : '2P') + ' y diferencial superinmunizado)', unidad: 'ud', cantidad: 1, importe: ref * 0.045},
    {grupo: 'Fotovoltaica', concepto: 'Puesta a tierra y conexión equipotencial a la red de tierra existente', unidad: 'ud', cantidad: 1, importe: ref * 0.01},
    {grupo: 'Mano de obra', concepto: 'Medios auxiliares y seguridad en cubierta (línea de vida, elevación de material, EPIs)', unidad: 'ud', cantidad: 1, importe: ref * 0.02}
  ];
  const lista = todas.concat(extra)
    .filter(x => x.importe > 0 && x.cantidad > 0);
  const objetivo = Math.round(ventaFV(o) * FACTOR_PEM * 100) / 100;
  const suma = lista.reduce((s, x) => s + x.importe, 0) || 1;
  const k = objetivo / suma;
  let acumulado = 0;
  lista.forEach((x, i) => {
    /* Precio unitario a céntimos y cantidad × precio exacto; la última partida (1 ud) cuadra los céntimos. */
    if (i === lista.length - 1) x.unitario = Math.round((objetivo - acumulado) / x.cantidad * 100) / 100;
    else x.unitario = Math.round(x.importe * k / x.cantidad * 100) / 100;
    x.importe = Math.round(x.unitario * x.cantidad * 100) / 100;
    acumulado += x.importe;
  });
  return {lineas: lista, total: objetivo, n, wp: op.panel_wp, kwp, tri, inversor: txt(o.inversor_modelo), bateria: num(o.bateria_kwh)};
}

const ORDEN = ['Fotovoltaica', 'Baterías', 'Mano de obra', 'Legalización'];
const CAPITULO = {'Fotovoltaica': 'Generador fotovoltaico, inversor y equipos eléctricos', 'Baterías': 'Sistema de almacenamiento', 'Mano de obra': 'Mano de obra, montaje y medios auxiliares', 'Legalización': 'Legalización y tramitación'};

export function abrirPresupuestoIngenieria(o, c) {
  if (!esDireccion()) return;
  const P = partidas(o);
  if (!P.lineas.length) return aviso('No hay partidas para esta instalación (falta el catálogo de costes).', 'error');
  const hoy = hoyISO().split('-').reverse().join('/');
  let filas = '', nCap = 0, nLin = 0;
  ORDEN.filter(g => P.lineas.some(x => x.grupo === g)).forEach(g => {
    nCap++; let sub = 0;
    filas += `<tr class="cap"><td>${nCap}</td><td colspan="4">${esc(CAPITULO[g] || g)}</td><td></td></tr>`;
    P.lineas.filter(x => x.grupo === g).forEach((x, j) => {
      nLin++; sub += x.importe;
      filas += `<tr><td>${nCap}.${j + 1}</td><td>${esc(x.concepto)}</td><td class="c">${esc(x.unidad)}</td><td class="n">${String(x.cantidad).replace('.', ',')}</td><td class="n">${e2(x.unitario)}</td><td class="n">${e2(x.importe)}</td></tr>`;
    });
    filas += `<tr class="sub"><td></td><td colspan="4">Total capítulo ${nCap}</td><td class="n">${e2(sub)}</td></tr>`;
  });
  const logo = new URL('assets/img/logo.png', location.href).href;
  const html = `<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Presupuesto de ejecución material · ${esc(c.direccion || c.nombre)}</title>
<style>
@page{size:A4;margin:16mm 14mm}*{box-sizing:border-box}body{font-family:Arial,Helvetica,sans-serif;color:#242422;font-size:10pt;margin:0}
.barra{display:flex;justify-content:space-between;align-items:center;border-bottom:3px solid #B4FA1E;padding-bottom:8px;margin-bottom:14px}
.barra img{height:34px}.barra .r{text-align:right;font-size:8.5pt;color:#555}
h1{font-size:16pt;margin:0 0 4px}h2{font-size:11pt;margin:0 0 12px;color:#5E8C00;font-weight:700}
.datos{display:grid;grid-template-columns:1fr 1fr;gap:4px 18px;font-size:9.5pt;margin-bottom:14px;background:#F3F4EE;padding:10px 12px;border-radius:6px}
.datos b{display:inline-block;min-width:118px;color:#55554f;font-weight:600}
table{width:100%;border-collapse:collapse;font-size:9pt}th{background:#242422;color:#B4FA1E;text-align:left;padding:6px;font-size:8pt;text-transform:uppercase;letter-spacing:.04em}
td{padding:5px 6px;border-bottom:1px solid #e2e3dc;vertical-align:top}td.n{text-align:right;white-space:nowrap}td.c{text-align:center}
tr.cap td{background:#F1FADF;font-weight:700}tr.sub td{font-weight:700;text-align:right;border-bottom:2px solid #c8c9c2}tr.sub td:last-child{text-align:right}
.total{margin-top:12px;display:flex;justify-content:flex-end}.total div{background:#242422;color:#fff;padding:10px 16px;border-radius:6px;font-size:12pt;font-weight:700}
.total span{color:#B4FA1E;margin-left:14px}.nota{font-size:8pt;color:#6B6B66;margin-top:10px;line-height:1.4}
.pie{margin-top:22px;font-size:8pt;color:#6B6B66;border-top:1px solid #e2e3dc;padding-top:6px}
@media screen{body{max-width:900px;margin:0 auto;padding:28px 24px 70px}}
.imprimir{position:fixed;bottom:16px;right:16px;background:#242422;color:#B4FA1E;border:0;border-radius:6px;padding:9px 14px;font-weight:700;cursor:pointer}
@media print{.imprimir{display:none}}
</style></head><body>
<button class="imprimir" onclick="window.print()">Imprimir / guardar en PDF</button>
<div class="barra"><img src="${logo}" alt="Zero Wattios"><div class="r">ZERO WATTIOS INGENIERÍA, S.L. · CIF B25935073<br>Ronda de Poniente 15, Tres Cantos (Madrid)</div></div>
<h1>Presupuesto de ejecución material</h1>
<h2>Instalación fotovoltaica de autoconsumo${P.bateria ? ' con almacenamiento' : ''}</h2>
<div class="datos">
<div><b>Titular</b>${esc(c.nombre)}</div><div><b>Fecha</b>${hoy}</div>
<div><b>Emplazamiento</b>${esc([c.direccion, c.municipio].filter(Boolean).join(', '))}</div><div><b>Referencia</b>${esc(o.referencia || o.id)}</div>
<div><b>Potencia pico</b>${P.kwp.toLocaleString('es-ES', {maximumFractionDigits: 2})} kWp (${P.n} × ${P.wp} Wp)</div><div><b>Suministro</b>${P.tri ? 'Trifásico' : 'Monofásico'}</div>
${P.inversor ? `<div><b>Inversor</b>${esc(P.inversor)}</div>` : ''}${P.bateria ? `<div><b>Almacenamiento</b>${String(P.bateria).replace('.', ',')} kWh</div>` : ''}
</div>
<table><thead><tr><th style="width:42px">Nº</th><th>Descripción</th><th style="width:40px">Ud.</th><th style="width:52px">Cant.</th><th style="width:86px">Precio</th><th style="width:92px">Importe</th></tr></thead>
<tbody>${filas}</tbody></table>
<div class="total"><div>Total presupuesto de ejecución material<span>${e2(P.total)}</span></div></div>
<p class="nota">Importes sin IVA. El presupuesto de ejecución material no incluye gastos generales, beneficio industrial ni impuestos. Instalación según REBT (ITC-BT-40) y RD 244/2019 de autoconsumo.</p>
<div class="pie">Zero Wattios Ingeniería, S.L. · fernandogarcia@zerowattios.com · 614 883 551</div>
</body></html>`;
  const w = window.open('', '_blank');
  if (!w) return aviso('El navegador ha bloqueado la ventana: permite las ventanas emergentes del CRM.', 'error');
  w.document.open(); w.document.write(html); w.document.close();
}
