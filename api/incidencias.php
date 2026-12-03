<?php
/**
 * CRM · ZERO WATTIOS
 * incidencias.php (= 26_Incidencias.gs) — Incidencias para Rubén y dirección (03/11/2026).
 *
 * Orden de Nando: «a Rubén y a la dirección les tiene que saltar en el CRM un
 * listado de incidencias, y un apartado para darle a resueltas cuando se
 * solucionan. Irán ordenadas por urgencia y/o fecha. Un campo al lado para
 * anotar su actualización, o cómo se ha solucionado».
 *
 * - Solo las ve y las toca dirección (alcance «todo»: Rubén, Fernando y el
 *   superadmin). Se filtra en el servidor.
 * - Cada actualización se queda apuntada (quién, cuándo y qué) en «bitacora»;
 *   «actualizacion» guarda la última para verla de un vistazo.
 * - Resolverla pide escribir cómo se ha solucionado. Se puede reabrir.
 * - El agente del Centro de Mando puede volcarlas con origen + origen_id sin
 *   duplicar.
 *
 * 03/12/2026 (Nando): «cada captador vea las de sus clientes solamente, y cada
 * comercial las suyas (salvo Nando que verá todas) y Rubén también verá todas».
 * - Dirección (Rubén, Fernando/Nando, superadmin) ve y gestiona todas.
 * - Captadores y comerciales ven las de los clientes que ven en el CRM
 *   (veCliente_) y las que abrieron ellos. Pueden abrir y apuntar
 *   actualizaciones; darlas por resueltas, reabrirlas y asignar responsable
 *   sigue siendo de dirección.
 * - Urgencia alta = urgente: correo al momento a Rubén y a Fernando
 *   (avisarUrgentesInc_, también en cada tic del cron para las que entran
 *   por el portal, WhatsApp o escalados).
 * - Resumen por correo a Fernando a las 08:00, 14:30 y 18:30 (resumenIncidencias_).
 */

require_once __DIR__ . '/base.php';

const URGENCIAS_INC = ['alta', 'media', 'baja'];
const ESTADOS_INC = ['abierta', 'resuelta'];
const LARGO_BITACORA = 60;

function esDireccionInc_(array $u): bool {
  return (permisos_($u)['alcance'] ?? '') === 'todo';
}

function exigirDireccionInc_(array $u): void {
  if (!esDireccionInc_($u)) throw new Exception('Esto solo lo puede hacer dirección.');
}

/** ¿Ve este usuario esta incidencia? Dirección todas; el resto, las de sus clientes y las que abrió. */
function veIncidencia_(array $u, array $inc, array $clientes): bool {
  if (esDireccionInc_($u)) return true;
  if (txt_($inc['creado_por'] ?? '') !== '' && mismo_($inc['creado_por'], $u['id'] ?? '')) return true;
  $cli = $clientes[txt_($inc['cliente_id'] ?? '')] ?? null;
  return $cli ? veCliente_($u, $cli) : false;
}

/** Dirección, captadores y comerciales pueden darlas por resueltas (con el motivo). 03/12/2026 (Nando). */
function puedeResolverInc_(array $u): bool {
  return esDireccionInc_($u) || in_array(permisos_($u)['alcance'] ?? '', ['captador', 'comercial'], true);
}

const CORREOS_URGENTES_INC = ['rubenleon@zerowattios.com', 'fernandogarcia@zerowattios.com'];
const CORREO_RESUMEN_INC = 'fernandogarcia@zerowattios.com';
const URL_INCIDENCIAS = 'https://crm.zerowattios.com/#incidencias';

function escInc_($s): string { return htmlspecialchars(txt_($s), ENT_QUOTES, 'UTF-8'); }

const ORIGENES_INC = ['aviso' => 'Aviso del equipo', 'whatsapp' => 'WhatsApp', 'portal' => 'App del cliente', 'agente' => 'Centro de Mando'];
function origenInc_(string $o): string {
  $o = normal_($o);
  return ORIGENES_INC[$o] ?? ($o !== '' ? ucfirst($o) : 'CRM');
}

