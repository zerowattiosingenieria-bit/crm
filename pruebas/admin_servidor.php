<?php
/* Prueba de los cuatro cambios de servidor para Administración (27/12/2026, Nando), contra una base de datos
 * MySQL/MariaDB DE PRUEBA, nunca la de verdad (mismo arranque que pruebas/sencillo.php):
 *
 *   ZW_PRUEBA_DSN='mysql:unix_socket=/tmp/zwdb/my.sock;dbname=zw_prueba;charset=utf8mb4' \
 *   ZW_PRUEBA_USUARIO=zw ZW_PRUEBA_CLAVE=zwprueba php pruebas/admin_servidor.php
 *
 *   1. cambiarEstadoOperacion: mover de fase sin importes (ni base, ni total, ni cobros).
 *   2. IBI e ICIO en DOCS_TRAMITE.
 *   3. OPERACIONES.fecha_estado (+ fecha_estado_aprox), con migración de las que ya existían.
 *   4. archivosSinIdentificar.
 *
 * BORRA Y VUELVE A CREAR todas las tablas zw_* de esa base. No sale a internet: Drive y el correo son simulados.
 */
$dsn = getenv('ZW_PRUEBA_DSN') ?: '';
if (!preg_match('/dbname=[^;]*prueba/i', $dsn)) { fwrite(STDERR, "Falta ZW_PRUEBA_DSN o la base de datos no se llama «…prueba…». No se toca nada.\n"); exit(2); }
$GLOBALS['ZW_PRUEBAS'] = true;
$GLOBALS['ZW_CORREOS'] = [];
$GLOBALS['ZW_DB_CFG'] = ['dsn' => $dsn, 'usuario' => getenv('ZW_PRUEBA_USUARIO') ?: '', 'clave' => getenv('ZW_PRUEBA_CLAVE') ?: ''];
$GLOBALS['ZW_GOOGLE_LLAMADAS'] = [];
$GLOBALS['ZW_GOOGLE'] = function ($servicio, $p) {            // Drive, Maps, hojas y calendario de mentira: se apunta todo lo que se pide
  static $n = 0; $n++;
  $GLOBALS['ZW_GOOGLE_LLAMADAS'][] = $servicio;
  if ($servicio === 'geocodificar') return ['ok' => true, 'resultado' => ['status' => 'ZERO_RESULTS', 'results' => []]];
  return ['ok' => true, 'id' => 'drive-' . $n, 'bytes' => 1234, 'nombre' => 'x.pdf', 'mime' => 'application/pdf', 'base64' => '', 'resultado' => []];
};
require __DIR__ . '/../api/cargar.php';

$fallos = 0;
$ok = function ($cond, $nombre) use (&$fallos) { echo ($cond ? '  ok · ' : '  FALLA · ') . $nombre . "\n"; if (!$cond) $fallos++; };
$T = fn($n) => tablaSql_($n);
$hoy = hoyISO_(); $ayer = sumarDias_($hoy, -1); $manana = sumarDias_($hoy, 1);
/* ¿Hay dinero en alguna parte de esta respuesta? (nombres de campo de dinero, a cualquier profundidad) */
$llevaDinero = function ($x) use (&$llevaDinero) {
  if (!is_array($x)) return false;
  foreach ($x as $k => $v) {
    if (is_string($k) && preg_match('/^(total|base|iva|iva_pct|cuota|reserva|plazo_meses|cobros?|coste|margen|precio|pvp)$|importe|ayudas_estimadas|cae_estimado|precio_ajustado/', $k)) return true;
    if ($llevaDinero($v)) return true;
  }
  return false;
};

/* =====================================================================
   3 · fecha_estado: migración sobre una tabla que ya existía sin la columna
   ===================================================================== */
