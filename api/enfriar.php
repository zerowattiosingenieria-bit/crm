<?php
/**
 * enfriar.php — Clientes que se enfrían solos (28/11/2026, Nando).
 *
 * «Todo lo que lleve más de 3 meses pendiente y no se haya contactado ni dado
 * novedad en tres meses pasarlo a estado de enfriado, y que los pueda
 * recuperar de una lista. Salvo que esté firmado, instalado, etc. Si está en
 * negociando no pasarlo a enfriado, pero en ese caso sí recordar.»
 *
 *  - Cada día (cron.php) se miran los clientes «pendientes» (nuevo, captado,
 *    cita, sentada, propuesta). Si su último contacto o novedad tiene más de
 *    90 días, pasan a «frio» guardando el estado que tenían (frio_estado_previo).
 *  - Nunca se enfrían: ganado, perdido, KO, ya en frío, negociando, ni nadie con
 *    una operación firmada o más allá, ni con una cita o próxima acción futura.
 *  - Negociando sin novedades en 90 días: tarea para su comercial (como mucho
 *    una al mes por cliente).
 *  - Lista «Clientes enfriados» con botón para recuperarlos al estado que tenían.
 */

const ENFRIAR_DIAS = 90;
const ENFRIAR_ESTADOS = ['nuevo', 'captado', 'cita', 'sentada', 'propuesta'];

/** Último contacto o novedad de cada cliente: seguimientos, citas, cambios de estado y operaciones. */
function ultimasNovedades_(): array {
  $u = [];
  $pon = function ($id, $f) use (&$u) {
    $id = txt_($id); $f = trozo_(txt_($f), 0, 10);
    if ($id === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) return;
    if (!isset($u[$id]) || $u[$id] < $f) $u[$id] = $f;
  };
  foreach (leer_('SEGUIMIENTO') as $s) $pon($s['cliente_id'], $s['fecha']);
  foreach (leer_('CAPTACIONES') as $k) {
    foreach (['fecha', 'fecha_resultado', 'reag_fecha', 'creado'] as $c) $pon($k['cliente_id'], $k[$c] ?? '');
  }
  foreach (leer_('OPERACIONES') as $o) {
    foreach (['creado', 'fecha_propuesta', 'fecha_contrato', 'fecha_firma'] as $c) $pon($o['cliente_id'], $o[$c] ?? '');
  }
  return $u;
}

/** ¿Tiene una operación firmada o más allá (o una venta en sus citas)? */
function clienteVendido_(array $c, array $opsPorCliente, array $ventas): bool {
  if (isset($ventas[txt_($c['id'])])) return true;
  foreach ($opsPorCliente[txt_($c['id'])] ?? [] as $o) {
    if (in_array(normal_($o['estado'] ?? ''), ['firmada', 'tramite', 'material', 'instalacion', 'instalada', 'legalizada', 'cerrada'], true)) return true;
    if (txt_($o['fecha_firma'] ?? '') !== '') return true;
  }
  return false;
}

/** ¿Tiene algo pendiente en el futuro (cita con fecha o próxima acción por delante)? */
function clienteConFuturo_(array $c, array $citasFuturas, string $hoy): bool {
  if (txt_($c['proxima_fecha'] ?? '') !== '' && trozo_(txt_($c['proxima_fecha']), 0, 10) >= $hoy) return true;
  return isset($citasFuturas[txt_($c['id'])]);
}

/**
 * Pasa a «frio» los pendientes sin novedades en 90 días y recuerda los
 * «negociando» parados. p.simular = no cambia nada, solo dice qué haría.
 */