/**
 * Urgentes al momento (03/12/2026). Cualquier incidencia abierta con urgencia
 * alta que todavía no se haya avisado → un correo a Rubén y a Fernando.
 * Se apunta en INC_URGENTES_AVISADAS; si baja de alta o se resuelve sale de
 * la lista, y si vuelve a ser urgente se avisa otra vez. La primera vez solo
 * se apuntan las que ya había (esas van en el resumen).
 */
function avisarUrgentesInc_(): array {
  $todas = leer_('INCIDENCIAS');
  $urg = array_values(array_filter($todas, fn($i) => (normal_($i['estado'] ?? '') ?: 'abierta') === 'abierta' && normal_($i['urgencia'] ?? '') === 'alta'));
  $ids = array_map(fn($i) => txt_($i['id']), $urg);
  $previa = prop_('INC_URGENTES_AVISADAS');
  if ($previa === null || $previa === '' || $previa === false) { setProp_('INC_URGENTES_AVISADAS', aJson_($ids)); return ['sembradas' => count($ids)]; }
  $avisadas = json_decode((string)$previa, true) ?: [];
  $nuevas = array_values(array_filter($urg, fn($i) => !in_array(txt_($i['id']), $avisadas, true)));
  $enviadas = [];
  if ($nuevas) {
    $clientes = indexar_(leer_('CLIENTES'));
    $usuarios = indexar_(leer_('USUARIOS'));
    foreach ($nuevas as $i) {
      $p = incidenciaPublica_($i, $clientes, $usuarios);
      $donde = implode(' · ', array_filter([$p['direccion'], $p['cliente']]));
      $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#242422;max-width:640px">'
        . '<div style="background:#c0392b;color:#fff;padding:10px 14px;border-radius:6px 6px 0 0;font-weight:bold">INCIDENCIA URGENTE · ' . escInc_($p['id']) . '</div>'
        . '<div style="border:1px solid #e3e6dc;border-top:0;padding:14px;border-radius:0 0 6px 6px">'
        . '<p style="font-size:16px;margin:0 0 8px"><b>' . escInc_($p['titulo']) . '</b></p>'
        . ($donde !== '' ? '<p style="margin:4px 0"><b>Cliente:</b> ' . escInc_($donde) . '</p>' : '')
        . '<p style="margin:4px 0"><b>Entrada:</b> ' . escInc_(origenInc_($p['origen'])) . ($p['creado_por'] ? ' · la abrió ' . escInc_($p['creado_por']) : '') . ' · ' . escInc_(substr($p['creado'] ?: $p['fecha'], 0, 16)) . '</p>'
        . ($p['detalle'] !== '' ? '<p style="margin:10px 0;white-space:pre-wrap;background:#f6f7f2;padding:8px 10px;border-radius:6px">' . escInc_($p['detalle']) . '</p>' : '')
        . ($p['actualizacion'] !== '' ? '<p style="margin:4px 0"><b>Última actualización:</b> ' . escInc_($p['actualizacion']) . '</p>' : '')
        . '<p style="margin:14px 0 0"><a href="' . URL_INCIDENCIAS . '" style="background:#242422;color:#B4FA1E;padding:8px 14px;border-radius:6px;text-decoration:none;font-weight:bold">Abrir en el CRM</a></p>'
        . '</div></div>';
      $txt = "INCIDENCIA URGENTE · {$p['id']}\n\n{$p['titulo']}\n" . ($donde !== '' ? "Cliente: $donde\n" : '') . 'Entrada: ' . origenInc_($p['origen']) . "\n\n" . $p['detalle'] . "\n\n" . URL_INCIDENCIAS;
      try {
        correo_(['to' => implode(',', CORREOS_URGENTES_INC), 'subject' => '🔴 Incidencia urgente · ' . mb_substr($p['titulo'], 0, 90),
          'body' => $txt, 'htmlBody' => $html, 'name' => 'CRM Zero Wattios']);
        $enviadas[] = $p['id'];
      } catch (Throwable $e) { error_log('CRM incidencia urgente ' . $p['id'] . ': ' . $e->getMessage()); }
    }
  }
  /* Quedan apuntadas las urgentes abiertas que ya se avisaron (las que fallaron se reintentan en el próximo tic). */
  $quedan = array_values(array_filter($ids, fn($id) => in_array($id, $avisadas, true) || in_array($id, $enviadas, true)));
  setProp_('INC_URGENTES_AVISADAS', aJson_($quedan));
  return $enviadas ? ['avisadas' => $enviadas] : [];
}

