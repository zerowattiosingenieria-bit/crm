/* vistas/fotos-ingeniero.js — Lista de fotos que necesita el ingeniero (04/12/2026, Nando).
   «En la ficha de dimensionado añade todas las fotos que necesita el ingeniero describiendo cada una para que el
   comercial la meta, y que también se vea y se pida en las visitas de los comerciales. No es imprescindible subir
   todas, pero sí las máximas posibles.»
   Cada foto se sube con su nota («Foto para el ingeniero · …») y su tipo de documento, y queda marcada como hecha. */

import {h, poner, txt} from '../util.js';
import * as api from '../api.js';
import {aviso, avisoError} from '../ui.js';
import {prepara} from './proyecto.js';

export const FOTOS_INGENIERO = [
  {clave: 'fachada', tipo: 'foto_fachada', icono: '🏠', titulo: 'Fachada de la casa',
   texto: 'La casa entera desde la calle, con el número visible. Sirve para localizarla y ver la cubierta.'},
  {clave: 'tejado', tipo: 'foto_tejado', icono: '☀️', titulo: 'Tejado donde irían las placas',
   texto: 'Que se vea el material (teja, pizarra o plano), hacia dónde mira y las sombras: árboles, chimeneas o edificios.'},
  {clave: 'caldera', tipo: 'foto_caldera', icono: '🔥', titulo: 'Caldera actual',
   texto: 'La caldera entera y el sitio donde está, con las tuberías que salen de ella.'},
  {clave: 'placa_caldera', tipo: 'pegatina_equipo', icono: '🏷️', titulo: 'Placa de características de la caldera',
   texto: 'La pegatina con marca, modelo y potencia (kW). Dice si es de gasóleo, gas atmosférica o de condensación.'},
  {clave: 'cuadro', tipo: 'foto_cuadro', icono: '⚡', titulo: 'Cuadro eléctrico abierto',
   texto: 'Interruptor general y diferenciales bien visibles: se ve si es monofásico o trifásico y cuánto espacio hay.'},
  {clave: 'contador', tipo: 'foto_contador', icono: '🔌', titulo: 'Contador de la luz',
   texto: 'El contador y su caja. Confirma el suministro y dónde se conecta la instalación.'},
  {clave: 'exterior', tipo: '', icono: '❄️', titulo: 'Sitio para la unidad exterior',
   texto: 'Patio, fachada o jardín donde iría la máquina de aerotermia. Que se vea la distancia hasta la caldera.'},
  {clave: 'depositos', tipo: '', icono: '🛢️', titulo: 'Sitio para los depósitos',
   texto: 'Garaje, cuarto de calderas o donde vayan el depósito de agua caliente y el de inercia (≈ 60 × 60 cm cada uno).'},
  {clave: 'emisores', tipo: '', icono: '♨️', titulo: 'Radiador o suelo radiante',
   texto: 'Un radiador (que se vea si es de hierro o aluminio) o el colector del suelo radiante.'},
  {clave: 'factura_luz', tipo: 'factura_luz', icono: '💡', titulo: 'Factura de la luz',
   texto: 'Todas las páginas, mejor de un mes de invierno: consumo en kWh, potencia contratada y CUPS.'},
  {clave: 'factura_calefaccion', tipo: 'factura_gas', icono: '🧾', titulo: 'Factura de gas o pedidos de gasóleo',
   texto: 'Factura del gas o los últimos pedidos de gasóleo o propano. Es el dato que más pesa en el ahorro.'},
  {clave: 'ibi', tipo: 'ibi', icono: '🏛️', titulo: 'Recibo del IBI',
   texto: 'Para sumar la bonificación del ayuntamiento (Algete, Boadilla, Alcorcón…). Son cientos de euros por cliente.'},
  {clave: 'otros', tipo: '', icono: '🚗', titulo: 'Otros consumos o equipos',
   texto: 'Cargador del coche eléctrico, piscina, aire acondicionado o placas que ya tenga. Todo lo que gaste luz.'}
];

const PREFIJO = 'Foto para el ingeniero · ';
const hecha = (f, archivos) => archivos.some(a => txt(a.notas).startsWith(PREFIJO + f.titulo));

