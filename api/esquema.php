<?php
/**
 * esquema.php — Crea o actualiza las tablas en MySQL a partir del ESQUEMA.
 *
 * Es la parte de «instalar()» que en la hoja creaba pestañas y cabeceras.
 * Se puede ejecutar las veces que haga falta: añade las columnas que falten
 * y no toca las que ya están.
 */

require_once __DIR__ . '/base.php';

/* Columnas que se buscan a menudo y conviene indexar. */
const INDICES = [
  'USUARIOS' => ['usuario'],
  'CLIENTES' => ['comercial_id', 'captador_id', 'estado', 'telefono'],
  'OPERACIONES' => ['cliente_id', 'comercial_id', 'estado'],
  'COBROS' => ['operacion_id', 'estado'],
  'FACTURAS' => ['operacion_id', 'cliente_id'],
  'GASTOS' => ['operacion_id'],
  'FACTURAS_DOC' => ['cliente_id', 'operacion_id', 'gasto_id', 'factura_id'],
  'CASADOS' => ['factura_doc_id', 'banco_id'],
  'SEGUIMIENTO' => ['cliente_id', 'operacion_id', 'usuario_id'],
  'CAPTACIONES' => ['cliente_id', 'captador_id', 'comercial_id'],
  'CITAS_CAMBIOS' => ['captacion_id', 'cliente_id', 'captador_id'],
  'CAMBIOS' => ['cliente_id'],
  'INCIDENCIAS' => ['estado', 'urgencia'],
  'TRAMITES' => ['tipo', 'cliente_id'],
  'PORTAL_CUENTAS' => ['usuario', 'cliente_id'],
  'PORTAL_SESIONES' => ['token', 'cuenta_id'],
  'OBRAS' => ['operacion_id', 'cliente_id', 'contrata_id'],
  'OBRA_EVENTOS' => ['obra_id'],
  'VISITAS_INSTALADOR' => ['cliente_id', 'contrata_id'],
  'GANTT_EVENTOS' => ['evento_id', 'operacion_id'],
  'GANTT_ORDENES' => ['estado'],
  'TICKETS' => ['cliente_id', 'contrata_id', 'estado'],
  'PARTES' => ['usuario_id', 'fecha'],
  'NOMINAS' => ['usuario_id', 'periodo'],
  'JORNADAS' => ['usuario_id', 'fecha'],
  'BANCO' => ['fecha', 'clave'],
  'VACACIONES' => ['usuario_id', 'anio'],
  'SESIONES' => ['token', 'usuario_id'],
  'EQUIPOS' => ['usuario_id', 'pendiente'],
  'DIRECTORIO' => ['ref', 'telefono'],
  'DIR_VISITAS' => ['ref'],
  'PROYECTOS' => ['cliente_id'],
  'COTIZACIONES' => ['cliente_id'],
  'ARCHIVOS' => ['cliente_id', 'proyecto_id'],
  'TAREAS' => ['usuario_id', 'estado'],
  'LOG' => ['fecha', 'usuario_id'],
  'CONFIG' => ['clave'],
  'CIFRAS' => ['clave'],
];

/* Columnas que pueden ser largas (textos, JSON, miniaturas en base64). */
function tipoColumna_(string $tabla, string $col): string {
  if ($col === 'id' || substr($col, -3) === '_id' || in_array($col, INDICES[$tabla] ?? [], true) || in_array($col, ['token', 'clave', 'ref', 'huella', 'pendiente', 'periodo', 'fecha', 'usuario', 'estado', 'tipo', 'numero'], true)) return 'VARCHAR(191) NOT NULL DEFAULT \'\'';
  if (in_array($col, ['miniatura', 'detalle', 'analisis', 'resumen', 'sentadas_detalle', 'propuestas_aplicadas', 'nota', 'notas', 'otros', 'tarjeta', 'datos', 'texto', 'lineas'], true)) return 'MEDIUMTEXT NULL';
  return 'TEXT NULL';
}

