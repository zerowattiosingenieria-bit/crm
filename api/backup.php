<?php
/**
 * backup.php (= 12_Backup.gs) — Copia de seguridad (diaria desde el 25/11/2026: cron.php → copiaDiaria_).
 *
 * Todos los viernes a las 19:15 se guarda una copia completa de la base
 * de datos en una carpeta del Drive de la empresa: un JSON con todas las
 * tablas (y el Excel, que sigue generando el Apps Script a partir del
 * espejo). Las copias de más de tres meses se borran solas.
 */

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/google.php';

const CARPETA_BACKUP = 'BACKUP CRM ZERO WATTIOS';
const MESES_BACKUP = 3;

/* La carpeta cuelga de "ZERO WATTIOS" en el Drive de la empresa cuando esa
   carpeta existe: así las copias aparecen solas en el ordenador de la
   oficina a través de Google Drive, sin tener que bajarlas a mano.
   Devuelve el id de la carpeta. */
function carpetaBackup_(): string {
  return carpetaDeLaCasa_('ID_CARPETA_BACKUP', CARPETA_BACKUP, true);
}

/**
 * Hace la copia. La ejecuta el disparador de los viernes (cron.php), y
 * también se puede lanzar a mano desde el CRM.
 */
function copiaSeguridad(): array {
  if (function_exists('asegurarEsquema_')) asegurarEsquema_();   // 27/12/2026: columnas nuevas al día antes de leer las tablas
  $carpetaId = carpetaBackup_();
  $sello = formatearFecha_(ahoraDT_(), 'yyyy-MM-dd_HH-mm');
  $salida = ['fecha' => ahora_(), 'version' => VERSION, 'archivos' => []];

  /* 1. El libro entero en Excel, que es lo que abre cualquiera. */
  // NOTA PORT: el Excel lo sigue generando el Apps Script a partir del espejo

  /* 2. Un JSON con todas las tablas, por si algún día hay que mudarse. */
  $volcado = ['generado' => ahora_(), 'version' => VERSION, 'tablas' => []];
  foreach (array_keys(ESQUEMA) as $t) {
    if ($t === 'SESIONES') continue;                    // las sesiones no se guardan
    try { $volcado['tablas'][$t] = leer_($t); } catch (Throwable $e) { $volcado['tablas'][$t] = []; }
  }
  /* comprimido: el JSON ya pasa de 20 MB y el servicio de Drive tiene tope de tamaño */
  $json = driveSubir_($carpetaId, 'CRM_ZERO_WATTIOS_' . $sello . '.json.gz', base64_encode(gzencode(aJson_($volcado), 6)), 'application/gzip');
  unset($volcado);
  $salida['archivos'][] = ['nombre' => $json['nombre'] ?? ('CRM_ZERO_WATTIOS_' . $sello . '.json.gz'), 'id' => $json['id'] ?? '', 'tipo' => 'json'];

  /* 3. Fuera lo que pase de tres meses. */
  $limite = ahoraDT_();
  $limite->modify('-' . MESES_BACKUP . ' months');
  $borrados = 0;
  /* Se quedan: todas las de los últimos 15 días y, de antes, una por semana (la del viernes) hasta 3 meses. */
  $quince = ahoraDT_(); $quince->modify('-15 days');
  foreach (driveListar_($carpetaId) as $f) {
    $creado = instante_($f['creado'] ?? '');
    if (!$creado) continue;
    $viernesTarde = $creado->format('N') === '5' && (int)$creado->format('H') >= 17;
    if ($creado < $limite || ($creado < $quince && !$viernesTarde && strpos((string)($f['nombre'] ?? ''), 'MUDANZA') === false)) { driveBorrar_((string)($f['id'] ?? '')); $borrados++; }
  }
  $salida['borrados'] = $borrados;

  registrar_(null, 'copia_seguridad', 'BACKUP', $sello,
    count($salida['archivos']) . ' archivo(s), ' . $borrados . ' copia(s) antigua(s) borrada(s)');
  error_log(aJson_($salida));
  return $salida;
}

/**
 * En Apps Script dejaba listos los disparadores de los viernes (resumen
 * semanal a las 18:00, copia de seguridad a las 19:15) y el de los lunes
 * (aviso de puertas a las 8:00).
 */
function instalarDisparadores(): bool {
  // NOTA PORT: la programación la hace cron.php
  //   resumenSemanal()      → viernes 18:00
  //   copiaSeguridad()      → viernes 19:15
  //   avisoPuertasSemana()  → lunes 8:00
  error_log('Disparadores creados: resumen semanal los viernes sobre las 18:00, ' .
    'copia de seguridad sobre las 19:15 y aviso de puertas los lunes sobre las 8:00 ' .
    '(zona horaria del proyecto).');
  return true;
}

