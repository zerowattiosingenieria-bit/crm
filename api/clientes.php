<?php
/**
 * clientes.php — Clientes, operaciones, seguimiento y captaciones.
 * (Traducción de 04_Clientes.gs)
 *
 * El navegador pide una foto completa de lo que esa persona puede ver
 * (accDatos_) y a partir de ahí trabaja en local. Cada guardado vuelve
 * al servidor, que es quien comprueba de nuevo si puede tocar esa ficha.
 */

require_once __DIR__ . '/base.php';

/* ---------- foto de datos ---------- */

function accDatos_(array $u, array $p): array {
  $per = permisos_($u);
  $clientes = misClientes_($u);
  $visibles = [];
  foreach ($clientes as $c) $visibles[txt_($c['id'])] = true;

  $operaciones = array_values(array_filter(leer_('OPERACIONES'), function ($op) use ($u, $visibles) {
    return veOperacion_($u, $op) || !empty($visibles[txt_($op['cliente_id'])]);
  }));
  $opVisibles = [];
  foreach ($operaciones as $op) $opVisibles[txt_($op['id'])] = true;

  $seguimiento = array_values(array_filter(leer_('SEGUIMIENTO'), fn($s) => !empty($visibles[txt_($s['cliente_id'])])));
  $captaciones = array_values(array_filter(leer_('CAPTACIONES'), fn($c) => !empty($visibles[txt_($c['cliente_id'])])));
  /* 27/12/2026: las visitas de hoy llevan «hora_salida», «minutos_viaje» y «hora_salida_aprox» (sencillo.php). Solo añade campos. */
  if (function_exists('ponerSalidas_')) $captaciones = ponerSalidas_($u, $captaciones);

  $salida = [
    'ok' => true,
    'usuario' => publico_($u),
    'permisos' => $per,
    'catalogo' => CATALOGO,
    'config' => configVisible_($u),
    'usuarios' => array_map(fn($x) => publico_($x), leer_('USUARIOS')),
    'clientes' => array_map(fn($c) => clienteParaVer_($u, $c), $clientes),
    'operaciones' => $operaciones,
    'seguimiento' => $seguimiento,
    'captaciones' => $captaciones,
    'etiquetas' => function_exists('etiquetasTablero_') ? etiquetasTablero_() : [],
    'servidor' => ahora_(),
    'version' => VERSION
  ];

  /* La parte financiera solo viaja si el rol la tiene abierta. */
  if (!empty($per['finanzas'])) {
    $salida['cobros'] = leer_('COBROS');
    $salida['facturas'] = leer_('FACTURAS');
    $salida['gastos'] = leer_('GASTOS');
  } else {
    /* Lo financiero y contable (cobros, facturas, gastos, banco) solo lo ve
       dirección; comerciales y captadores no reciben nada (30/10/2026). */
    $salida['cobros'] = [];
    $salida['facturas'] = [];
    $salida['gastos'] = [];
  }
  return $salida;
}

/* El coste y el margen de una instalación no viven en la operación, sino en
   la tabla GASTOS, que solo viaja a quien tiene las finanzas abiertas. Por eso
   la operación se envía entera: lo que enseña son importes de venta, que el
   comercial necesita. */

/* ---------- clientes ---------- */

function accGuardarCliente_(array $u, array $p): array {
  $d = is_array($p['cliente'] ?? null) ? $p['cliente'] : [];
  $per = permisos_($u);
  $campos = array_values(array_filter(ESQUEMA['CLIENTES'], function ($c) {
    return !in_array($c, ['id', 'creado', 'creado_por', 'modificado', 'modificado_por'], true);
  }));

  if (txt_($d['id'] ?? '') !== '') {
    $actual = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $d['id']));
    if (!$actual) return ['ok' => false, 'error' => 'Ese cliente ya no existe.'];
    if (!veCliente_($u, $actual)) return ['ok' => false, 'error' => 'Ese cliente no es tuyo.'];
    $cambios = ['modificado' => ahora_(), 'modificado_por' => $u['id']];
    foreach ($campos as $c) if (array_key_exists($c, $d)) $cambios[$c] = $d[$c];
    /* Nadie que no sea jefe puede regalarse o quitarse un cliente. */
    if (empty($per['editarTodo'])) { unset($cambios['comercial_id'], $cambios['captador_id'], $cambios['comerciales_extra']); }
    /* Lo que llega todavía tapado con asteriscos no pisa el DNI ni el email buenos. */
    foreach (['dni', 'email', 'cotitular'] as $k) {
      if (array_key_exists($k, $cambios) && esTapado_($cambios[$k])) unset($cambios[$k]);
    }
    if (txt_($cambios['estado'] ?? '') !== '' && !mismo_($cambios['estado'], $actual['estado'])) $cambios['fecha_estado'] = hoyISO_();
    $r = actualizar_('CLIENTES', $d['id'], $cambios);
    apuntarHistorial_($u, 'CLIENTES', $d['id'], $d['id'], $actual, $cambios);
    registrar_($u, 'editar_cliente', 'CLIENTES', $d['id'], txt_($cambios['estado'] ?? '') !== '' ? $cambios['estado'] : '');
    /* 28/11/2026 (mejoras 6 y 11): al cambiar de estado se cierran las tareas
       que ya no tocan y, si pasa a propuesta/negociando/ganado sin operación
       con importe, se pide registrarla. */
    $faltaOp = false;
    if (txt_($cambios['estado'] ?? '') !== '' && !mismo_($cambios['estado'], $actual['estado']) && function_exists('cerrarTareasPorEstado_')) {
      cerrarTareasPorEstado_($u, $r, $cambios['estado']);
      /* Sale del frío a mano: se borra la marca del enfriado automático (enfriar.php). */
      if (normal_($actual['estado'] ?? '') === 'frio' && normal_($cambios['estado']) !== 'frio' && txt_($actual['frio_fecha'] ?? '') !== '') {
        actualizar_('CLIENTES', $d['id'], ['frio_fecha' => '', 'frio_estado_previo' => '', 'frio_motivo' => '']);
      }
      if (in_array(normal_($cambios['estado']), ['propuesta', 'negociando', 'ganado'], true) && !clienteConOperacionValorada_($d['id'])) {
        $faltaOp = true;
        avisarFaltaOperacion_($u, $r, normal_($cambios['estado']));
      }
    }
    /* Si al corregir el teléfono o la calle resulta que es otro cliente que ya
       estaba, se avisa (no se bloquea: dirección decide si se fusionan). */
    $avisoDup = null;
    if (array_key_exists('telefono', $cambios) || array_key_exists('direccion', $cambios)) {
      $dup = buscarDuplicado_($r, $r['id']);
      if ($dup) $avisoDup = etiquetaDuplicado_($u, $dup);
    }
    return ['ok' => true, 'cliente' => clienteParaVer_($u, $r), 'duplicado' => $avisoDup, 'falta_operacion' => $faltaOp];
  }

  $nuevo = ['creado' => hoyISO_(), 'creado_por' => $u['id'], 'modificado' => ahora_(), 'modificado_por' => $u['id']];
  foreach ($campos as $c) if (array_key_exists($c, $d)) $nuevo[$c] = $d[$c];
  if (txt_($nuevo['nombre'] ?? '') === '') return ['ok' => false, 'error' => 'El cliente necesita un nombre.'];
  /* Un cliente, una ficha: si ya está por teléfono o dirección, no se crea
     otro. Solo dirección puede forzarlo (dos viviendas del mismo dueño). */
  $dup = buscarDuplicado_($nuevo);
  /* Si solo se parece (calle sin número, teléfono escrito en el nombre…), se crea y se avisa. */
  $avisoPosible = ($dup && !empty($dup['posible'])) ? etiquetaDuplicado_($u, $dup) : null;
  if ($avisoPosible) $dup = null;
  if ($dup && !(!empty($d['forzar']) && !empty($per['editarTodo']))) {
    $info = etiquetaDuplicado_($u, $dup);
    return ['ok' => false, 'duplicado' => $info,
            'error' => 'Ya existe un cliente con ese ' . $dup['por'] . ': ' . $info['etiqueta'] . ' (' . $info['id'] . ')' .
                   ($info['visible'] ? '. Ábrelo y apunta ahí lo nuevo.' : ', que lleva ' . (txt_($info['comercial']) !== '' ? $info['comercial'] : 'otra persona') .
                   '. Pide a dirección que te lo pase.')];
  }
  /* 30/11/2026: el comercial se elige de una lista al dar de alta. Si no se elige
     (o no es un comercial activo), quien vende se lo queda; si no vende, queda sin asignar. */
  $comElegido = txt_($nuevo['comercial_id'] ?? '');
  $uCom = $comElegido !== '' ? buscar1_('USUARIOS', fn($x) => mismo_($x['id'], $comElegido)) : null;
  if (!$uCom || !esComercial_($uCom) || normal_($uCom['activo'] ?? 'si') === 'no') {
    $nuevo['comercial_id'] = esComercial_($u) ? $u['id'] : '';
  }
  if ($u['rol'] === 'captador') { $nuevo['captador_id'] = $u['id']; $nuevo['origen'] = txt_($nuevo['origen'] ?? '') !== '' ? $nuevo['origen'] : 'captacion'; }
  $nuevo['estado'] = txt_($nuevo['estado'] ?? '') !== '' ? $nuevo['estado'] : ($u['rol'] === 'captador' ? 'captado' : 'nuevo');
  $nuevo['fecha_estado'] = hoyISO_();
  $r = insertar_('CLIENTES', $nuevo);
  apuntarHistorial_($u, 'CLIENTES', $r['id'], $r['id'], null, null, 'Ficha creada');
  registrar_($u, 'alta_cliente', 'CLIENTES', $r['id'], $r['nombre'] ?? '');
  /* Si se lo asigna otra persona, el comercial lo ve en su tablero. */
  $comAsig = txt_($r['comercial_id'] ?? '');
  if ($comAsig !== '' && !mismo_($comAsig, $u['id']) && function_exists('tareaSistema_')) {
    tareaSistema_($u, ['titulo' => 'Nuevo cliente asignado: ' . etiquetaClienteTarea_($r),
      'detalle' => 'Dado de alta por ' . txt_($u['nombre']) . ' el ' . hoyISO_() . '.',
      'area' => 'comercial', 'usuario_id' => $comAsig, 'cliente_id' => $r['id'], 'prioridad' => 'normal',
      'origen' => 'cliente_asignado', 'origen_id' => $r['id']]);
  }
  return ['ok' => true, 'cliente' => clienteParaVer_($u, $r), 'duplicado' => $avisoPosible];
}

