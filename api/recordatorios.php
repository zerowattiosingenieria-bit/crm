<?php
/**
 * CRM · ZERO WATTIOS
 * recordatorios.php (= 23_Recordatorios.gs) — «Eso también va en el CRM» (02/11/2026).
 *
 * Orden de Nando: desde el 03/11/2026 comerciales y captadores lo apuntan
 * todo en el CRM. Cuando se les olvida algo, o lo ponen en otro sitio
 * (WhatsApp, Trello, un correo) y no en el CRM, les llega un correo que se
 * lo recuerda. Solo a comerciales y captadores; dirección no recibe nada.
 *
 *  - Los agentes, al leer WhatsApp, Trello o el correo, apuntan con
 *    recordarCRM lo que alguien ha puesto fuera y no está en el CRM.
 *  - Dos veces al día (13:30 y 19:30, lunes a viernes) sale UN correo por
 *    persona con todo lo suyo. A las 19:30 se añade además lo que se ha
 *    quedado a medias: visitas sin resultado, sentadas sin proyecto pedido,
 *    propuestas listas sin enviar, fichas sin teléfono o dirección y el
 *    parte del día sin mandar.
 *  - Lo mismo no se repite antes de 3 días. Se apaga con avisos_crm = no.
 *  - 04/12/2026 (Nando): a las 19:30, al captador, los clientes con los que nos sentamos hace
 *    una semana para que les llame al día siguiente; al comercial, a los 3 días de la sentada,
 *    que mande el proyecto si no está marcado como enviado.
 *
 * 03/12/2026 (Nando): en ese mismo correo, a cada captador y comercial,
 * «el día que van a llegar los materiales tanto de aerotermia como de
 * fotovoltaica, los cambios que se realizan en cada uno de sus clientes y
 * cuándo se tiene previsión de instalar» — y avisarles si algo cambia.
 *  - Fechas: GANTT_EVENTOS (volcado del calendario FECHAS AEROTERMIA Y
 *    FOTOVOLTAICA: material / instalación / finalizar por especialidad) y,
 *    si no hay evento, la fecha prevista de la operación.
 *  - A las 19:30 va la lista completa de sus obras en marcha; a las 13:30
 *    y a las 19:30, los cambios desde el último correo (fechas, estado,
 *    incidencias abiertas o resueltas). Sin importes ni datos financieros.
 *  - Lo enviado se guarda en OBRAS_EQUIPO_FOTO para detectar los cambios.
 */

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/google.php';
/* WEB_CRM la define también resumen_semanal.php; por si este módulo se carga solo (cron.php). */
if (!defined('WEB_CRM')) define('WEB_CRM', 'https://crm.zerowattios.com/');

const K_COLA_RECORD = 'recordatorios_cola';
const K_ENVIADOS_RECORD = 'recordatorios_enviados';
const DIAS_REPETIR_RECORD = 3;
const ROLES_RECORD = ['comercial', 'captador'];
const DONDE_RECORD = ['whatsapp' => 'en WhatsApp', 'trello' => 'en Trello', 'correo' => 'por correo', 'otro' => 'fuera del CRM'];

function leerProp_(string $k, $defecto) {
  try { $v = prop_($k); return ($v !== null && $v !== '') ? deJson_($v, $defecto) : $defecto; } catch (Throwable $e) { return $defecto; }
}
function guardarProp_(string $k, $v): void { setProp_($k, aJson_($v)); }

function desdeRecordatorios_(): string { return txt_(config_()['recordatorios_desde'] ?? '') ?: '2026-11-03'; }

/**
 * Un agente (o dirección) apunta que alguien ha puesto algo fuera del CRM.
 * p: {usuario_id | usuario (nombre), que, donde, cliente, clave}
 */