/** Lo que hay guardado ahora mismo, para verlo desde el CRM. */
function accCopias_(array $u, array $p): array {
  exigir_($u, 'config');
  $carpetaId = carpetaBackup_();
  $lista = [];
  foreach (driveListar_($carpetaId) as $f) {
    $lista[] = ['id' => $f['id'] ?? '', 'nombre' => $f['nombre'] ?? '', 'url' => $f['url'] ?? '',
      'creado' => formatearFecha_($f['creado'] ?? '', 'yyyy-MM-dd HH:mm'),
      'tamano' => $f['bytes'] ?? 0];
  }
  $lista = ordenar_($lista, fn($a, $b) => comparar_(txt_($b['creado']), txt_($a['creado'])));
  $carpetaUrl = 'https://drive.google.com/drive/folders/' . $carpetaId;
  try { $info = driveInfo_($carpetaId); if (!empty($info['url'])) $carpetaUrl = $info['url']; } catch (Throwable $e) {}
  return ['ok' => true, 'carpeta' => $carpetaUrl, 'copias' => $lista, 'meses' => MESES_BACKUP];
}

/** Lanza una copia a mano desde el CRM. */
function accCopiaAhora_(array $u, array $p): array {
  exigir_($u, 'config');
  $r = copiaSeguridad();
  return ['ok' => true, 'resultado' => $r];
}

/**
 * Devuelve la última copia en base64 para que se pueda guardar fuera de
 * Google (por ejemplo, en el ordenador de la oficina).
 */
function accDescargarCopia_(array $u, array $p): array {
  exigir_($u, 'config');
  $carpetaId = carpetaBackup_();
  $mejor = null;
  foreach (driveListar_($carpetaId) as $f) {
    if (txt_($p['id'] ?? '') !== '' ? ($f['id'] ?? '') === txt_($p['id'])
                                    : (!$mejor || txt_($f['creado'] ?? '') > txt_($mejor['creado'] ?? ''))) $mejor = $f;
  }
  if (!$mejor) return ['ok' => false, 'error' => 'Todavía no hay ninguna copia guardada.'];
  if (num_($mejor['bytes'] ?? 0) > 25 * 1024 * 1024) {
    return ['ok' => false, 'error' => 'La copia pesa demasiado para enviarla por aquí: ' . ($mejor['url'] ?? '')];
  }
  $archivo = driveDescargar_((string)$mejor['id']);
  return ['ok' => true, 'nombre' => $archivo['nombre'] ?? ($mejor['nombre'] ?? ''), 'tipo' => $archivo['mime'] ?? ($mejor['mime'] ?? ''),
          'creado' => formatearFecha_($mejor['creado'] ?? '', 'yyyy-MM-dd HH:mm'),
          'datos' => $archivo['base64'] ?? ''];
}

/* ---------- copia en el ordenador y restauración (14/12/2026) ----------
   Orden de Nando: «Descargar copia» (todos los datos en un fichero para
   guardarlo en el ordenador o en Drive) y «Restaurar una copia» (volver a
   cargarlos), solo para el superadmin y para Nando. El fichero es el mismo
   .json.gz que la copia de los viernes, así que también vale una de Drive. */
const COPIA_LOCAL_USUARIOS = ['U-000001', 'U-000004'];

function exigirCopiaLocal_(array $u): void {
  if (!in_array(txt_($u['id'] ?? ''), COPIA_LOCAL_USUARIOS, true)) {
    throw new Exception('Solo el superadmin y Nando pueden descargar o restaurar copias completas.');
  }
}

/** Todas las tablas (menos las sesiones) en un .json.gz, en base64. */
function accCopiaCompleta_(array $u, array $p): array {
  exigirCopiaLocal_($u);
  @ini_set('memory_limit', '1024M');
  @set_time_limit(300);
  $sello = formatearFecha_(ahoraDT_(), 'yyyy-MM-dd_HH-mm');
  $volcado = ['generado' => ahora_(), 'version' => VERSION, 'tablas' => []];
  $filas = 0;
  foreach (array_keys(ESQUEMA) as $t) {
    if ($t === 'SESIONES') continue;
    try { $volcado['tablas'][$t] = leer_($t); } catch (Throwable $e) { $volcado['tablas'][$t] = []; }
    $filas += count($volcado['tablas'][$t]);
  }
  $gz = gzencode(aJson_($volcado), 6);
  unset($volcado);
  registrar_($u, 'copia_descargada', 'BACKUP', $sello, $filas . ' filas, ' . round(strlen($gz) / 1048576, 1) . ' MB');
  return ['ok' => true, 'nombre' => 'CRM_ZERO_WATTIOS_' . $sello . '.json.gz', 'filas' => $filas,
          'bytes' => strlen($gz), 'datos' => base64_encode($gz)];
}