function accBorrarCliente_(array $u, array $p): array {
  exigir_($u, 'editarTodo');
  if (!in_array(txt_($u['id'] ?? ''), BORRAR_CLIENTE_IDS, true)) {
    return ['ok' => false, 'error' => 'Solo Superadmin o Nando pueden borrar un cliente.'];
  }
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $p['id'] ?? ''));
  if (!$cli) return ['ok' => false, 'error' => 'No existe.'];
  /* Borrar una ficha con cosas colgando dejaba apuntes y proyectos sueltos. */
  $enl = enlazadosDe_($p['id'] ?? '');
  $n = 0;
  foreach ($enl as $k => $v) $n += $v;
  /* 30/11/2026: p.borrarTodo (dirección, con confirmación) borra la ficha con todo lo
     que cuelga de ella: para fichas de prueba o basura, nunca para duplicados. */
  if ($n && !empty($p['borrarTodo'])) {
    foreach (['FACTURAS', 'FACTURAS_DOC', 'GASTOS'] as $t) {
      if (!empty($enl[$t])) return ['ok' => false, 'error' => 'Tiene ' . strtolower($t) . ' enlazados: no se borra entera. Revísalo en contabilidad.'];
    }
    $borrados = [];
    $ops = filtrar_('OPERACIONES', fn($o) => mismo_($o['cliente_id'] ?? '', $cli['id']));
    foreach ($ops as $o) foreach (filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'] ?? '', $o['id'])) as $c) { borrar_('COBROS', $c['id']); $borrados['COBROS'] = ($borrados['COBROS'] ?? 0) + 1; }
    foreach (tablasDeCliente_() as $t) {
      foreach (filtrar_($t, fn($x) => mismo_($x['cliente_id'] ?? '', $cli['id'])) as $x) {
        if ($t === 'ARCHIVOS' && txt_($x['archivo_id'] ?? '') !== '') driveBorrar_(txt_($x['archivo_id']));
        borrar_($t, $x['id']);
        $borrados[$t] = ($borrados[$t] ?? 0) + 1;
      }
    }
    borrar_('CLIENTES', $cli['id']);
    registrar_($u, 'borrar_cliente_todo', 'CLIENTES', $cli['id'], $cli['nombre'] . ' · ' . json_encode($borrados));
    return ['ok' => true, 'borrados' => $borrados];
  }
  if ($n) {
    $partes = [];
    foreach ($enl as $k => $v) $partes[] = $v . ' ' . mb_strtolower((string)$k);
    return ['ok' => false, 'enlazados' => $enl,
      'error' => 'Tiene ' . $n . ' cosas enlazadas (' . implode(', ', $partes) .
             '). Si es un duplicado, fusiónalo con la ficha buena en vez de borrarlo.'];
  }
  borrar_('CLIENTES', $p['id']);
  registrar_($u, 'borrar_cliente', 'CLIENTES', $p['id'], $cli['nombre']);
  return ['ok' => true];
}

/* ---------- operaciones ---------- */

