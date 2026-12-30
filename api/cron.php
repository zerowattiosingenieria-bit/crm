<?php
/**
 * cron.php — Las tareas programadas (lo que antes hacían los disparadores
 * de Apps Script). Lo lanza el mu-plugin cada 5 minutos (WP-Cron) o
 * /api/cron?llave=LLAVE_CRON. Cada tarea apunta en zw_propiedades cuándo
 * se hizo por última vez, así nunca se repite ni se pierde aunque el
 * tic llegue tarde.
 *
 *   resumenSemanal()        viernes 18:00
 *   copiaDiaria_()          todos los días 03:10 y 19:15 (volcado .sql.gz + JSON comprimido a Drive)
 *   avisoPuertasSemana('')  lunes 08:00
 *   recordatoriosCRM()      todos los días 13:30 y 19:30
 *   resumenIncidencias_()   todos los días 08:00, 14:30 y 18:30 (correo a Fernando)
 *   avisarUrgentesInc_()    cada tic: incidencias urgentes nuevas → correo a Rubén y Fernando
 *   sincronizar con GitHub  cada tic (cada 5 min)
 */

require_once __DIR__ . '/cargar.php';

/* Tareas: [clave, días de la semana (1=lunes..7=domingo), hora 'HH:MM', función]. */
function tareasCron_(): array {
  return [
    ['resumen_semanal', [5], '18:00', fn() => resumenSemanal()],
    /* 25/11/2026 (Nando: «todas las copias al día para poder restaurar desde local»): copia todos los días */
    ['copia_diaria',    [1, 2, 3, 4, 5, 6, 7], '03:10', fn() => copiaDiaria_()],
    ['copia_tarde',     [1, 2, 3, 4, 5, 6, 7], '19:15', fn() => copiaDiaria_()],
    ['aviso_puertas',   [1], '08:00', fn() => avisoPuertasSemana('')],
    ['record_1330',     [1, 2, 3, 4, 5, 6, 7], '13:30', fn() => recordatoriosCRM()],
    ['record_1930',     [1, 2, 3, 4, 5, 6, 7], '19:30', fn() => recordatoriosCRM()],
    /* 20/11/2026: casado automático de facturas con el banco, todos los días (tras la sincronización de la tarde y por la mañana) */
    ['casar_0710',      [1, 2, 3, 4, 5, 6, 7], '07:10', fn() => autoCasarCron_()],
    ['portal_0815',     [1, 2, 3, 4, 5, 6, 7], '08:15', fn() => portalExtraDiario_()],
    ['casar_2140',      [1, 2, 3, 4, 5, 6, 7], '21:40', fn() => autoCasarCron_()],
    /* 28/11/2026 (Nando): pendientes sin novedades en 3 meses → «En frío»; negociando parado → recordatorio */
    ['enfriar_0640',    [1, 2, 3, 4, 5, 6, 7], '06:40', fn() => enfriarCron_()],
    /* 03/12/2026 (Nando): tres correos al día con las incidencias por orden de urgencia */
    ['incid_0800',      [1, 2, 3, 4, 5, 6, 7], '08:00', fn() => resumenIncidencias_('08:00')],
    ['incid_1430',      [1, 2, 3, 4, 5, 6, 7], '14:30', fn() => resumenIncidencias_('14:30')],
    /* 04/12/2026 (Nando): cumpleaños de clientes 3 días antes, solo a Rubén */
    ['cumple_0910',     [1, 2, 3, 4, 5, 6, 7], '09:10', fn() => avisoCumpleanos_()],
    ['incid_1830',      [1, 2, 3, 4, 5, 6, 7], '18:30', fn() => resumenIncidencias_('18:30')],
  ];
}

/** Casado automático diario (contabilidad.php) con un usuario de sistema con permiso de dirección. */
function autoCasarCron_(): array {
  return accAutoCasar_(['id' => 'U-000001', 'rol' => 'superadmin', 'nombre' => 'Tarea diaria'], []);
}

/**
 * La copia de seguridad (dos veces al día): primero el volcado SQL comprimido (lo que se usa para
 * restaurar), después el JSON comprimido con todas las tablas. Si algo falla, correo a Nando.
 * Se guardan en el Drive (BACKUP CRM ZERO WATTIOS), que se sincroniza con el ordenador de Nando.
 */
