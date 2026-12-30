/* vistas/operaciones.js — instalaciones: alta, ficha y listado. */

import {h, poner, txt, num, eur, eur2, miles, pct, fechaCorta, normal, suma, hoyISO} from '../util.js';
import * as api from '../api.js';
import {tarjeta, tabla, kpi, kpis, etiquetaEstado, marca, ventanaFormulario, aviso, filtros} from '../ui.js';
import {catalogoCostes, materialesDe, costeApuntado, margenEstimado} from '../materiales.js';
import {abrirPresupuestoIngenieria, puedeIngenieria} from './presupuesto-ingenieria.js';

const camposOperacion = (cliente) => [
  {separador: 'Qué se vende'},
  {id: 'tipo', et: 'Tipo', tipo: 'select', opciones: api.opciones('tiposOperacion'), vacio: false, requerido: true},
  {id: 'estado', et: 'Estado', tipo: 'select', opciones: api.opciones('estadosOperacion'), vacio: false},
  {id: 'referencia', et: 'Referencia', ayuda: 'Se genera sola si la dejas vacía'},

  {separador: 'Importes (IVA incluido)'},
  {id: 'importe_fv', et: 'Fotovoltaica (€)', tipo: 'euro'},
  {id: 'importe_aero', et: 'Aerotermia (€)', tipo: 'euro'},
  {id: 'importe_bateria', et: 'Baterías (€)', tipo: 'euro'},
  {id: 'importe_cargador', et: 'Cargador (€)', tipo: 'euro'},
  {id: 'importe_extras', et: 'Extras (€)', tipo: 'euro'},
  {id: 'iva_pct', et: 'IVA (%)', tipo: 'numero'},
  {id: 'ayudas_estimadas', et: 'Ayudas estimadas (€)', tipo: 'euro'},
  {id: 'cae_estimado', et: 'CAE estimado (€)', tipo: 'euro'},

  {separador: 'Cómo se paga'},
  {id: 'forma_pago', et: 'Forma de pago', tipo: 'select', opciones: [['contado', 'Contado'], ['financiado', 'Financiado']]},
  {id: 'financiera', et: 'Financiera'},
  {id: 'plazo_meses', et: 'Plazo (meses)', tipo: 'numero'},
  {id: 'cuota', et: 'Cuota (€/mes)', tipo: 'euro'},
  {id: 'reserva', et: 'Entrada / reserva (€)', tipo: 'euro'},

  {separador: 'Fechas'},
  {id: 'fecha_propuesta', et: 'Propuesta enviada', tipo: 'fecha'},
  {id: 'fecha_contrato', et: 'Contrato enviado', tipo: 'fecha'},
  {id: 'fecha_firma', et: 'Firma', tipo: 'fecha'},
  {id: 'fecha_prevista_instalacion', et: 'Instalación prevista', tipo: 'fecha'},
  {id: 'fecha_instalacion', et: 'Instalación realizada', tipo: 'fecha'},
  {id: 'fecha_legalizacion', et: 'Legalización', tipo: 'fecha'},

  {separador: 'Componentes'},
  {id: 'paneles_num', et: 'Nº de paneles', tipo: 'numero'},
  {id: 'panel_modelo', et: 'Modelo de panel', ayuda: 'Hanersun 630W bifacial'},
  {id: 'panel_wp', et: 'Potencia del panel (W)', tipo: 'numero'},
  {id: 'inversor_modelo', et: 'Inversor', ayuda: 'SolaX X1 / X3'},
  {id: 'inversor_kw', et: 'Inversor (kW)', tipo: 'numero', paso: '0.1'},
  {id: 'bateria_modelo', et: 'Batería'},
  {id: 'bateria_kwh', et: 'Batería (kWh)', tipo: 'numero', paso: '0.1'},
  {id: 'cargador_modelo', et: 'Cargador'},
  {id: 'aero_kw', et: 'Aerotermia (kW)', tipo: 'numero'},
  {id: 'aero_modelo', et: 'Modelo de aerotermia'},
  {id: 'deposito_acs', et: 'Depósito ACS (L)', tipo: 'numero'},
  {id: 'deposito_inercia', et: 'Depósito de inercia (L)', tipo: 'numero'},
  {id: 'suelo_radiante', et: 'Suelo radiante', tipo: 'select', opciones: [['no', 'No'], ['si', 'Sí']]},
  {id: 'tejado', et: 'Cubierta', tipo: 'select',
   opciones: [['teja', 'Teja'], ['chapa', 'Chapa'], ['plana', 'Plana'], ['pizarra', 'Pizarra'], ['suelo', 'Suelo']]},
  {id: 'estructura_tipo', et: 'Estructura de las placas', tipo: 'select', vacio: 'Según la cubierta',
   opciones: [['coplanar', 'Coplanar'], ['plana', 'Plana (inclinada con lastre)']]},
  {id: 'bomba_circulacion', et: 'Bomba de circulación', tipo: 'select', vacio: 'Automática (m² y kW)',
   opciones: [['estandar', 'Estándar'], ['potente', 'Más potente']], ayuda: 'Sin tocar, la decide la hoja de pedido con los m² de la casa y los kW de la máquina'},
  {id: 'termostato', et: 'Termostato', tipo: 'select', vacio: 'Por confirmar',
   opciones: [['no', 'No hace falta'], ['inalambrico', 'Inalámbrico'], ['cableado', 'Cableado']], ayuda: 'Sale en la hoja de pedido de aerotermia'},

  {separador: 'Luz de la casa (hoja de instalación)'},
  {id: 'suministro_fase', et: 'Suministro', tipo: 'select', vacio: 'Por confirmar', opciones: [['mono', 'Monofásico'], ['tri', 'Trifásico']]},
  {id: 'cuadro_potencia', et: 'Potencia del cuadro', ayuda: 'Interruptor general: amperios o kW'},
  {id: 'potencia_recomendada', et: 'Potencia recomendada (kW)', tipo: 'numero', paso: '0.01', ayuda: 'Si no hace falta subir, pon la contratada'},

  {separador: 'Cierre'},
  {id: 'precio_ajustado', et: '¿Se ha bajado el precio estándar?', tipo: 'select',
   opciones: [['no', 'No, precio de tarifa'], ['si', 'Sí, precio ajustado']],
   ayuda: 'Con precio ajustado, el comercial cobra su comisión reducida'},
  {id: 'ventas', et: 'Cuenta como (ventas)', tipo: 'numero',
   ayuda: 'Vacío = según el tipo (una doble cuenta 2). Pon 2 si lleva dos máquinas de aerotermia'},
  {id: 'beneficio_no_economico', et: 'Beneficio no económico', ancho: 3,
   ayuda: 'Prescriptor, obra escaparate, entrada en una urbanización…'},
  {id: 'observaciones', et: 'Observaciones', tipo: 'area', ancho: 3},
  {id: 'motivo_perdida', et: 'Motivo de pérdida (si se cae)', ancho: 3}
];