function accGuardarOperacion_(array $u, array $p): array {
  $d = is_array($p['operacion'] ?? null) ? $p['operacion'] : [];
  $per = permisos_($u);
  /* 27/12/2026: «fecha_estado» y «fecha_estado_aprox» no se aceptan del navegador: las pone el servidor (marcarFechaEstado_). */
  $campos = array_values(array_filter(ESQUEMA['OPERACIONES'], function ($c) {
    return !in_array($c, ['id', 'creado', 'creado_por', 'modificado', 'modificado_por', 'fecha_estado', 'fecha_estado_aprox'], true);
  }));

  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $d['cliente_id'] ?? ''));
  if (!$cli) return ['ok' => false, 'error' => 'La operación necesita un cliente.'];
  if (!veCliente_($u, $cli)) return ['ok' => false, 'error' => 'Ese cliente no es tuyo.'];

  $calc = totalesOperacion_($d);
  /* 28/11/2026 (mejora 6): una operación viva tiene que llevar su importe.
     Solo los procesos automáticos (estado puesto desde la visita) pueden
     crearla sin precio, y entonces se deja una tarea para ponerlo. */
  $estOp = normal_($d['estado'] ?? '') ?: (txt_($d['id'] ?? '') === '' ? 'propuesta' : '');
  if ($estOp === '' && txt_($d['id'] ?? '') !== '') {
    $prev = buscar1_('OPERACIONES', fn($o) => mismo_($o['id'], $d['id']));
    $estOp = normal_($prev['estado'] ?? '');
  }
  if (empty($p['permitirSinImporte']) && in_array($estOp, OP_CON_IMPORTE, true) && $calc['total'] <= 0) {
    return ['ok' => false, 'error' => 'Pon el importe de la operación (IVA incluido: fotovoltaica, aerotermia, batería…). Sin importe no cuenta en la previsión ni en el Centro de Mando.'];
  }

  if (txt_($d['id'] ?? '') !== '') {
    $actual = buscar1_('OPERACIONES', fn($o) => mismo_($o['id'], $d['id']));
    if (!$actual) return ['ok' => false, 'error' => 'Esa operación ya no existe.'];
    if (!veOperacion_($u, $actual) && !veCliente_($u, $cli)) return ['ok' => false, 'error' => 'Esa operación no es tuya.'];
    $cambios = ['modificado' => ahora_(), 'modificado_por' => $u['id']];
    foreach ($campos as $c) if (array_key_exists($c, $d)) $cambios[$c] = $d[$c];
    if (empty($per['editarTodo'])) { unset($cambios['comercial_id'], $cambios['captador_id'], $cambios['comerciales_extra']); }
    $cambios['base'] = $calc['base']; $cambios['total'] = $calc['total'];
    $cambios = marcarFechaEstado_($actual, $cambios);
    $r = actualizar_('OPERACIONES', $d['id'], $cambios);
    sincronizarEstadoCliente_($u, $r);
    /* Si cambia el importe y todavía no se ha cobrado nada, el calendario
       de cobros se rehace para que no quede descuadrado. */
    if (abs(num_($actual['total']) - $calc['total']) > 0.01) recalcularCobros_($u, $r);
    registrar_($u, 'editar_operacion', 'OPERACIONES', $d['id'], txt_($cambios['estado'] ?? '') !== '' ? $cambios['estado'] : '');
    if ($r && function_exists('cerrarAvisosImporte_')) cerrarAvisosImporte_($u, $r);
    return ['ok' => true, 'operacion' => $r, 'cobros' => cobrosDe_($u, $d['id'])];
  }

  $nueva = ['creado' => hoyISO_(), 'creado_por' => $u['id'], 'modificado' => ahora_(), 'modificado_por' => $u['id']];
  foreach ($campos as $c) if (array_key_exists($c, $d)) $nueva[$c] = $d[$c];
  $nueva['comercial_id'] = (!empty($per['editarTodo']) && txt_($d['comercial_id'] ?? '') !== '')
    ? $d['comercial_id']
    : (txt_($cli['comercial_id']) !== '' ? $cli['comercial_id'] : $u['id']);
  $nueva['captador_id'] = txt_($cli['captador_id']) !== '' ? $cli['captador_id'] : '';
  $nueva['base'] = $calc['base']; $nueva['total'] = $calc['total'];
  $nueva['estado'] = txt_($nueva['estado'] ?? '') !== '' ? $nueva['estado'] : 'propuesta';
  $nueva['referencia'] = txt_($nueva['referencia'] ?? '') !== '' ? $nueva['referencia']
    : ('ZW-' . substr(hoyISO_(), 0, 4) . '-' . strtoupper(substr(uuidHex_(), 0, 4)));
  $nueva = marcarFechaEstado_(null, $nueva);
  $r = insertar_('OPERACIONES', $nueva);
  /* Al firmar en contado, el calendario de cobro 50/25/25 se crea solo. */
  if (normal_($r['forma_pago'] ?? '') === 'contado' && num_($r['total']) > 0) crearCobrosEstandar_($u, $r);
  sincronizarEstadoCliente_($u, $r);
  registrar_($u, 'alta_operacion', 'OPERACIONES', $r['id'], $cli['nombre']);
  if (function_exists('cerrarAvisosImporte_')) cerrarAvisosImporte_($u, $r);
  return ['ok' => true, 'operacion' => $r, 'cobros' => cobrosDe_($u, $r['id'])];
}

/* ---------- 27/12/2026 · fecha de entrada en la fase y mover de fase sin importes (Nando, CRM nuevo) ---------- */

/**
 * Si el estado cambia (o la operación es nueva), apunta en los cambios cuándo entra en la fase.
 * La usan todos los caminos que cambian el estado de una operación: guardarOperacion,
 * cambiarEstadoOperacion, la firma según proyecto y el estado puesto desde la visita.
 */
function marcarFechaEstado_(?array $antes, array $cambios): array {
  $nuevo = normal_($cambios['estado'] ?? '');
  if ($nuevo === '') return $cambios;
  if ($antes && normal_($antes['estado'] ?? '') === $nuevo) return $cambios;
  $cambios['fecha_estado'] = ahora_();
  $cambios['fecha_estado_aprox'] = '';
  return $cambios;
}

/* Lo que se puede enseñar de una operación a quien no es dirección de verdad: nada de importes,
   base, total, IVA, cuota, reserva, plazo, ayudas, CAE estimado ni precio ajustado. Lista cerrada
   a propósito: una columna nueva no sale hasta que alguien la apunte aquí. */
const OP_SIN_DINERO = ['id', 'cliente_id', 'comercial_id', 'captador_id', 'creado', 'creado_por', 'referencia', 'tipo', 'estado',
  'fecha_estado', 'fecha_estado_aprox', 'fecha_propuesta', 'fecha_contrato', 'fecha_firma',
  'fecha_prevista_instalacion', 'fecha_instalacion', 'fecha_legalizacion',
  'paneles_num', 'panel_modelo', 'panel_wp', 'inversor_modelo', 'inversor_kw', 'bateria_kwh', 'bateria_modelo', 'cargador_modelo',
  'aero_kw', 'aero_modelo', 'deposito_acs', 'deposito_inercia', 'suelo_radiante', 'tejado', 'modificado', 'modificado_por'];