function copiaDiaria_(): array {
  require_once __DIR__ . '/sql.php';
  $r = ['fecha' => ahora_()];
  $sello = ahoraDT_()->format('Y-m-d_H-i');
  $errores = [];
  try {
    $tmp = tempnam(sys_get_temp_dir(), 'zwsql');
    $gz = gzopen($tmp, 'wb6');
    volcadoSqlA_(fn($trozo) => gzwrite($gz, $trozo));
    gzclose($gz);
    $a = driveSubir_(carpetaBackup_(), 'CRM_ZERO_WATTIOS_' . $sello . '.sql.gz', base64_encode(file_get_contents($tmp)), 'application/gzip');
    $r['sql'] = ($a['nombre'] ?? '') . ' · ' . round(filesize($tmp) / 1048576, 1) . ' MB';
    @unlink($tmp);
  } catch (Throwable $e) { $errores[] = 'SQL: ' . $e->getMessage(); }
  try { $r['json'] = copiaSeguridad(); } catch (Throwable $e) { $errores[] = 'JSON: ' . $e->getMessage(); }
  if ($errores) {
    $r['errores'] = $errores;
    try { correo_(['to' => 'fernandogarcia@zerowattios.com', 'subject' => '⚠ CRM · la copia de seguridad ha fallado',
      'body' => "La copia de seguridad del CRM de las " . substr(ahora_(), 11, 5) . " ha fallado:\n\n" . implode("\n", $errores) . "\n\nSe vuelve a intentar en la próxima copia (03:10 y 19:15)."]); } catch (Throwable $e) { /* nada */ }
  }
  setProp_('ULTIMA_COPIA', aJson_($r));
  return $r;
}

/**
 * ¿Toca esta tarea? Toca si hoy es uno de sus días, ya pasó la hora, y la
 * última vez que se hizo fue antes de la hora de hoy. Con un margen de 6 h:
 * si el servidor estuvo parado más, esa vuelta se salta.
 */
function tocaTarea_(string $clave, array $dias, string $hora, DateTime $ahora): bool {
  $dia = (int)$ahora->format('N');
  if (!in_array($dia, $dias, true)) return false;
  $objetivo = (clone $ahora)->setTime((int)substr($hora, 0, 2), (int)substr($hora, 3, 2), 0);
  if ($ahora < $objetivo) return false;
  if ($ahora->getTimestamp() - $objetivo->getTimestamp() > 6 * 3600) return false;
  $ultima = prop_('CRON_' . $clave);
  return !$ultima || strcmp($ultima, $objetivo->format('Y-m-d H:i:s')) < 0;
}