function accRecordarCRM_(array $u, array $p): array {
  exigir_($u, 'editarTodo');
  $usuarios = leer_('USUARIOS');
  $quien = null;
  if (txt_($p['usuario_id'] ?? '') !== '') {
    foreach ($usuarios as $x) if (mismo_($x['id'], $p['usuario_id'])) { $quien = $x; break; }
  } else {
    foreach ($usuarios as $x) if (normal_($x['nombre']) === normal_($p['usuario'] ?? '') || normal_($x['usuario']) === normal_($p['usuario'] ?? '')) { $quien = $x; break; }
  }
  if (!$quien) return ['ok' => false, 'error' => 'No sé quién es esa persona.'];
  if (!in_array(normal_($quien['rol']), ROLES_RECORD, true)) return ['ok' => true, 'encolado' => false, 'motivo' => 'Solo se recuerda a comerciales y captadores.'];
  $que = trozo_($p['que'] ?? '', 0, 220);
  if ($que === '') return ['ok' => false, 'error' => 'Di qué falta por meter en el CRM.'];
  $clave = txt_($p['clave'] ?? '') ?: ('fuera|' . trozo_(normal_($que), 0, 80) . '|' . trozo_(normal_($p['cliente'] ?? ''), 0, 60));
  $cola = leerProp_(K_COLA_RECORD, []);
  if (!is_array($cola)) $cola = [];
  foreach ($cola as $x) {
    if (mismo_($x['usuario_id'] ?? '', $quien['id']) && ($x['clave'] ?? '') === $clave) return ['ok' => true, 'encolado' => false, 'motivo' => 'Ya estaba apuntado.'];
  }
  $cola[] = ['usuario_id' => $quien['id'], 'que' => $que, 'donde' => normal_($p['donde'] ?? '') ?: 'otro', 'cliente' => trozo_($p['cliente'] ?? '', 0, 120),
             'clave' => $clave, 'fecha' => ahora_()];
  guardarProp_(K_COLA_RECORD, array_values(array_slice($cola, -300)));
  registrar_($u, 'recordar_crm', 'USUARIOS', $quien['id'], $que);
  return ['ok' => true, 'encolado' => true];
}