function enfriarClientes_(array $u, bool $simular = false): array {
  $hoy = hoyISO_();
  $nov = ultimasNovedades_();
  $ops = [];
  foreach (leer_('OPERACIONES') as $o) $ops[txt_($o['cliente_id'])][] = $o;
  $ventas = []; $citasFuturas = [];
  foreach (leer_('CAPTACIONES') as $k) {
    if (normal_($k['resultado'] ?? '') === 'venta') $ventas[txt_($k['cliente_id'])] = 1;
    $f = trozo_(txt_($k['reag_fecha'] ?? '') ?: txt_($k['fecha'] ?? ''), 0, 10);
    $res = normal_($k['resultado'] ?? '');
    if ($f >= $hoy && ($res === '' || $res === 'pendiente') && !in_array(normal_($k['estado_cita'] ?? ''), ['cancelada', 'anulada'], true)) $citasFuturas[txt_($k['cliente_id'])] = 1;
  }
  $tareas = leer_('TAREAS');
  $enfriados = []; $recordados = [];
  foreach (leer_('CLIENTES') as $c) {
    $est = normal_($c['estado'] ?? '');
    if (!in_array($est, array_merge(ENFRIAR_ESTADOS, ['negociando']), true)) continue;
    if (clienteVendido_($c, $ops, $ventas) || clienteConFuturo_($c, $citasFuturas, $hoy)) continue;
    $ult = max(array_filter([$nov[txt_($c['id'])] ?? '', trozo_(txt_($c['fecha_estado'] ?? ''), 0, 10), trozo_(txt_($c['creado'] ?? ''), 0, 10)]) ?: ['']);
    if ($ult === '') continue;
    $dias = diasEntre_($ult, $hoy) ?? 0;
    if ($dias <= ENFRIAR_DIAS) continue;
    $fila = ['id' => $c['id'], 'cliente' => etiquetaClienteTarea_($c), 'estado' => $est, 'ultimo' => $ult, 'dias' => $dias];

    if ($est === 'negociando') {
      /* No se enfría: se recuerda al comercial, como mucho una vez al mes. */
      $reciente = false;
      foreach ($tareas as $t) {
        if (normal_($t['origen'] ?? '') === 'negociando_parado' && txt_($t['origen_id']) === txt_($c['id']) &&
            (diasEntre_(trozo_(txt_($t['creado']), 0, 10), $hoy) ?? 99) < 30) { $reciente = true; break; }
      }
      if ($reciente) continue;
      $recordados[] = $fila;
      if (!$simular) {
        $com = txt_($c['comercial_id'] ?? '');
        tareaSistema_($u, ['titulo' => 'Negociando sin novedades desde hace ' . $dias . ' días: llamar · ' . etiquetaClienteTarea_($c),
          'detalle' => 'Último contacto o novedad: ' . $ult . '. No se pasa a frío porque está negociando.',
          'area' => $com !== '' ? '' : 'direccion', 'usuario_id' => $com, 'cliente_id' => $c['id'], 'prioridad' => 'alta',
          'origen' => 'negociando_parado', 'origen_id' => $c['id']]);
      }
      continue;
    }

    $enfriados[] = $fila;
    if ($simular) continue;
    actualizar_('CLIENTES', $c['id'], ['estado' => 'frio', 'fecha_estado' => $hoy,
      'frio_fecha' => $hoy, 'frio_estado_previo' => $est, 'frio_motivo' => 'Sin contacto ni novedades desde el ' . $ult . ' (' . $dias . ' días)',
      'modificado' => ahora_(), 'modificado_por' => 'sistema']);
    registrar_($u, 'cliente_enfriado', 'CLIENTES', $c['id'], $est . ' → frio · ' . $dias . ' días sin novedades');
    if (function_exists('cerrarTareasPorEstado_')) cerrarTareasPorEstado_($u, $c, 'frio');
  }
  if (!$simular) setProp_('ENFRIAR_ULTIMA', ahora_());
  return ['ok' => true, 'simulado' => $simular, 'dias' => ENFRIAR_DIAS,
    'enfriados' => count($enfriados), 'recordados' => count($recordados),
    'detalle_enfriados' => $enfriados, 'detalle_recordados' => $recordados];
}

/** Para el cron (cada día, con usuario de sistema). */
function enfriarCron_(): array {
  return enfriarClientes_(['id' => 'U-000001', 'rol' => 'superadmin', 'nombre' => 'Tarea diaria'], false);
}