echo "Migración de fecha_estado\n";
foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_();
olvidarTodo_();
/* Se deja la tabla como estaba ANTES de este cambio: sin las dos columnas y sin la marca de migración. */
$op = $T('OPERACIONES');
db_()->exec("ALTER TABLE `$op` DROP COLUMN `fecha_estado`, DROP COLUMN `fecha_estado_aprox`");
db_()->exec("DELETE FROM `zw_propiedades` WHERE `clave` IN ('MIGR_OP_FECHA_ESTADO', 'ESQUEMA_HUELLA')");
$vieja = db_()->prepare("INSERT INTO `$op` (`id`, `cliente_id`, `estado`, `fecha_propuesta`, `fecha_firma`, `fecha_instalacion`, `fecha_legalizacion`, `modificado`, `creado`, `total`, `base`, `importe_fv`)
                         VALUES (?, 'C-000900', ?, ?, ?, ?, ?, ?, ?, '12100', '10000', '12100')");
$vieja->execute(['OP-000901', 'instalada',  '', '2026-05-02', '2026-06-10', '', '2026-11-20 10:11:12', '2026-04-01']);   // fecha propia de la fase
$vieja->execute(['OP-000902', 'material',   '', '2026-07-01', '',           '', '2026-09-15 08:00:00', '2026-06-20']);   // sin fecha propia: modificado
$vieja->execute(['OP-000903', 'tramite',    '', '',           '',           '', '',                    '2026-03-03']);   // ni modificado: creado
$vieja->execute(['OP-000904', 'legalizada', '', '2026-01-10', '2026-02-01', $manana, '2026-08-08 09:09:09', '2026-01-01']); // legalización futura (dato malo): modificado
$vieja->execute(['OP-000905', 'firmada',    '', '10/05/2026', '',           '', '',                    '']);             // nada fiable: se queda vacía
$vieja->execute(['OP-000906', 'propuesta',  '2026-10-01', '', '',           '', '2026-12-01 12:00:00', '2026-10-01']);   // propuesta con su fecha
$columnas = fn() => array_column(db_()->query("SHOW COLUMNS FROM `$op`")->fetchAll(), 'Field');
$ok(!in_array('fecha_estado', $columnas(), true), 'punto de partida: la tabla de operaciones no tiene fecha_estado (como en producción hoy)');
$hecho = instalarEsquema_();
olvidarTodo_();
$ok(in_array('fecha_estado', $columnas(), true) && in_array('fecha_estado_aprox', $columnas(), true), 'instalarEsquema_ añade las dos columnas a la tabla que ya existía');
$ok((bool)array_filter($hecho, fn($x) => str_contains($x, 'fecha_estado rellenada en 5')), 'y rellena las operaciones que ya había (5 de 6)');
$ops = indexar_(leer_('OPERACIONES'));
$ok($ops['OP-000901']['fecha_estado'] === '2026-06-10' && txt_($ops['OP-000901']['fecha_estado_aprox']) === '', 'instalada: la fecha de instalación, exacta');
$ok($ops['OP-000902']['fecha_estado'] === '2026-09-15 08:00:00' && $ops['OP-000902']['fecha_estado_aprox'] === 'si', 'material: «modificado», marcada como aproximada');
$ok($ops['OP-000903']['fecha_estado'] === '2026-03-03' && $ops['OP-000903']['fecha_estado_aprox'] === 'si', 'sin «modificado»: «creado», aproximada');
$ok($ops['OP-000904']['fecha_estado'] === '2026-08-08 09:09:09' && $ops['OP-000904']['fecha_estado_aprox'] === 'si', 'una fecha propia futura no vale: «modificado», aproximada');
$ok(txt_($ops['OP-000905']['fecha_estado']) === '' && txt_($ops['OP-000905']['fecha_estado_aprox']) === '', 'sin ningún dato fiable se queda vacía (no se inventa)');
$ok($ops['OP-000906']['fecha_estado'] === '2026-10-01' && txt_($ops['OP-000906']['fecha_estado_aprox']) === '', 'propuesta: su fecha de propuesta, exacta');
$ok(num_($ops['OP-000901']['total']) == 12100 && num_($ops['OP-000901']['base']) == 10000 && txt_($ops['OP-000901']['modificado']) === '2026-11-20 10:11:12', 'la migración no toca importes ni «modificado»');
$ok(migrarFechaEstadoOperaciones_() === null, 'una segunda pasada no hace nada (ya está hecha)');
$ok(str_ends_with((string)prop_('MIGR_OP_FECHA_ESTADO'), '· 5'), 'el recuento son filas de verdad cambiadas (5)');
/* Si la migración no llegó a terminar (sin marca) pero la huella del esquema ya está guardada, asegurarEsquema_ la reintenta. */
setProp_('ESQUEMA_HUELLA', md5(json_encode(ESQUEMA)));
db_()->exec("DELETE FROM `zw_propiedades` WHERE `clave` = 'MIGR_OP_FECHA_ESTADO'");
db_()->exec("UPDATE `$op` SET `fecha_estado` = '', `fecha_estado_aprox` = '' WHERE `id` = 'OP-000903'");
olvidarTodo_();
asegurarEsquema_();
olvidarTodo_();
$ok(indexar_(leer_('OPERACIONES'))['OP-000903']['fecha_estado'] === '2026-03-03' && str_ends_with((string)prop_('MIGR_OP_FECHA_ESTADO'), '· 1'), 'migración a medias: asegurarEsquema_ la reintenta aunque la huella ya esté guardada');
$fuente = fn($f) => file_get_contents(__DIR__ . '/../api/' . $f);
$ok(preg_match('/function ejecutarCron_[^{]*\{[^}]*?asegurarEsquema_\(\)/s', $fuente('cron.php')) && preg_match('/asegurarEsquema_\(\);\s*\$tablas = \[\];/', $fuente('exportar.php'))
  && preg_match('/asegurarEsquema_\(\);[^\n]*\n\$sql = volcadoSql_/', $fuente('copia.php')) && preg_match('/function copiaSeguridad\(\): array \{\s*if \(function_exists\(\'asegurarEsquema_\'\)\) asegurarEsquema_\(\)/', $fuente('backup.php')),
  'el cron, el espejo (exportar.php) y las copias ponen el esquema al día antes de leer');
db_()->exec("UPDATE `$op` SET `fecha_estado` = '2026-12-24 10:00:00', `fecha_estado_aprox` = '' WHERE `id` = 'OP-000902'");
$ok(migrarFechaEstadoOperaciones_(true) === 0, 'forzada, solo mira las vacías: no pisa ninguna que ya tenga fecha');
olvidarTodo_();
$ok(indexar_(leer_('OPERACIONES'))['OP-000902']['fecha_estado'] === '2026-12-24 10:00:00', 'la fecha buena sigue en su sitio');
/* La primera petición tras el despliegue hace lo mismo sola (asegurarEsquema_). */
db_()->exec("ALTER TABLE `$op` DROP COLUMN `fecha_estado`, DROP COLUMN `fecha_estado_aprox`");
db_()->exec("DELETE FROM `zw_propiedades` WHERE `clave` IN ('MIGR_OP_FECHA_ESTADO', 'ESQUEMA_HUELLA')");
olvidarTodo_();
despachar_(['accion' => 'datos', 'token' => 'no-vale']);
olvidarTodo_();
$ok(in_array('fecha_estado', $columnas(), true) && indexar_(leer_('OPERACIONES'))['OP-000901']['fecha_estado'] === '2026-06-10', 'la primera petición tras desplegar añade la columna y la rellena sola');

/* ---------- base de datos limpia para el resto ---------- */
foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_();
olvidarTodo_();
$GLOBALS['ZW_CORREOS'] = []; $GLOBALS['ZW_GOOGLE_LLAMADAS'] = [];

$usr = function ($id, $nombre, $rol, $area = '') {
  $u = insertar_('USUARIOS', ['id' => $id, 'nombre' => $nombre, 'usuario' => strtolower($nombre), 'rol' => $rol, 'activo' => 'si', 'area' => $area, 'email' => strtolower($nombre) . '@ejemplo.test']);
  insertar_('SESIONES', ['token' => 'tk-' . $id, 'usuario_id' => $id, 'creado' => ahora_(), 'expira' => dentroDe_(600), 'ultimo_uso' => ahora_()]);
  return $u;
};
$super = $usr('U-000001', 'Super', 'superadmin');
$ruben = $usr('U-000002', 'Ruben', 'admin');
$nando = $usr('U-000004', 'Nando', 'admin', 'comercial');
$adm   = $usr('U-000105', 'Administrativa', 'admin');
$com   = $usr('U-000106', 'Comercial', 'comercial');
$cap   = $usr('U-000107', 'Captador', 'captador');
$agente = $usr('U-000108', 'Agente', 'agente');
$pide = function (string $accion, string $uid, array $p = []) { olvidarTodo_(); return despachar_(array_merge(['accion' => $accion, 'token' => 'tk-' . $uid], $p)); };
$opDe = fn($id) => (function () use ($id) { olvidarTodo_(); return buscar1_('OPERACIONES', fn($o) => mismo_($o['id'], $id)); })();

$cli = insertar_('CLIENTES', ['nombre' => 'Marta Prueba', 'direccion' => 'Calle Falsa 1', 'municipio' => 'Las Rozas', 'comercial_id' => 'U-000106', 'captador_id' => 'U-000107', 'estado' => 'ganado', 'fecha_estado' => '2026-11-01']);
$captacion = insertar_('CAPTACIONES', ['cliente_id' => $cli['id'], 'captador_id' => 'U-000107', 'comercial_id' => 'U-000106', 'fecha' => '2026-10-20', 'resultado' => 'venta']);
$opFv = insertar_('OPERACIONES', ['cliente_id' => $cli['id'], 'comercial_id' => 'U-000106', 'captador_id' => 'U-000107', 'referencia' => 'ZW-2026-AAAA', 'tipo' => 'fv',
  'estado' => 'firmada', 'fecha_firma' => '2026-11-01', 'forma_pago' => 'contado', 'importe_fv' => 12100, 'iva_pct' => 21, 'base' => 9999.99, 'total' => 12345.67,
  'cuota' => 150, 'paneles_num' => 10, 'observaciones' => 'Pagan 12.100 € al contado', 'fecha_estado' => '2026-11-01', 'modificado' => '2026-11-01 09:00:00']);
/* (a propósito, base y total NO cuadran con el desglose: guardarOperacion los recalcularía y los pisaría) */
foreach ([['firma', 6000, '2026-11-02'], ['final', 6345.67, '']] as [$c, $imp, $cobrado]) {
  insertar_('COBROS', ['operacion_id' => $opFv['id'], 'concepto' => $c, 'importe' => $imp, 'fecha_prevista' => '2026-11-08', 'fecha_cobro' => $cobrado,
    'estado' => $cobrado ? 'cobrado' : 'previsto', 'notas' => 'Generado automáticamente al crear la operación.', 'creado' => ahora_()]);
}
$cobrosDe = fn($id) => aJson_(array_map(function ($c) { unset($c['_fila']); return $c; }, (function () use ($id) { olvidarTodo_(); return filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $id)); })()));
$cobrosAntes = $cobrosDe($opFv['id']);

