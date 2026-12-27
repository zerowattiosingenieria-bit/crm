<?php
/**
 * visitas.php — «Mis visitas» (12/11/2026, petición de Nando).
 *
 * Una pestaña muy visual para los comerciales: las visitas que tenían en las
 * últimos 30 días, de la más nueva a la más antigua, y en cada una se ve y
 * se marca si hubo sentada, si el proyecto está hecho y si se envió; y se
 * apunta qué ha dicho el cliente (con fecha), cuál es la siguiente acción y
 * el estado de la operación.
 *
 * - La sentada es el resultado de la cita (CAPTACIONES.resultado).
 * - «Proyecto hecho» y «proyecto enviado» salen solos del proyecto del CRM
 *   (entregado / enviado). Si el proyecto se hizo fuera, el comercial lo marca
 *   a mano y queda en la cita (proyecto_creado / proyecto_enviado).
 * - Lo que dice el cliente se guarda como un contacto normal del historial
 *   (SEGUIMIENTO), así sale también en la ficha y mueve la próxima acción.
 * - El estado se guarda en la operación del cliente (sin tocar importes).
 */

/** ¿Puede este usuario ver y tocar esta visita? */
function veVisita_(array $u, array $cap): bool {
  $p = permisos_($u);
  if (($p['alcance'] ?? '') === 'todo') return true;
  if (($u['rol'] ?? '') === 'comercial') {
    if (mismo_($cap['comercial_id'] ?? '', $u['id'])) return true;
    $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cap['cliente_id'] ?? ''));
    return $cli ? esComercialDe_($u, $cli) : false;
  }
  return false;
}

function visitaDe_(array $u, $id): array {
  $cap = buscar1_('CAPTACIONES', fn($c) => mismo_($c['id'], $id));
  if (!$cap) return ['error' => 'Esa visita ya no existe.'];
  if (!veVisita_($u, $cap)) return ['error' => 'Esa visita no es tuya.'];
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cap['cliente_id']));
  if (!$cli) return ['error' => 'La visita no tiene cliente.'];
  return ['cap' => $cap, 'cli' => $cli];
}

/** La operación que manda para un cliente: la última que no esté cancelada. */
function operacionVisita_($clienteId): ?array {
  $ops = filtrar_('OPERACIONES', fn($o) => mismo_($o['cliente_id'], $clienteId));
  if (!$ops) return null;
  usort($ops, fn($a, $b) => strcmp((string)($b['creado'] ?? ''), (string)($a['creado'] ?? '')) ?: strcmp((string)$b['id'], (string)$a['id']));
  foreach ($ops as $o) if (normal_($o['estado'] ?? '') !== 'cancelada') return $o;
  return $ops[0];
}

/** ¿Es ya venta? La financiera la aprobó (operación en trámite o más allá) o hay un cobro hecho. */
function ventaVisita_(?array $op): bool {
  if (!$op || normal_($op['estado'] ?? '') === 'cancelada') return false;
  if (in_array(normal_($op['estado'] ?? ''), ['tramite', 'material', 'instalacion', 'instalada', 'legalizada', 'cerrada'], true)) return true;
  foreach (filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $op['id'])) as $c) {
    if (in_array(normal_($c['estado'] ?? ''), ['cobrado', 'parcial'], true) || txt_($c['fecha_cobro'] ?? '') !== '') return true;
  }
  return false;
}

/** Lo del proyecto que necesita la tarjeta: el PDF vigente, la descripción y las fotos. */
function proyectoVisita_(?array $proy, array $archs): array {
  $pdfs = array_values(array_filter($archs, fn($a) => normal_($a['clase'] ?? '') === 'proyecto'));
  usort($pdfs, fn($a, $b) => strcmp(txt_($b['subido'] ?? ''), txt_($a['subido'] ?? '')));
  $fotos = count(array_filter($archs, fn($a) => normal_($a['clase'] ?? '') === 'foto'));
  return [
    'pdf' => $pdfs ? ['id' => $pdfs[0]['id'], 'nombre' => txt_($pdfs[0]['nombre']), 'subido' => txt_($pdfs[0]['subido'])] : null,
    'descripcion' => $proy ? txt_($proy['descripcion'] ?? '') : '',
    'faltan' => $proy ? txt_($proy['faltan'] ?? '') : '',
    'pedido' => $proy ? txt_($proy['pedido'] ?? '') : '',
    'fotos' => $fotos,
  ];
}