/** Lo que cada comercial y captador ha dejado a medias en el CRM. */
function pendientesCRM_(string $hoy): array {
  $desde = desdeRecordatorios_();
  $C = indexar_(leer_('CLIENTES'), 'id');
  $P = []; foreach (leer_('PROYECTOS') as $x) $P[txt_($x['cliente_id'])] = $x;
  $fuera = [];
  $add = function ($uid, $clave, $texto, $como) use (&$fuera) {
    if (txt_($uid) === '') return;
    $uid = txt_($uid);
    if (!isset($fuera[$uid])) $fuera[$uid] = [];
    $fuera[$uid][] = ['clave' => $clave, 'texto' => $texto, 'como' => $como];
  };
  $nombre = fn($c) => $c ? implode(' · ', array_values(array_filter([txt_($c['direccion']), txt_($c['nombre'])], fn($s) => $s !== ''))) : '';
  $desdeYa = function ($f) use ($desde) { $d = trozo_($f, 0, 10); return $d !== '' && strcmp($d, $desde) >= 0; };
  $ddmmaaaa = fn($f) => implode('/', array_reverse(explode('-', $f)));

  /* 04/12/2026 (Nando): llamadas del captador tras la sentada y proyecto sin enviar a los 3 días. */
  $SEG = []; foreach (leer_('SEGUIMIENTO') as $x) $SEG[txt_($x['cliente_id'])][] = $x;
  $firmados = []; foreach (leer_('OPERACIONES') as $x) if (txt_($x['fecha_firma']) !== '' || txt_($x['fecha_contrato']) !== '') $firmados[txt_($x['cliente_id'])] = 1;
  $cerrado = fn($c) => !$c || in_array(normal_($c['estado'] ?? ''), ['ganado', 'perdido', 'ko', 'descartado'], true) || txt_($c['ko_motivo'] ?? '') !== '' || !empty($firmados[txt_($c['id'])]);

  foreach (leer_('CAPTACIONES') as $k) {
    $c = $C[txt_($k['cliente_id'])] ?? null;
    $f = trozo_($k['fecha'], 0, 10);
    $res = normal_(txt_($k['resultado']) !== '' ? $k['resultado'] : 'pendiente');
    /* Comercial: visita ya pasada sin resultado. */
    if (txt_($k['comercial_id']) !== '' && $desdeYa($f) && strcmp($f, $hoy) < 0 && $res === 'pendiente') {
      $add($k['comercial_id'], 'sinres|' . $k['id'], 'La visita del ' . $ddmmaaaa($f) . ' a ' . $nombre($c) . ' no tiene resultado.',
        'Ficha del cliente › + Apuntar › La visita (o pestaña Citas › Resultado).');
    }
    /* Comercial: sentada hace 2 días o más y el proyecto sin pedir. */
    $fr = trozo_($k['fecha_resultado'], 0, 10) ?: $f;
    if (txt_($k['comercial_id']) !== '' && ($res === 'sentada' || $res === 'potencial') && $desdeYa($fr) && diasEntre_($fr, $hoy) >= 2) {
      $pr = $P[txt_($k['cliente_id'])] ?? null;
      if (!$pr || in_array(normal_($pr['estado']), ['', 'borrador'], true)) {
        $add($k['comercial_id'], 'sinproy|' . $k['cliente_id'], 'Sentada en ' . $nombre($c) . ' sin proyecto pedido al ingeniero.',
          'Modo visita › Guardar y mandar al ingeniero (con al menos una foto).');
      }
    }
    /* Captador: a la semana de la sentada, llamar al cliente (del día 7 al 14, si sigue sin firmar
       y el captador no ha apuntado ya un contacto con él desde ese día). */
    if (txt_($k['captador_id']) !== '' && ($res === 'sentada' || $res === 'potencial') && $desdeYa($fr) && !$cerrado($c)) {
      $dias = diasEntre_($fr, $hoy);
      $d7 = sumarDias_($fr, 7);
      $yaLlamo = false;
      foreach ($SEG[txt_($k['cliente_id'])] ?? [] as $sg) {
        if (mismo_($sg['usuario_id'] ?? '', $k['captador_id']) && strcmp(trozo_($sg['fecha'], 0, 10), $d7) >= 0) { $yaLlamo = true; break; }
      }
      if ($dias >= 7 && $dias <= 14 && !$yaLlamo) {
        $add($k['captador_id'], 'llamar7|' . $k['id'], 'Llama mañana a ' . $nombre($c) . ': hace ' . $dias . ' días de la sentada (' . $ddmmaaaa($fr) . ') y aún no ha firmado. Pregúntale qué le pareció el proyecto y si tiene dudas.',
          'Ficha del cliente › + Apuntar › Llamada (con lo que te diga).');
      }
    }
    /* Comercial: a los 3 días de la sentada, el proyecto tiene que estar enviado. */
    if (txt_($k['comercial_id']) !== '' && ($res === 'sentada' || $res === 'potencial') && $desdeYa($fr) && diasEntre_($fr, $hoy) >= 3 && !$cerrado($c)) {
      $pr = $P[txt_($k['cliente_id'])] ?? null;
      $enviado = normal_($k['proyecto_enviado'] ?? '') === 'si' || ($pr && txt_($pr['enviado'] ?? '') !== '');
      if ($pr && !in_array(normal_($pr['estado']), ['', 'borrador'], true) && !$enviado) {
        $add($k['comercial_id'], 'enviar3|' . $k['cliente_id'], 'Han pasado ' . diasEntre_($fr, $hoy) . ' días desde la sentada en ' . $nombre($c) . ' (' . $ddmmaaaa($fr) . ') y el proyecto no está marcado como enviado: mándaselo al cliente.',
          'Ficha › Proyecto › Enviar la propuesta › «Ya se lo he enviado» (o en «Mis visitas», marca «Proyecto enviado»).');
      }
    }
    /* Captador: ficha de captación incompleta. */
    if (txt_($k['captador_id']) !== '' && $c && $desdeYa(txt_($k['creado']) ?: $f)) {
      $falta = [];
      if (strlen(preg_replace('/\D/', '', txt_($c['telefono']))) < 9) $falta[] = 'teléfono';
      if (txt_($c['direccion']) === '') $falta[] = 'dirección';
      /* El gasto no: en la puerta casi nunca se sabe y lo confirma el comercial con la factura. */
      if (count($falta)) $add($k['captador_id'], 'ficha|' . $k['id'] . '|' . implode(',', $falta),
        'A la ficha de ' . ($nombre($c) ?: 'un cliente') . ' le falta: ' . implode(', ', $falta) . '.',
        'Ficha del cliente › Falta por meter.');
    }
  }
  /* Comercial: propuesta lista hace 2 días o más y sin marcar como enviada. */
  foreach (leer_('PROYECTOS') as $pr) {
    $c = $C[txt_($pr['cliente_id'])] ?? null;
    if (!$c || txt_($c['comercial_id']) === '') continue;
    $fe = trozo_(txt_($pr['entregado']) !== '' ? $pr['entregado'] : $pr['modificado'], 0, 10);
    if (normal_($pr['estado']) === 'entregado' && txt_($pr['enviado']) === '' && $desdeYa($fe) && diasEntre_($fe, $hoy) >= 2) {
      $add($c['comercial_id'], 'sinenviar|' . $pr['id'], 'La propuesta de ' . $nombre($c) . ' está lista desde el ' . $ddmmaaaa($fe) . ' y no está marcada como enviada.',
        'Ficha › Proyecto › Enviar la propuesta › «Ya se lo he enviado».');
    }
    if (normal_($pr['estado']) === 'faltan_datos' && $desdeYa(txt_($pr['modificado'])) && diasEntre_(trozo_($pr['modificado'], 0, 10), $hoy) >= 2) {
      $add($c['comercial_id'], 'faltan|' . $pr['id'], 'El proyecto de ' . $nombre($c) . ' sigue parado: falta ' . (mb_strlen(txt_($pr['faltan'])) > 110 ? mb_substr(txt_($pr['faltan']), 0, 107) . '…' : txt_($pr['faltan'])) . '.',
        'Ficha › Proyecto: súbelo ahí y vuelve solo a la cola.');
    }
  }
  /* Todos: el parte del último día laborable. */
  $ayer = sumarDias_($hoy, -1);
  while (($dd = fecha_($ayer)) && in_array((int)$dd->format('w'), [0, 6], true)) $ayer = sumarDias_($ayer, -1);
  if (strcmp($ayer, $desde) >= 0) {
    $conParte = [];
    foreach (leer_('PARTES') as $x) if (trozo_($x['fecha'], 0, 10) === $ayer) $conParte[txt_($x['usuario_id'])] = 1;
    foreach (leer_('USUARIOS') as $us) {
      if (in_array(normal_($us['rol']), ROLES_RECORD, true) && normal_($us['activo']) === 'si' && empty($conParte[txt_($us['id'])])) {
        $add($us['id'], 'parte|' . $ayer, 'No está el parte del día del ' . $ddmmaaaa($ayer) . '.', 'Menú › Parte del día.');
      }
    }
  }
  return $fuera;
}