/* =====================================================================
   1 · cambiarEstadoOperacion
   ===================================================================== */
echo "cambiarEstadoOperacion · quién\n";
$r = $pide('cambiarEstadoOperacion', 'U-000106', ['id' => $opFv['id'], 'estado' => 'material']);
$ok(empty($r['ok']) && !$llevaDinero($r), 'el comercial (aunque sea SU operación) no puede');
$r = $pide('cambiarEstadoOperacion', 'U-000107', ['id' => $opFv['id'], 'estado' => 'material']);
$ok(empty($r['ok']), 'el captador tampoco');
$r = despachar_(['accion' => 'cambiarEstadoOperacion', 'token' => 'inventado', 'id' => $opFv['id'], 'estado' => 'material']);
$ok(empty($r['ok']) && ($r['sesion'] ?? null) === false, 'sin sesión, nada');
$ok($opDe($opFv['id'])['estado'] === 'firmada', 'y la operación sigue igual');

echo "cambiarEstadoOperacion · validaciones\n";
$mal = function (array $p, string $nombre, string $trozo = '') use ($pide, $ok, $opFv, $opDe, $llevaDinero) {
  $antes = $opDe($opFv['id']); unset($antes['_fila']);
  $r = $pide('cambiarEstadoOperacion', 'U-000105', $p + ['id' => $opFv['id']]);
  $despues = $opDe($opFv['id']); unset($despues['_fila']);
  $ok(empty($r['ok']) && ($trozo === '' || str_contains($r['error'] ?? '', $trozo)) && $antes === $despues && !$llevaDinero($r), $nombre);
};
$mal(['estado' => 'inventado'], 'un estado que no existe se rechaza', 'no existe');
$mal(['estado' => ''], 'sin estado se rechaza', 'Falta el estado');
$mal(['estado' => 'material', 'fecha_prevista_instalacion' => '15/01/2027'], 'fecha en formato no ISO', 'AAAA-MM-DD');
$mal(['estado' => 'material', 'fecha_prevista_instalacion' => '2027-02-30'], 'fecha que no existe (30 de febrero)', 'AAAA-MM-DD');
$mal(['estado' => 'material', 'fecha_instalacion' => '2026-12-01 10:00'], 'fecha con hora', 'AAAA-MM-DD');
$mal(['estado' => 'instalada', 'fecha_instalacion' => $manana], 'instalación futura', 'futura');
$mal(['estado' => 'legalizada', 'fecha_instalacion' => $ayer, 'fecha_legalizacion' => $manana], 'legalización futura', 'futura');
$mal(['estado' => 'legalizada', 'fecha_instalacion' => $ayer, 'fecha_legalizacion' => sumarDias_($hoy, -5)], 'legalización anterior a la instalación', 'anterior');
$mal(['estado' => 'instalada'], 'a instalada sin fecha de instalación', 'fecha de instalación');
$mal(['estado' => 'legalizada', 'fecha_instalacion' => $ayer], 'a legalizada sin fecha de legalización', 'fecha de legalización');
$mal(['estado' => 'material', 'fecha_instalacion' => ['x']], 'una fecha que no es texto', 'no vale');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => 'OP-999999', 'estado' => 'material']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'no existe'), 'una operación que no existe');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['estado' => 'material']);
$ok(empty($r['ok']), 'sin id');

echo "cambiarEstadoOperacion · mover de fase (administración)\n";
$log0 = count(leer_('LOG'));
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opFv['id'], 'estado' => 'material', 'fecha_prevista_instalacion' => sumarDias_($hoy, 20)]);
$o = $opDe($opFv['id']);
$ok(!empty($r['ok']) && $o['estado'] === 'material', 'administración pasa la obra de firmada a material');
$ok($o['fecha_prevista_instalacion'] === sumarDias_($hoy, 20), 'la instalación prevista puede ser futura y se guarda');
$ok(num_($o['base']) == 9999.99 && num_($o['total']) == 12345.67 && num_($o['importe_fv']) == 12100 && num_($o['cuota']) == 150 && $o['observaciones'] === 'Pagan 12.100 € al contado',
  'base, total, importes y el resto de la operación NO se tocan (guardarOperacion habría recalculado base y total)');
$ok($cobrosDe($opFv['id']) === $cobrosAntes, 'los cobros siguen exactamente igual');
$ok(substr(txt_($o['fecha_estado']), 0, 10) === $hoy && strlen(txt_($o['fecha_estado'])) === 19 && txt_($o['fecha_estado_aprox']) === '', 'fecha_estado = ahora, y ya no es aproximada');
$ok($o['modificado_por'] === 'U-000105' && substr(txt_($o['modificado']), 0, 10) === $hoy, 'modificado y modificado_por, al día');
$ok(!$llevaDinero($r) && ($r['operacion']['estado'] ?? '') === 'material' && ($r['operacion']['id'] ?? '') === $opFv['id'] && !array_key_exists('observaciones', $r['operacion'])
  && isset($r['operacion']['fecha_estado']) && !array_key_exists('cobros', $r), 'la respuesta a administración no lleva ni un campo de dinero (ni cobros, ni observaciones)');
$ok(($r['cambiado'] ?? null) === ['estado', 'fecha_prevista_instalacion'] && ($r['estado_anterior'] ?? '') === 'firmada', 'dice qué ha cambiado y de qué fase venía');
olvidarTodo_();
$nuevas = array_slice(leer_('LOG'), $log0);
$fila = array_values(array_filter($nuevas, fn($l) => ($l['accion'] ?? '') === 'editar_operacion'));
$ok(count($fila) === 1 && $fila[0]['entidad'] === 'OPERACIONES' && $fila[0]['entidad_id'] === $opFv['id'] && str_starts_with(txt_($fila[0]['detalle']), 'material')
  && $fila[0]['usuario_id'] === 'U-000105', 'queda en el registro como «editar_operacion», igual que guardarOperacion');
$ok(!preg_match('/12345|9999|12100/', aJson_($nuevas)), 'en el registro no se cuela ningún importe');
$ok(tipoDePeticion_('cambiarEstadoOperacion') === 'modificacion' && tipoDePeticion_('archivosSinIdentificar') === 'consulta', 'tipos de petición para el registro');
$ok(count(leer_('CAMBIOS')) === 0, 'no escribe en el histórico de la ficha (guardarOperacion tampoco lo hace)');

