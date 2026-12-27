<?php
/* Prueba de las restricciones del 27/12/2026 (Nando):
 *  - los documentos de clase «direccion» solo los ve la dirección de verdad (superadmin, Rubén, Fernando, Nando);
 *  - validar una obra y enseñar archivos al cliente, solo la dirección de verdad;
 *  - «Al cliente hasta nueva orden no se le manda nada»: portalCorreo_() retiene los correos a clientes.
 * Contra una base de datos DE PRUEBA (mismo arranque que pruebas/sencillo.php). Borra y crea las tablas zw_*.
 */
$dsn = getenv('ZW_PRUEBA_DSN') ?: '';
if (!preg_match('/dbname=[^;]*prueba/i', $dsn)) { fwrite(STDERR, "Falta ZW_PRUEBA_DSN de prueba.\n"); exit(2); }
$GLOBALS['ZW_PRUEBAS'] = true;
$GLOBALS['ZW_CORREOS'] = [];
$GLOBALS['ZW_DB_CFG'] = ['dsn' => $dsn, 'usuario' => getenv('ZW_PRUEBA_USUARIO') ?: '', 'clave' => getenv('ZW_PRUEBA_CLAVE') ?: ''];
$GLOBALS['ZW_GOOGLE'] = fn($s, $p) => ['ok' => true, 'id' => 'drive-x', 'resultado' => []];
require __DIR__ . '/../api/cargar.php';

$fallos = 0;
$ponCfg = function ($k, $v) { $GLOBALS['ZW_CONFIG_CACHE'] = array_merge(config_(), [$k => $v]); };
$ok = function ($cond, $nombre) use (&$fallos) { echo ($cond ? '  ok · ' : '  FALLA · ') . $nombre . "\n"; if (!$cond) $fallos++; };

foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_();
olvidarTodo_();

$usr = function ($id, $nombre, $rol) {
  return insertar_('USUARIOS', ['id' => $id, 'nombre' => $nombre, 'usuario' => strtolower($nombre), 'rol' => $rol, 'activo' => 'si', 'area' => '', 'email' => strtolower($nombre) . '@ejemplo.test']);
};
$super = $usr('U-000001', 'Super', 'superadmin');
$ruben = $usr('U-000002', 'Ruben', 'admin');
$nando = $usr('U-000004', 'Nando', 'admin');
$adm   = $usr('U-000105', 'Administrativa', 'admin');
$com   = $usr('U-000106', 'Comercial', 'comercial');

$dirDoc = ['id' => 'A-1', 'clase' => 'direccion'];
$foto = ['id' => 'A-2', 'clase' => 'foto'];
echo "Documentos de dirección\n";
$ok(veArchivo_($super, $dirDoc), 'el superadmin ve el documento de dirección');
$ok(veArchivo_($ruben, $dirDoc), 'Rubén lo ve');
$ok(veArchivo_($nando, $dirDoc), 'Nando lo ve');
$ok(!veArchivo_($adm, $dirDoc), 'una administrativa (admin, alcance todo) ya NO lo ve');
$ok(!veArchivo_($com, $dirDoc), 'un comercial no lo ve');
$ok(veArchivo_($adm, $foto) && veArchivo_($com, $foto), 'una foto la sigue viendo todo el que ve la ficha');

echo "Enseñar archivos al cliente\n";
$cli = insertar_('CLIENTES', ['nombre' => 'Cliente Prueba', 'direccion' => 'Calle Prueba 1', 'municipio' => 'Madrid']);
$arch = insertar_('ARCHIVOS', ['cliente_id' => $cli['id'], 'clase' => 'documento', 'nombre' => 'cie.pdf', 'archivo_id' => 'drive-1']);
$r = accVisibleArchivoPortal_($adm, ['id' => $arch['id'], 'visible' => true]);
$ok(empty($r['ok']) && str_contains($r['error'] ?? '', 'Nando'), 'la administrativa no puede enseñar un archivo al cliente');
$r = accVisibleArchivoPortal_($nando, ['id' => $arch['id'], 'visible' => true]);
$ok(!empty($r['ok']), 'Nando sí puede (el correo, si lo hubiera, queda pausado)');
$r = accVisibleArchivoPortal_($adm, ['id' => $arch['id'], 'visible' => false]);
$ok(!empty($r['ok']), 'ocultar un archivo sí lo puede hacer administración');