/* ---------- sus obras: material, instalación y cambios (03/12/2026) ---------- */

const K_FOTO_OBRAS = 'OBRAS_EQUIPO_FOTO';
const ESTADOS_OBRA_EQUIPO = ['firmada' => 'Firmada', 'financiacion' => 'En financiación', 'tramite' => 'En trámite', 'material' => 'Pidiendo material',
  'instalacion' => 'Instalando', 'instalada' => 'Instalada', 'legalizada' => 'Legalizada'];
const CAMPOS_OBRA_EQUIPO = ['estado' => 'Estado', 'mat_aero' => 'Llegada del material de aerotermia', 'inst_aero' => 'Instalación de aerotermia',
  'mat_fv' => 'Llegada del material de fotovoltaica', 'inst_fv' => 'Instalación de fotovoltaica', 'prevista' => 'Instalación prevista',
  'instalada' => 'Instalada el', 'legalizacion' => 'Legalización'];

function diaObra_(string $f): string {
  $f = trozo_($f, 0, 10);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) return '';
  $d = fecha_($f);
  $dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
  return ($d ? $dias[(int)$d->format('w')] . ' ' : '') . substr($f, 8, 2) . '/' . substr($f, 5, 2) . '/' . substr($f, 2, 2);
}
function tramoObra_(string $a, string $b): string {
  $a = trozo_($a, 0, 10); $b = trozo_($b, 0, 10);
  if ($a === '') return '';
  return ($b !== '' && $b !== $a) ? 'del ' . diaObra_($a) . ' al ' . diaObra_($b) : diaObra_($a);
}