$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opFv['id'], 'estado' => 'material']);
$ok(!empty($r['ok']) && !empty($r['sin_cambios']) && !$llevaDinero($r), 'repetir lo mismo no cambia nada (sin_cambios) y tampoco manda dinero');

echo "cambiarEstadoOperacion · dirección de verdad\n";
$fe = $opDe($opFv['id'])['fecha_estado'];
$r = $pide('cambiarEstadoOperacion', 'U-000004', ['id' => $opFv['id'], 'estado' => 'instalada', 'fecha_instalacion' => $ayer]);
$o = $opDe($opFv['id']);
$ok(!empty($r['ok']) && $o['estado'] === 'instalada' && $o['fecha_instalacion'] === $ayer, 'Nando la pasa a instalada con su fecha');
$ok(num_($r['operacion']['total'] ?? 0) == 12345.67 && num_($r['operacion']['base'] ?? 0) == 9999.99, 'a la dirección de verdad sí le llega la operación entera');
$ok(num_($o['base']) == 9999.99 && num_($o['total']) == 12345.67 && $cobrosDe($opFv['id']) === $cobrosAntes, 'y tampoco así se tocan importes ni cobros');
$r = $pide('cambiarEstadoOperacion', 'U-000002', ['id' => $opFv['id'], 'estado' => 'legalizada', 'fecha_legalizacion' => $hoy]);
$ok(!empty($r['ok']) && $llevaDinero($r) && $opDe($opFv['id'])['estado'] === 'legalizada', 'Rubén (dirección de verdad) también, y la legalización de hoy vale');
$r = $pide('cambiarEstadoOperacion', 'U-000001', ['id' => $opFv['id'], 'estado' => 'cerrada']);
$ok(!empty($r['ok']) && $llevaDinero($r), 'el superadmin, igual');
$r = $pide('cambiarEstadoOperacion', 'U-000108', ['id' => $opFv['id'], 'estado' => 'legalizada']);
$ok(!empty($r['ok']) && !$llevaDinero($r), 'el agente (alcance todo + editarTodo) puede, pero no recibe dinero');

echo "cambiarEstadoOperacion · solo fechas\n";
actualizar_('CLIENTES', $cli['id'], ['estado' => 'ko']);
$fe = $opDe($opFv['id'])['fecha_estado'];
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opFv['id'], 'estado' => 'legalizada', 'fecha_instalacion' => sumarDias_($hoy, -3), 'fecha_legalizacion' => '']);
$o = $opDe($opFv['id']);
$ok(!empty($r['ok']) && $o['fecha_instalacion'] === sumarDias_($hoy, -3) && $o['fecha_legalizacion'] === $hoy, 'cambiar solo una fecha: se guarda, y una fecha vacía no borra la que había');
$ok($o['fecha_estado'] === $fe, 'si el estado no cambia, fecha_estado no se mueve');
olvidarTodo_();
$ok(buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cli['id']))['estado'] === 'ko', 'y el estado del cliente no se toca');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opFv['id'], 'estado' => 'legalizada', 'fecha_instalacion' => $hoy, 'fecha_legalizacion' => $ayer]);
$ok(empty($r['ok']), 'solo fechas, pero incoherentes: se rechaza');

echo "cambiarEstadoOperacion · lo que arrastra un cambio de estado\n";
$GLOBALS['ZW_CORREOS'] = [];
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opFv['id'], 'estado' => 'cancelada', 'motivo_perdida' => 'Se arrepiente']);
$ok(empty($r['ok']) && ($r['error'] ?? '') === 'Tiene dinero cobrado: lo cambia dirección.' && $opDe($opFv['id'])['estado'] === 'legalizada', 'con dinero cobrado, administración no puede sacarla de vendida (cancelar)');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opFv['id'], 'estado' => 'propuesta']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'dinero cobrado'), 'ni devolverla a propuesta');
$r = $pide('cambiarEstadoOperacion', 'U-000004', ['id' => $opFv['id'], 'estado' => 'propuesta']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'deshacer') && $opDe($opFv['id'])['estado'] === 'legalizada', 'a propuesta no vuelve ni dirección desde aquí: remite a «Firmado según proyecto → deshacer»');
$r = $pide('cambiarEstadoOperacion', 'U-000004', ['id' => $opFv['id'], 'estado' => 'financiacion']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'deshacer'), 'a financiación, tampoco');
$r = $pide('cambiarEstadoOperacion', 'U-000004', ['id' => $opFv['id'], 'estado' => 'cancelada']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'motivo') && $opDe($opFv['id'])['estado'] === 'legalizada', 'cancelar una vendida sin motivo de pérdida se rechaza (también a dirección)');
$r = $pide('cambiarEstadoOperacion', 'U-000004', ['id' => $opFv['id'], 'estado' => 'cancelada', 'motivo_perdida' => 'Se muda de casa']);
olvidarTodo_();
$ok(!empty($r['ok']) && buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cli['id']))['estado'] === 'perdido' && $opDe($opFv['id'])['motivo_perdida'] === 'Se muda de casa'
  && in_array('motivo_perdida', $r['cambiado'], true), 'dirección la cancela con su motivo: se guarda, y el cliente pasa a perdido (como con guardarOperacion)');
$ok($cobrosDe($opFv['id']) === $cobrosAntes, 'cancelar tampoco borra ni cambia cobros');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opFv['id'], 'estado' => 'instalacion']);
olvidarTodo_();
$ok(!empty($r['ok']) && buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cli['id']))['estado'] === 'ganado', 'al reactivarla (ya estaba firmada), el cliente vuelve a ganado');
$alCliente = array_filter($GLOBALS['ZW_CORREOS'], fn($m) => !str_contains((string)($m['to'] ?? ''), '@ejemplo.test'));
$ok(!$alCliente, 'ningún correo sale a nadie de fuera del equipo');