export function editorOperacion(operacion, cliente, alTerminar) {
  const valores = operacion || {
    tipo: 'fv_aero', estado: 'propuesta', iva_pct: num(api.estado.config.iva_pct) || 21,
    forma_pago: 'contado', fecha_propuesta: hoyISO(), suelo_radiante: 'no', tejado: 'teja'
  };
  return ventanaFormulario({
    titulo: (operacion ? 'Editar instalación · ' : 'Nueva instalación · ') + (cliente ? cliente.nombre : ''),
    ancha: true,
    campos: camposOperacion(cliente),
    valores,
    alGuardar: async datos => {
      datos.cliente_id = cliente.id;
      if (operacion && operacion.id) datos.id = operacion.id;
      await api.guardarOperacion(datos);
      aviso('Instalación guardada.');
      await alTerminar();
    }
  });
}

/** Texto del pedido para cada proveedor, listo para copiar y mandar (05/11/2026). */
function pedidosProveedor(o, m) {
  const cli = api.cliente(o.cliente_id) || {};
  const piezas = m.lineas.filter(l => !['Mano de obra', 'Legalización'].includes(l.grupo));
  const porProv = {};
  piezas.forEach(l => {
    const p = txt(((api.estado.config && catalogoCostes(api.estado.config)[l.clave]) || {}).proveedor).split(',')[0].trim() || 'Proveedor';
    (porProv[p] = porProv[p] || []).push(l);
  });
  const textos = Object.entries(porProv).map(([p, ls]) => {
    const base = ls.reduce((s, l) => s + l.importe, 0);
    const t = 'Pedido para ' + p + ' · ZERO WATTIOS INGENIERÍA, S.L.\n' +
      'Obra: ' + [txt(cli.direccion), txt(cli.municipio)].filter(Boolean).join(', ') +
      (txt(o.referencia) ? ' (ref. ' + o.referencia + ')' : '') + '\n\n' +
      ls.map(l => '• ' + miles(l.cantidad) + ' × ' + l.concepto + ' — aprox. ' + eur2(l.unitario) + '/ud sin IVA').join('\n') +
      '\n\nImporte estimado: ' + eur2(base) + ' sin IVA (' + eur2(base * 1.21) + ' IVA incl.)\n' +
      'Por favor, confirmadnos precio y plazo de entrega. Gracias.';
    return {p, ls, base, t};
  });
  if (!textos.length) return null;
  return h('div', {estilo: {marginTop: '12px'}},
    h('h4', {estilo: {marginBottom: '6px'}}, 'Pedido por proveedor'),
    h('p.nota', {estilo: {marginTop: 0}}, 'Lista de lo que hay que pedir a cada proveedor con el coste estimado. Copia el texto y pégalo en el correo o el WhatsApp.'),
    h('.doble', textos.map(x => h('div.tarjeta', {estilo: {padding: '10px 12px'}},
      h('div', {estilo: {display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '8px'}},
        h('b', x.p + ' · ' + eur(x.base * 1.21) + ' IVA incl.'),
        h('button.btn.mini', {onclick: async () => {
          try { await navigator.clipboard.writeText(x.t); aviso('Pedido para ' + x.p + ' copiado.'); }
          catch (e) { aviso('No se ha podido copiar: selecciona el texto a mano.', 'error'); }
        }}, 'Copiar pedido')),
      h('pre', {estilo: {whiteSpace: 'pre-wrap', fontSize: '12.5px', margin: '8px 0 0', fontFamily: 'inherit'}}, x.t)))));
}