/** Obras en marcha de cada captador y comercial: [uid => [op_id => ['cliente','cliente_id','datos'=>[campo=>texto]]]]. */
function obrasEquipo_(string $hoy): array {
  $C = indexar_(leer_('CLIENTES'), 'id');
  $ev = [];
  foreach (leer_('GANTT_EVENTOS') as $e) if (txt_($e['operacion_id']) !== '') $ev[txt_($e['operacion_id'])][] = $e;
  $inc = [];
  foreach (leer_('INCIDENCIAS') as $i) if (txt_($i['cliente_id']) !== '') $inc[txt_($i['cliente_id'])][] = $i;
  $out = [];
  foreach (leer_('OPERACIONES') as $op) {
    $est = normal_($op['estado'] ?? '');
    if (!isset(ESTADOS_OBRA_EQUIPO[$est])) continue;
    $c = $C[txt_($op['cliente_id'])] ?? null;
    if (!$c) continue;
    /* Legalizadas: solo si se movió en los últimos 7 días (para avisar del cambio). */
    if ($est === 'legalizada' && diasEntre_(trozo_(txt_($op['modificado']), 0, 10) ?: '2000-01-01', $hoy) > 7) continue;
    $d = ['estado' => ESTADOS_OBRA_EQUIPO[$est]];
    foreach (['aerotermia' => 'aero', 'fotovoltaica' => 'fv'] as $esp => $k) {
      $mat = ''; $ini = ''; $fin = '';
      foreach ($ev[txt_($op['id'])] ?? [] as $e) {
        if (normal_($e['especialidad']) !== $esp) continue;
        $f = trozo_($e['inicio'], 0, 10);
        if (normal_($e['tipo']) === 'material') { if ($mat === '' || strcmp($f, $mat) > 0) $mat = $f; }
        elseif (in_array(normal_($e['tipo']), ['instalacion', 'finalizar'], true)) {
          if ($ini === '' || strcmp($f, $ini) < 0) $ini = $f;
          $ff = trozo_($e['fin'], 0, 10) ?: $f;
          if (normal_($e['todo_dia']) === 'si' && $ff !== $f) $ff = sumarDias_($ff, -1); // en Calendar el fin de un día entero es exclusivo
          if ($fin === '' || strcmp($ff, $fin) > 0) $fin = $ff;
        }
      }
      if ($mat !== '') $d['mat_' . $k] = diaObra_($mat);
      if ($ini !== '') $d['inst_' . $k] = tramoObra_($ini, $fin);
    }
    if (!isset($d['inst_aero']) && !isset($d['inst_fv']) && txt_($op['fecha_prevista_instalacion']) !== '') $d['prevista'] = diaObra_($op['fecha_prevista_instalacion']);
    if (txt_($op['fecha_instalacion']) !== '') $d['instalada'] = diaObra_($op['fecha_instalacion']);
    if (txt_($op['fecha_legalizacion']) !== '') $d['legalizacion'] = diaObra_($op['fecha_legalizacion']);
    $incs = [];
    foreach ($inc[txt_($c['id'])] ?? [] as $i) $incs[txt_($i['id'])] = ['t' => mb_substr(txt_($i['titulo']), 0, 90), 'e' => normal_($i['estado']) ?: 'abierta',
      's' => mb_substr(txt_($i['solucion']), 0, 120)];
    $fila = ['cliente' => implode(' · ', array_values(array_filter([txt_($c['direccion']), txt_($c['nombre'])], fn($x) => $x !== ''))),
      'cliente_id' => txt_($c['id']), 'datos' => $d, 'inc' => $incs];
    $quien = array_filter(array_merge([txt_($c['captador_id']), txt_($c['comercial_id'])], comercialesExtra_($c)), fn($x) => $x !== '');
    foreach (array_unique($quien) as $uid) $out[$uid][txt_($op['id'])] = $fila;
  }
  return $out;
}

/** Cambios de cada obra respecto a la foto del último correo. */
function cambiosObras_(array $actual, array $foto): array {
  $cambios = [];
  foreach ($actual as $opId => $o) {
    $antes = $foto[$opId] ?? null;
    $lineas = [];
    if ($antes === null) { $lineas[] = 'Nueva obra en marcha (' . $o['datos']['estado'] . ').'; }
    else {
      foreach (CAMPOS_OBRA_EQUIPO as $k => $et) {
        $a = txt_($antes['datos'][$k] ?? ''); $b = txt_($o['datos'][$k] ?? '');
        if ($a === $b) continue;
        $lineas[] = $et . ': ' . ($a === '' ? '<b>' . $b . '</b>' : ($b === '' ? '<s>' . $a . '</s> (sin fecha ahora)' : '<s>' . $a . '</s> → <b>' . $b . '</b>'));
      }
      foreach ($o['inc'] as $iid => $i) {
        $ia = $antes['inc'][$iid] ?? null;
        if ($ia === null && $i['e'] === 'abierta') $lineas[] = 'Nueva incidencia: ' . htmlspecialchars($i['t']);
        elseif ($ia !== null && $ia['e'] !== $i['e']) $lineas[] = $i['e'] === 'resuelta' ? 'Incidencia resuelta: ' . htmlspecialchars($i['t']) . ($i['s'] !== '' ? ' — ' . htmlspecialchars($i['s']) : '') : 'Incidencia reabierta: ' . htmlspecialchars($i['t']);
      }
    }
    if ($lineas) $cambios[$opId] = ['cliente' => $o['cliente'], 'lineas' => $lineas];
  }
  return $cambios;
}