/* Sin firma: no se «firma» desde aquí. */
$cli2 = insertar_('CLIENTES', ['nombre' => 'Pedro Prueba', 'direccion' => 'Avenida Uno 2', 'municipio' => 'Boadilla del Monte', 'comercial_id' => 'U-000106', 'estado' => 'propuesta']);
$opProp = insertar_('OPERACIONES', ['cliente_id' => $cli2['id'], 'comercial_id' => 'U-000106', 'tipo' => 'fv_aero', 'estado' => 'propuesta', 'forma_pago' => 'contado',
  'importe_fv' => 10000, 'importe_aero' => 8000, 'iva_pct' => 21, 'base' => 14876.03, 'total' => 18000]);
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opProp['id'], 'estado' => 'firmada']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'Firmado según proyecto') && $opDe($opProp['id'])['estado'] === 'propuesta' && !$llevaDinero($r), 'una propuesta sin firmar no se pasa a firmada desde aquí');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opProp['id'], 'estado' => 'material']);
$ok(empty($r['ok']), 'ni saltándose la firma (propuesta → material)');
$ok(count(filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $opProp['id']))) === 0, 'y no se ha creado ningún cobro');
/* Una fecha de firma antigua que se quedó puesta no vale como firma. */
$opVieja = insertar_('OPERACIONES', ['cliente_id' => $cli2['id'], 'comercial_id' => 'U-000106', 'tipo' => 'fv', 'estado' => 'propuesta', 'fecha_firma' => '2026-03-01', 'total' => 9000, 'importe_fv' => 9000]);
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opVieja['id'], 'estado' => 'material']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'Firmado según proyecto') && $opDe($opVieja['id'])['estado'] === 'propuesta', 'una propuesta con una fecha_firma antigua no salta a una fase de vendida');
$opCanc = insertar_('OPERACIONES', ['cliente_id' => $cli2['id'], 'comercial_id' => 'U-000106', 'tipo' => 'fv', 'estado' => 'cancelada', 'fecha_firma' => '2026-03-01', 'total' => 9000, 'importe_fv' => 9000]);
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opCanc['id'], 'estado' => 'firmada']);
$ok(empty($r['ok']) && $opDe($opCanc['id'])['estado'] === 'cancelada', 'una cancelada con fecha_firma pero sin calendario de cobros tampoco (no consta firma vigente)');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opProp['id'], 'estado' => 'financiacion']);
olvidarTodo_();
$ok(!empty($r['ok']) && buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cli2['id']))['estado'] === 'negociando', 'propuesta → financiación sí (el cliente pasa a negociando)');
$ok(count(filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $opProp['id']))) === 0, 'sin cobros nuevos');
/* Sin importe: la regla de guardarOperacion. */
$opSin = insertar_('OPERACIONES', ['cliente_id' => $cli2['id'], 'comercial_id' => 'U-000106', 'tipo' => 'aero', 'estado' => 'firmada', 'fecha_firma' => '2026-12-01', 'total' => 0]);
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opSin['id'], 'estado' => 'material']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'importe') && $opDe($opSin['id'])['estado'] === 'firmada', 'una operación sin importe no se mueve de fase (regla de guardarOperacion)');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opSin['id'], 'estado' => 'propuesta']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'deshacer') && $opDe($opSin['id'])['fecha_firma'] === '2026-12-01', 'firmada (sin cobros) → propuesta: remite a deshacer la firma');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opSin['id'], 'estado' => 'cancelada']);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'motivo'), 'cancelarla sin motivo, no');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opSin['id'], 'estado' => 'cancelada', 'motivo_perdida' => str_repeat('x', 400)]);
$ok(!empty($r['ok']) && mb_strlen($opDe($opSin['id'])['motivo_perdida']) === 300 && !array_key_exists('motivo_perdida', $r['operacion']), 'sin dinero cobrado, administración sí la cancela con su motivo (recortado a 300)');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opProp['id'], 'estado' => 'cancelada']);
$ok(!empty($r['ok']), 'una que no estaba vendida se cancela sin exigir motivo');
$pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opProp['id'], 'estado' => 'propuesta']);
/* La guardia no cuenta las llamadas que no cambian nada. */
$cuenta = fn() => (function () { olvidarTodo_(); $g = json_decode((string)(config_()['guardia_U-000105'] ?? ''), true); return [(int)($g['cambios'] ?? 0), count($g['fichas'] ?? [])]; })();
$antesG = $cuenta();
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opVieja['id'], 'estado' => 'propuesta']);
$ok(!empty($r['sin_cambios']) && $cuenta() === $antesG && $antesG[0] > 0, 'guardia: una llamada con sin_cambios no suma ni cambios ni fichas');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $opVieja['id'], 'estado' => 'financiacion']);
$ok(!empty($r['ok']) && $cuenta()[0] === $antesG[0] + 1 && GUARDIA_MAX_FICHAS === 15, 'un cambio de verdad sí cuenta, y el límite sigue en 15 fichas');

/* =====================================================================
   3 · fecha_estado por los demás caminos
   ===================================================================== */
echo "fecha_estado · guardarOperacion y la firma\n";
$r = $pide('guardarOperacion', 'U-000004', ['operacion' => ['cliente_id' => $cli2['id'], 'tipo' => 'fv', 'estado' => 'propuesta', 'importe_fv' => 12100, 'iva_pct' => 21,
  'forma_pago' => 'financiado', 'fecha_estado' => '2020-01-01', 'fecha_estado_aprox' => 'si']]);
$nueva = $r['operacion'] ?? [];
$ok(!empty($r['ok']) && substr(txt_($nueva['fecha_estado'] ?? ''), 0, 10) === $hoy && txt_($nueva['fecha_estado_aprox'] ?? '') === '', 'operación nueva: fecha_estado = ahora (lo que mande el navegador no cuenta)');
$ok(array_keys($r) === ['ok', 'operacion', 'cobros'], 'guardarOperacion responde con las mismas claves de siempre');
db_()->exec("UPDATE `" . $T('OPERACIONES') . "` SET `fecha_estado` = '2026-12-01 10:00:00' WHERE `id` = " . db_()->quote($nueva['id']));
$r = $pide('guardarOperacion', 'U-000004', ['operacion' => ['id' => $nueva['id'], 'cliente_id' => $cli2['id'], 'tipo' => 'fv', 'estado' => 'propuesta', 'importe_fv' => 13310, 'iva_pct' => 21,
  'forma_pago' => 'financiado', 'fecha_estado' => '2020-01-01']]);
$ok(!empty($r['ok']) && $opDe($nueva['id'])['fecha_estado'] === '2026-12-01 10:00:00' && num_($opDe($nueva['id'])['total']) == 13310, 'guardar sin cambiar de estado no mueve fecha_estado (y sigue recalculando el total, como siempre)');
$r = $pide('guardarOperacion', 'U-000004', ['operacion' => ['id' => $nueva['id'], 'cliente_id' => $cli2['id'], 'tipo' => 'fv', 'estado' => 'financiacion', 'importe_fv' => 13310, 'iva_pct' => 21, 'forma_pago' => 'financiado']]);
$ok(!empty($r['ok']) && substr(txt_($opDe($nueva['id'])['fecha_estado']), 0, 10) === $hoy && array_keys($r) === ['ok', 'operacion', 'cobros'], 'guardarOperacion con cambio de estado: fecha_estado = ahora');
db_()->exec("UPDATE `" . $T('OPERACIONES') . "` SET `fecha_estado` = '2026-12-01 10:00:00', `fecha_estado_aprox` = 'si' WHERE `id` = " . db_()->quote($nueva['id']));
$r = $pide('firmarSegunProyecto', 'U-000004', ['cliente_id' => $cli2['id'], 'operacion_id' => $nueva['id'], 'fecha_firma' => $hoy]);
$o = $opDe($nueva['id']);
$ok(!empty($r['ok']) && $o['estado'] === 'firmada' && substr(txt_($o['fecha_estado']), 0, 10) === $hoy && txt_($o['fecha_estado_aprox']) === '', '«Firmado según proyecto» también apunta fecha_estado');
$ok(count(filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $nueva['id']))) === 2, 'y sigue creando su calendario de cobros como antes');
$r = $pide('cambiarEstadoOperacion', 'U-000105', ['id' => $nueva['id'], 'estado' => 'tramite']);
$ok(!empty($r['ok']) && count(filtrar_('COBROS', fn($c) => mismo_($c['operacion_id'], $nueva['id']))) === 2, 'una vez firmada, administración ya la mueve (y los cobros, intactos)');
$r = $pide('datos', 'U-000105');
$enDatos = indexar_($r['operaciones'] ?? [])[$nueva['id']] ?? [];
$ok(substr(txt_($enDatos['fecha_estado'] ?? ''), 0, 10) === $hoy && array_key_exists('fecha_estado_aprox', $enDatos), '«datos» devuelve fecha_estado en cada operación');
$r = $pide('calendarioInstalaciones', 'U-000105', ['mes' => substr($hoy, 0, 7)]);
$inst = array_values(array_filter($r['instalaciones'] ?? [], fn($i) => $i['op_id'] === $nueva['id']))[0] ?? [];
$ok(!empty($r['ok']) && substr(txt_($inst['fecha_estado'] ?? ''), 0, 10) === $hoy && !$llevaDinero($r), '«calendarioInstalaciones» también, y sigue sin dinero');