function operacionSinDinero_(array $op): array {
  $o = [];
  foreach (OP_SIN_DINERO as $c) if (array_key_exists($c, $op)) $o[$c] = $op[$c];
  return $o;
}

/* Fases en las que la operación ya está vendida (las mismas de esGanada_, resumen.php). */
const OP_ESTADOS_VENDIDA = ['firmada', 'tramite', 'material', 'instalacion', 'instalada', 'legalizada', 'cerrada'];

/**
 * Mover una obra de fase sin mandar la operación entera (27/12/2026, Nando: administración no ve importes
 * y guardarOperacion exige todos y recalcula base y total).
 *
 *   p: {id, estado, fecha_instalacion?, fecha_legalizacion?, fecha_prevista_instalacion?, motivo_perdida? (obligatorio al cancelar una vendida)}
 *
 * - Sacar una operación de las fases de vendida (27/12/2026, revisión): con dinero cobrado solo lo hace la dirección de
 *   verdad; a propuesta o financiación no se vuelve desde aquí (es «Firmado según proyecto → deshacer», que limpia la fecha
 *   de firma, los cobros sin cobrar y las tareas); y cancelarla exige el motivo de pérdida, que se guarda.
 * - SOLO cambia el estado y esas tres fechas (y el motivo de pérdida al cancelar). Base, total, importes y COBROS no se leen para escribir ni se tocan.
 * - Una fecha que no viene (o viene vacía) no se toca: aquí no se borran fechas.
 * - Hace lo mismo que guardarOperacion al cambiar de estado: el cliente cambia con la operación
 *   (ganado / negociando / propuesta / perdido), se cierran las tareas que ya no tocan, la captación
 *   recoge el resultado (con el aviso al captador) y queda en el registro como «editar_operacion».
 * - Lo que NO hace, a propósito: no crea ni rehace el calendario de cobros (guardarOperacion solo lo rehace
 *   cuando cambia el importe, y aquí no cambia) y no «firma»: pasar a una fase de vendida una operación que
 *   nunca se ha firmado se hace con «Firmado según proyecto» o con guardarOperacion, que son los que ponen la
 *   fecha de firma y el calendario de cobros (de la fecha de firma salen ventas del mes y comisiones).
 * - Quién: alcance «todo» y editarTodo (administración y dirección).
 * - La respuesta lleva la operación sin nada de dinero salvo para la dirección de verdad (esDireccionReal_).
 */
function accCambiarEstadoOperacion_(array $u, array $p): array {
  $per = permisos_($u);
  if (($per['alcance'] ?? '') !== 'todo' || empty($per['editarTodo'])) {
    return ['ok' => false, 'error' => 'Mover una obra de fase lo hace administración o dirección.'];
  }
  $id = txt_($p['id'] ?? '');
  if ($id === '') return ['ok' => false, 'error' => 'Falta la operación.'];
  $actual = buscar1_('OPERACIONES', fn($o) => mismo_($o['id'], $id));
  if (!$actual) return ['ok' => false, 'error' => 'Esa operación ya no existe.'];

  $estado = normal_($p['estado'] ?? '');
  $validos = array_map(fn($x) => $x[0], CATALOGO['estadosOperacion']);
  if ($estado === '') return ['ok' => false, 'error' => 'Falta el estado.'];
  if (!in_array($estado, $validos, true)) return ['ok' => false, 'error' => 'Ese estado no existe: ' . trozo_(txt_($p['estado']), 0, 40) . '.'];
  $antes = normal_($actual['estado'] ?? '');
  $cambiaEstado = $estado !== $antes;

  /* Fechas: formato ISO, de verdad, y con sentido. */
  $hoy = hoyISO_();
  $nombres = ['fecha_instalacion' => 'instalación', 'fecha_legalizacion' => 'legalización', 'fecha_prevista_instalacion' => 'instalación prevista'];
  $fechas = [];
  foreach ($nombres as $campo => $nombre) {
    $v = $p[$campo] ?? '';
    if (is_array($v)) return ['ok' => false, 'error' => 'La fecha de ' . $nombre . ' no vale.'];
    $v = trim(txt_($v));
    if ($v === '') continue;
    $m = [];
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
      return ['ok' => false, 'error' => 'La fecha de ' . $nombre . ' tiene que ir como AAAA-MM-DD y existir.'];
    }
    if ($campo !== 'fecha_prevista_instalacion' && strcmp($v, $hoy) > 0) {
      return ['ok' => false, 'error' => 'La fecha de ' . $nombre . ' no puede ser futura.'];
    }
    $fechas[$campo] = $v;
  }
  $dia = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}/', txt_($v)) ? substr(txt_($v), 0, 10) : '';
  $inst = $fechas['fecha_instalacion'] ?? $dia($actual['fecha_instalacion'] ?? '');
  $leg = $fechas['fecha_legalizacion'] ?? $dia($actual['fecha_legalizacion'] ?? '');
  if ($fechas && $inst !== '' && $leg !== '' && strcmp($leg, $inst) < 0) {
    return ['ok' => false, 'error' => 'La legalización no puede ser anterior a la instalación (' . $inst . ').'];
  }
  /* Al entrar en «instalada» o «legalizada» tiene que quedar su fecha (la que venga o la que ya hubiera). */
  if ($cambiaEstado && $estado === 'instalada' && $inst === '') return ['ok' => false, 'error' => 'Para pasarla a instalada hace falta la fecha de instalación.'];
  if ($cambiaEstado && $estado === 'legalizada' && $leg === '') return ['ok' => false, 'error' => 'Para pasarla a legalizada hace falta la fecha de legalización.'];

  $motivo = '';
  if ($cambiaEstado) {
    $eraVendida = in_array($antes, OP_ESTADOS_VENDIDA, true);
    $seraVendida = in_array($estado, OP_ESTADOS_VENDIDA, true);
    $cobros = filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $actual['id']));
    /* Freno al «desfirmar»: salir de las fases de vendida. */
    if ($eraVendida && !$seraVendida) {
      $hayCobrado = (bool)count(array_filter($cobros, fn($c) => txt_($c['fecha_cobro'] ?? '') !== '' || normal_($c['estado'] ?? '') === 'cobrado'));
      if ($hayCobrado && !esDireccionReal_($u)) return ['ok' => false, 'error' => 'Tiene dinero cobrado: lo cambia dirección.'];
      if ($estado !== 'cancelada') {
        return ['ok' => false, 'error' => 'Para devolverla a ' . ($estado === 'propuesta' ? 'propuesta' : 'financiación') . ' usa «Firmado según proyecto → deshacer» en la ficha del cliente: quita la fecha de firma, los cobros sin cobrar y las tareas de la firma.'];
      }
      $motivo = trozo_(trim(txt_(is_array($p['motivo_perdida'] ?? '') ? '' : ($p['motivo_perdida'] ?? ''))), 0, 300);
      if ($motivo === '') return ['ok' => false, 'error' => 'Para cancelar una operación vendida hace falta el motivo de pérdida.'];
    } elseif ($estado === 'cancelada') {
      $motivo = trozo_(trim(txt_(is_array($p['motivo_perdida'] ?? '') ? '' : ($p['motivo_perdida'] ?? ''))), 0, 300);   // opcional si no estaba vendida
    }
    /* La misma regla de guardarOperacion (28/11/2026): una operación viva tiene que llevar su importe. Aquí no se puede poner. */
    if (in_array($estado, OP_CON_IMPORTE, true) && num_($actual['total'] ?? '') <= 0) {
      return ['ok' => false, 'error' => 'Esta operación todavía no tiene importe: tiene que ponérselo el comercial o dirección antes de moverla de fase.'];
    }
    /* La firma no se hace desde aquí (ver arriba). */
    /* ¿Firma vigente? Una fecha de firma suelta no basta (puede ser de una firma que luego se deshizo a mano):
       - en fase de vendida, sí;
       - en propuesta o financiación, nunca (por muy antigua fecha_firma que quede): se firma con «Firmado según proyecto»;
       - cancelada: solo si conserva la fecha de firma Y su calendario de cobros (deshacer la firma borra los no cobrados),
         que es la señal de que se canceló estando vendida. Si no, la reactiva dirección con guardarOperacion. */
    $firmadaYa = $eraVendida || ($antes === 'cancelada' && txt_($actual['fecha_firma'] ?? '') !== '' && count($cobros) > 0);
    if ($seraVendida && !$firmadaYa) {
      return ['ok' => false, 'error' => 'Esta operación no está firmada. La firma se marca con «Firmado según proyecto» en la ficha del cliente, que pone la fecha de firma y el calendario de cobros.'];
    }
  }

  $cambios = [];
  if ($cambiaEstado) $cambios['estado'] = $estado;
  if ($motivo !== '') $cambios['motivo_perdida'] = $motivo;
  foreach ($fechas as $campo => $v) if (txt_($actual[$campo] ?? '') !== $v) $cambios[$campo] = $v;
  $cambiado = array_keys($cambios);
  if (!$cambios) {
    return ['ok' => true, 'sin_cambios' => true, 'cambiado' => [],
            'operacion' => esDireccionReal_($u) ? $actual : operacionSinDinero_($actual)];
  }
  $cambios = marcarFechaEstado_($actual, $cambios);
  $cambios['modificado'] = ahora_(); $cambios['modificado_por'] = $u['id'];
  $r = actualizar_('OPERACIONES', $actual['id'], $cambios);
  if (!$r) return ['ok' => false, 'error' => 'Esa operación ya no existe.'];

  /* Lo que arrastra un cambio de estado, igual que en guardarOperacion. Si solo cambian fechas, el cliente no se toca. */
  if ($cambiaEstado) sincronizarEstadoCliente_($u, $r);
  $detalle = $cambiaEstado ? $estado : '';
  $soloFechas = array_values(array_diff($cambiado, ['estado', 'motivo_perdida']));
  if ($soloFechas) $detalle = trim($detalle . ' · ' . implode(', ', array_map(fn($c) => $c . ' ' . $cambios[$c], $soloFechas)), ' ·');
  registrar_($u, 'editar_operacion', 'OPERACIONES', $actual['id'], $detalle);
  if (function_exists('cerrarAvisosImporte_')) cerrarAvisosImporte_($u, $r);

  return ['ok' => true, 'cambiado' => $cambiado, 'estado_anterior' => $antes,
          'operacion' => esDireccionReal_($u) ? $r : operacionSinDinero_($r)];
}

