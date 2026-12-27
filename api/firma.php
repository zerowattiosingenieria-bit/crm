<?php
/**
 * firma.php — «Firmado según proyecto» desde la ficha del cliente (30/11/2026, Nando).
 *
 * «Quiero que en el CRM, en la ficha de cliente, el comercial pueda ponerla
 * como firma según proyecto.»
 *
 * Un botón en la ficha (comercial del cliente o dirección) que, en un paso:
 *  - pasa la operación del proyecto (la última viva con importe) a «firmada»,
 *    con la fecha de firma y la forma de pago;
 *  - el cliente pasa a «ganado» y su captación a «venta» (sincronizarEstadoCliente_);
 *  - el proyecto queda como enviado (si se ha firmado, el cliente lo tiene);
 *  - crea el calendario de cobro 50 % a la firma / 50 % a fin de obra si no había;
 *  - apunta el seguimiento y deja una tarea a dirección para preparar la obra.
 * Con p.deshacer vuelve a «propuesta» (solo si no se ha cobrado nada).
 */

const FIRMA_ESTADOS_ORIGEN = ['propuesta', 'financiacion'];

/** La operación «del proyecto»: la indicada, o la última viva con importe. */
function operacionDelProyecto_(string $clienteId, string $opId = ''): ?array {
  $ops = array_values(array_filter(leer_('OPERACIONES'), fn($o) => mismo_($o['cliente_id'], $clienteId) && normal_($o['estado'] ?? '') !== 'cancelada'));
  if ($opId !== '') { foreach ($ops as $o) if (mismo_($o['id'], $opId)) return $o; return null; }
  $ops = array_values(array_filter($ops, fn($o) => num_($o['total'] ?? '') > 0));
  usort($ops, fn($a, $b) => strcmp(txt_($b['modificado'] ?? $b['creado']), txt_($a['modificado'] ?? $a['creado'])));
  return $ops[0] ?? null;
}