/** Ficha de materiales a pedir con el coste estimado de cada pieza (solo dirección). */
export function fichaMateriales(o, gastos) {
  const cat = catalogoCostes(api.estado.config);
  if (!Object.keys(cat).length) return null;
  const m = materialesDe(o, cat);
  if (!m.lineas.length) return h('div', {estilo: {marginTop: '14px'}},
    h('h4', {estilo: {marginBottom: '6px'}}, 'Materiales a pedir'),
    h('p.nota', 'Apunta los equipos de la instalación (paneles, inversor, aerotermia…) para calcular la lista.'));
  const ap = costeApuntado(gastos || []);
  const me = margenEstimado(o, cat);
  return h('div', {estilo: {marginTop: '14px'}},
    me && me.bajo ? h('div', {estilo: {background: '#FDECEA', border: '1px solid var(--mal)', borderRadius: '8px', padding: '8px 12px', marginBottom: '10px'}},
      h('b', {estilo: {color: 'var(--mal)'}}, 'Margen estimado ' + (me.pct * 100).toFixed(1).replace('.', ',') + ' %: por debajo del 35 %. '),
      h('span', 'Revisa el precio o el equipo antes de enviar o firmar.')) : null,
    h('h4', {estilo: {marginBottom: '6px'}}, 'Materiales a pedir y coste estimado'),
    h('p.nota', {estilo: {marginTop: 0}}, 'Precios de las últimas facturas de proveedores e instaladores. ' +
      'Coste para la empresa, no precio de venta.'),
    tabla([
      {clave: 'grupo', et: 'Partida'},
      {clave: 'concepto', et: 'Pieza o trabajo', pinta: x => h('div', h('span', x.concepto),
        x.nota ? h('div.nota', x.nota) : null, x.falta ? h('div.nota', {estilo: {color: 'var(--mal)'}}, 'Sin precio en el catálogo') : null)},
      {clave: 'cantidad', et: 'Cant.', num: true, pinta: x => miles(x.cantidad) + ' ' + (x.unidad === 'ud' ? '' : x.unidad)},
      {clave: 'unitario', et: 'Coste ud. (sin IVA)', num: true, pinta: x => eur2(x.unitario)},
      {clave: 'importe', et: 'Total (sin IVA)', num: true, pinta: x => eur2(x.importe)},
      {clave: 'con_iva', et: 'Total IVA incl.', num: true, valor: x => x.importe * (1 + x.iva_pct / 100),
       pinta: x => h('b', eur2(x.importe * (1 + x.iva_pct / 100)))}
    ], m.lineas, {vacio: 'Sin piezas.', csv: 'materiales_' + (txt(o.referencia) || o.id) + '.csv'}),
    pedidosProveedor(o, m),
    h('.triple', {estilo: {marginTop: '10px'}},
      kpi('Coste estimado', eur(m.total), 'IVA incl. · ' + eur(m.base) + ' sin IVA'),
      kpi('Gastos reales apuntados', eur(ap.real), ap.nReal + ' facturas (sin IVA)'),
      kpi('Margen estimado', eur((num(o.base) || num(o.total) / 1.21) - m.base),
        me ? (me.pct * 100).toFixed(1).replace('.', ',') + ' % · mínimo 35 %' : 'venta sin IVA − coste estimado', me ? {estado: me.bajo ? 'mal' : 'bien'} : undefined)));
}