/* =====================================================================
   2 · IBI e ICIO como trámites
   ===================================================================== */
echo "IBI e ICIO\n";
$claves = fn($r) => array_column($r['docs'] ?? [], 'estado', 'clave');
$cFv = insertar_('CLIENTES', ['nombre' => 'Solo Fotovoltaica', 'direccion' => 'Calle Sol 3', 'municipio' => 'Pozuelo', 'comercial_id' => 'U-000106', 'estado' => 'ganado']);
$oFv = insertar_('OPERACIONES', ['cliente_id' => $cFv['id'], 'comercial_id' => 'U-000106', 'tipo' => 'fv', 'estado' => 'firmada', 'fecha_firma' => DOCS_IBI_ICIO_DESDE, 'forma_pago' => 'contado', 'total' => 9000, 'importe_fv' => 9000]);
$cAe = insertar_('CLIENTES', ['nombre' => 'Solo Aerotermia', 'direccion' => 'Calle Aire 4', 'municipio' => 'Majadahonda', 'comercial_id' => 'U-000106', 'estado' => 'ganado']);
insertar_('OPERACIONES', ['cliente_id' => $cAe['id'], 'comercial_id' => 'U-000106', 'tipo' => 'aero', 'estado' => 'instalada', 'fecha_firma' => '2026-10-01', 'fecha_instalacion' => '2026-11-15', 'total' => 14000, 'importe_aero' => 14000]);
$r = $pide('docsTramite', 'U-000105', ['cliente_id' => $cFv['id']]);
$k = $claves($r);
$ok(($k['icio'] ?? '') === 'falta' && ($k['ibi'] ?? '') === 'luego', 'fotovoltaica firmada: el ICIO ya se pide; la bonificación del IBI, al terminar la instalación');
$dIcio = array_values(array_filter($r['docs'], fn($d) => $d['clave'] === 'icio'))[0];
$dIbi = array_values(array_filter($r['docs'], fn($d) => $d['clave'] === 'ibi'))[0];
$ok($dIcio['grupo'] === 'tramite' && $dIcio['tipo_doc'] === 'icio' && $dIcio['opcional'] === true && $dIcio['que'] === 'icio' && $dIcio['responsable'] === 'Rubén'
  && $dIbi['tipo_doc'] === 'bonificacion_ibi' && $dIbi['que'] === 'bonificacion_ibi' && $dIbi['opcional'] === true
  && array_keys($dIcio) === ['clave', 'tipo_doc', 'nombre', 'icono', 'grupo', 'estado', 'archivo', 'cuando', 'responsable', 'opcional', 'que'],
  'llevan la misma forma que los demás (grupo trámite, opcionales, mismas claves)');
$ok(in_array('ICIO bonificado (hasta el 95 %)', $r['nombres_faltan'], true) && $r['faltan'] === count(array_filter($k, fn($e) => $e === 'falta')), 'el ICIO cuenta en «faltan» de la ficha');
$k = $claves($pide('docsTramite', 'U-000105', ['cliente_id' => $cAe['id']]));
$ok(!isset($k['icio']) && !isset($k['ibi']) && isset($k['cite']), 'aerotermia sola: ni IBI ni ICIO (y sus trámites de siempre siguen)');
actualizar_('OPERACIONES', $oFv['id'], ['estado' => 'instalada', 'fecha_instalacion' => $ayer]);
$k = $claves($pide('docsTramite', 'U-000105', ['cliente_id' => $cFv['id']]));
$ok(($k['icio'] ?? '') === 'falta' && ($k['ibi'] ?? '') === 'falta' && ($k['cie'] ?? '') === 'falta', 'instalada: faltan los dos, junto al CIE de siempre');
$r = $pide('docsTramitePendientes', 'U-000105');
$fila = array_values(array_filter($r['clientes'] ?? [], fn($f) => $f['cliente_id'] === $cFv['id']))[0] ?? ['faltan_tramite' => []];
$ok(!empty($r['ok']) && in_array('icio', array_column($fila['faltan_tramite'], 'clave'), true) && in_array('ibi', array_column($fila['faltan_tramite'], 'clave'), true)
  && array_keys($fila) === ['cliente_id', 'cliente', 'direccion', 'fase', 'fv', 'aero', 'hay', 'de', 'faltan_tramite', 'faltan_cliente'], 'docsTramitePendientes los recoge, con la forma de siempre');