/** Dirección: lanzarlo a mano (p.simular = true para ver antes qué haría). */
function accEnfriarClientes_(array $u, array $p): array {
  if ((permisos_($u)['alcance'] ?? '') !== 'todo') return ['ok' => false, 'error' => 'Solo dirección.'];
  return enfriarClientes_($u, !empty($p['simular']));
}

/** Lista de clientes en frío que ve cada uno (dirección: todos; comerciales y captadores: los suyos). */
function accClientesEnfriados_(array $u, array $p): array {
  $usuarios = leer_('USUARIOS');
  $nov = ultimasNovedades_();
  $l = [];
  foreach (leer_('CLIENTES') as $c) {
    if (normal_($c['estado']) !== 'frio' || !veCliente_($u, $c)) continue;
    $l[] = ['id' => $c['id'], 'nombre' => txt_($c['nombre']), 'direccion' => txt_($c['direccion']), 'municipio' => txt_($c['municipio']),
      'telefono' => txt_($c['telefono']), 'email' => txt_($c['email'] ?? ''),
      'fecha' => txt_($c['frio_fecha'] ?? '') ?: trozo_(txt_($c['fecha_estado']), 0, 10),
      'automatico' => txt_($c['frio_fecha'] ?? '') !== '',
      'previo' => txt_($c['frio_estado_previo'] ?? ''), 'motivo' => txt_($c['frio_motivo'] ?? '') ?: 'Puesto en frío a mano',
      'ultimo' => $nov[txt_($c['id'])] ?? '',
      'comercial_id' => txt_($c['comercial_id']), 'comercial' => nombreUsuario_(txt_($c['comercial_id']), $usuarios),
      'captador_id' => txt_($c['captador_id']), 'captador' => nombreUsuario_(txt_($c['captador_id']), $usuarios), 'origen' => txt_($c['origen'])];
  }
  usort($l, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
  return ['ok' => true, 'clientes' => $l, 'dias' => ENFRIAR_DIAS, 'ultima' => prop_('ENFRIAR_ULTIMA') ?: ''];
}

/** Recuperar un cliente en frío: vuelve al estado que tenía (o al que se diga) con una llamada para hoy. */
function accRecuperarFrio_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $cli = $v['cliente'];
  if (normal_($cli['estado']) !== 'frio') return ['ok' => false, 'error' => 'Este cliente no está en frío.'];
  $vuelve = normal_($p['estado'] ?? '') ?: normal_($cli['frio_estado_previo'] ?? '');
  if (!in_array($vuelve, ['nuevo', 'captado', 'cita', 'sentada', 'propuesta', 'negociando'], true)) $vuelve = 'captado';
  if ($vuelve === 'cita') $vuelve = 'captado'; /* la cita antigua ya pasó: hay que dar una nueva */
  actualizar_('CLIENTES', $cli['id'], ['estado' => $vuelve, 'fecha_estado' => hoyISO_(),
    'frio_fecha' => '', 'frio_estado_previo' => '', 'frio_motivo' => '',
    'proxima_accion' => 'Llamar: recuperado de enfriados', 'proxima_fecha' => hoyISO_(),
    'modificado' => ahora_(), 'modificado_por' => $u['id']]);
  $nota = 'Recuperado de enfriados (vuelve a «' . $vuelve . '»)' . (txt_($p['nota'] ?? '') !== '' ? ': ' . mb_substr(txt_($p['nota']), 0, 300) : '') . '.';
  insertar_('SEGUIMIENTO', ['cliente_id' => $cli['id'], 'fecha' => hoyISO_(), 'canal' => 'otro', 'usuario_id' => $u['id'], 'origen' => 'frio', 'nota' => $nota]);
  registrar_($u, 'cliente_recuperado_frio', 'CLIENTES', $cli['id'], $nota);
  return ['ok' => true, 'estado' => $vuelve];
}