/** Suma los importes de la operación y reparte base e IVA. */
function totalesOperacion_(array $d): array {
  $total = num_($d['importe_fv'] ?? '') + num_($d['importe_aero'] ?? '') + num_($d['importe_bateria'] ?? '')
         + num_($d['importe_cargador'] ?? '') + num_($d['importe_extras'] ?? '');
  $iva = num_($d['iva_pct'] ?? '') ?: 21;
  return ['total' => redondear_($total, 2), 'base' => redondear_($total / (1 + $iva / 100), 2)];
}

/** Cuando una operación se firma o se cae, el cliente cambia de estado. */
function sincronizarEstadoCliente_(array $u, ?array $op): void {
  if (!$op) return;
  $mapa = [
    'propuesta' => 'propuesta', 'firmada' => 'ganado', 'financiacion' => 'negociando', 'tramite' => 'ganado',
    'material' => 'ganado', 'instalacion' => 'ganado', 'instalada' => 'ganado', 'legalizada' => 'ganado',
    'cerrada' => 'ganado', 'cancelada' => 'perdido'
  ];
  $nuevo = $mapa[normal_($op['estado'] ?? '')] ?? null;
  if (!$nuevo) return;
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $op['cliente_id'] ?? ''));
  if ($cli && normal_($cli['estado']) !== $nuevo) {
    actualizar_('CLIENTES', $cli['id'], ['estado' => $nuevo, 'fecha_estado' => hoyISO_(),
      'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    if (function_exists('cerrarTareasPorEstado_')) cerrarTareasPorEstado_($u, $cli, $nuevo);
  }
  /* Si venía de una captación, se marca cómo acabó. */
  $cap = captacionActual_($op['cliente_id'] ?? '', $op['id'] ?? '');
  if ($cap) {
    $res = $nuevo === 'ganado' ? 'venta' : ($nuevo === 'perdido' ? 'no_sentada' : 'sentada');
    /* Un cliente que se sentó y luego dice que no sigue habiéndose sentado:
       perderlo no borra la sentada (12/11/2026). */
    if ($nuevo === 'perdido' && in_array(normal_($cap['resultado'] ?? ''), ['sentada', 'venta', 'potencial'], true)) $res = 'sentada';
    if (normal_($cap['resultado']) !== $res) {
      $nuevaCap = actualizar_('CAPTACIONES', $cap['id'], ['resultado' => $res, 'fecha_resultado' => hoyISO_(), 'operacion_id' => $op['id']]);
      avisarCaptador_($nuevaCap, $cli);
    }
  }
}

function crearCobrosEstandar_(array $u, array $op): void {
  $total = num_($op['total'] ?? '');
  $firma = txt_($op['fecha_firma'] ?? '') !== '' ? txt_($op['fecha_firma']) : hoyISO_();
  $tramos = [['firma', 0.5, 0], ['material', 0.25, 25], ['final', 0.25, 45]];
  foreach ($tramos as $t) {
    insertar_('COBROS', [
      'operacion_id' => $op['id'], 'concepto' => $t[0], 'importe' => redondear_($total * $t[1], 2),
      'fecha_prevista' => sumarDias_($firma, $t[2]), 'fecha_cobro' => '', 'estado' => 'previsto',
      'metodo' => 'transferencia', 'factura_id' => '', 'notas' => 'Generado automáticamente al crear la operación.',
      'creado' => ahora_(), 'creado_por' => $u['id']
    ]);
  }
}

/**
 * Rehace el calendario de cobros de una operación cuando cambia su importe.
 * Solo toca los cobros que aún no se han cobrado: si ya ha entrado dinero,
 * se deja como está y se avisa en el registro.
 */
function recalcularCobros_(array $u, array $op): void {
  $cobros = filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $op['id']));
  if (!count($cobros)) {
    if (normal_($op['forma_pago'] ?? '') === 'contado' && num_($op['total']) > 0) crearCobrosEstandar_($u, $op);
    return;
  }
  $cobrado = array_values(array_filter($cobros, fn($c) => txt_($c['fecha_cobro']) !== ''));
  /* 02/11/2026: los cobros metidos a mano (hitos de Finlight, acuerdos con
     el cliente) no se tocan nunca. Solo se rehacen los que creó el CRM. */
  $aMano = array_values(array_filter($cobros, fn($c) => !str_starts_with(txt_($c['notas']), 'Generado automáticamente')));
  if (count($aMano)) {
    registrar_($u, 'importe_cambiado_con_cobros', 'OPERACIONES', $op['id'],
      'Cobros puestos a mano: no se rehacen solos; revisar el calendario si hace falta.');
    return;
  }
  if (count($cobrado)) {
    registrar_($u, 'importe_cambiado_con_cobros', 'OPERACIONES', $op['id'],
      'Revisar a mano el calendario de cobros: ya había dinero cobrado.');
    return;
  }
  foreach ($cobros as $c) borrar_('COBROS', $c['id']);
  if (num_($op['total']) > 0) crearCobrosEstandar_($u, $op);
}