$filaAe = array_values(array_filter($r['clientes'] ?? [], fn($f) => $f['cliente_id'] === $cAe['id']))[0] ?? ['faltan_tramite' => []];
$ok(!array_intersect(['icio', 'ibi'], array_column($filaAe['faltan_tramite'], 'clave')), 'y no se los pide a la aerotermia sola');
/* El recibo del IBI que aporta el cliente no es la bonificación. */
insertar_('ARCHIVOS', ['cliente_id' => $cFv['id'], 'clase' => 'documento', 'nombre' => 'recibo ibi 2026.pdf', 'archivo_id' => 'd-1', 'mime' => 'application/pdf', 'subido_por' => 'U-000106', 'subido' => '2026-12-02 10:00:00', 'tipo_doc' => 'ibi']);
$k = $claves($pide('docsTramite', 'U-000105', ['cliente_id' => $cFv['id']]));
$ok(($k['ibi'] ?? '') === 'falta', 'el recibo del IBI del cliente (tipo «ibi») no da por hecha la bonificación');
/* Subirlos: solo dirección / administración. */
$r = $pide('subirArchivo', 'U-000106', ['cliente_id' => $cFv['id'], 'datos' => base64_encode('pdf'), 'nombre' => 'icio.pdf', 'mime' => 'application/pdf', 'clase' => 'documento', 'tipo_doc' => 'icio']);
$ok(empty($r['ok']), 'un comercial no puede subir el ICIO como trámite (igual que el CIE o el CITE)');
$r = $pide('subirArchivo', 'U-000105', ['cliente_id' => $cFv['id'], 'datos' => base64_encode('pdf'), 'nombre' => 'liquidacion.pdf', 'mime' => 'application/pdf', 'clase' => 'documento', 'tipo_doc' => 'icio']);
$k = $claves($pide('docsTramite', 'U-000105', ['cliente_id' => $cFv['id']]));
$ok(!empty($r['ok']) && ($k['icio'] ?? '') === 'ok', 'administración sube el ICIO y queda como entregado');
$r = $pide('noHaceFaltaTramite', 'U-000105', ['cliente_id' => $cFv['id'], 'que' => 'bonificacion_ibi', 'no_hace_falta' => true]);
$k = $claves($r);
$ok(!empty($r['ok']) && ($k['ibi'] ?? '') === 'no_aplica', '«No hace falta» vale para la bonificación del IBI');
$r = $pide('noHaceFaltaTramite', 'U-000105', ['cliente_id' => $cFv['id'], 'que' => 'bonificacion_ibi', 'no_hace_falta' => false]);
$ok(($claves($r)['ibi'] ?? '') === 'falta', 'y se puede deshacer');
$r = $pide('noHaceFaltaTramite', 'U-000105', ['cliente_id' => $cFv['id'], 'que' => 'cie', 'no_hace_falta' => true]);
$ok(empty($r['ok']), 'lo que no es opcional (el CIE) sigue sin poder marcarse');
$r = $pide('noHaceFaltaTramite', 'U-000105', ['cliente_id' => $cFv['id'], 'que' => 'cae', 'no_hace_falta' => true]);
$ok(!empty($r['ok']), 'CAE y WIXER siguen funcionando igual');
$ok(tipoDocDetectado_(['nombre' => 'Bonificación IBI resolución.pdf']) === 'bonificacion_ibi' && tipoDocDetectado_(['nombre' => 'Liquidacion ICIO ayuntamiento.pdf']) === 'icio'
  && tipoDocDetectado_(['nombre' => 'recibo IBI 2025.pdf']) === 'ibi' && tipoDocDetectado_(['nombre' => 'inicio de obra.pdf']) === '', 'detección por nombre: bonificación del IBI, ICIO, y el recibo del IBI sigue siendo «ibi»');
$tipos = array_column($pide('tiposDoc', 'U-000105')['tipos'] ?? [], 'nombre', 'id');
$ok(isset($tipos['icio'], $tipos['bonificacion_ibi'], $tipos['ibi'], $tipos['cie']), 'tiposDoc ofrece los dos tipos nuevos además de los de siempre');
/* Corte provisional: las ventas anteriores no los piden. */
$ok(DOCS_IBI_ICIO_DESDE === '2026-12-28', 'el corte está en un único sitio (DOCS_IBI_ICIO_DESDE)');
$cAnt = insertar_('CLIENTES', ['nombre' => 'Obra Antigua', 'direccion' => 'Calle Vieja 5', 'municipio' => 'Algete', 'estado' => 'ganado']);
insertar_('OPERACIONES', ['cliente_id' => $cAnt['id'], 'tipo' => 'fv', 'estado' => 'instalada', 'fecha_firma' => '2026-12-27', 'fecha_instalacion' => '2026-12-27', 'creado' => '2027-01-15', 'total' => 9000, 'importe_fv' => 9000]);
$r = $pide('docsTramite', 'U-000105', ['cliente_id' => $cAnt['id']]);
$k = $claves($r);
$ok(!isset($k['icio']) && !isset($k['ibi']) && ($k['cie'] ?? '') === 'falta' && !array_filter($r['nombres_faltan'], fn($n) => preg_match('/IBI|ICIO/', $n)), 'firmada el día antes del corte: ni casilla ni «FALTA» de IBI/ICIO; el CIE sí');
$r = $pide('docsTramitePendientes', 'U-000105');
$filaAnt = array_values(array_filter($r['clientes'] ?? [], fn($f) => $f['cliente_id'] === $cAnt['id']))[0] ?? ['faltan_tramite' => []];
$ok(!array_intersect(['icio', 'ibi'], array_column($filaAnt['faltan_tramite'], 'clave')), 'y tampoco salen en la lista de pendientes');
$cAlta = insertar_('CLIENTES', ['nombre' => 'Sin Fecha Firma', 'direccion' => 'Calle Nueva 6', 'municipio' => 'Algete', 'estado' => 'ganado']);
$oAlta = insertar_('OPERACIONES', ['cliente_id' => $cAlta['id'], 'tipo' => 'fv_aero', 'estado' => 'material', 'creado' => '2026-12-28', 'total' => 9000, 'importe_fv' => 9000]);
$ok(($claves($pide('docsTramite', 'U-000105', ['cliente_id' => $cAlta['id']]))['icio'] ?? '') === 'falta', 'sin fecha de firma cuenta la de alta: dada de alta el día del corte, sí se piden');
actualizar_('OPERACIONES', $oAlta['id'], ['creado' => '2026-12-20']);
$ok(!isset($claves($pide('docsTramite', 'U-000105', ['cliente_id' => $cAlta['id']]))['icio']), 'y con alta anterior al corte, no');
$r = $pide('tramites', 'U-000105');
$ok(!empty($r['ok']) && !str_contains(aJson_($r), 'icio'), '«tramites» (expedientes de CAE y WIXER) responde como siempre: IBI e ICIO no son expedientes de esa tabla');

/* =====================================================================
   4 · archivosSinIdentificar
   ===================================================================== */
echo "archivosSinIdentificar\n";
$cta = insertar_('PORTAL_CUENTAS', ['tipo' => 'contrata', 'usuario' => 'instalador@ejemplo.test', 'email' => 'instalador@ejemplo.test', 'nombre' => 'Pepe', 'empresa' => 'Montajes Pepe', 'activo' => 'si']);
$arch = function (array $d) use ($cFv) {
  return insertar_('ARCHIVOS', $d + ['cliente_id' => $cFv['id'], 'clase' => 'documento', 'archivo_id' => 'd-x', 'mime' => 'application/pdf', 'subido_por' => 'U-000106',
    'miniatura' => 'data:image/png;base64,AAAA', 'bytes' => 1000]);
};
$a1 = $arch(['nombre' => 'scan0001.pdf', 'subido' => '2026-12-20 10:00:00']);                                             // sin tipo ni pista
$a2 = $arch(['nombre' => 'documento escaneado.pdf', 'subido' => '2026-12-26 09:00:00', 'subido_por' => $cta['id']]);     // lo subió una subcontrata
$a3 = $arch(['nombre' => 'boletin cie.pdf', 'subido' => '2026-12-22 09:00:00', 'tipo_doc' => 'ninguno']);                // parecía un CIE y no lo subió dirección
$a4 = $arch(['nombre' => 'IMG_2231.jpg', 'subido' => '2026-12-25 09:00:00', 'clase' => 'foto', 'mime' => 'image/jpeg']); // foto sin pista
$a5 = $arch(['nombre' => 'informe interno.xlsx', 'subido' => '2026-12-27 08:00:00', 'clase' => 'direccion', 'notas' => 'cobrado 1.234 €']); // de dirección
$a6 = $arch(['nombre' => 'CITE instalacion.pdf', 'subido' => '2026-12-21 09:00:00']);                                    // se deduce por el nombre: identificado
$a7 = $arch(['nombre' => 'x.pdf', 'subido' => '2026-12-23 09:00:00', 'tipo_doc' => 'garantia']);                         // con tipo guardado
$a8 = $arch(['nombre' => 'video promo.mp4', 'subido' => '2026-12-27 09:00:00', 'clase' => 'mk_video', 'mime' => 'video/mp4']); // marketing
insertar_('ARCHIVOS', ['cliente_id' => 'C-999999', 'clase' => 'documento', 'nombre' => 'huerfano.pdf', 'subido' => '2026-12-27 10:00:00']);   // de un cliente que ya no existe
insertar_('ARCHIVOS', ['cliente_id' => '', 'clase' => 'documento', 'nombre' => 'sin cliente.pdf', 'subido' => '2026-12-27 10:00:00']);