const dato = (et, v) => h('.dato', h('.et', et), h('.v', v === '' || v === null || v === undefined ? '—' : v));

/** Tarjeta completa de una instalación, con importes, componentes y cobros. */
export function tarjetaOperacion(o, cliente, refrescar) {
  const cobros = api.cobrosDe(o.id);
  const gastos = api.gastosDe(o.id);
  const cobrado = suma(cobros.filter(c => txt(c.fecha_cobro)), 'importe');
  const coste = suma(gastos, 'importe');
  const base = num(o.base) || num(o.total) / (1 + (num(o.iva_pct) || 21) / 100);
  const margen = base - coste;

  const componentes = [
    num(o.paneles_num) ? num(o.paneles_num) + ' × ' + (txt(o.panel_modelo) || 'paneles') +
      (num(o.panel_wp) ? ' (' + num(o.panel_wp) + ' W)' : '') : null,
    txt(o.inversor_modelo) ? 'Inversor ' + o.inversor_modelo +
      (num(o.inversor_kw) ? ' · ' + o.inversor_kw + ' kW' : '') : null,
    num(o.bateria_kwh) ? 'Batería ' + o.bateria_kwh + ' kWh' +
      (txt(o.bateria_modelo) ? ' (' + o.bateria_modelo + ')' : '') : null,
    txt(o.cargador_modelo) ? 'Cargador ' + o.cargador_modelo : null,
    num(o.aero_kw) ? 'Aerotermia ' + o.aero_kw + ' kW' +
      (txt(o.aero_modelo) ? ' (' + o.aero_modelo + ')' : '') : null,
    num(o.deposito_acs) ? 'ACS ' + o.deposito_acs + ' L' : null,
    num(o.deposito_inercia) ? 'Inercia ' + o.deposito_inercia + ' L' : null,
    normal(o.suelo_radiante) === 'si' ? 'Suelo radiante' : null
  ].filter(Boolean);

  const hitos = [
    ['Propuesta', o.fecha_propuesta], ['Contrato', o.fecha_contrato], ['Firma', o.fecha_firma],
    ['Instalación prevista', o.fecha_prevista_instalacion], ['Instalada', o.fecha_instalacion],
    ['Legalizada', o.fecha_legalizacion]
  ].filter(x => txt(x[1]));

  return tarjeta(
    (txt(o.referencia) || o.id) + ' · ' + api.etiquetaCatalogo('tiposOperacion', o.tipo),
    h('div',
      h('.acciones', {estilo: {marginBottom: '12px'}},
        etiquetaEstado(o.estado, api.etiquetaCatalogo('estadosOperacion', o.estado)),
        marca(eur(o.total) + ' IVA incl.', 'marca'),
        normal(o.forma_pago) === 'financiado'
          ? marca(num(o.cuota) ? eur2(o.cuota) + '/mes · ' + num(o.plazo_meses) + ' meses' : 'Financiado')
          : marca('Contado'),
        num(o.ayudas_estimadas) ? marca('Ayudas ' + eur(o.ayudas_estimadas)) : null,
        num(o.cae_estimado) ? marca('CAE ' + eur(o.cae_estimado)) : null,
        /* 04/12/2026 (Nando): presupuesto de la fotovoltaica para la ingeniería. Solo dirección. */
        puedeIngenieria(o) ? h('button.btn.mini', {onclick: () => abrirPresupuestoIngenieria(o, cliente), title: 'Presupuesto de ejecución material con todas las partidas, para la ingeniería'}, '📐 Presupuesto ingeniería') : null),

      h('.doble',
        h('div',
          h('h4', {estilo: {marginBottom: '6px'}}, 'Importes'),
          dato('Fotovoltaica', num(o.importe_fv) ? eur(o.importe_fv) : ''),
          dato('Aerotermia', num(o.importe_aero) ? eur(o.importe_aero) : ''),
          dato('Baterías', num(o.importe_bateria) ? eur(o.importe_bateria) : ''),
          dato('Cargador', num(o.importe_cargador) ? eur(o.importe_cargador) : ''),
          dato('Extras', num(o.importe_extras) ? eur(o.importe_extras) : ''),
          dato('Base imponible', eur2(base)),
          dato('Total con IVA', h('b', eur(o.total)))),
        h('div',
          h('h4', {estilo: {marginBottom: '6px'}}, 'Equipos'),
          componentes.length ? h('ul', {estilo: {margin: 0, paddingLeft: '18px', fontSize: '13.5px'}},
            componentes.map(x => h('li', x))) : h('p.nota', 'Sin componentes apuntados.'),
          hitos.length ? h('div', {estilo: {marginTop: '12px'}},
            h('h4', {estilo: {marginBottom: '6px'}}, 'Fechas'),
            hitos.map(([et, f]) => dato(et, fechaCorta(f)))) : null,
          txt(o.beneficio_no_economico) ? h('div', {estilo: {marginTop: '12px'}},
            h('h4', {estilo: {marginBottom: '4px'}}, 'Beneficio no económico'),
            h('p.nota', {estilo: {margin: 0}}, o.beneficio_no_economico)) : null)),

      /* Cobros = contabilidad: solo dirección (orden de Nando, 02/11/2026). */
      api.puede('finanzas') && cobros.length ? h('div', {estilo: {marginTop: '14px'}},
        h('h4', {estilo: {marginBottom: '6px'}}, 'Cobros'),
        tabla([
          {clave: 'concepto', et: 'Concepto', valor: c => api.etiquetaCatalogo('conceptosCobro', c.concepto)},
          {clave: 'importe', et: 'Importe', num: true, valor: c => num(c.importe), pinta: c => eur(c.importe)},
          {clave: 'fecha_prevista', et: 'Previsto', pinta: c => fechaCorta(c.fecha_prevista)},
          {clave: 'fecha_cobro', et: 'Cobrado', pinta: c => txt(c.fecha_cobro) ? fechaCorta(c.fecha_cobro) : '—'},
          {clave: 'estado', et: 'Estado', pinta: c => {
            const vencido = !txt(c.fecha_cobro) && txt(c.fecha_prevista) && txt(c.fecha_prevista) < hoyISO();
            return etiquetaEstado(vencido ? 'vencido' : c.estado,
              vencido ? 'Vencido' : api.etiquetaCatalogo('estadosCobro', c.estado));
          }}
        ], cobros, {vacio: 'Sin cobros registrados.'})) : null,

      api.puede('costes') && (gastos.length || coste) ? h('div', {estilo: {marginTop: '14px'}},
        h('h4', {estilo: {marginBottom: '6px'}}, 'Cuenta de la instalación'),
        h('.triple',
          kpi('Ingreso (sin IVA)', eur(base)),
          kpi('Coste', eur(coste), gastos.length + ' apuntes'),
          kpi('Margen', eur(margen), pct(base ? margen * 100 / base : 0),
            {estado: margen > 0 ? 'bien' : 'mal'}))) : null,

      /* Materiales a pedir y su coste estimado: solo dirección (05/11/2026). */
      api.puede('finanzas') ? fichaMateriales(o, gastos) : null,

      txt(o.observaciones) ? h('p.nota', {estilo: {marginTop: '12px'}}, o.observaciones) : null,
      txt(o.motivo_perdida) ? h('p', {estilo: {marginTop: '8px', color: 'var(--mal)'}},
        'Motivo de pérdida: ' + o.motivo_perdida) : null,

      h('.acciones', {estilo: {marginTop: '14px'}},
        h('button.btn.mini', {onclick: () => editorOperacion(o, cliente || api.cliente(o.cliente_id),
          async () => { await refrescar(); })}, 'Editar instalación'),
        api.puede('finanzas') ? h('span.nota', 'Cobrado ' + eur(cobrado) + ' de ' + eur(o.total)) : null)));
}