/** 23/11/2026 (Rober: «algunas no me las indica bien»): el envío es del cliente, no de una visita.
 *  Si un cliente tiene varias visitas (reagendadas, segunda visita…), el «enviado» o el «proyecto hecho»
 *  marcado en una vale para todas. */
function marcasCliente_(string $clienteId): array {
  static $m = null;
  if ($m === null) {
    $m = [];
    foreach (leer_('CAPTACIONES') as $k) {
      $id = txt_($k['cliente_id']);
      if (txt_($k['proyecto_enviado'] ?? '') !== '') $m[$id]['enviado'] = max($m[$id]['enviado'] ?? '', txt_($k['proyecto_enviado']));
      if (txt_($k['proyecto_creado'] ?? '') !== '') $m[$id]['creado'] = max($m[$id]['creado'] ?? '', txt_($k['proyecto_creado']));
    }
  }
  return $m[$clienteId] ?? [];
}

function filaVisita_(array $cap, array $cli, array $proys, array $segs, array $archs = []): array {
  $mc = marcasCliente_((string)$cli['id']);
  $hayPdf = count(array_filter($archs[(string)$cli['id']] ?? [], fn($a) => normal_($a['clase'] ?? '') === 'proyecto')) > 0;
  $proy = $proys[(string)$cli['id']] ?? null;
  $estP = $proy ? normal_($proy['estado'] ?? '') : '';
  $res = normal_($cap['resultado'] ?? '');
  $op = operacionVisita_($cli['id']);
  $ult = $segs[(string)$cli['id']] ?? null;
  $fila = [
    'id' => $cap['id'], 'fecha' => txt_($cap['fecha']), 'hora' => txt_($cap['hora_cita']),
    'tecnologia' => txt_($cap['tecnologia']), 'estado_cita' => txt_($cap['estado_cita']),
    'resultado' => $res, 'comercial_id' => txt_($cap['comercial_id']), 'captador_id' => txt_($cap['captador_id']),
    'cliente' => ['id' => $cli['id'], 'nombre' => txt_($cli['nombre']), 'direccion' => txt_($cli['direccion']),
                  'municipio' => txt_($cli['municipio']), 'telefono' => txt_($cli['telefono']), 'email' => txt_($cli['email'] ?? ''), 'estado' => txt_($cli['estado'])],
    /* sentada: true / false (no llegó) / null (sin marcar) */
    'sentada' => in_array($res, ['sentada', 'venta', 'potencial'], true) ? true : (in_array($res, ['no_sentada', 'cancelada'], true) ? false : null),
    'proyecto_estado' => $estP,
    'proyecto_auto' => in_array($estP, ['entregado', 'enviado'], true),
    'proyecto' => in_array($estP, ['entregado', 'enviado'], true) || txt_($cap['proyecto_creado'] ?? '') !== '' || !empty($mc['creado']) || $hayPdf,
    'enviado_auto' => $estP === 'enviado',
    'proy' => proyectoVisita_($proy, $archs[(string)$cli['id']] ?? []),
    'enviado' => $estP === 'enviado' || txt_($cap['proyecto_enviado'] ?? '') !== '' || !empty($mc['enviado']),
    /* venta: AUTOMÁTICA, nadie la marca a mano. Solo cuenta cuando la financiera
       la aprueba (la operación ya está en trámite o más allá) o el cliente ha pagado. */
    'venta' => ventaVisita_($op),
    'operacion' => $op ? ['id' => $op['id'], 'estado' => txt_($op['estado'])] : null,
    'ultimo' => $ult ? ['fecha' => txt_($ult['fecha']), 'nota' => txt_($ult['nota']), 'proximo_paso' => txt_($ult['proximo_paso']),
                        'proxima_fecha' => txt_($ult['proxima_fecha']), 'quien' => txt_($ult['usuario_id'])] : null,
  ];
  /* 27/12/2026: el ahorro del cliente, si el proyecto lo trae (sencillo.php). Sin cifras no se manda el campo. */
  $ahorro = function_exists('ahorroProyecto_') ? ahorroProyecto_($proy) : null;
  if ($ahorro) $fila['ahorro'] = $ahorro;
  return $fila;
}