function htmlObras_(array $obras, array $cambios, bool $lista): string {
  $h = '';
  if ($cambios) {
    $h .= '<p style="margin:18px 0 6px"><b>🔔 Cambios en tus clientes desde el último correo:</b></p><ul style="padding-left:20px;margin:0">';
    foreach ($cambios as $c) $h .= '<li style="margin:0 0 8px"><b>' . htmlspecialchars($c['cliente']) . '</b><br><span style="font-size:14px">' . implode('<br>', $c['lineas']) . '</span></li>';
    $h .= '</ul>';
  }
  if ($lista && $obras) {
    uasort($obras, fn($a, $b) => strcmp($a['cliente'], $b['cliente']));
    $h .= '<p style="margin:18px 0 6px"><b>Tus obras en marcha: llegada de material e instalación</b></p>'
      . '<table style="border-collapse:collapse;width:100%;font-size:13px"><tr style="background:#242422;color:#b4fa1e">'
      . '<th style="text-align:left;padding:6px">Cliente</th><th style="text-align:left;padding:6px">Estado</th><th style="text-align:left;padding:6px">Aerotermia</th><th style="text-align:left;padding:6px">Fotovoltaica</th></tr>';
    $par = 0;
    foreach ($obras as $o) {
      $d = $o['datos'];
      $celda = function ($k) use ($d) {
        $x = [];
        if (!empty($d['mat_' . $k])) $x[] = 'Material: <b>' . $d['mat_' . $k] . '</b>';
        if (!empty($d['inst_' . $k])) $x[] = 'Instalación: <b>' . $d['inst_' . $k] . '</b>';
        return $x ? implode('<br>', $x) : '<span style="color:#8a8f86">Sin fecha</span>';
      };
      $extra = [];
      if (!empty($d['prevista'])) $extra[] = 'Prevista: ' . $d['prevista'];
      if (!empty($d['instalada'])) $extra[] = 'Instalada el ' . $d['instalada'];
      if (!empty($d['legalizacion'])) $extra[] = 'Legalización: ' . $d['legalizacion'];
      $abiertas = count(array_filter($o['inc'], fn($i) => $i['e'] === 'abierta'));
      if ($abiertas) $extra[] = '⚠ ' . $abiertas . ' incidencia' . ($abiertas > 1 ? 's' : '') . ' abierta' . ($abiertas > 1 ? 's' : '');
      $h .= '<tr style="background:' . (($par++ % 2) ? '#f6f7f2' : '#ffffff') . ';vertical-align:top">'
        . '<td style="padding:6px;border-bottom:1px solid #e3e6dc"><b>' . htmlspecialchars($o['cliente']) . '</b></td>'
        . '<td style="padding:6px;border-bottom:1px solid #e3e6dc">' . $d['estado'] . ($extra ? '<br><span style="color:#5b6159">' . implode('<br>', $extra) . '</span>' : '') . '</td>'
        . '<td style="padding:6px;border-bottom:1px solid #e3e6dc">' . $celda('aero') . '</td>'
        . '<td style="padding:6px;border-bottom:1px solid #e3e6dc">' . $celda('fv') . '</td></tr>';
    }
    $h .= '</table><p style="color:#5b6159;font-size:12px;margin:6px 0 0">Fechas del calendario de instalaciones. Si cambian, te llega en el siguiente correo. Avisa tú al cliente de la fecha y de qué va a pasar ese día.</p>';
  }
  return $h;
}