function cobrosDe_(array $u, $operacionId): array {
  /* Cobros = contabilidad: solo dirección (30/10/2026). */
  if (empty(permisos_($u)['finanzas'])) return [];
  return filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $operacionId));
}

function accBorrarOperacion_(array $u, array $p): array {
  exigir_($u, 'editarTodo');
  borrar_('OPERACIONES', $p['id'] ?? '');
  registrar_($u, 'borrar_operacion', 'OPERACIONES', $p['id'] ?? '', '');
  return ['ok' => true];
}

/* ---------- seguimiento ---------- */

function accGuardarSeguimiento_(array $u, array $p): array {
  $d = is_array($p['seguimiento'] ?? null) ? $p['seguimiento'] : [];
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $d['cliente_id'] ?? ''));
  if (!$cli) return ['ok' => false, 'error' => 'Falta el cliente.'];
  if (!veCliente_($u, $cli)) return ['ok' => false, 'error' => 'Ese cliente no es tuyo.'];

  if (txt_($d['id'] ?? '') !== '') {
    $cambios = [];
    foreach (['fecha', 'canal', 'nota', 'proximo_paso', 'proxima_fecha', 'estado_resultante', 'operacion_id'] as $c) {
      if (array_key_exists($c, $d)) $cambios[$c] = $d[$c];
    }
    $r = actualizar_('SEGUIMIENTO', $d['id'], $cambios);
    return ['ok' => true, 'seguimiento' => $r];
  }

  $nuevo = [
    'cliente_id' => $d['cliente_id'], 'operacion_id' => txt_($d['operacion_id'] ?? '') !== '' ? $d['operacion_id'] : '', 'usuario_id' => $u['id'],
    'fecha' => txt_($d['fecha'] ?? '') !== '' ? $d['fecha'] : hoyISO_(), 'canal' => txt_($d['canal'] ?? '') !== '' ? $d['canal'] : 'llamada', 'nota' => txt_($d['nota'] ?? ''),
    'proximo_paso' => txt_($d['proximo_paso'] ?? ''), 'proxima_fecha' => txt_($d['proxima_fecha'] ?? '') !== '' ? $d['proxima_fecha'] : '',
    'estado_resultante' => txt_($d['estado_resultante'] ?? '') !== '' ? $d['estado_resultante'] : '', 'origen' => txt_($d['origen'] ?? '') !== '' ? $d['origen'] : 'manual', 'creado' => ahora_()
  ];
  $r = insertar_('SEGUIMIENTO', $nuevo);

  $cambiosCliente = ['modificado' => ahora_(), 'modificado_por' => $u['id']];
  if ($nuevo['proximo_paso'] !== '') $cambiosCliente['proxima_accion'] = $nuevo['proximo_paso'];
  if (txt_($nuevo['proxima_fecha']) !== '') $cambiosCliente['proxima_fecha'] = $nuevo['proxima_fecha'];
  if (txt_($nuevo['estado_resultante']) !== '') {
    $cambiosCliente['estado'] = $nuevo['estado_resultante'];
    $cambiosCliente['fecha_estado'] = hoyISO_();
  }
  $clienteActualizado = actualizar_('CLIENTES', $cli['id'], $cambiosCliente);
  registrar_($u, 'seguimiento', 'CLIENTES', $cli['id'], $nuevo['canal']);
  return ['ok' => true, 'seguimiento' => $r, 'cliente' => $clienteActualizado];
}

/* ---------- captaciones ---------- */

/**
 * Reglas fijas de la agenda de cada comercial (Nando, 02/11/2026: como mucho
 * 3 visitas al día, los viernes no y nunca después de las 17:30, salvo que
 * él lo autorice). Son regla para los captadores: si la cita no las cumple,
 * no se le adjudica; se puede guardar sin adjudicar y le llega un correo
 * para que la acepte él (adjudicándosela).
 */