echo "Validar obra\n";
$op = insertar_('OPERACIONES', ['cliente_id' => $cli['id'], 'estado' => 'instalada', 'tipo' => 'aero']);
$obra = insertar_('OBRAS', ['operacion_id' => $op['id'], 'cliente_id' => $cli['id'], 'contrata_id' => '', 'especialidad' => 'aerotermia', 'estado' => 'terminada']);
$cta = insertar_('PORTAL_CUENTAS', ['tipo' => 'cliente', 'usuario' => 'cliente@ejemplo.test', 'email' => 'cliente@ejemplo.test', 'nombre' => 'Cliente Prueba', 'cliente_id' => $cli['id'], 'activo' => 'si']);
try { $r = accGuardarObraPortal_($adm, ['obra' => ['id' => $obra['id'], 'estado' => 'validada']]); } catch (Throwable $e) { $r = ['ok' => false, 'error' => $e->getMessage()]; }
$ok(empty($r['ok']), 'la administrativa no puede validar una obra');
$GLOBALS['ZW_CORREOS'] = [];
try { $r = accGuardarObraPortal_($nando, ['obra' => ['id' => $obra['id'], 'estado' => 'validada']]); } catch (Throwable $e) { $r = ['ok' => false, 'error' => $e->getMessage()]; }
$ok(!empty($r['ok']), 'Nando sí puede validar');
$aCliente = array_filter($GLOBALS['ZW_CORREOS'], fn($m) => str_contains((string)($m['to'] ?? ''), 'cliente@ejemplo.test'));
$ok(!$aCliente, 'al validar, el correo «Tu instalación está terminada» NO sale (pausado)');

echo "Correos al cliente pausados\n";
$ponCfg('portal_correos_permitidos', 'todos');   // ni con «todos» sale
$GLOBALS['ZW_CORREOS'] = [];
$ok(portalCorreo_('cliente@ejemplo.test', 'Asunto', 'Título', '<p>x</p>', ['tipo' => 'cliente', 'id' => 'X']) === false, 'con «todos», un correo a un cliente se retiene');
$ok(portalCorreo_('otro@ejemplo.test', 'Asunto', 'Título', '<p>x</p>') === false, 'sin tipo (se toma por cliente), se retiene');
$ok(portalCorreo_('contrata@ejemplo.test', 'Asunto', 'Título', '<p>x</p>', ['tipo' => 'contrata', 'id' => 'Y']) === true, 'a una subcontrata sí sale');
$ok(count($GLOBALS['ZW_CORREOS']) === 1, 'solo ha salido el de la subcontrata');
$ponCfg('portal_correos_permitidos', 'prueba@ejemplo.test');
$ok(portalCorreo_('prueba@ejemplo.test', 'Asunto', 'Título', '<p>x</p>', ['tipo' => 'cliente', 'id' => 'Z']) === true, 'la dirección de prueba puesta a mano sí recibe');
$ret = array_filter(leer_('LOG'), fn($l) => ($l['accion'] ?? '') === 'portal_correo_pausado');
$ok(count($ret) >= 2, 'los correos retenidos quedan en el registro');

echo "Vacaciones\n";
$vac = insertar_('VACACIONES', ['usuario_id' => 'U-000106', 'desde' => '2027-03-01', 'hasta' => '2027-03-03', 'estado' => 'pendiente', 'anio' => '2027']);
$r = accResolverVacaciones_($adm, ['id' => $vac['id'], 'estado' => 'aprobada']);
$ok(empty($r['ok']), 'la administrativa no aprueba vacaciones');
$r = accCancelarVacaciones_($adm, ['id' => $vac['id']]);
$ok(empty($r['ok']), 'ni cancela las de otro');
$r = accResolverVacaciones_($ruben, ['id' => $vac['id'], 'estado' => 'aprobada']);
$ok(!empty($r['ok']), 'Rubén sí las aprueba');
$ok(!empty(accVacaciones_($super, [])['puede_aprobar']), 'el superadmin también');
$ok(empty(accVacaciones_($adm, [])['puede_aprobar']) && !empty(accVacaciones_($nando, [])['puede_aprobar']), 'puede_aprobar: no para administración, sí para Nando');

echo $fallos ? "\n$fallos FALLOS\n" : "\nTodo bien\n";
exit($fallos ? 1 : 0);