/**
 * Resumen de incidencias por correo a Fernando (08:00, 14:30 y 18:30).
 * Abiertas por urgencia (alta, media, baja) y dentro la más antigua arriba,
 * más las resueltas desde el resumen anterior.
 */
function resumenIncidencias_(string $momento = ''): array {
  $clientes = indexar_(leer_('CLIENTES'));
  $usuarios = indexar_(leer_('USUARIOS'));
  $todas = array_map(fn($i) => incidenciaPublica_($i, $clientes, $usuarios), leer_('INCIDENCIAS'));
  $abiertas = ordenarIncidencias_(array_values(array_filter($todas, fn($i) => $i['estado'] === 'abierta')));
  $desde = prop_('INC_ULTIMO_RESUMEN') ?: date('Y-m-d H:i:s', strtotime(ahora_()) - 86400);
  $resueltas = array_values(array_filter($todas, fn($i) => $i['estado'] === 'resuelta' && strcmp($i['resuelta'], $desde) > 0));
  $nuevas = array_values(array_filter($abiertas, fn($i) => strcmp($i['creado'], $desde) > 0));
  $por = ['alta' => [], 'media' => [], 'baja' => []];
  foreach ($abiertas as $i) $por[$i['urgencia']][] = $i;
  $hora = $momento ?: substr(ahora_(), 11, 5);
  $col = ['alta' => ['#c0392b', 'URGENTES'], 'media' => ['#e0a800', 'MEDIA'], 'baja' => ['#3b82f6', 'BAJA']];

  $fila = function (array $i) use ($desde): string {
    $donde = implode(' · ', array_filter([$i['direccion'], $i['cliente']]));
    $nueva = strcmp($i['creado'], $desde) > 0;
    return '<tr><td style="padding:8px 6px;border-bottom:1px solid #e3e6dc;vertical-align:top">'
      . '<b>' . escInc_($i['titulo']) . '</b>' . ($nueva ? ' <span style="background:#B4FA1E;color:#242422;font-size:11px;padding:1px 6px;border-radius:8px">NUEVA</span>' : '')
      . ($donde !== '' ? '<br><span style="color:#6B6B66">' . escInc_($donde) . '</span>' : '')
      . ($i['actualizacion'] !== '' ? '<br><span style="font-size:13px">↳ ' . escInc_(mb_substr($i['actualizacion'], 0, 220)) . '</span>' : '')
      . '</td><td style="padding:8px 6px;border-bottom:1px solid #e3e6dc;vertical-align:top;white-space:nowrap;font-size:13px;color:#6B6B66">'
      . escInc_($i['id']) . '<br>' . $i['dias'] . ' día' . ($i['dias'] === 1 ? '' : 's') . '<br>' . escInc_(origenInc_($i['origen']))
      . ($i['responsable'] ? '<br>' . escInc_($i['responsable']) : '') . '</td></tr>';
  };

  $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#242422;max-width:720px">'
    . '<div style="background:#242422;color:#B4FA1E;padding:12px 14px;border-radius:6px;font-weight:bold;font-size:16px">Incidencias · ' . escInc_(fechaLarga_(hoyISO_())) . ' · ' . escInc_($hora) . '</div>'
    . '<p style="margin:12px 0">' . (count($abiertas)
        ? '<b>' . count($abiertas) . '</b> abierta' . (count($abiertas) === 1 ? '' : 's') . ': <b style="color:#c0392b">' . count($por['alta']) . ' urgente' . (count($por['alta']) === 1 ? '' : 's') . '</b>, ' . count($por['media']) . ' media, ' . count($por['baja']) . ' baja.'
        : 'No hay incidencias abiertas. 👍')
    . ' Desde el resumen anterior: ' . count($nuevas) . ' nueva' . (count($nuevas) === 1 ? '' : 's') . ' y ' . count($resueltas) . ' resuelta' . (count($resueltas) === 1 ? '' : 's') . '.</p>';
  foreach ($por as $k => $lista) {
    if (!$lista) continue;
    $html .= '<h3 style="margin:18px 0 4px;color:' . $col[$k][0] . ';font-size:14px;border-bottom:2px solid ' . $col[$k][0] . ';padding-bottom:4px">' . $col[$k][1] . ' (' . count($lista) . ')</h3>'
      . '<table style="width:100%;border-collapse:collapse">' . implode('', array_map($fila, $lista)) . '</table>';
  }
  if ($resueltas) {
    $html .= '<h3 style="margin:18px 0 4px;color:#5E8C00;font-size:14px;border-bottom:2px solid #5E8C00;padding-bottom:4px">RESUELTAS DESDE EL ÚLTIMO RESUMEN (' . count($resueltas) . ')</h3><ul style="margin:6px 0;padding-left:18px">'
      . implode('', array_map(fn($i) => '<li><b>' . escInc_($i['titulo']) . '</b>' . ($i['cliente'] ? ' · ' . escInc_($i['cliente']) : '') . ($i['solucion'] ? '<br><span style="font-size:13px;color:#6B6B66">' . escInc_(mb_substr($i['solucion'], 0, 200)) . '</span>' : '') . '</li>', $resueltas)) . '</ul>';
  }
  $html .= '<p style="margin:18px 0 0"><a href="' . URL_INCIDENCIAS . '" style="background:#242422;color:#B4FA1E;padding:8px 14px;border-radius:6px;text-decoration:none;font-weight:bold">Abrir incidencias en el CRM</a></p>'
    . '<p style="font-size:12px;color:#6B6B66;margin-top:14px">Resumen automático del CRM (08:00, 14:30 y 18:30). Las urgentes además llegan al momento a Rubén y a Fernando.</p></div>';

  $txt = "Incidencias · $hora\n" . count($abiertas) . ' abiertas (' . count($por['alta']) . ' urgentes, ' . count($por['media']) . ' media, ' . count($por['baja']) . " baja)\n\n";
  foreach ($por as $k => $lista) foreach ($lista as $i) $txt .= '[' . strtoupper($k) . '] ' . $i['titulo'] . ($i['cliente'] ? ' · ' . $i['cliente'] : '') . ' · ' . $i['dias'] . " d\n";
  $txt .= "\n" . URL_INCIDENCIAS;

  $asunto = (count($por['alta']) ? '🔴 ' . count($por['alta']) . ' urgente' . (count($por['alta']) === 1 ? '' : 's') . ' · ' : '')
    . 'Incidencias ' . $hora . ' · ' . count($abiertas) . ' abierta' . (count($abiertas) === 1 ? '' : 's');
  correo_(['to' => CORREO_RESUMEN_INC, 'subject' => $asunto, 'body' => $txt, 'htmlBody' => $html, 'name' => 'CRM Zero Wattios']);
  setProp_('INC_ULTIMO_RESUMEN', ahora_());
  return ['abiertas' => count($abiertas), 'alta' => count($por['alta']), 'resueltas' => count($resueltas)];
}

