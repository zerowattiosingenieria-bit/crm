/* vistas/agenda.js — qué toca hoy: citas, seguimientos y (solo dirección) cosas vencidas. */

import {h, poner, txt, num, eur, miles, fechaCorta, fechaLarga, haceDias, normal,
        hoyISO, sumarDias, dias, comoLlegarHref, destinoDe, etiquetaCliente} from '../util.js';
import * as api from '../api.js';
import {tarjeta, tabla, kpi, kpis, etiquetaEstado, marca, filtros, aviso} from '../ui.js';
import {nuevoSeguimiento} from './clientes.js';
import {calendarioMes, COLOR_EVENTO} from '../calendario.js';
import {citaSinConfirmar} from './panel.js';
import {nuevaCita, tarjetaHuecos} from './citas.js';

export async function vistaAgenda({ir, refrescar}) {
  const caja = h('div');
  const contenedor = h('div');
  /* 29/11/2026: la dirección que también vende (Nando) abre su propia agenda; puede elegir «Todo el equipo». */
  const yoAg = api.estado.usuario || {};
  const est = {persona: api.esDireccion() && api.esComercialU(yoAg) ? String(yoAg.id) : ''};

  const controles = [];
  if (api.esDireccion()) controles.push({id: 'persona', tipo: 'select', valor: est.persona,
    opciones: [['', 'Todo el equipo']].concat(api.estado.usuarios.map(u => [u.id, u.nombre]))});

  const f = controles.length ? filtros(controles, v => { Object.assign(est, v); pinta(); }) : null;

  function pinta() {
    const hoy = hoyISO();
    const finSemana = sumarDias(hoy, 7);

    const mios = c => !est.persona ||
      txt(c.comercial_id) === est.persona || txt(c.captador_id) === est.persona;

    /* Un captador solo ve sus propios leads: las citas que ha metido él,
       cada una en su día, aunque ya tengan resultado. Los seguimientos y
       las instalaciones son cosa del comercial y no le salen. */
    const yo = api.estado.usuario || {};
    const idCaptador = yo.rol === 'captador' ? txt(yo.id)
      : (est.persona && (api.estado.usuarios.find(x => txt(x.id) === est.persona) || {}).rol === 'captador'
          ? est.persona : '');
    /* Un comercial ve en su agenda las visitas que le han puesto a él (el
       comercial de la cita; si la cita no lo tiene, el del cliente). */
    const idComercial = yo.rol === 'comercial' ? txt(yo.id)
      : (est.persona && api.esComercialU(api.estado.usuarios.find(x => txt(x.id) === est.persona))
          ? est.persona : '');

    /* Seguimientos con fecha */
    const acciones = idCaptador ? [] : api.estado.clientes.filter(c =>
      api.pasoPendiente(c) && mios(c)
    ).map(c => ({
      tipo: 'seguimiento', fecha: txt(c.proxima_fecha), cliente: c,
      texto: txt(c.proxima_accion) || 'Seguimiento'
    }));

    /* Citas de captación aún por celebrar */
    const citas = api.estado.captaciones.filter(c => {
      const cli = api.cliente(c.cliente_id);
      if (!cli || !txt(c.fecha)) return false;
      if (idCaptador) {
        if (txt(c.captador_id) !== idCaptador) return false;
        /* Solo las que ya ha puesto a un comercial. */
        if (!txt(c.comercial_id)) return false;
        /* Pasados: solo los que siguen pendientes (vencidos); hoy y en adelante, todos. */
        return txt(c.fecha) >= hoy || normal(c.resultado) === 'pendiente';
      }
      if (idComercial && (txt(c.comercial_id) || txt(cli.comercial_id)) !== idComercial) return false;
      return (idComercial ? true : mios(cli)) && txt(c.fecha) >= sumarDias(hoy, -1) &&
             normal(c.resultado) === 'pendiente';
    }).map(c => ({
      tipo: 'cita', fecha: txt(c.fecha), hora: txt(c.hora_cita), cliente: api.cliente(c.cliente_id),
      texto: 'Sentada · ' + txt(c.tecnologia) +
        (idCaptador && api.persona(c.comercial_id) ? ' · con ' + api.persona(c.comercial_id).nombre : '') +
        (idCaptador && normal(c.resultado) !== 'pendiente'
          ? ' · ' + api.etiquetaCatalogo('resultadosCaptacion', c.resultado) : ''),
      captacion: c,
      sinConfirmar: citaSinConfirmar(c)
    }));

    /* Instalaciones con fecha prevista */
    const obras = idCaptador ? [] : api.estado.operaciones.filter(o => {
      const cli = api.cliente(o.cliente_id);
      return cli && mios(cli) && txt(o.fecha_prevista_instalacion) &&
             !txt(o.fecha_instalacion) && normal(o.estado) !== 'cancelada';
    }).map(o => ({
      tipo: 'obra', fecha: txt(o.fecha_prevista_instalacion), cliente: api.cliente(o.cliente_id),
      texto: 'Instalación · ' + api.etiquetaCatalogo('tiposOperacion', o.tipo) + ' · ' + eur(o.total),
      operacion: o
    }));

    /* Lo vencido (pasado de fecha y sin hacer) solo lo ve dirección. A
       comerciales y captadores les llega su lista los viernes por correo;
       en su agenda solo sale lo de hoy en adelante. */
    const verVencidos = api.esDireccion();
    const todo = acciones.concat(citas, obras)
      .filter(x => verVencidos || x.fecha >= hoy)
      .sort((a, b) =>
        a.fecha.localeCompare(b.fecha) || txt(a.hora).localeCompare(txt(b.hora)));
    const vencidas = todo.filter(x => x.fecha < hoy);
    const deHoy = todo.filter(x => x.fecha === hoy);
    const semana = todo.filter(x => x.fecha > hoy && x.fecha <= finSemana);
    const despues = todo.filter(x => x.fecha > finSemana);

    const icono = {seguimiento: '☎', cita: '⚑', obra: '⚡'};

    /* Las señas del cliente, para salir de casa sin abrir la ficha. */
    const senas = c => [txt(c.direccion), txt(c.municipio)].filter(Boolean).join(', ');

    const linea = x => h('li',
      h('span.nivel.' + (x.fecha < hoy ? 'alto' : (x.fecha === hoy ? 'medio' : 'bajo'))),
      h('div', {estilo: {flex: '1', cursor: 'pointer'},
        onclick: () => ir('cliente/' + x.cliente.id)},
        h('b', icono[x.tipo] + ' ' + etiquetaCliente(x.cliente)),
        x.sinConfirmar ? h('div', {estilo: {margin: '3px 0 2px'}},
          marca('NO CONFIRMADA', 'mal'),
          h('span', {estilo: {marginLeft: '6px', fontSize: '12px', color: 'var(--mal)'}},
            'Llama antes de ir: la cita no está confirmada')) : null,
        senas(x.cliente) ? h('div.senas', senas(x.cliente)) : null,
        h('div.nota', x.texto + ' · ' + fechaCorta(x.fecha) +
          (x.hora ? ' a las ' + x.hora : ''))),
      h('.acciones',
        txt(x.cliente.telefono)
          ? h('a.btn.mini', {href: 'tel:' + txt(x.cliente.telefono).replace(/\s/g, '')}, 'Llamar') : null,
        txt(x.cliente.direccion) || txt(x.cliente.coordenadas)
          ? h('a.btn.mini', {href: comoLlegarHref(destinoDe(x.cliente)), target: '_blank',
              rel: 'noopener', title: 'Ir en coche'}, '🚗') : null,
        h('button.btn.mini.lima', {onclick: () => nuevoSeguimiento(x.cliente, refrescar)}, 'Apuntar')));

    const bloque = (titulo, lista, vacio) => tarjeta(titulo + ' (' + lista.length + ')',
      lista.length ? h('ul.lista-avisos', lista.map(linea)) : h('.vacio', vacio));

    /* El calendario del mes: un punto por cada cosa que hay ese día. */
    const delDia = h('div');
    const calendario = calendarioMes({
      titulo: 'Visitas',
      eventos: todo.map(x => ({fecha: x.fecha, tipo: x.sinConfirmar ? 'sin_confirmar' : x.tipo,
        texto: (x.sinConfirmar ? '[NO CONFIRMADA] ' : '') + etiquetaCliente(x.cliente) +
               (txt(x.cliente.municipio) ? ', ' + txt(x.cliente.municipio) : '') + ' · ' + x.texto})),
      alPulsarDia: fecha => {
        const dia = todo.filter(x => x.fecha === fecha);
        poner(delDia, fecha
          ? tarjeta(fechaLarga(fecha),
              dia.length ? h('ul.lista-avisos', dia.map(linea))
                         : h('.vacio', 'Ese día no tienes nada apuntado.'))
          : h('div'));
      }
    });

    poner(contenedor,
      kpis(
        verVencidos ? kpi('Vencidas', miles(vencidas.length), 'sin hacer y pasadas de fecha',
          {estado: vencidas.length ? 'mal' : 'bien', destacado: vencidas.length > 0}) : null,
        kpi('Hoy', miles(deHoy.length), fechaLarga(hoy)),
        kpi('Esta semana', miles(semana.length), 'próximos 7 días'),
        kpi('Más adelante', miles(despues.length), 'con fecha puesta')
      ),
      h('.doble',
        h('div',
          tarjeta('Calendario de visitas',
            h('div', calendario,
              h('.leyenda-visitas',
                h('span', h('i', {estilo: {background: COLOR_EVENTO.cita}}), 'Sentadas confirmadas'),
                h('span', h('i', {estilo: {background: COLOR_EVENTO.sin_confirmar}}), 'Sentadas sin confirmar'),
                h('span', h('i', {estilo: {background: COLOR_EVENTO.seguimiento}}), 'Seguimientos'),
                h('span', h('i', {estilo: {background: COLOR_EVENTO.obra}}), 'Instalaciones'))),
            {subtitulo: 'Pulsa un día para ver lo que hay'}),
          delDia),
        h('div',
          verVencidos ? bloque('Vencido', vencidas, 'Nada pendiente de días anteriores.') : null,
          bloque('Hoy', deHoy, 'Hoy no tienes nada con fecha.'))),
      bloque('Esta semana', semana, 'La semana está despejada.'),
      bloque('Más adelante', despues, 'Nada más en la agenda.'));
  }

  pinta();
  /* 02/11/2026: ya se pueden dar las citas en el CRM (Trello sigue mandando un mes más). */
  const barra = h('.acciones', {estilo: {margin: '0 0 12px'}},
    h('button.btn.primario', {onclick: () => nuevaCita({refrescar})}, '+ Nueva cita'),
    h('span.nota', 'Cada visita ocupa 1 h 45 min y el CRM cuenta el coche hasta la siguiente.'));
  return poner(caja, barra, f ? f.nodo : null, contenedor, tarjetaHuecos());
}