/* ================= listado ================= */
export async function vistaOperaciones({ir, refrescar}) {
  const caja = h('div');
  const contenedor = h('div');
  const est = {texto: '', estado: '', tipo: '', persona: ''};

  const f = filtros([
    {id: 'texto', et: 'Buscar por dirección, cliente, referencia, municipio…'},
    {id: 'estado', tipo: 'select', opciones: [['', 'Todos los estados']].concat(api.opciones('estadosOperacion'))},
    {id: 'tipo', tipo: 'select', opciones: [['', 'Todos los tipos']].concat(api.opciones('tiposOperacion'))},
    ...(api.esDireccion() ? [{id: 'persona', tipo: 'select',
      opciones: [['', 'Todo el equipo']].concat(api.estado.usuarios
        .filter(u => u.rol !== 'captador').map(u => [u.id, u.nombre]))}] : [])
  ], v => { Object.assign(est, v); pinta(); });

  function pinta() {
    const q = normal(est.texto);
    const lista = api.estado.operaciones.filter(o => {
      const c = api.cliente(o.cliente_id) || {};
      if (est.estado && txt(o.estado) !== est.estado) return false;
      if (est.tipo && txt(o.tipo) !== est.tipo) return false;
      if (est.persona && txt(o.comercial_id) !== est.persona) return false;
      if (!q) return true;
      return [c.nombre, c.direccion, c.municipio, o.referencia, o.id, o.panel_modelo, o.aero_modelo]
        .some(x => normal(x).includes(q));
    }).sort((a, b) => txt(b.fecha_firma || b.creado).localeCompare(txt(a.fecha_firma || a.creado)));

    const vendidas = lista.filter(o => ['firmada','tramite','material','instalacion','instalada','legalizada','cerrada']
      .includes(txt(o.estado)));

    const t = tabla([
      {clave: 'referencia', et: 'Referencia', pinta: o => h('div', h('b', txt(o.referencia) || o.id),
        h('div.nota', api.etiquetaCatalogo('tiposOperacion', o.tipo)))},
      /* Dirección primero y debajo el nombre, como se nombra a los clientes en todo el CRM. */
      {clave: 'cliente', et: 'Dirección · cliente', valor: o => { const c = api.cliente(o.cliente_id) || {};
         return [txt(c.direccion), txt(c.nombre)].filter(Boolean).join(' · ') || '—'; },
       pinta: o => { const c = api.cliente(o.cliente_id) || {};
         return h('div', h('b', txt(c.direccion) || txt(c.nombre) || '—'),
           h('div.nota', [txt(c.direccion) ? txt(c.nombre) : '', txt(c.municipio)].filter(Boolean).join(' · '))); }},
      {clave: 'estado', et: 'Estado', pinta: o => etiquetaEstado(o.estado,
        api.etiquetaCatalogo('estadosOperacion', o.estado))},
      {clave: 'total', et: 'Importe', num: true, valor: o => num(o.total), pinta: o => eur(o.total)},
      {clave: 'forma_pago', et: 'Pago', valor: o => txt(o.forma_pago),
       pinta: o => normal(o.forma_pago) === 'financiado'
         ? h('div', h('span', 'Financiado'), h('div.nota', num(o.cuota) ? eur2(o.cuota) + '/mes' : ''))
         : 'Contado'},
      ...(api.puede('finanzas') ? [{clave: 'cobrado', et: 'Cobrado', num: true,
       valor: o => suma(api.cobrosDe(o.id).filter(c => txt(c.fecha_cobro)), 'importe'),
       pinta: o => {
         const c = suma(api.cobrosDe(o.id).filter(x => txt(x.fecha_cobro)), 'importe');
         const p = num(o.total) ? c * 100 / num(o.total) : 0;
         return h('div', h('span', eur(c)), h('div.nota', Math.round(p) + ' %'));
       }}] : []),
      {clave: 'fecha_firma', et: 'Firma', valor: o => txt(o.fecha_firma),
       pinta: o => txt(o.fecha_firma) ? fechaCorta(o.fecha_firma) : '—'},
      {clave: 'instalacion', et: 'Instalación', valor: o => txt(o.fecha_instalacion || o.fecha_prevista_instalacion),
       pinta: o => txt(o.fecha_instalacion) ? fechaCorta(o.fecha_instalacion)
         : (txt(o.fecha_prevista_instalacion) ? h('span.nota', 'prev. ' + fechaCorta(o.fecha_prevista_instalacion)) : '—')},
      ...(api.esDireccion() ? [{clave: 'comercial', et: 'Comercial',
        valor: o => api.nombrePersona(o.comercial_id)}] : [])
    ], lista, {alPulsar: o => ir('cliente/' + o.cliente_id), csv: 'instalaciones_zerowattios.csv',
               vacio: 'No hay instalaciones con esos filtros.'});

    poner(contenedor,
      kpis(
        kpi('Instalaciones', miles(lista.length), 'en la lista'),
        kpi('Vendidas', miles(vendidas.length), eur(suma(vendidas, 'total')), {estado: 'bien'}),
        kpi('En propuesta', miles(lista.filter(o => txt(o.estado) === 'propuesta').length),
          eur(suma(lista.filter(o => txt(o.estado) === 'propuesta'), 'total'))),
        kpi('Ticket medio', eur(vendidas.length ? suma(vendidas, 'total') / vendidas.length : 0), 'IVA incluido')
      ),
      tarjeta(miles(lista.length) + ' instalación(es)', t,
        {sinRelleno: true, acciones: [h('button.btn.mini', {onclick: () => t.exportar && t.exportar()}, 'Exportar CSV')]}));
  }

  pinta();
  return poner(caja, f.nodo, contenedor);
}