function bitacoraInc_($v): array {
  if (is_array($v)) return $v;
  $s = txt_($v);
  if ($s === '') return [];
  $j = json_decode($s, true);
  return is_array($j) ? $j : [];
}

function incidenciaPublica_(array $i, array $clientes, array $usuarios): array {
  $cli = $clientes[(string)($i['cliente_id'] ?? '')] ?? [];
  $nom = fn($id) => txt_($usuarios[txt_($id)]['nombre'] ?? '');
  $bit = array_map(fn($b) => [
    'fecha' => txt_($b['fecha'] ?? ''), 'usuario_id' => txt_($b['usuario_id'] ?? ''),
    'quien' => $nom($b['usuario_id'] ?? '') ?: 'Sistema', 'texto' => txt_($b['texto'] ?? ''), 'tipo' => txt_($b['tipo'] ?? 'nota')
  ], bitacoraInc_($i['bitacora'] ?? ''));
  $estado = normal_($i['estado'] ?? '') ?: 'abierta';
  $creado = txt_($i['creado'] ?? '');
  $fin = $estado === 'resuelta' && txt_($i['resuelta'] ?? '') !== '' ? substr(txt_($i['resuelta']), 0, 10) : hoyISO_();
  $desde = substr(txt_($i['fecha'] ?? '') ?: $creado, 0, 10);
  $dias = $desde !== '' ? max(0, (int)floor((strtotime($fin) - strtotime($desde)) / 86400)) : 0;
  return [
    'id' => txt_($i['id'] ?? ''), 'creado' => $creado, 'creado_por' => $nom($i['creado_por'] ?? ''),
    'fecha' => txt_($i['fecha'] ?? '') ?: substr($creado, 0, 10),
    'titulo' => txt_($i['titulo'] ?? ''), 'detalle' => txt_($i['detalle'] ?? ''),
    'cliente_id' => txt_($i['cliente_id'] ?? ''), 'cliente' => txt_($cli['nombre'] ?? ''), 'direccion' => txt_($cli['direccion'] ?? ''),
    'urgencia' => in_array(normal_($i['urgencia'] ?? ''), URGENCIAS_INC, true) ? normal_($i['urgencia']) : 'media',
    'estado' => $estado, 'responsable_id' => txt_($i['responsable_id'] ?? ''), 'responsable' => $nom($i['responsable_id'] ?? ''),
    'actualizacion' => txt_($i['actualizacion'] ?? ''), 'actualizado' => txt_($i['modificado'] ?? ''),
    'solucion' => txt_($i['solucion'] ?? ''), 'resuelta' => txt_($i['resuelta'] ?? ''), 'resuelta_por' => $nom($i['resuelta_por'] ?? ''),
    'origen' => txt_($i['origen'] ?? ''), 'origen_id' => txt_($i['origen_id'] ?? ''),
    'dias' => $dias, 'bitacora' => array_reverse($bit)
  ];
}