/** Las visitas de los últimos `dias` (30 por defecto), la más nueva primero. */
function accVisitasRecientes_(array $u, array $p): array {
  $per = permisos_($u);
  $direccion = ($per['alcance'] ?? '') === 'todo';
  if (!$direccion && ($u['rol'] ?? '') !== 'comercial') return ['ok' => false, 'error' => 'Esta pestaña es de los comerciales.'];
  $dias = max(1, min(60, (int)($p['dias'] ?? 30)));
  $hoy = hoyISO_();
  $desde = (new DateTime($hoy))->modify('-' . $dias . ' days')->format('Y-m-d');
  $quien = $direccion ? txt_($p['comercial_id'] ?? '') : (string)$u['id'];

  $caps = filtrar_('CAPTACIONES', function ($c) use ($desde, $hoy, $quien) {
    $f = substr(txt_($c['fecha'] ?? ''), 0, 10);
    if ($f === '' || $f < $desde || $f > $hoy) return false;
    if (txt_($c['comercial_id'] ?? '') === '') return false;
    if (normal_($c['estado_cita'] ?? '') === 'recontactar') return false;
    return $quien === '' || mismo_($c['comercial_id'], $quien);
  });
  $caps = array_values(array_filter($caps, fn($c) => veVisita_($u, $c)));
  usort($caps, fn($a, $b) => strcmp(substr(txt_($b['fecha']), 0, 10) . ' ' . txt_($b['hora_cita']), substr(txt_($a['fecha']), 0, 10) . ' ' . txt_($a['hora_cita'])));

  $ids = array_flip(array_map(fn($c) => (string)$c['cliente_id'], $caps));
  $clis = [];
  foreach (filtrar_('CLIENTES', fn($c) => isset($ids[(string)$c['id']])) as $c) $clis[(string)$c['id']] = $c;
  $proys = [];
  foreach (filtrar_('PROYECTOS', fn($x) => isset($ids[(string)$x['cliente_id']])) as $x) $proys[(string)$x['cliente_id']] = $x;
  $archs = [];
  foreach (filtrar_('ARCHIVOS', fn($a) => isset($ids[(string)$a['cliente_id']])) as $a) {
    if (function_exists('veArchivo_') && !veArchivo_($u, $a)) continue;
    $archs[(string)$a['cliente_id']][] = $a;
  }
  $segs = [];
  foreach (filtrar_('SEGUIMIENTO', fn($s) => isset($ids[(string)$s['cliente_id']])) as $s) {
    $k = (string)$s['cliente_id'];
    $clave = txt_($s['fecha']) . ' ' . txt_($s['creado']);
    if (!isset($segs[$k]) || $clave > (txt_($segs[$k]['fecha']) . ' ' . txt_($segs[$k]['creado']))) $segs[$k] = $s;
  }

  $out = [];
  foreach ($caps as $c) {
    $cli = $clis[(string)$c['cliente_id']] ?? null;
    if ($cli) $out[] = filaVisita_($c, $cli, $proys, $segs, $archs);
  }
  if (function_exists('ponerSalidas_')) $out = ponerSalidas_($u, $out);   // 27/12/2026: «sal a las HH:MM» en las de hoy
  return ['ok' => true, 'desde' => $desde, 'hasta' => $hoy, 'visitas' => $out];
}