/** Panel con las fotos que necesita el ingeniero. archivos: los del cliente. alSubir(archivo) se llama tras cada subida. */
export function panelFotosIngeniero(clienteId, archivos, alSubir, {compacto = false} = {}) {
  const lista = (archivos || []).slice();
  const caja = h('div.fotos-ing');
  const pinta = () => {
    const n = FOTOS_INGENIERO.filter(f => hecha(f, lista)).length;
    const total = FOTOS_INGENIERO.length;
    poner(caja,
      h('div', {estilo: {display: 'flex', alignItems: 'center', gap: '10px', flexWrap: 'wrap', marginBottom: '6px'}},
        h('b', {estilo: {fontSize: compacto ? '14px' : '15px'}}, '📷 Fotos para el ingeniero'),
        h('span', {estilo: {background: n === total ? '#5E8C00' : '#242422', color: '#B4FA1E', borderRadius: '999px', padding: '2px 10px', fontSize: '12px', fontWeight: '800'}},
          n + ' de ' + total)),
      h('p.nota', {estilo: {margin: '0 0 10px'}},
        'No hace falta subirlas todas, pero cuantas más subas, mejor sale el proyecto y más ahorro se puede demostrar. Con una ya se puede pedir.'),
      h('div', {estilo: {display: 'grid', gridTemplateColumns: compacto ? '1fr' : 'repeat(auto-fill, minmax(260px, 1fr))', gap: '8px'}},
        FOTOS_INGENIERO.map(f => fila(f))));
  };
  const fila = f => {
    const ok = hecha(f, lista);
    const entrada = h('input', {type: 'file', accept: 'image/*,application/pdf', multiple: true, hidden: true});
    const camara = h('input', {type: 'file', accept: 'image/*', capture: 'environment', hidden: true});
    const estado = h('span', {estilo: {fontSize: '12px', fontWeight: '700', color: ok ? '#5E8C00' : '#9a9a92'}}, ok ? '✓ Subida' : 'Pendiente');
    const subir = async inp => {
      const ficheros = Array.from(inp.files || []); inp.value = '';
      if (!ficheros.length) return;
      estado.textContent = 'Subiendo…'; estado.style.color = '#55554f';
      let bien = 0;
      for (const fi of ficheros) {
        try {
          const listo = await prepara(fi);
          const datos = Object.assign({cliente_id: clienteId}, listo, {notas: PREFIJO + f.titulo});
          let r;
          try { r = await api.subirArchivo(f.tipo ? Object.assign({tipo_doc: f.tipo}, datos) : datos); }
          catch (e) { if (f.tipo && /trámites|tramites/i.test(e.message)) r = await api.subirArchivo(datos); else throw e; }
          if (r && r.archivo) { lista.push(r.archivo); if (alSubir) alSubir(r.archivo); }
          bien++;
        } catch (e) { avisoError(e); }
      }
      if (bien) aviso(f.titulo + ': ' + bien + ' archivo' + (bien > 1 ? 's' : '') + ' subido' + (bien > 1 ? 's' : '') + '.');
      pinta();
    };
    entrada.addEventListener('change', () => subir(entrada));
    camara.addEventListener('change', () => subir(camara));
    return h('div', {class: 'fotos-ing-item', 'data-clave': f.clave, estilo: {border: '1px solid ' + (ok ? '#B4FA1E' : 'var(--borde, #e2e3dc)'), background: ok ? '#F1FADF' : '#fff',
        borderRadius: '10px', padding: '8px 10px', display: 'flex', gap: '10px', alignItems: 'flex-start', minWidth: '0'}},
      h('span', {estilo: {fontSize: '20px', lineHeight: '1'}}, f.icono),
      h('div', {estilo: {flex: '1', minWidth: '0'}},
        h('div', {estilo: {display: 'flex', justifyContent: 'space-between', gap: '6px', alignItems: 'baseline'}}, h('b', {estilo: {fontSize: '13px'}}, f.titulo), estado),
        h('div', {estilo: {fontSize: '12px', color: 'var(--tx-2, #55554f)', margin: '2px 0 6px'}}, f.texto),
        h('div', {estilo: {display: 'flex', gap: '6px', flexWrap: 'wrap'}},
          h('button.btn.mini', {type: 'button', onclick: () => camara.click()}, '📷 Hacer foto'),
          h('button.btn.mini', {type: 'button', onclick: () => entrada.click()}, ok ? '＋ Añadir otra' : '🖼 Subir'),
          entrada, camara)));
  };
  pinta();
  return caja;
}

/** Versión que carga ella misma los archivos del cliente (para Mis visitas). */
export function panelFotosIngenieroCliente(clienteId, alSubir, opciones) {
  const caja = h('div', h('p.nota', 'Cargando la lista de fotos…'));
  api.proyectoDe(clienteId)
    .then(d => poner(caja, panelFotosIngeniero(clienteId, d.archivos || [], alSubir, opciones)))
    .catch(e => poner(caja, h('p.nota', 'No se ha podido cargar la lista de fotos: ' + txt(e.message))));
  return caja;
}