/** Abiertas primero; dentro, lo más urgente y, a igual urgencia, lo más antiguo. */
function ordenarIncidencias_(array $lista, string $orden = 'urgencia'): array {
  $peso = ['alta' => 0, 'media' => 1, 'baja' => 2];
  return ordenar_($lista, function ($a, $b) use ($peso, $orden) {
    if ($a['estado'] !== $b['estado']) return $a['estado'] === 'abierta' ? -1 : 1;
    if ($a['estado'] === 'resuelta') return strcmp($b['resuelta'], $a['resuelta']);
    $fa = $a['fecha'] . ' ' . $a['creado']; $fb = $b['fecha'] . ' ' . $b['creado'];
    if ($orden === 'recientes') return strcmp($fb, $fa);
    if ($orden === 'antiguas') return strcmp($fa, $fb);
    $u = ($peso[$a['urgencia']] ?? 1) - ($peso[$b['urgencia']] ?? 1);
    return $u !== 0 ? $u : strcmp($fa, $fb);
  });
}

function accIncidencias_(array $u, array $p): array {
  asegurarHoja_('INCIDENCIAS');
  $clientes = indexar_(leer_('CLIENTES'));
  $usuarios = indexar_(leer_('USUARIOS'));
  $dir = esDireccionInc_($u);
  $ver = normal_($p['ver'] ?? '') ?: 'abiertas';
  $todas = array_map(fn($i) => incidenciaPublica_($i, $clientes, $usuarios),
    array_values(array_filter(leer_('INCIDENCIAS'), fn($i) => veIncidencia_($u, $i, $clientes))));
  $abiertas = array_values(array_filter($todas, fn($i) => $i['estado'] === 'abierta'));
  $lista = $ver === 'todas' ? $todas : array_values(array_filter($todas, fn($i) => $i['estado'] === ($ver === 'resueltas' ? 'resuelta' : 'abierta')));
  $mes = substr(hoyISO_(), 0, 7);
  return ['ok' => true, 'direccion' => $dir, 'puede_resolver' => puedeResolverInc_($u), 'incidencias' => ordenarIncidencias_($lista, normal_($p['orden'] ?? '') ?: 'urgencia'),
    'cuentas' => [
      'abiertas' => count($abiertas),
      'alta' => count(array_filter($abiertas, fn($i) => $i['urgencia'] === 'alta')),
      'viejas' => count(array_filter($abiertas, fn($i) => $i['dias'] > 7)),
      'resueltas_mes' => count(array_filter($todas, fn($i) => $i['estado'] === 'resuelta' && substr($i['resuelta'], 0, 7) === $mes))
    ],
    'responsables' => !$dir ? [] : array_values(array_map(fn($x) => ['id' => $x['id'], 'nombre' => $x['nombre']],
      array_filter(leer_('USUARIOS'), fn($x) => normal_($x['activo'] ?? 'si') !== 'no' && in_array($x['rol'] ?? '', ['admin', 'superadmin', 'comercial'], true) && txt_($x['nombre'] ?? '') !== 'Superadmin')))];
}