function instalarEsquema_(): array {
  $db = db_();
  $hecho = [];
  $db->exec("CREATE TABLE IF NOT EXISTS `zw_propiedades` (`clave` VARCHAR(191) NOT NULL PRIMARY KEY, `valor` TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  foreach (ESQUEMA as $nombre => $cab) {
    $t = tablaSql_($nombre);
    $existe = $db->query("SHOW TABLES LIKE " . $db->quote($t))->fetchColumn();
    if (!$existe) {
      $cols = ['`_n` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY'];
      foreach ($cab as $c) $cols[] = "`$c` " . tipoColumna_($nombre, $c);
      foreach (INDICES[$nombre] ?? [] as $c) if (in_array($c, $cab, true)) $cols[] = "INDEX `ix_$c` (`$c`)";
      $db->exec("CREATE TABLE `$t` (" . implode(', ', $cols) . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
      $hecho[] = "creada $t";
      continue;
    }
    $actuales = array_column($db->query("SHOW COLUMNS FROM `$t`")->fetchAll(), 'Field');
    foreach ($cab as $c) {
      if (!in_array($c, $actuales, true)) {
        $db->exec("ALTER TABLE `$t` ADD COLUMN `$c` " . tipoColumna_($nombre, $c));
        $hecho[] = "$t + $c";
      }
    }
  }
  /* 27/12/2026: las operaciones que ya existían no tenían «fecha_estado»; se rellena una sola vez. */
  try { $n = migrarFechaEstadoOperaciones_(); if ($n !== null) $hecho[] = "fecha_estado rellenada en $n operaciones"; }
  catch (Throwable $e) { error_log('CRM fecha_estado: ' . $e->getMessage()); }
  return $hecho;
}

/* ---------- 27/12/2026 · fecha de entrada en la fase (OPERACIONES.fecha_estado) ---------- */

/** ¿Es una fecha ISO de verdad (AAAA-MM-DD, con hora o sin ella)? Devuelve el día o ''. */
function diaISO_($v): string {
  $s = substr(trim((string)($v ?? '')), 0, 10);
  if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) return '';
  return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $s : '';
}

/**
 * La mejor fecha que hay para «cuándo entró en esta fase» en una operación que no la tiene apuntada.
 * Devuelve [fecha, aprox]: aprox = '' si sale de la fecha propia de la fase (propuesta, firma, instalación,
 * legalización) y 'si' si hay que tirar de «modificado» o «creado», que solo dicen «como muy tarde / como muy pronto».
 */
function fechaEstadoEstimada_(array $op): array {
  $hoy = hoyISO_();
  $propia = ['propuesta' => 'fecha_propuesta', 'firmada' => 'fecha_firma', 'instalada' => 'fecha_instalacion', 'legalizada' => 'fecha_legalizacion'];
  $campo = $propia[normal_($op['estado'] ?? '')] ?? '';
  if ($campo !== '') {
    $f = diaISO_($op[$campo] ?? '');
    if ($f !== '' && strcmp($f, $hoy) <= 0) return [$f, ''];
  }
  foreach (['modificado', 'creado'] as $c) {
    $v = trim((string)($op[$c] ?? ''));
    $f = diaISO_($v);
    if ($f !== '' && strcmp($f, $hoy) <= 0) return [preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v) ? $v : $f, 'si'];
  }
  return ['', ''];
}

/**
 * Rellena «fecha_estado» en las operaciones que no la tienen. Solo toca esas dos columnas nuevas y solo en filas
 * donde están vacías; se hace una vez (propiedad MIGR_OP_FECHA_ESTADO) y se puede forzar para repasar las vacías.
 * Devuelve cuántas ha rellenado, o null si ya estaba hecho.
 */
function migrarFechaEstadoOperaciones_(bool $forzar = false): ?int {
  if (!$forzar && (prop_('MIGR_OP_FECHA_ESTADO') ?? '') !== '') return null;
  $db = db_();
  $t = tablaSql_('OPERACIONES');
  $filas = $db->query("SELECT `_n`, `estado`, `fecha_propuesta`, `fecha_firma`, `fecha_instalacion`, `fecha_legalizacion`, `modificado`, `creado`
                       FROM `$t` WHERE `fecha_estado` IS NULL OR `fecha_estado` = ''")->fetchAll();
  $st = $db->prepare("UPDATE `$t` SET `fecha_estado` = ?, `fecha_estado_aprox` = ? WHERE `_n` = ? AND (`fecha_estado` IS NULL OR `fecha_estado` = '')");
  $n = 0;
  foreach ($filas as $f) {
    [$fecha, $aprox] = fechaEstadoEstimada_($f);
    if ($fecha === '') continue;
    $st->execute([$fecha, $aprox, (int)$f['_n']]);
    $n += $st->rowCount();   // filas de verdad cambiadas, no intentos
  }
  olvidarTabla_('OPERACIONES');
  setProp_('MIGR_OP_FECHA_ESTADO', ahora_() . ' · ' . $n);
  return $n;
}

/** Ajusta los contadores SEQ_* al mayor id que haya en cada tabla (tras importar). */
function ajustarSecuencias_(): array {
  $out = [];
  foreach (PREFIJO as $nombre => $pref) {
    if (!isset(ESQUEMA[$nombre]) || !in_array('id', ESQUEMA[$nombre], true)) continue;
    $t = tablaSql_($nombre);
    $max = 0;
    foreach (db_()->query("SELECT `id` FROM `$t`")->fetchAll(PDO::FETCH_COLUMN) as $id) {
      if (preg_match('/^' . preg_quote($pref, '/') . '-(\d+)$/', (string)$id, $m)) $max = max($max, (int)$m[1]);
    }
    $actual = (int)(prop_('SEQ_' . $nombre) ?? 0);
    if ($max > $actual) { setProp_('SEQ_' . $nombre, $max); $out[$nombre] = $max; }
  }
  return $out;
}
