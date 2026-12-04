<?php
/**
 * cumpleanos.php — Aviso de cumpleaños de los clientes (04/12/2026, Nando).
 *
 * «Avísame de cuándo son los cumpleaños de los clientes 3 días antes para que podamos mandarles
 * una felicitación por email. Lo obtendrás de su DNI o fecha de nacimiento. Esto se lo avisarás a Rubén solo.»
 *
 * - La fecha sale de CLIENTES.fecha_nacimiento; si está vacía, de una fecha escrita junto al DNI
 *   (en la ficha técnica el campo es «DNI / fecha de nacimiento») o en los datos de la ficha del proyecto.
 * - Cada mañana (09:10) un correo SOLO a Rubén con los clientes que cumplen años dentro de 3 días
 *   (y los de 0-2 días que no se hubieran avisado aún). Nunca se escribe al cliente: la felicitación la manda el equipo.
 */

require_once __DIR__ . '/base.php';

const CUMPLE_DIAS_ANTES = 3;
const CUMPLE_EMAIL_DESTINO = 'rubenleon@zerowattios.com';
const K_CUMPLE_AVISADOS = 'cumple_avisados';

/** Lee una fecha de nacimiento de un texto libre: 1985-03-07, 07/03/1985, 7-3-85, 07.03.1985. Devuelve Y-m-d o ''. */
function fechaNacimientoTexto_(string $t): string {
  $t = trim($t);
  if ($t === '') return '';
  if (preg_match('~\b(19\d\d|20\d\d)-(\d{1,2})-(\d{1,2})\b~', $t, $m)) [$a, $me, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
  elseif (preg_match('~\b(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})\b~', $t, $m)) {
    [$d, $me, $a] = [(int)$m[1], (int)$m[2], (int)$m[3]];
    if ($a < 100) $a += ($a > (int)date('y') ? 1900 : 2000);
  } else return '';
  $hoy = (int)date('Y');
  if (!checkdate($me, $d, $a) || $a < 1900 || $a > $hoy - 16) return '';
  return sprintf('%04d-%02d-%02d', $a, $me, $d);
}

/** Fecha de nacimiento del cliente (Y-m-d) y de dónde sale. */
function nacimientoCliente_(array $c, array $fichas): array {
  $f = fechaNacimientoTexto_(txt_($c['fecha_nacimiento'] ?? ''));
  if ($f) return [$f, 'ficha del cliente'];
  $f = fechaNacimientoTexto_(txt_($c['dni'] ?? ''));
  if ($f) return [$f, 'junto al DNI'];
  foreach ($fichas[txt_($c['id'])] ?? [] as $texto) {
    $j = json_decode($texto, true);
    if (!is_array($j)) continue;
    foreach (['fecha_nacimiento', 'nacimiento', 'dni'] as $k) {
      $f = fechaNacimientoTexto_(txt_(is_scalar($j[$k] ?? null) ? $j[$k] : ''));
      if ($f) return [$f, 'ficha técnica'];
    }
  }
  return ['', ''];
}

/** Días que faltan para el próximo cumpleaños (0 = hoy). El 29/02 se celebra el 28/02 en años no bisiestos. */
function diasHastaCumple_(string $nac, string $hoy): array {
  [$a, $m, $d] = array_map('intval', explode('-', $nac));
  $h = new DateTime($hoy);
  $anio = (int)$h->format('Y');
  for ($i = 0; $i < 2; $i++) {
    $y = $anio + $i;
    $dd = ($m === 2 && $d === 29 && !checkdate(2, 29, $y)) ? 28 : $d;
    $c = new DateTime(sprintf('%04d-%02d-%02d', $y, $m, $dd));
    if ($c >= $h) return [(int)$h->diff($c)->days, $c->format('Y-m-d'), $y - $a];
  }
  return [999, '', 0];
}

/** Clientes con cumpleaños en los próximos $dias días. */
function proximosCumpleanos_(string $hoy, int $dias): array {
  $fichas = [];
  foreach (leer_('PROYECTOS') as $p) { $t = txt_($p['descripcion'] ?? ''); if ($t !== '' && $t[0] === '{') $fichas[txt_($p['cliente_id'])][] = $t; }
  $nombres = []; foreach (leer_('USUARIOS') as $x) $nombres[txt_($x['id'])] = txt_($x['nombre']);
  $lista = [];
  foreach (leer_('CLIENTES') as $c) {
    if (in_array(normal_($c['estado'] ?? ''), ['descartado', 'duplicado'], true)) continue;
    [$nac, $origen] = nacimientoCliente_($c, $fichas);
    if (!$nac) continue;
    [$falta, $dia, $edad] = diasHastaCumple_($nac, $hoy);
    if ($falta > $dias) continue;
    $lista[] = ['cliente_id' => $c['id'], 'nombre' => txt_($c['nombre']), 'email' => txt_($c['email']), 'telefono' => txt_($c['telefono']),
      'municipio' => txt_($c['municipio']), 'estado' => txt_($c['estado']), 'comercial' => $nombres[txt_($c['comercial_id'])] ?? '',
      'nacimiento' => $nac, 'origen' => $origen, 'dia' => $dia, 'faltan' => $falta, 'cumple' => $edad];
  }
  usort($lista, fn($a, $b) => $a['faltan'] <=> $b['faltan'] ?: strcmp($a['nombre'], $b['nombre']));
  return $lista;
}

function htmlCumpleanos_(array $lista): string {
  $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
  $filas = '';
  foreach ($lista as $x) {
    $d = new DateTime($x['dia']);
    $cuando = $x['faltan'] === 0 ? '<b>hoy</b>' : ($x['faltan'] === 1 ? 'mañana' : 'en ' . $x['faltan'] . ' días');
    $filas .= '<tr><td style="padding:8px;border-bottom:1px solid #e2e3dc"><b>' . htmlspecialchars($x['nombre']) . '</b><br><span style="color:#6B6B66;font-size:12px">'
      . htmlspecialchars(implode(' · ', array_filter([$x['municipio'], $x['comercial'] ? 'comercial: ' . $x['comercial'] : '']))) . '</span></td>'
      . '<td style="padding:8px;border-bottom:1px solid #e2e3dc">' . $dias[(int)$d->format('w')] . ' ' . $d->format('d/m') . '<br><span style="color:#6B6B66;font-size:12px">' . $cuando . ' · cumple ' . $x['cumple'] . '</span></td>'
      . '<td style="padding:8px;border-bottom:1px solid #e2e3dc">' . ($x['email'] ? htmlspecialchars($x['email']) : '<span style="color:#b00">sin correo</span>')
      . ($x['telefono'] ? '<br><span style="color:#6B6B66;font-size:12px">' . htmlspecialchars($x['telefono']) . '</span>' : '') . '</td></tr>';
  }
  return '<div style="font-family:Arial,sans-serif;color:#242422;max-width:640px">'
    . '<h2 style="margin:0 0 6px">🎂 Cumpleaños de clientes</h2>'
    . '<p style="margin:0 0 14px;color:#55554f">Para mandarles la felicitación por correo el día de su cumpleaños.</p>'
    . '<table style="border-collapse:collapse;width:100%;font-size:14px"><tr style="background:#242422;color:#B4FA1E;text-align:left">'
    . '<th style="padding:8px">Cliente</th><th style="padding:8px">Cumpleaños</th><th style="padding:8px">Contacto</th></tr>' . $filas . '</table>'
    . '<p style="color:#6B6B66;font-size:12px;margin-top:14px">Aviso automático del CRM, solo para ti.</p></div>';
}

/** Lo que ejecuta cron.php cada mañana. Opciones: simular, hoy. */
function avisoCumpleanos_(array $op = []): array {
  $hoy = txt_($op['hoy'] ?? '') ?: hoyISO_();
  $avisados = leerProp_(K_CUMPLE_AVISADOS, []);
  if (!is_array($avisados)) $avisados = [];
  $nuevos = array_values(array_filter(proximosCumpleanos_($hoy, CUMPLE_DIAS_ANTES),
    fn($x) => empty($avisados[$x['cliente_id'] . '#' . $x['dia']])));
  if (!$nuevos) return ['ok' => true, 'enviado' => false, 'clientes' => []];
  $n = count($nuevos);
  $correo = ['to' => CUMPLE_EMAIL_DESTINO, 'name' => 'CRM · ZERO WATTIOS',
    'subject' => '🎂 ' . ($n === 1 ? 'Cumpleaños de ' . $nuevos[0]['nombre'] : $n . ' cumpleaños de clientes') . ' en los próximos días',
    'htmlBody' => htmlCumpleanos_($nuevos)];
  $res = ['ok' => true, 'para' => CUMPLE_EMAIL_DESTINO, 'asunto' => $correo['subject'],
    'clientes' => array_map(fn($x) => $x['nombre'] . ' · ' . $x['dia'] . ' (' . $x['origen'] . ')', $nuevos)];
  if (!empty($op['simular'])) return $res + ['enviado' => false, 'simulado' => true];
  correo_($correo);
  foreach ($nuevos as $x) $avisados[$x['cliente_id'] . '#' . $x['dia']] = $hoy;
  foreach (array_keys($avisados) as $k) if (diasEntre_($avisados[$k], $hoy) > 400) unset($avisados[$k]);
  guardarProp_(K_CUMPLE_AVISADOS, $avisados ?: new stdClass());
  return $res + ['enviado' => true];
}

/** Dirección: próximos cumpleaños (por defecto 30 días) y, con simular=false, mandar ya el aviso pendiente. */
function accCumpleanos_(array $u, array $p): array {
  if (empty(permisos_($u)['editarTodo'])) return ['ok' => false, 'error' => 'Solo dirección.'];
  if (array_key_exists('simular', $p)) return avisoCumpleanos_(['simular' => $p['simular'] !== false]);
  return ['ok' => true, 'proximos' => proximosCumpleanos_(hoyISO_(), max(1, min(366, (int)($p['dias'] ?? 30))))];
}