/** El correo de cada persona: lo de fuera del CRM y lo que está a medias. */
function cuerpoRecordatorio_(array $us, array $deFuera, array $aMedias, string $obrasHtml = ''): string {
  $li = fn($t, $nota) => '<li style="margin:0 0 8px">' . $t . ($nota ? '<br><span style="color:#5b6159;font-size:13px">→ ' . $nota . '</span>' : '') . '</li>';
  $html = '<div style="font-family:Arial,sans-serif;font-size:15px;color:#17191c;max-width:680px">' .
    '<p>Hola ' . txt_($us['nombre']) . ',</p>' .
    (count($deFuera) || count($aMedias) ? '<p>Desde el 3 de noviembre <b>todo se apunta en el CRM</b>, para que el equipo, el ingeniero y dirección lo vean a la vez y no se pierda nada.</p>' : '');
  $html .= $obrasHtml;
  if (count($deFuera)) {
    $html .= '<p style="margin:18px 0 6px"><b>Esto lo has puesto en otro sitio y también tiene que estar en el CRM:</b></p><ul style="padding-left:20px;margin:0">' .
      implode('', array_map(fn($x) => $li((isset(DONDE_RECORD[$x['donde'] ?? '']) ? 'Lo pusiste ' . DONDE_RECORD[$x['donde']] . ': ' : '') . ($x['que'] ?? '') .
        (txt_($x['cliente'] ?? '') !== '' ? ' <b>(' . $x['cliente'] . ')</b>' : ''), 'Mételo tú en el CRM; si ya lo ha pasado el sistema, la próxima vez hazlo directamente allí.'), $deFuera)) . '</ul>';
  }
  if (count($aMedias)) {
    $html .= '<p style="margin:18px 0 6px"><b>Esto se ha quedado sin terminar en el CRM:</b></p><ul style="padding-left:20px;margin:0">' .
      implode('', array_map(fn($x) => $li($x['texto'], $x['como']), $aMedias)) . '</ul>';
  }
  $html .= '<p style="margin:22px 0"><a href="' . WEB_CRM . '" style="background:#b4fa1e;color:#17191c;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:700">Abrir el CRM</a></p>' .
    '<p style="color:#5b6159;font-size:12px">Este correo sale solo, como mucho dos veces al día (13:30 y 19:30, de lunes a viernes), y no repite lo mismo antes de ' . DIAS_REPETIR_RECORD . ' días. ' .
    'Si algo de la lista ya está hecho, no hagas nada.</p></div>';
  return $html;
}

/**
 * Manda los recordatorios. Lo llama cron.php a las 13:30 y las 19:30.
 * Con simular no manda nada: devuelve lo que mandaría.
 */