/** Marca o desmarca sentada / proyecto hecho / proyecto enviado. */
function accVisitaMarcar_(array $u, array $p): array {
  $v = visitaDe_($u, $p['id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $cap = $v['cap']; $cli = $v['cli'];
  $campo = txt_($p['campo'] ?? '');
  $valor = $p['valor'] ?? null;   // true / false / null (sin marcar, solo sentada)

  if ($campo === 'sentada') {
    $res = $valor === true ? 'sentada' : ($valor === false ? 'no_sentada' : 'pendiente');
    actualizar_('CAPTACIONES', $cap['id'], ['resultado' => $res, 'fecha_resultado' => $valor === null ? '' : hoyISO_()]);
    if ($valor === true && in_array(normal_($cli['estado'] ?? ''), ['', 'nuevo', 'captado', 'cita'], true)) {
      actualizar_('CLIENTES', $cli['id'], ['estado' => 'sentada', 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    }
    registrar_($u, 'visita_sentada', 'CAPTACIONES', $cap['id'], $res);
    if ($valor !== null && function_exists('cerrarTareasResueltas_')) cerrarTareasResueltas_($u, $cli, TAREAS_DE_VISITA, 'resultado de la visita apuntado (' . $res . ')');
  } elseif ($campo === 'proyecto') {
    actualizar_('CAPTACIONES', $cap['id'], ['proyecto_creado' => $valor ? ahora_() : '']);
    registrar_($u, 'visita_proyecto', 'CAPTACIONES', $cap['id'], $valor ? 'hecho' : 'no');
  } elseif ($campo === 'enviado') {
    $proy = buscar1_('PROYECTOS', fn($x) => mismo_($x['cliente_id'], $cli['id']));
    $estP = $proy ? normal_($proy['estado'] ?? '') : '';
    if ($valor && $estP !== 'enviado' && function_exists('accEnviadoProyecto_')) {
      /* Se marca también en el proyecto (lo ve igual la ficha, Inicio y el listado de sin enviar) y se agenda la llamada de la semana.
         Si el proyecto no está en el CRM (ni hecho ni con PDF), queda solo en la visita, como antes. */
      $r = accEnviadoProyecto_($u, ['cliente_id' => $cli['id']]);
      if (empty($r['ok']) && $estP === 'entregado') return $r;
    }
    if (!$valor && function_exists('accEnviadoProyecto_')) {
      accEnviadoProyecto_($u, ['cliente_id' => $cli['id'], 'deshacer' => true]);
    }
    $cambios = ['proyecto_enviado' => $valor ? ahora_() : ''];
    if ($valor && txt_($cap['proyecto_creado'] ?? '') === '' && !in_array($estP, ['entregado', 'enviado'], true)) $cambios['proyecto_creado'] = ahora_();
    actualizar_('CAPTACIONES', $cap['id'], $cambios);
    if ($valor && in_array(normal_($cli['estado'] ?? ''), ['', 'nuevo', 'captado', 'cita', 'sentada'], true)) {
      actualizar_('CLIENTES', $cli['id'], ['estado' => 'propuesta', 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    }
    registrar_($u, 'visita_enviado', 'CAPTACIONES', $cap['id'], $valor ? 'enviado' : 'no');
  } else {
    return ['ok' => false, 'error' => 'No sé qué marcar.'];
  }
  return visitaFresca_($u, $cap['id']);
}

/** Lo que ha dicho el cliente, la siguiente acción y el estado de la operación. */
function accVisitaApunte_(array $u, array $p): array {
  $v = visitaDe_($u, $p['id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $cap = $v['cap']; $cli = $v['cli'];
  $nota = trozo_(txt_($p['nota'] ?? ''), 0, 1000);
  $accion = trozo_(txt_($p['siguiente'] ?? ''), 0, 300);
  $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', txt_($p['fecha'] ?? '')) ? txt_($p['fecha']) : hoyISO_();
    $fAcc = preg_match('/^\d{4}-\d{2}-\d{2}$/', txt_($p['siguiente_fecha'] ?? '')) ? txt_($p['siguiente_fecha']) : '';
  $estado = normal_($p['estado'] ?? '');

  if ($nota !== '' || $accion !== '') {
    $r = accGuardarSeguimiento_($u, ['seguimiento' => ['cliente_id' => $cli['id'], 'fecha' => $fecha,
      'canal' => txt_($p['canal'] ?? '') !== '' ? txt_($p['canal']) : 'llamada', 'nota' => $nota,
      'proximo_paso' => $accion, 'proxima_fecha' => $fAcc, 'origen' => 'visitas']]);
    if (empty($r['ok'])) return $r;
  }

  $cambios = [];
  if ($estado !== '') {
    $validos = array_map(fn($x) => $x[0], CATALOGO['estadosOperacion'] ?? []);
    if ($validos && !in_array($estado, $validos, true)) return ['ok' => false, 'error' => 'Ese estado no existe.'];
    $r = ponerEstadoVisita_($u, $cap, $cli, $estado);
    if (isset($r['error'])) return ['ok' => false, 'error' => $r['error']];
  }
  /* Lo que cuenta el comercial manda: se lee el comentario y se actualizan los estados solos. */
  if ($nota !== '' || $accion !== '') {
    $cambios = aplicarComentario_($u, $cap, $cli, trim($nota . ' ' . $accion), $estado !== '');
  }
  $f = visitaFresca_($u, $cap['id']);
  $f['cambios'] = $cambios;
  return $f;
}

/**
 * Repasa los comentarios ya apuntados de las visitas de los últimos 30 días
 * (en «Mis visitas» o con «+ Apuntar» en la ficha) y dice qué estados
 * cambiaría. Solo dirección. Con aplicar=true los aplica.
 */
function accRevisarComentariosVisitas_(array $u, array $p): array {
  if ((permisos_($u)['alcance'] ?? '') !== 'todo') return ['ok' => false, 'error' => 'Solo dirección.'];
  $dias = max(1, min(60, (int)($p['dias'] ?? 30)));
  $desde = (new DateTime(hoyISO_()))->modify('-' . $dias . ' days')->format('Y-m-d');
  $aplicar = !empty($p['aplicar']);
  $solo = is_array($p['ids'] ?? null) ? array_map('strval', $p['ids']) : null;
  $caps = filtrar_('CAPTACIONES', fn($c) => substr(txt_($c['fecha'] ?? ''), 0, 10) >= $desde && substr(txt_($c['fecha'] ?? ''), 0, 10) <= hoyISO_() && txt_($c['comercial_id'] ?? '') !== '');
  $out = [];
  foreach ($caps as $cap) {
    if ($solo !== null && !in_array((string)$cap['id'], $solo, true)) continue;
    $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cap['cliente_id']));
    if (!$cli) continue;
    $f = substr(txt_($cap['fecha']), 0, 10);
    $notas = filtrar_('SEGUIMIENTO', fn($s) => mismo_($s['cliente_id'], $cli['id']) && substr(txt_($s['fecha'] ?? ''), 0, 10) >= $f);
    if (!$notas) continue;
    usort($notas, fn($a, $b) => strcmp(txt_($a['fecha']) . txt_($a['creado']), txt_($b['fecha']) . txt_($b['creado'])));
    $texto = implode(' . ', array_map(fn($s) => trim(txt_($s['nota']) . ' ' . txt_($s['proximo_paso'])), $notas));
    $l = leerComentario_($texto);
    /* Lo último que se ha dicho es lo que vale para la operación. */
    $ultima = end($notas); $lu = leerComentario_(trim(txt_($ultima['nota']) . ' ' . txt_($ultima['proximo_paso'])));
    if (isset($l['op']) && !isset($lu['op'])) unset($l['op']);
    if (isset($lu['op'])) $l['op'] = $lu['op'];
    if (!$l) continue;
    $op = operacionVisita_($cli['id']);
    $fila = ['id' => $cap['id'], 'cliente' => txt_($cli['nombre']) . ' · ' . txt_($cli['direccion']), 'comercial' => txt_($cap['comercial_id']),
             'texto' => trozo_($texto, 0, 400), 'detectado' => $l, 'operacion' => $op ? txt_($op['estado']) : '', 'cliente_estado' => txt_($cli['estado'])];
    if ($aplicar) $fila['hecho'] = aplicarComentario_($u, $cap, $cli, txt_($ultima['nota']) . ' ' . txt_($ultima['proximo_paso']) . (isset($l['enviado']) && !isset($lu['enviado']) ? ' . le he enviado el proyecto' : ''), false);
    $out[] = $fila;
  }
  return ['ok' => true, 'aplicado' => $aplicar, 'visitas' => $out];
}

/** Pone el estado a la operación del cliente (o la crea). Solo el estado: los importes no se tocan. */
function ponerEstadoVisita_(array $u, array $cap, array $cli, string $estado, string $motivo = ''): array {
  $op = operacionVisita_($cli['id']);
  if ($op) {
    if (normal_($op['estado'] ?? '') === $estado) return ['op' => $op, 'igual' => true];
    $c = ['estado' => $estado, 'modificado' => ahora_(), 'modificado_por' => $u['id']];
    if ($estado === 'cancelada' && $motivo !== '' && txt_($op['motivo_perdida'] ?? '') === '') $c['motivo_perdida'] = trozo_($motivo, 0, 300);
    if ($estado === 'firmada' && txt_($op['fecha_firma'] ?? '') === '') $c['fecha_firma'] = hoyISO_();
    if (function_exists('marcarFechaEstado_')) $c = marcarFechaEstado_($op, $c);   // 27/12/2026: cuándo entra en la fase
    $r = actualizar_('OPERACIONES', $op['id'], $c);
    if (function_exists('sincronizarEstadoCliente_')) sincronizarEstadoCliente_($u, $r);
    registrar_($u, 'editar_operacion', 'OPERACIONES', $op['id'], $estado);
    return ['op' => $r];
  }
  $tec = normal_($cap['tecnologia'] ?? '');
  $tipo = strpos($tec, 'aero') !== false && strpos($tec, 'foto') !== false ? 'fv_aero' : (strpos($tec, 'aero') !== false ? 'aero' : (strpos($tec, 'foto') !== false ? 'fv' : ''));
  $datos = ['cliente_id' => $cli['id'], 'estado' => $estado, 'tipo' => $tipo];
  if ($estado === 'cancelada' && $motivo !== '') $datos['motivo_perdida'] = trozo_($motivo, 0, 300);
  $r = accGuardarOperacion_($u, ['operacion' => $datos, 'permitirSinImporte' => true]);
  if (empty($r['ok'])) return ['error' => $r['error'] ?? 'No se ha podido crear la operación.'];
  if (function_exists('avisarFaltaImporte_') && $estado !== 'cancelada' && num_($r['operacion']['total'] ?? '') <= 0) avisarFaltaImporte_($u, $r['operacion'], $cli);
  if (txt_($cap['operacion_id'] ?? '') === '') actualizar_('CAPTACIONES', $cap['id'], ['operacion_id' => $r['operacion']['id']]);
  return ['op' => $r['operacion']];
}

/**
 * Lee el comentario del comercial y saca qué ha pasado (12/11/2026, Nando:
 * «ten en cuenta todos los comentarios para actualizar estados»).
 * Reglas sencillas y prudentes: una frase negada («todavía no ha firmado»)
 * no cuenta, y la operación solo avanza (salvo que el cliente diga que no).
 * Devuelve lo que ha detectado, sin tocar nada.
 */
function leerComentario_(string $texto): array {
  $t = ' ' . preg_replace('/\s+/', ' ', normal_($texto)) . ' ';
  $hay = function (string $re) use ($t): bool {
    if (!preg_match_all('/' . $re . '/u', $t, $m, PREG_OFFSET_CAPTURE)) return false;
    foreach ($m[0] as [$txt, $pos]) {
      if (preg_match('/\\b(no|aun no|todavia no|ni)\\b/u', $txt)) continue;   // «la financiera aún no lo ha aprobado»
      $antes = substr($t, max(0, $pos - 22), min(22, $pos));
      if (!preg_match('/\b(no|aun no|todavia no|sin|ni|falta|faltan|pendiente de que)\s+(\w+\s+){0,2}$/u', $antes)) return true;
    }
    return false;
  };
  $r = [];
  if (preg_match('/no (le |les )?interesa|no esta(n)? interesad|descart|no quiere(n)? (seguir|hacer|hacerlo|nada|la instalacion|continuar)|lo deja(n|mos)?\b|(se va|se van|ha elegido|han elegido|ha contratado|han contratado|contrata(n)?) (con )?(otra|otro)|desist|no (lo )?va(n)? a hacer|cancela(do|da)? (la )?(operacion|instalacion|todo)|no sigue|no seguimos/u', $t)) $r['op'] = 'cancelada';
  elseif ($hay('(financiera|financiacion|banco|sabadell|caixa|caixabank|finlight|cetelem|prestamo)[^.]{0,30}aprobad|aprobad[oa][^.]{0,30}(financ|banco|prestamo)|(le|les) (han )?aprobado')) $r['op'] = 'tramite';
  elseif ($hay('(enviad|mandad|pasad|presentad|subid)[oa]s? [^.]{0,25}financiera|financiacion en estudio|en estudio (la|por la|de la) financ|estudiando la financ|pendiente de (la )?financiera|esperando (a )?(la )?financiera|documentacion (para|de) (la )?financ')) $r['op'] = 'financiacion';
  elseif ($hay('\b(ha|han|hemos) firmado|\bfirmad[oa]\b|\bfirmo\b|firma hecha|contrato firmado|ya esta firmad')) $r['op'] = 'firmada';
  if ($hay('(he|hemos|le he|le hemos|les he|ya le he|ya le hemos) (enviado|mandado|pasado) (el |la )?(proyecto|propuesta|presupuesto|oferta)|(proyecto|propuesta|oferta) enviad[oa]|enviad[oa] (el |la )?(proyecto|propuesta)')) $r['enviado'] = true;
  if (preg_match('/no se presento|no estaba(n)? en casa|no (nos )?abri|no habia nadie|plantad|plantón|planton|no aparec|anulo la cita|cancelo la cita|no pudo atendernos/u', $t)) $r['sentada'] = false;
  if ($hay('(ha|han) pagado|pago (recibido|hecho|realizado)|transferencia (hecha|recibida|realizada)|ha(n)? abonado|reserva pagada|ha(n)? pagado la reserva|ha(n)? hecho la transferencia')) $r['pago'] = true;
  if (!isset($r['op']) && preg_match('/lo (esta(n)? )?pensando|lo piensa|lo (tiene|tienen) que (hablar|pensar|consultar)|lo habla(n)? con|le parece caro|les parece caro|pide(n)? (descuento|rebaja|mejor precio)|comparando|otro presupuesto|otra(s)? oferta|mas presupuestos/u', $t)) $r['negociando'] = true;
  return $r;
}

/** Aplica lo que dice el comentario. Devuelve la lista de cambios hechos, en palabras. */
function aplicarComentario_(array $u, array $cap, array $cli, string $texto, bool $estadoElegido): array {
  $l = leerComentario_($texto);
  $hechos = [];
  $nombres = [];
  foreach (CATALOGO['estadosOperacion'] ?? [] as $x) $nombres[$x[0]] = $x[1];
  $orden = array_keys($nombres);

  if (!$estadoElegido && isset($l['op'])) {
    $op = operacionVisita_($cli['id']);
    $actual = $op ? normal_($op['estado'] ?? '') : '';
    $avanza = $l['op'] === 'cancelada' ? $actual !== 'cancelada'
      : (array_search($l['op'], $orden, true) > ($actual === '' ? -1 : (int)array_search($actual, $orden, true)) || $actual === 'cancelada');
    if ($avanza) {
      $r = ponerEstadoVisita_($u, $cap, $cli, $l['op'], $l['op'] === 'cancelada' ? $texto : '');
      if (!isset($r['error'])) $hechos[] = 'Operación → ' . ($nombres[$l['op']] ?? $l['op']);
    }
  }
  if (!empty($l['enviado'])) {
    $f = visitaFresca_($u, $cap['id']);
    if (empty($f['visita']['enviado'])) {
      $r = accVisitaMarcar_($u, ['id' => $cap['id'], 'campo' => 'enviado', 'valor' => true]);
      if (!empty($r['ok'])) $hechos[] = 'Proyecto marcado como enviado (llamada en una semana)';
    } else {
      /* Ya constaba como enviado, pero el cliente se quedó atrás (p. ej. en «cita»). */
      $c = buscar1_('CLIENTES', fn($x) => mismo_($x['id'], $cli['id']));
      if ($c && in_array(normal_($c['estado'] ?? ''), ['', 'nuevo', 'captado', 'cita', 'sentada'], true)) {
        actualizar_('CLIENTES', $cli['id'], ['estado' => 'propuesta', 'fecha_estado' => hoyISO_(), 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
        $hechos[] = 'Cliente → Propuesta enviada';
      }
    }
  }
  if (isset($l['sentada']) && $l['sentada'] === false && normal_($cap['resultado'] ?? '') !== 'no_sentada'
      && !in_array(normal_($cap['resultado'] ?? ''), ['venta'], true)) {
    actualizar_('CAPTACIONES', $cap['id'], ['resultado' => 'no_sentada', 'fecha_resultado' => hoyISO_()]);
    registrar_($u, 'visita_sentada', 'CAPTACIONES', $cap['id'], 'no_sentada (por comentario)');
    $hechos[] = 'Visita → no llegó a sentada';
  }
  if (!empty($l['negociando'])) {
    $c = buscar1_('CLIENTES', fn($x) => mismo_($x['id'], $cli['id']));
    if ($c && in_array(normal_($c['estado'] ?? ''), ['sentada', 'propuesta', 'cita', 'captado', 'nuevo', ''], true)) {
      actualizar_('CLIENTES', $cli['id'], ['estado' => 'negociando', 'fecha_estado' => hoyISO_(), 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
      $hechos[] = 'Cliente → Negociando';
    }
  }
  if (!empty($l['pago'])) {
    /* Los cobros son cosa de dirección: se le avisa para que lo compruebe y lo apunte. */
    try {
      $destino = function_exists('correoDeAvisos_') ? correoDeAvisos_() : '';
      if ($destino !== '') correo_(['to' => $destino, 'subject' => 'Revisar cobro · ' . txt_($cli['nombre']) . ' · ' . txt_($cli['direccion']),
        'htmlBody' => '<p>' . htmlspecialchars(txt_($u['nombre'] ?? '')) . ' ha apuntado en «Mis visitas» que el cliente <b>' . htmlspecialchars(txt_($cli['nombre'])) .
          '</b> (' . htmlspecialchars(txt_($cli['direccion'])) . ') ha pagado:</p><blockquote>' . htmlspecialchars($texto) .
          '</blockquote><p>Compruébalo en el banco y apunta el cobro: entonces contará como venta.</p>', 'name' => 'CRM ZERO WATTIOS']);
      $hechos[] = 'Aviso a dirección para comprobar el pago';
    } catch (Throwable $e) {}
  }
  if ($hechos) registrar_($u, 'estado_por_comentario', 'CAPTACIONES', $cap['id'], implode(' · ', $hechos));
  /* 28/11/2026 (mejora 11): si el comentario ya dice qué pasó en la visita, las tareas de «apuntar resultado» de ese cliente se cierran solas. */
  if (count($hechos) && function_exists('cerrarTareasResueltas_')) {
    $c2 = buscar1_('CLIENTES', fn($x) => mismo_($x['id'], $cli['id'])) ?? $cli;
    if (in_array(normal_($c2['estado'] ?? ''), ['ganado', 'perdido', 'ko'], true)) cerrarTareasPorEstado_($u, $c2, $c2['estado']);
    else cerrarTareasResueltas_($u, $c2, TAREAS_DE_VISITA, 'comentario de la visita: ' . implode(', ', $hechos));
  }
  return $hechos;
}

/**
 * Pedir el proyecto al ingeniero desde la visita: se guarda la descripción
 * en la carpeta del cliente y, con al menos una foto (la regla de la casa),
 * el proyecto entra solo en la cola y le llega el aviso al ingeniero.
 * Las fotos se suben antes con subirArchivo, como en la ficha.
 */
function accVisitaProyecto_(array $u, array $p): array {
  $v = visitaDe_($u, $p['id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $desc = trozo_(txt_($p['descripcion'] ?? ''), 0, 4000);
  if ($desc === '') return ['ok' => false, 'error' => 'Describe el proyecto para que el ingeniero sepa qué hacer.'];
  $r = accGuardarProyecto_($u, ['cliente_id' => $v['cli']['id'], 'descripcion' => $desc]);
  if (empty($r['ok'])) return $r;
  $f = visitaFresca_($u, $v['cap']['id']);
  $f['pedido'] = in_array(normal_($r['proyecto']['estado'] ?? ''), ['pedido', 'en_curso', 'entregado', 'enviado'], true);
  return $f;
}

function visitaFresca_(array $u, $id): array {
  $v = visitaDe_($u, $id);
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $proys = []; $segs = [];
  $pr = buscar1_('PROYECTOS', fn($x) => mismo_($x['cliente_id'], $v['cli']['id']));
  if ($pr) $proys[(string)$v['cli']['id']] = $pr;
  $ss = filtrar_('SEGUIMIENTO', fn($s) => mismo_($s['cliente_id'], $v['cli']['id']));
  usort($ss, fn($a, $b) => strcmp(txt_($b['fecha']) . ' ' . txt_($b['creado']), txt_($a['fecha']) . ' ' . txt_($a['creado'])));
  if ($ss) $segs[(string)$v['cli']['id']] = $ss[0];
  $archs = [(string)$v['cli']['id'] => array_values(array_filter(filtrar_('ARCHIVOS', fn($a) => mismo_($a['cliente_id'], $v['cli']['id'])),
    fn($a) => !function_exists('veArchivo_') || veArchivo_($u, $a)))];
  return ['ok' => true, 'visita' => filaVisita_($v['cap'], $v['cli'], $proys, $segs, $archs)];
}