$r = $pide('archivosSinIdentificar', 'U-000106');
$ok(empty($r['ok']) && !isset($r['archivos']), 'un comercial no puede pedir la lista');
$ok(empty($pide('archivosSinIdentificar', 'U-000107')['ok']), 'un captador tampoco');
$log0 = count(leer_('LOG'));
$r = $pide('archivosSinIdentificar', 'U-000105');
$ids = array_column($r['archivos'] ?? [], 'id');
$ok(!empty($r['ok']) && $ids === [$a2['id'], $a4['id'], $a3['id'], $a1['id']], 'administración: los cuatro sin identificar, del más reciente al más antiguo');
$ok(!in_array($a5['id'], $ids, true) && !str_contains(aJson_($r), '1.234'), 'el documento de clase «direccion» NO le llega a administración');
$ok(!in_array($a6['id'], $ids, true) && !in_array($a7['id'], $ids, true) && !in_array($a8['id'], $ids, true), 'no salen los identificados (por tipo guardado o por nombre) ni el marketing');
$f = $r['archivos'][0];
$ok($f['cliente_id'] === $cFv['id'] && $f['cliente'] === 'Solo Fotovoltaica' && $f['direccion'] === 'Calle Sol 3, Pozuelo' && $f['nombre'] === 'documento escaneado.pdf'
  && $f['clase'] === 'documento' && $f['subido'] === '2026-12-26 09:00:00' && $f['subido_por'] === $cta['id'] && $f['subido_por_nombre'] === 'Montajes Pepe',
  'cada fila: cliente, dirección, nombre del archivo, clase, fecha y quién lo subió (también si fue una subcontrata)');
$ok(array_keys($f) === ['id', 'cliente_id', 'cliente', 'direccion', 'nombre', 'clase', 'mime', 'es_imagen', 'subido', 'subido_por', 'subido_por_nombre', 'notas', 'obra_id', 'quitado_a_mano', 'sugerencia', 'sugerencia_nombre']
  && !str_contains(aJson_($r), 'base64') && !$llevaDinero($r), 'forma exacta de la fila; sin miniaturas ni dinero');
$f3 = array_values(array_filter($r['archivos'], fn($x) => $x['id'] === $a3['id']))[0];
$ok($f3['quitado_a_mano'] === true && $f3['sugerencia'] === 'cie' && $f3['subido_por_nombre'] === 'Comercial', 'el que se guardó sin tipo por parecer un trámite lleva la sugerencia («cie»)');
$ok($r['cuantos'] === 4 && $r['hay_mas'] === false && $r['limite'] === 200 && ($r['por_clase'] ?? null) == ['documento' => 3, 'foto' => 1], 'recuento, límite por defecto (200) y reparto por clase');
olvidarTodo_();
$ok(!array_filter(array_slice(leer_('LOG'), $log0), fn($l) => ($l['tipo'] ?? '') === 'modificacion'), 'es una lectura: no deja ninguna modificación en el registro');
$r = $pide('archivosSinIdentificar', 'U-000004');
$ok(in_array($a5['id'], array_column($r['archivos'], 'id'), true) && $r['archivos'][0]['id'] === $a5['id'] && $r['cuantos'] === 5, 'a la dirección de verdad (Nando) sí le sale el de clase «direccion»');
$ok(in_array($a5['id'], array_column($pide('archivosSinIdentificar', 'U-000001')['archivos'], 'id'), true), 'y al superadmin');
$r = $pide('archivosSinIdentificar', 'U-000105', ['limite' => 2]);
$ok(count($r['archivos']) === 2 && $r['cuantos'] === 4 && $r['hay_mas'] === true && array_column($r['archivos'], 'id') === [$a2['id'], $a4['id']], 'con límite: los 2 más recientes y avisa de que hay más');
$r = $pide('archivosSinIdentificar', 'U-000105', ['limite' => 999999]);
$ok($r['limite'] === 1000, 'el límite tiene tope (1000)');
$r = $pide('archivosSinIdentificar', 'U-000105', ['limite' => -5]);
$ok($r['limite'] === 200, 'un límite absurdo vuelve al de por defecto');
$r = $pide('archivosSinIdentificar', 'U-000105', ['fotos' => false]);
$ok(array_column($r['archivos'], 'id') === [$a2['id'], $a3['id'], $a1['id']], 'fotos: false deja fuera las imágenes');
$r = $pide('archivosSinIdentificar', 'U-000105', ['clase' => 'foto']);
$ok(array_column($r['archivos'], 'id') === [$a4['id']], 'clase: solo esa clase');
$r = $pide('archivosSinIdentificar', 'U-000105', ['clase' => 'direccion']);
$ok($r['archivos'] === [] && $r['cuantos'] === 0, 'ni pidiendo la clase «direccion» a propósito le llega a administración');
/* Identificarlo lo saca de la lista. */
$pide('guardarTipoArchivo', 'U-000105', ['id' => $a1['id'], 'tipo_doc' => 'garantia']);
$ok(!in_array($a1['id'], array_column($pide('archivosSinIdentificar', 'U-000105')['archivos'], 'id'), true), 'al identificar un archivo (guardarTipoArchivo) deja de salir');

/* =====================================================================
   Nada a Google (hojas, calendario) ni al cliente
   ===================================================================== */
echo "Ni hojas, ni calendario, ni cliente\n";
$malas = array_filter($GLOBALS['ZW_GOOGLE_LLAMADAS'], fn($s) => preg_match('/hoja|calendar|evento|sheet/i', $s));
$ok(!$malas, 'en toda la prueba no se ha pedido nada a hojas de Google ni al calendario (solo Drive al subir): ' . implode(',', array_unique($GLOBALS['ZW_GOOGLE_LLAMADAS'])));
$ok(ENVIOS_A_CLIENTE_PAUSADOS === true, 'la pausa de envíos al cliente sigue puesta');
$fuera = array_filter($GLOBALS['ZW_CORREOS'], fn($m) => !preg_match('/@ejemplo\.test/', (string)($m['to'] ?? '')));
$ok(!$fuera, 'ningún correo a nadie que no sea del equipo de prueba (' . count($GLOBALS['ZW_CORREOS']) . ' simulados)');

echo $fallos ? "\n$fallos FALLOS\n" : "\nTodo bien\n";
exit($fallos ? 1 : 0);