function accGuardarCaptacion_(array $u, array $p): array {
  $d = is_array($p['captacion'] ?? null) ? $p['captacion'] : [];
  $pendiente = null;
  if (($u['rol'] ?? '') === 'captador') {
    $ant = txt_($d['id'] ?? '') !== '' ? buscar1_('CAPTACIONES', fn($x) => mismo_($x['id'], $d['id'])) : null;
    $val = fn($k, $def) => array_key_exists($k, $d) ? txt_($d[$k]) : ($ant ? txt_($ant[$k] ?? '') : $def);
    $toca = !$ant;
    if ($ant) foreach (['fecha', 'hora_cita', 'comercial_id'] as $k) if (array_key_exists($k, $d) && txt_($d[$k]) !== txt_($ant[$k] ?? '')) $toca = true;
    $com = $val('comercial_id', '');
    /* «Pendiente de reagendar»: el cliente aún no puede dar fecha, no hay cita que revisar. */
    $fe = $val('fecha', '') ?: (($ant || normal_($val('estado_cita', '')) === 'recontactar') ? '' : hoyISO_());
    $ho = $val('hora_cita', '');
    $res = normal_($val('resultado', 'pendiente'));
    if ($toca && $com !== '' && $fe !== '' && !in_array($res, ['cancelada', 'no_sentada', 'venta', 'sentada'], true)) {
      $fallos = reglasAgenda_($com, $fe, $ho, $d['id'] ?? '');
      if ($fallos) {
        $quien = txt_((buscar1_('USUARIOS', fn($x) => mismo_($x['id'], $com)) ?? [])['nombre'] ?? '') ?: 'ese comercial';
        if (empty($p['pedir_autorizacion']) && empty($d['pedir_autorizacion'])) {
          return ['ok' => false, 'requiere_autorizacion' => true, 'comercial' => $quien, 'motivos' => $fallos,
                  'error' => 'A ' . $quien . ' no se le puede dar esa cita sin su autorización: ' . implode('; ', $fallos) . '.'];
        }
        /* Queda sin adjudicar hasta que él la acepte. */
        $notas = $val('notas', '');
        $d['comercial_id'] = '';
        $d['notas'] = ($notas !== '' ? $notas . "\n" : '') . 'Pendiente de que ' . $quien . ' autorice la visita del ' .
          fechaLarga_($fe, $ho) . ' (' . implode('; ', $fallos) . ').';
        $pendiente = ['comercial_id' => $com, 'nombre' => $quien, 'fallos' => $fallos, 'fecha' => $fe, 'hora' => $ho];
      }
    }
  }
  $p['captacion'] = $d;
  $r = guardarCaptacionSinReglas_($u, $p);
  if ($pendiente && !empty($r['ok']) && !empty($r['captacion'])) {
    /* El cliente sí pasa a su cartera, para que lo vea y pueda aceptar la cita. */
    actualizar_('CLIENTES', $r['captacion']['cliente_id'], ['comercial_id' => $pendiente['comercial_id'], 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    pedirAutorizacionCita_($u, $r['captacion'], $pendiente);
    $r['pendiente_autorizacion'] = 'Guardada sin adjudicar: le ha llegado un correo a ' . $pendiente['nombre'] . ' para que la autorice.';
  }
  return $r;
}

function guardarCaptacionSinReglas_(array $u, array $p): array {
  $d = is_array($p['captacion'] ?? null) ? $p['captacion'] : [];
  $clienteId = $d['cliente_id'] ?? '';

  /* Un captador puede crear cliente y captación de una vez. */
  $avisoDup = null;
  $yaExistia = false;
  if (txt_($clienteId) === '' && isset($d['cliente']) && is_array($d['cliente'])) {
    $res = accGuardarCliente_($u, ['cliente' => $d['cliente']]);
    if (empty($res['ok']) && !empty($res['duplicado'])) {
      /* Ya estaba: la cita se apunta en su ficha, no en una nueva. */
      $clienteId = $res['duplicado']['id'];
      $avisoDup = $res['duplicado'];
      $yaExistia = true;
    } elseif (empty($res['ok'])) {
      return $res;
    } else {
      $clienteId = $res['cliente']['id'];
    }
  }
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $clienteId));
  if (!$cli) return ['ok' => false, 'error' => 'Falta el cliente de la captación.'];
  if (!$yaExistia && !veCliente_($u, $cli)) return ['ok' => false, 'error' => 'Ese cliente no es tuyo.'];
  if ($yaExistia && txt_($d['id'] ?? '') !== '') return ['ok' => false, 'error' => 'Ese cliente no es tuyo.'];
  /* Lo que trae la ficha nueva y la vieja no tenía (m², gastos…) se aprovecha;
     lo que ya estaba no se pisa. */
  if ($yaExistia) {
    $relleno = [];
    foreach (array_keys($d['cliente']) as $k) {
      if (in_array($k, ['id', 'nombre', 'comercial_id', 'captador_id', 'estado', 'origen'], true)) continue;
      if (in_array($k, ESQUEMA['CLIENTES'], true) && txt_($cli[$k]) === '' && txt_($d['cliente'][$k]) !== '') $relleno[$k] = $d['cliente'][$k];
    }
    if (count($relleno)) {
      actualizar_('CLIENTES', $cli['id'], $relleno);
      apuntarHistorial_($u, 'CLIENTES', $cli['id'], $cli['id'], $cli, $relleno);
    }
  }

  $campos = ['fecha', 'hora_cita', 'estado_cita', 'tecnologia', 'comercial_id', 'resultado',
             'fecha_resultado', 'operacion_id', 'interes', 'notas', 'volver_llamar', 'etiquetas'];
  if (array_key_exists('etiquetas', $d)) $d['etiquetas'] = function_exists('limpiarEtiquetas_') ? limpiarEtiquetas_($d['etiquetas']) : '';
  if (txt_($d['id'] ?? '') !== '') {
    $anterior = buscar1_('CAPTACIONES', fn($x) => mismo_($x['id'], $d['id']));
    $cambios = [];
    foreach ($campos as $c) if (array_key_exists($c, $d)) $cambios[$c] = $d[$c];
    /* Cambio de día o cancelación por cualquier camino: cuenta para las estadísticas. */
    if (empty($d['_cambio_apuntado'])) apuntarCambiosDeCaptacion_($u, $anterior, $anterior ? array_merge($anterior, $cambios) : null);
    $r = actualizar_('CAPTACIONES', $d['id'], $cambios);
    if ($anterior) apuntarHistorial_($u, 'CAPTACIONES', $d['id'], $cli['id'], $anterior, $cambios);
    /* Si el resultado lo pone el propio captador, no se le avisa a él mismo. */
    if ($anterior && txt_($cambios['resultado'] ?? '') !== '' && normal_($cambios['resultado']) !== normal_($anterior['resultado']) &&
        !mismo_($u['id'], $r['captador_id'] ?? '')) {
      avisarCaptador_($r, $cli);
    }
    sincronizarCaptacionCliente_($u, $r, buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cli['id'])));
    if ($anterior && txt_($cambios['resultado'] ?? '') !== '' && normal_($cambios['resultado']) !== 'pendiente' &&
        normal_($cambios['resultado']) !== normal_($anterior['resultado']) && function_exists('cerrarTareasResueltas_')) {
      cerrarTareasResueltas_($u, $cli, TAREAS_DE_VISITA, 'resultado de la visita apuntado (' . normal_($cambios['resultado']) . ')');
    }

    /* Adjudicar la captación a un comercial es lo que hace que ese comercial
       la vea: el cliente pasa a ser suyo. Si se quita, deja de verla. */
    if (array_key_exists('comercial_id', $d) &&
        txt_($d['comercial_id']) !== txt_($anterior ? $anterior['comercial_id'] : '')) {
      actualizar_('CLIENTES', $cli['id'], ['comercial_id' => txt_($d['comercial_id']),
        'modificado' => ahora_(), 'modificado_por' => $u['id']]);
      registrar_($u, 'adjudicar_captacion', 'CAPTACIONES', $d['id'],
        txt_($d['comercial_id']) !== '' ? 'a ' . txt_($d['comercial_id']) : 'sin comercial');
    }
    /* Si cambia el día de la cita, la ficha del cliente lo refleja. */
    if (txt_($cambios['fecha'] ?? '') !== '' && normal_($r['resultado'] ?? '') === 'pendiente') {
      actualizar_('CLIENTES', $cli['id'], ['proxima_accion' => 'Sentada concertada',
        'proxima_fecha' => txt_($cambios['fecha']), 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    }
    $tocaAgenda = txt_($cambios['fecha'] ?? '') !== '' || txt_($cambios['hora_cita'] ?? '') !== '' || txt_($cambios['comercial_id'] ?? '') !== '';
    return ['ok' => true, 'captacion' => $r,
            'aviso_agenda' => $tocaAgenda ? choqueAgenda_($r) : ''];
  }
  $nueva = ['cliente_id' => $clienteId,
            'captador_id' => $u['rol'] === 'captador' ? $u['id']
              : (txt_($d['captador_id'] ?? '') !== '' ? $d['captador_id'] : (txt_($cli['captador_id']) !== '' ? $cli['captador_id'] : '')),
            'creado' => ahora_()];
  foreach ($campos as $c) $nueva[$c] = array_key_exists($c, $d) ? $d[$c] : '';
  /* El comercial que da una cita a un cliente suyo se la queda él. */
  if (txt_($nueva['comercial_id']) === '' && esComercial_($u)) $nueva['comercial_id'] = $u['id'];
  /* 04/11/2026: si el cliente aún no puede dar fecha, la captación queda
     «Pendiente de reagendar» sin fecha, en vez de con una fecha inventada. */
  $sinFecha = txt_($nueva['fecha']) === '' && normal_($nueva['estado_cita']) === 'recontactar';
  if ($sinFecha) $nueva['hora_cita'] = '';
  else { $nueva['fecha'] = txt_($nueva['fecha']) !== '' ? $nueva['fecha'] : hoyISO_(); $nueva['volver_llamar'] = ''; }
  $nueva['resultado'] = txt_($nueva['resultado']) !== '' ? $nueva['resultado'] : 'pendiente';
  $r = insertar_('CAPTACIONES', $nueva);
  $comNombre = txt_($r['comercial_id']) !== '' ? txt_((buscar1_('USUARIOS', fn($x) => mismo_($x['id'], $r['comercial_id'])) ?? [])['nombre'] ?? '') : '';
  apuntarHistorial_($u, 'CAPTACIONES', $r['id'], $cli['id'], null, null, ($sinFecha
    ? 'Captación pendiente de reagendar' . (txt_($r['volver_llamar']) !== '' ? ': volver a llamar el ' . fechaLarga_($r['volver_llamar']) : '')
    : 'Cita nueva para el ' . fechaLarga_($r['fecha'], $r['hora_cita'])) .
    ($comNombre !== '' ? ' con ' . $comNombre : ''));

  $cambiosCliente = ['modificado' => ahora_(), 'modificado_por' => $u['id']];
  /* Una cita nueva no hace retroceder a un cliente que ya va por delante. */
  if (!in_array(normal_($cli['estado']), ['ganado', 'propuesta', 'negociando', 'sentada'], true)) {
    $cambiosCliente['estado'] = 'cita';
    $cambiosCliente['fecha_estado'] = hoyISO_();
  }
  if (txt_($nueva['interes']) !== '') $cambiosCliente['interes'] = $nueva['interes'];
  if (txt_($nueva['comercial_id']) !== '') $cambiosCliente['comercial_id'] = $nueva['comercial_id'];
  if (txt_($nueva['fecha']) !== '') { $cambiosCliente['proxima_accion'] = 'Sentada concertada'; $cambiosCliente['proxima_fecha'] = $nueva['fecha']; }
  elseif ($sinFecha) { $cambiosCliente['proxima_accion'] = 'Llamar para dar cita'; $cambiosCliente['proxima_fecha'] = txt_($nueva['volver_llamar']); }
  actualizar_('CLIENTES', $cli['id'], $cambiosCliente);
  registrar_($u, 'alta_captacion', 'CAPTACIONES', $r['id'], $cli['nombre']);
  /* Dos captadores en la misma zona (menos de 200 m): correo a los dos y a dirección. */
  $avisoZona = avisoZonaCaptacion_($r);
  return ['ok' => true, 'captacion' => $r, 'aviso_agenda' => choqueAgenda_($r), 'duplicado' => $avisoDup, 'aviso_zona' => $avisoZona,
          'aviso_duplicado' => $avisoDup ? 'Este cliente ya estaba en el CRM (' . $avisoDup['etiqueta'] . ', ' . $avisoDup['id'] .
            '): la cita se ha apuntado en su ficha, sin crear otra.' : ''];
}