/** Un tic del reloj. Devuelve lo que ha hecho. */
function ejecutarCron_(string $raiz = ''): array {
  $hecho = [];
  $GLOBALS['ZW_CRON'] = true;   // correo_() no escribe a los trabajadores en festivos
  /* 27/12/2026: el tic puede llegar antes que la primera petición tras un despliegue con columnas nuevas. */
  if (function_exists('asegurarEsquema_')) asegurarEsquema_();
  /* Que dos tics no se pisen. */
  $db = db_();
  if (!$db->query("SELECT GET_LOCK('zw_cron', 0)")->fetchColumn()) return ['ocupado' => true];
  try {
    $ahora = ahoraDT_();
    foreach (tareasCron_() as [$clave, $dias, $hora, $fn]) {
      if (!tocaTarea_($clave, $dias, $hora, $ahora)) continue;
      setProp_('CRON_' . $clave, ahora_());       // antes de lanzarla: si falla, no se reintenta en bucle
      try { $hecho[$clave] = $fn(); }
      catch (Throwable $e) { $hecho[$clave] = ['error' => $e->getMessage()]; error_log('CRM cron ' . $clave . ': ' . $e->getMessage()); }
      olvidarTodo_();
    }
    /* Sesiones caducadas fuera, una vez por hora. */
    $ultLimpieza = prop_('CRON_limpieza');
    if (!$ultLimpieza || minutosDesde_($ultLimpieza) >= 60) {
      setProp_('CRON_limpieza', ahora_());
      try { limpiarSesiones_(); $hecho['limpieza'] = true; } catch (Throwable $e) { $hecho['limpieza'] = $e->getMessage(); }
    }
    /* Apps de clientes y subcontratas: tickets fuera de plazo → aviso y escalado a Fernando. */
    if (function_exists('ticPortal_')) {
      try { $tp = ticPortal_(); if ($tp['avisos'] || $tp['escalados']) $hecho['portal'] = $tp; } catch (Throwable $e) { $hecho['portal'] = $e->getMessage(); }
    }
    /* Incidencias urgentes (alta) que hayan entrado por cualquier vía: correo al momento a Rubén y Fernando. */
    if (function_exists('avisarUrgentesInc_')) {
      try { $tu = avisarUrgentesInc_(); if ($tu) $hecho['urgentes'] = $tu; } catch (Throwable $e) { $hecho['urgentes'] = $e->getMessage(); }
    }
    /* 30/12/2026 (Nando): hojas de pedido de materiales (FV y aerotermia) de cada venta firmada. */
    if (function_exists('ticHojasPedido_')) {
      try { $th = ticHojasPedido_(); if ($th) $hecho['hojas_pedido'] = $th; } catch (Throwable $e) { $hecho['hojas_pedido'] = $e->getMessage(); }
    }
    /* 30/12/2026 (Nando): hoja de instalación a los dos días de la firma, o correo al comercial con lo que falta. */
    if (function_exists('ticHojaInstalacion_')) {
      try { $ti = ticHojaInstalacion_(); if ($ti) $hecho['hoja_instalacion'] = $ti; } catch (Throwable $e) { $hecho['hoja_instalacion'] = $e->getMessage(); }
    }
    /* Gestoría: informe a Nando cuando termina cada visita (gestoria.php). */
    if (function_exists('gestoriaInformeCron_')) {
      try { $tg = gestoriaInformeCron_(); if ($tg) $hecho['gestoria'] = $tg; } catch (Throwable $e) { $hecho['gestoria'] = $e->getMessage(); }
    }
    /* Seguimiento de operaciones: releer el Excel de Rubén y poner al día la copia editable. */
    if (function_exists('ticSeguimiento_')) {
      try { $ts = ticSeguimiento_(); if ($ts) $hecho['seguimiento'] = $ts; } catch (Throwable $e) { $hecho['seguimiento'] = $e->getMessage(); }
    }
    /* GitHub: si hay versión nueva de la web, se despliega. */
    if ($raiz !== '' && prop_('GITHUB_AUTO') !== 'no') {
      require_once __DIR__ . '/desplegar.php';
      try { $d = desplegarDesdeGitHub_($raiz); if (!empty($d['cambios']) || empty($d['ok'])) $hecho['github'] = $d; }
      catch (Throwable $e) { $hecho['github'] = ['error' => $e->getMessage()]; }
    }
    setProp_('CRON_ULTIMO_TIC', ahora_());
  } finally { $db->query("SELECT RELEASE_LOCK('zw_cron')"); }
  return $hecho;
}

/* Llamada directa por HTTP: /api/cron?llave=… — la hace el Apps Script cada
   10 minutos (ticCrm), que es el reloj fiable: WP-Cron solo se mueve con visitas. */
if (defined('ZW_API_NOMBRE') && ZW_API_NOMBRE === 'cron') {
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  header('X-Robots-Tag: noindex, nofollow');
  $llave = txt_($_SERVER['HTTP_X_CRON_KEY'] ?? ($_GET['llave'] ?? ''));
  $buena = prop_('LLAVE_CRON');
  if (!$buena || !$llave || !hash_equals($buena, $llave)) { http_response_code(403); echo aJson_(['ok' => false, 'error' => 'Llave incorrecta.']); exit; }
  set_time_limit(300);
  $raiz = realpath(__DIR__ . '/..') ?: '';
  @touch(__DIR__ . '/.ultimo_tic');
  echo aJson_(['ok' => true, 'hecho' => ejecutarCron_($raiz), 'hora' => ahora_()]);
  exit;
}