/**
 * Crea o cambia una incidencia. Lo que llega en «nota» se apunta en la
 * bitácora y pasa a ser la última actualización. Con estado «resuelta» hace
 * falta «solucion» (o una nota que la explique).
 */
function accGuardarIncidencia_(array $u, array $p): array {
  $r = guardarIncidenciaInterna_($u, $p);
  if (!empty($r['ok'])) { try { avisarUrgentesInc_(); } catch (Throwable $e) { error_log('CRM urgentes: ' . $e->getMessage()); } }
  return $r;
}

function guardarIncidenciaInterna_(array $u, array $p): array {
  asegurarHoja_('INCIDENCIAS');
  $dir = esDireccionInc_($u);
  $d = is_array($p['incidencia'] ?? null) ? $p['incidencia'] : [];
  /* Captadores y comerciales: sin responsable ni reabrir. 03/12/2026 (Nando): «los captadores las
     pueden dar por resueltas metiendo el motivo» y «los comerciales también». */
  if (!$dir) {
    unset($d['responsable_id']);
    if (array_key_exists('estado', $d) && normal_($d['estado']) === 'resuelta' && !puedeResolverInc_($u)) return ['ok' => false, 'error' => 'No puedes darla por resuelta. Apunta la actualización.'];
    if (!puedeResolverInc_($u)) unset($d['solucion']);
  }
  $todas = leer_('INCIDENCIAS');
  $actual = null;
  if (txt_($d['id'] ?? '') !== '') {
    foreach ($todas as $i) if (txt_($i['id']) === txt_($d['id'])) { $actual = $i; break; }
    if (!$actual) return ['ok' => false, 'error' => 'Esa incidencia ya no existe.'];
    if (!$dir && !veIncidencia_($u, $actual, indexar_(leer_('CLIENTES')))) return ['ok' => false, 'error' => 'Esa incidencia no es de tus clientes.'];
    if (!$dir && array_key_exists('estado', $d) && (normal_($actual['estado'] ?? '') ?: 'abierta') !== 'abierta') return ['ok' => false, 'error' => 'Reabrirla es cosa de dirección.'];
  } elseif (txt_($d['origen'] ?? '') !== '' && txt_($d['origen_id'] ?? '') !== '') {
    foreach ($todas as $i) {
      if (normal_($i['origen'] ?? '') === normal_($d['origen']) && txt_($i['origen_id'] ?? '') === txt_($d['origen_id'])) { $actual = $i; break; }
    }
  }

  $cambios = [];
  foreach (['titulo', 'detalle', 'cliente_id', 'urgencia', 'responsable_id', 'fecha', 'origen', 'origen_id'] as $c) {
    if (array_key_exists($c, $d)) $cambios[$c] = txt_($d[$c]);
  }
  if (isset($cambios['urgencia'])) {
    $cambios['urgencia'] = normal_($cambios['urgencia']);
    if (!in_array($cambios['urgencia'], URGENCIAS_INC, true)) return ['ok' => false, 'error' => 'La urgencia es alta, media o baja.'];
  }
  if (($cambios['cliente_id'] ?? '') !== '') {
    $cliX = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cambios['cliente_id']));
    if (!$cliX) return ['ok' => false, 'error' => 'Ese cliente no existe.'];
    if (!$dir && !veCliente_($u, $cliX)) return ['ok' => false, 'error' => 'Ese cliente no es tuyo.'];
  }

  $bit = bitacoraInc_($actual['bitacora'] ?? '');
  $nota = trim(txt_($d['nota'] ?? ''));
  $estadoAntes = $actual ? (normal_($actual['estado'] ?? '') ?: 'abierta') : '';
  $estado = array_key_exists('estado', $d) ? normal_($d['estado']) : ($estadoAntes ?: 'abierta');
  if (!in_array($estado, ESTADOS_INC, true)) return ['ok' => false, 'error' => 'El estado es abierta o resuelta.'];

  if ($estado === 'resuelta' && $estadoAntes !== 'resuelta') {
    $sol = trim(txt_($d['solucion'] ?? '')) ?: $nota;
    if ($sol === '') return ['ok' => false, 'error' => 'Escribe cómo se ha solucionado antes de darla por resuelta.'];
    $cambios['estado'] = 'resuelta';
    $cambios['solucion'] = trozo_($sol, 0, 1000);
    $cambios['resuelta'] = ahora_();
    $cambios['resuelta_por'] = $u['id'] ?? '';
    $cambios['actualizacion'] = trozo_('Resuelta: ' . $sol, 0, 1000);
    $bit[] = ['fecha' => ahora_(), 'usuario_id' => $u['id'] ?? '', 'texto' => trozo_($sol, 0, 1000), 'tipo' => 'resuelta'];
  } elseif ($estado === 'abierta' && $estadoAntes === 'resuelta') {
    $cambios['estado'] = 'abierta';
    $cambios['resuelta'] = ''; $cambios['resuelta_por'] = ''; $cambios['solucion'] = '';
    $txt = $nota !== '' ? $nota : 'Reabierta';
    $cambios['actualizacion'] = trozo_($txt, 0, 1000);
    $bit[] = ['fecha' => ahora_(), 'usuario_id' => $u['id'] ?? '', 'texto' => trozo_($txt, 0, 1000), 'tipo' => 'reabierta'];
  } elseif ($nota !== '') {
    $cambios['actualizacion'] = trozo_($nota, 0, 1000);
    $bit[] = ['fecha' => ahora_(), 'usuario_id' => $u['id'] ?? '', 'texto' => trozo_($nota, 0, 1000), 'tipo' => 'nota'];
  }
  if (count($bit) > LARGO_BITACORA) $bit = array_slice($bit, -LARGO_BITACORA);
  $cambios['bitacora'] = json_encode($bit, JSON_UNESCAPED_UNICODE);
  $cambios['modificado'] = ahora_();
  $cambios['modificado_por'] = $u['id'] ?? '';

  if ($actual) {
    $r = actualizar_('INCIDENCIAS', $actual['id'], $cambios);
    registrar_($u, ($cambios['estado'] ?? '') === 'resuelta' ? 'resolver_incidencia' : 'editar_incidencia', 'INCIDENCIAS', $actual['id'],
      trozo_($nota ?: ($cambios['solucion'] ?? ''), 0, 200));
    return ['ok' => true, 'incidencia' => incidenciaPublica_($r ?? array_merge($actual, $cambios), indexar_(leer_('CLIENTES')), indexar_(leer_('USUARIOS')))];
  }

  if (txt_($cambios['titulo'] ?? '') === '') return ['ok' => false, 'error' => 'La incidencia necesita un título.'];
  $cambios['urgencia'] = $cambios['urgencia'] ?? 'media';
  $cambios['estado'] = $cambios['estado'] ?? 'abierta';
  $cambios['fecha'] = ($cambios['fecha'] ?? '') !== '' ? substr($cambios['fecha'], 0, 10) : hoyISO_();
  $cambios['creado'] = ahora_();
  $cambios['creado_por'] = $u['id'] ?? '';
  $nueva = insertar_('INCIDENCIAS', $cambios);
  registrar_($u, 'alta_incidencia', 'INCIDENCIAS', $nueva['id'], trozo_($cambios['titulo'], 0, 200));
  return ['ok' => true, 'incidencia' => incidenciaPublica_($nueva, indexar_(leer_('CLIENTES')), indexar_(leer_('USUARIOS')))];
}