/** Cierra las tareas abiertas de un cliente que cumplan $filtro. */
function firmaCerrarTareas_(array $u, $clienteId, callable $filtro, string $motivo): void {
  foreach (leer_('TAREAS') as $t) {
    if (!mismo_($t['cliente_id'] ?? '', $clienteId)) continue;
    if (in_array(normal_($t['estado'] ?? ''), ['hecha', 'cancelada', 'resuelta', 'cerrada'], true)) continue;
    if (!$filtro($t)) continue;
    actualizar_('TAREAS', $t['id'], ['estado' => 'hecha', 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    registrar_($u, 'cerrar_tarea_auto', 'TAREAS', $t['id'], $motivo);
  }
}

function accFirmarSegunProyecto_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $cli = $v['cliente'];
  $per = permisos_($u);
  if (empty($per['editarTodo']) && !(esComercial_($u) && esComercialDe_($u, $cli))) {
    return ['ok' => false, 'error' => 'Solo el comercial del cliente o la dirección pueden marcar la firma.'];
  }
  $op = operacionDelProyecto_(txt_($cli['id']), txt_($p['operacion_id'] ?? ''));

  /* ---- deshacer ---- */
  if (!empty($p['deshacer'])) {
    if (!$op || normal_($op['estado']) !== 'firmada') return ['ok' => false, 'error' => 'No hay ninguna firma que deshacer.'];
    $cobros = filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $op['id']));
    if (count(array_filter($cobros, fn($c) => txt_($c['fecha_cobro'] ?? '') !== ''))) {
      return ['ok' => false, 'error' => 'Ya hay dinero cobrado de esta operación: pide a dirección que lo revise.'];
    }
    /* 27/12/2026: «fecha_estado» (cuándo entra en la fase) la pone marcarFechaEstado_ en todos los cambios de estado. */
    $r = actualizar_('OPERACIONES', $op['id'], marcarFechaEstado_($op, ['estado' => 'propuesta', 'fecha_firma' => '', 'modificado' => ahora_(), 'modificado_por' => $u['id']]));
    /* Fuera los cobros que creó la firma (sin cobrar). */
    foreach ($cobros as $c) if (txt_($c['notas'] ?? '') === 'Creado al marcar la firma según proyecto.' && txt_($c['fecha_cobro'] ?? '') === '') borrar_('COBROS', $c['id']);
    sincronizarEstadoCliente_($u, $r);
    firmaCerrarTareas_($u, $cli['id'], fn($t) => normal_($t['origen'] ?? '') === 'firma' && mismo_($t['origen_id'] ?? '', $op['id']), 'Firma deshecha');
    insertar_('SEGUIMIENTO', ['cliente_id' => $cli['id'], 'operacion_id' => $op['id'], 'usuario_id' => $u['id'], 'fecha' => hoyISO_(), 'canal' => 'otro',
      'nota' => 'Firma deshecha: vuelve a propuesta.', 'proximo_paso' => '', 'proxima_fecha' => '', 'estado_resultante' => 'propuesta',
      'origen' => 'firma', 'creado' => ahora_()]);
    registrar_($u, 'firma_deshecha', 'OPERACIONES', $op['id'], etiquetaCliente_($cli));
    return ['ok' => true, 'operacion' => $r];
  }

  if (!$op) return ['ok' => false, 'error' => 'No hay ninguna operación con importe para firmar. Pon primero la instalación con su importe (IVA incluido).'];
  if (!in_array(normal_($op['estado']), FIRMA_ESTADOS_ORIGEN, true)) {
    return ['ok' => false, 'error' => 'Esa operación ya está en «' . txt_($op['estado']) . '».'];
  }
  $fecha = txt_($p['fecha_firma'] ?? '');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $fecha = hoyISO_();
  $forma = normal_($p['forma_pago'] ?? '') ?: (normal_($op['forma_pago'] ?? '') ?: 'financiado');
  if (!in_array($forma, ['financiado', 'contado'], true)) $forma = 'financiado';

  $cambios = ['estado' => 'firmada', 'fecha_firma' => $fecha, 'fecha_contrato' => txt_($op['fecha_contrato'] ?? '') ?: $fecha,
    'forma_pago' => $forma, 'modificado' => ahora_(), 'modificado_por' => $u['id']];
  if (txt_($p['nota'] ?? '') !== '') $cambios['observaciones'] = trim(txt_($op['observaciones'] ?? '') . ' · Firma: ' . mb_substr(txt_($p['nota']), 0, 200));
  $r = actualizar_('OPERACIONES', $op['id'], marcarFechaEstado_($op, $cambios));
  sincronizarEstadoCliente_($u, $r);

  /* Cobros 50 % / 50 % si todavía no hay calendario. */
  $total = num_($r['total'] ?? '');
  if ($total > 0 && !count(filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $r['id'])))) {
    foreach ([['50 % a la firma', 7], ['50 % fin de obra', 45]] as [$concepto, $dias]) {
      insertar_('COBROS', ['operacion_id' => $r['id'], 'concepto' => $concepto, 'importe' => redondear_($total / 2, 2),
        'fecha_prevista' => sumarDias_($fecha, $dias), 'fecha_cobro' => '', 'estado' => 'previsto',
        'metodo' => $forma === 'financiado' ? 'financiera' : 'transferencia', 'factura_id' => '',
        'notas' => 'Creado al marcar la firma según proyecto.', 'creado' => ahora_(), 'creado_por' => $u['id']]);
    }
  }

  /* El proyecto queda como enviado: si se ha firmado, el cliente lo tiene. */
  if (function_exists('proyectoDe_')) {
    try {
      $proy = proyectoDe_($cli, $u);
      if (in_array(normal_($proy['estado'] ?? ''), ['entregado', 'pedido', 'en_curso', 'faltan_datos', 'borrador'], true) && normal_($proy['estado']) !== 'enviado') {
        actualizar_('PROYECTOS', $proy['id'], ['estado' => 'enviado', 'enviado' => txt_($proy['enviado'] ?? '') ?: ahora_(),
          'enviado_por' => txt_($proy['enviado_por'] ?? '') ?: $u['id'], 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
      }
    } catch (Throwable $e) { /* el proyecto es un extra */ }
  }

  /* Lo de «enviar el proyecto / llamar por la propuesta» ya no hace falta. */
  firmaCerrarTareas_($u, $cli['id'], fn($t) => (bool)preg_match('/proyecto listo|enviar (el )?proyecto|seguimiento de la propuesta|propuesta sin/i', txt_($t['titulo'] ?? '')), 'Firmado según proyecto');
  $etq = etiquetaCliente_($cli);
  insertar_('SEGUIMIENTO', ['cliente_id' => $cli['id'], 'operacion_id' => $r['id'], 'usuario_id' => $u['id'], 'fecha' => $fecha, 'canal' => 'otro',
    'nota' => 'FIRMADO según proyecto · ' . number_format($total, 2, ',', '.') . ' € IVA incl. · ' . $forma . '.',
    'proximo_paso' => 'Preparar la obra', 'proxima_fecha' => '', 'estado_resultante' => 'ganado', 'origen' => 'firma', 'creado' => ahora_()]);
  registrar_($u, 'firma_segun_proyecto', 'OPERACIONES', $r['id'], $etq . ' · ' . $total);
  if (function_exists('tareaSistema_')) {
    tareaSistema_($u, ['titulo' => 'Firmado según proyecto: preparar la obra · ' . (function_exists('etiquetaClienteTarea_') ? etiquetaClienteTarea_($cli) : $etq),
      'detalle' => 'Marcado por ' . txt_($u['nombre']) . ' el ' . $fecha . ' · ' . number_format($total, 2, ',', '.') . ' € IVA incl. · ' . $forma .
        '. Pedir material, fecha de instalación y documentación (DNI, factura de luz, CUPS).',
      'area' => 'direccion', 'cliente_id' => $cli['id'], 'prioridad' => 'alta', 'origen' => 'firma', 'origen_id' => $r['id']]);
  }
  return ['ok' => true, 'operacion' => $r, 'cobros' => cobrosDe_($u, $r['id'])];
}