function archivoRestaurar_(string $subida): string {
  if (!preg_match('/^[a-z0-9]{8,40}$/', $subida)) throw new Exception('Subida no válida.');
  return rtrim(sys_get_temp_dir(), '/\\') . '/zw_restaurar_' . $subida . '.b64';
}

/** Recibe la copia a trozos (cada trozo, base64 del fichero). */
function accRestaurarTrozo_(array $u, array $p): array {
  exigirCopiaLocal_($u);
  $ruta = archivoRestaurar_(txt_($p['subida'] ?? ''));
  $n = (int)num_($p['n'] ?? 0);
  $trozo = (string)($p['contenido'] ?? '');
  if (!preg_match('/^[A-Za-z0-9+\/=]*$/', $trozo)) throw new Exception('Trozo no válido.');
  if ($n === 0 && file_exists($ruta)) @unlink($ruta);
  if (file_put_contents($ruta, $trozo, FILE_APPEND | LOCK_EX) === false) throw new Exception('No se ha podido guardar el trozo en el servidor.');
  return ['ok' => true, 'n' => $n, 'recibido' => filesize($ruta)];
}

/**
 * Restaura todas las tablas de la copia subida. Antes hace una copia de
 * seguridad de lo que hay (en Drive) para poder deshacerlo.
 */
function accRestaurarCopia_(array $u, array $p): array {
  exigirCopiaLocal_($u);
  if (txt_($p['confirmo'] ?? '') !== 'RESTAURAR') throw new Exception('Falta la confirmación.');
  @ini_set('memory_limit', '1024M');
  @set_time_limit(600);
  $ruta = archivoRestaurar_(txt_($p['subida'] ?? ''));
  if (!file_exists($ruta)) throw new Exception('No ha llegado el fichero. Vuelve a elegirlo.');
  $bin = base64_decode((string)file_get_contents($ruta), true);
  @unlink($ruta);
  if ($bin === false || $bin === '') throw new Exception('El fichero llegó dañado.');
  if (substr($bin, 0, 2) === "\x1f\x8b") { $bin = @gzdecode($bin); if ($bin === false) throw new Exception('No se ha podido descomprimir la copia.'); }
  $copia = json_decode($bin, true);
  unset($bin);
  if (!is_array($copia) || !is_array($copia['tablas'] ?? null)) throw new Exception('Ese fichero no es una copia del CRM.');
  $tablas = $copia['tablas'];
  if (empty($tablas['USUARIOS']) || !isset($tablas['CLIENTES'])) throw new Exception('A la copia le faltan usuarios o clientes: no se restaura.');

  /* 1. Copia de lo que hay ahora, por si hay que volver atrás. */
  $antes = copiaSeguridad();

  /* 2. Tabla a tabla, todo o nada. Las sesiones no se tocan (nadie se sale). */
  $hechas = [];
  conCandado_(function () use ($tablas, &$hechas) {
    $db = db_();
    $db->beginTransaction();
    try {
      foreach (array_keys(ESQUEMA) as $t) {
        if ($t === 'SESIONES' || !array_key_exists($t, $tablas) || !is_array($tablas[$t])) continue;
        $filas = array_map(function ($f) { unset($f['_fila']); return $f; }, $tablas[$t]);
        vaciar_($t);
        $hechas[$t] = insertarLote_($t, $filas);
      }
      $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
  }, 120);
  olvidarTodo_();
  /* 27/12/2026: una copia anterior a «fecha_estado» trae las operaciones sin ella; se vuelve a estimar (solo las vacías). */
  if (function_exists('migrarFechaEstadoOperaciones_')) { try { migrarFechaEstadoOperaciones_(true); } catch (Throwable $e) { error_log('CRM fecha_estado: ' . $e->getMessage()); } }
  registrar_($u, 'copia_restaurada', 'BACKUP', txt_($copia['generado'] ?? ''),
    count($hechas) . ' tablas, ' . array_sum($hechas) . ' filas. Copia previa: ' . txt_($antes['archivos'][0]['nombre'] ?? ''));
  return ['ok' => true, 'generada' => txt_($copia['generado'] ?? ''), 'tablas' => count($hechas),
          'filas' => array_sum($hechas), 'copia_previa' => txt_($antes['archivos'][0]['nombre'] ?? '')];
}