/**
 * Borra captaciones. Hasta hoy se podian borrar clientes, operaciones,
 * facturas, cobros y gastos, pero las captaciones solo se podian cancelar,
 * asi que los duplicados se quedaban en la hoja estorbando.
 * Acepta una sola (p.id) o varias de golpe (p.ids).
 */
function accBorrarCaptacion_(array $u, array $p): array {
  exigir_($u, 'editarTodo');
  $base = (!empty($p['ids']) && is_array($p['ids']) && count($p['ids'])) ? $p['ids'] : (txt_($p['id'] ?? '') !== '' ? [$p['id']] : []);
  $pedidos = array_values(array_filter(array_map(fn($x) => txt_($x), $base), fn($x) => $x !== ''));
  if (!count($pedidos)) return ['ok' => false, 'error' => 'No has dicho que captacion borrar.'];

  $todas = leer_('CAPTACIONES');
  $suyas = array_values(array_filter($todas, fn($c) => in_array(txt_($c['id']), $pedidos, true)));
  if (!count($suyas)) return ['ok' => false, 'error' => 'No existe.'];

  /* Si alguna estaba enganchada a una operacion, esa operacion se queda sin
     captacion. No se impide, pero queda dicho en el registro para que el
     rastro no se pierda. */
  $conOperacion = array_map(fn($c) => $c['id'] . '>' . $c['operacion_id'],
    array_values(array_filter($suyas, fn($c) => txt_($c['operacion_id']) !== '')));

  $ids = array_map(fn($c) => $c['id'], $suyas);
  $borradas = borrarVarios_('CAPTACIONES', $ids);
  registrar_($u, 'borrar_captacion', 'CAPTACIONES',
    implode(' ', $ids),
    $borradas . ' captaciones' .
    (count($conOperacion) ? ' - tenian operacion: ' . implode(', ', $conOperacion) : ''));
  return ['ok' => true, 'borradas' => $borradas];
}

/* ---------- búsqueda rápida ---------- */

function accBuscar_(array $u, array $p): array {
  $q = normal_($p['q'] ?? '');
  if (mb_strlen($q) < 2) return ['ok' => true, 'resultados' => []];
  $clientes = misClientes_($u);
  $res = array_slice(array_values(array_filter($clientes, function ($c) use ($q) {
    return str_contains(normal_($c['nombre']), $q) || str_contains(normal_($c['direccion']), $q)
        || str_contains(normal_($c['municipio']), $q) || str_contains(normal_($c['telefono']), $q)
        || str_contains(normal_($c['email']), $q) || str_contains(normal_($c['id']), $q);
  })), 0, 40);
  return ['ok' => true, 'resultados' => $res];
}