/** Darla por resuelta: id + cómo se ha solucionado. */
function accResolverIncidencia_(array $u, array $p): array {
  return accGuardarIncidencia_($u, ['incidencia' => ['id' => txt_($p['id'] ?? ''), 'estado' => 'resuelta', 'solucion' => txt_($p['solucion'] ?? '')]]);
}

/**
 * Avisar de una incidencia (03/11/2026). Cualquier usuario del CRM
 * (comerciales y captadores incluidos) puede dar de alta una incidencia,
 * pero no ve el listado ni puede tocar las que ya existen: solo se crea
 * una nueva con qué pasa, urgencia, cliente y detalle, y se le devuelve el
 * número. La gestión sigue siendo de dirección.
 */
function accGuardarAvisoIncidencia_(array $u, array $p): array {
  asegurarHoja_('INCIDENCIAS');
  $d = is_array($p['incidencia'] ?? null) ? $p['incidencia'] : [];
  $titulo = trim(txt_($d['titulo'] ?? ''));
  if ($titulo === '') return ['ok' => false, 'error' => 'Escribe qué pasa.'];
  $urg = normal_($d['urgencia'] ?? '') ?: 'media';
  if (!in_array($urg, URGENCIAS_INC, true)) return ['ok' => false, 'error' => 'La urgencia es alta, media o baja.'];
  $cli = txt_($d['cliente_id'] ?? '');
  if ($cli !== '' && !buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cli))) return ['ok' => false, 'error' => 'Ese cliente no existe.'];
  $ahora = ahora_();
  $nueva = insertar_('INCIDENCIAS', [
    'titulo' => mb_substr($titulo, 0, 300), 'detalle' => mb_substr(txt_($d['detalle'] ?? ''), 0, 3000),
    'cliente_id' => $cli, 'urgencia' => $urg, 'estado' => 'abierta', 'fecha' => hoyISO_(),
    'origen' => 'aviso', 'bitacora' => '[]', 'creado' => $ahora, 'creado_por' => $u['id'] ?? '',
    'modificado' => $ahora, 'modificado_por' => $u['id'] ?? ''
  ]);
  registrar_($u, 'alta_incidencia', 'INCIDENCIAS', $nueva['id'], mb_substr($titulo, 0, 200));
  if ($urg === 'alta') { try { avisarUrgentesInc_(); } catch (Throwable $e) { error_log('CRM urgentes: ' . $e->getMessage()); } }
  return ['ok' => true, 'id' => $nueva['id']];
}