function enviarRecordatorios_(array $opciones = []): array {
  $conf = config_();
  $simular = !empty($opciones['simular']);
  if (normal_($conf['avisos_crm'] ?? '') === 'no' && !$simular) return ['ok' => true, 'apagado' => true, 'correos' => []];
  $hoy = txt_($opciones['hoy'] ?? '') ?: hoyISO_();
  $dHoy = fecha_($hoy);
  if (!$dHoy) throw new Exception('Fecha ilegible: ' . $hoy); // NOTA PORT: el original fallaba aquí con un TypeError.
  $dia = (int)$dHoy->format('w');
  if (($dia === 0 || $dia === 6) && empty($opciones['forzar'])) return ['ok' => true, 'finde' => true, 'correos' => []];
  $tarde = array_key_exists('tarde', $opciones) && $opciones['tarde'] !== null ? (bool)$opciones['tarde']
    : ((int)formatearFecha_(ahoraDT_(), 'H') >= 16);
  $cola = leerProp_(K_COLA_RECORD, []);
  if (!is_array($cola)) $cola = [];
  $enviados = leerProp_(K_ENVIADOS_RECORD, []);
  if (!is_array($enviados)) $enviados = [];
  $reciente = function ($uid, $clave) use (&$enviados, $hoy) {
    $f = $enviados[txt_($uid) . '#' . $clave] ?? null;
    return $f && diasEntre_($f, $hoy) < DIAS_REPETIR_RECORD;
  };
  $aMedias = $tarde ? pendientesCRM_($hoy) : [];
  $todos = leer_('USUARIOS');
  /* Si alguien de dirección también tiene cuenta de comercial con su mismo
     correo (Nando), tampoco le llega: los recordatorios son para el equipo. */
  $deDireccion = [];
  foreach ($todos as $x) if (!in_array(normal_($x['rol']), ROLES_RECORD, true) && txt_($x['email']) !== '') $deDireccion[normal_($x['email'])] = 1;
  $usuarios = array_values(array_filter($todos, fn($x) =>
    in_array(normal_($x['rol']), ROLES_RECORD, true) && normal_($x['activo']) === 'si' && txt_($x['email']) !== '' && empty($deDireccion[normal_($x['email'])])
    && !in_array(txt_($x['id']), SIN_CORREOS_SEGUIMIENTO, true)));
  $correos = [];
  $obrasTodas = [];
  try { $obrasTodas = obrasEquipo_($hoy); } catch (Throwable $e) { error_log('CRM obras equipo: ' . $e->getMessage()); }
  $foto = leerProp_(K_FOTO_OBRAS, []);
  if (!is_array($foto)) $foto = [];
  $fotoNueva = $foto;
  foreach ($usuarios as $us) {
    $uid = txt_($us['id']);
    $fuera = array_values(array_filter($cola, fn($x) => mismo_($x['usuario_id'] ?? '', $us['id']) && !$reciente($us['id'], $x['clave'] ?? '')));
    $medias = array_values(array_filter($aMedias[$uid] ?? [], fn($x) => !$reciente($us['id'], $x['clave'])));
    $obras = $obrasTodas[$uid] ?? [];
    /* La primera vez solo se guarda la foto: no se avisa de todo como «nuevo». */
    $cambios = isset($foto[$uid]) ? cambiosObras_($obras, is_array($foto[$uid]) ? $foto[$uid] : []) : [];
    $verLista = $tarde && count($obras) > 0;
    if (!count($fuera) && !count($medias) && !count($cambios) && !$verLista) { $fotoNueva[$uid] = $obras; continue; }
    $n = count($fuera) + count($medias);
    $asunto = $n ? 'Falta' . ($n > 1 ? 'n ' . $n . ' cosas' : ' 1 cosa') . ' por meter en el CRM' : '';
    if ($cambios) $asunto = '🔔 Cambios en ' . count($cambios) . ' cliente' . (count($cambios) > 1 ? 's' : '') . ($asunto ? ' · ' . $asunto : ' · material e instalaciones');
    elseif ($asunto === '') $asunto = 'Tus obras: llegada de material e instalaciones · ' . diaObra_($hoy);
    $correo = ['to' => txt_($us['email']), 'name' => 'CRM · ZERO WATTIOS',
      'subject' => $asunto,
      'htmlBody' => cuerpoRecordatorio_($us, $fuera, $medias, htmlObras_($obras, $cambios, $verLista))];
    $correos[] = ['usuario' => $us['nombre'], 'email' => $us['email'], 'fuera' => array_map(fn($x) => $x['que'] ?? '', $fuera),
                  'aMedias' => array_map(fn($x) => $x['texto'], $medias), 'asunto' => $correo['subject'],
                  'obras' => count($obras), 'cambios' => array_map(fn($c) => $c['cliente'] . ': ' . strip_tags(implode(' | ', $c['lineas'])), array_values($cambios))];
    if ($simular) continue;
    try {
      correo_($correo);
      foreach (array_merge($fuera, $medias) as $x) $enviados[txt_($us['id']) . '#' . ($x['clave'] ?? '')] = $hoy;
      $fotoNueva[$uid] = $obras;
    } catch (Throwable $e) { /* sin cuota o sin correo: se intenta en la siguiente vuelta */ }
  }
  if (!$simular) { try { guardarProp_(K_FOTO_OBRAS, $fotoNueva ?: new stdClass()); } catch (Throwable $e) { /* nada */ } }
  if (!$simular) {
    /* Lo de la cola ya avisado sale de la cola; los avisados viejos se olvidan. */
    guardarProp_(K_COLA_RECORD, array_values(array_filter($cola, fn($x) => empty($enviados[txt_($x['usuario_id'] ?? '') . '#' . ($x['clave'] ?? '')]))));
    foreach (array_keys($enviados) as $k) if (diasEntre_($enviados[$k], $hoy) > 30) unset($enviados[$k]);
    guardarProp_(K_ENVIADOS_RECORD, $enviados ?: new stdClass());
  }
  return ['ok' => true, 'correos' => $correos];
}

/** Lo que ejecuta cron.php (13:30 y 19:30, lunes a viernes). */
function recordatoriosCRM(): array { return enviarRecordatorios_([]); }

/** Dirección: ver lo que saldría ahora (simular) o mandarlo ya. */
function accRecordatorios_(array $u, array $p): array {
  exigir_($u, 'config');
  return enviarRecordatorios_(['simular' => ($p['simular'] ?? null) !== false, 'tarde' => ($p['tarde'] ?? null) !== false,
    'forzar' => !empty($p['forzar']), 'hoy' => txt_($p['hoy'] ?? '') ?: null]);
}

/** En Apps Script creaba los dos disparadores diarios; aquí no hay nada que instalar. */
function instalarRecordatorios(): bool {
  // NOTA PORT: la programación la hace cron.php (recordatoriosCRM a las 13:30 y 19:30; los fines de semana no sale nada).
  return true;
}
