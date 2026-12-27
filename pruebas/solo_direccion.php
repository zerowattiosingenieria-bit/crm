<?php
/* Prueba del 27/12/2026 (Nando, «Sí, solo dirección»): lo contable y financiero y las nóminas de los demás,
 * solo la dirección de verdad (superadmin, Rubén, Fernando, Nando). Un admin que no es dirección se queda sin ello;
 * ver las vacaciones de los demás sigue igual; los agentes automáticos no cambian.
 * Contra una base de datos DE PRUEBA (mismo arranque que pruebas/direccion_real.php). Borra y crea las tablas zw_*.
 */
$dsn = getenv('ZW_PRUEBA_DSN') ?: '';
if (!preg_match('/dbname=[^;]*prueba/i', $dsn)) { fwrite(STDERR, "Falta ZW_PRUEBA_DSN de prueba.\n"); exit(2); }
$GLOBALS['ZW_PRUEBAS'] = true;
$GLOBALS['ZW_CORREOS'] = [];
$GLOBALS['ZW_DB_CFG'] = ['dsn' => $dsn, 'usuario' => getenv('ZW_PRUEBA_USUARIO') ?: '', 'clave' => getenv('ZW_PRUEBA_CLAVE') ?: ''];
$GLOBALS['ZW_GOOGLE'] = fn($s, $p) => ['ok' => true, 'id' => 'drive-x', 'resultado' => []];
require __DIR__ . '/../api/cargar.php';

$fallos = 0;
$ok = function ($cond, $nombre) use (&$fallos) { echo ($cond ? '  ok · ' : '  FALLA · ') . $nombre . "\n"; if (!$cond) $fallos++; };
$intenta = function (callable $f) { try { return $f(); } catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; } };

foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_();
olvidarTodo_();

$usr = function ($id, $nombre, $rol) {
  return insertar_('USUARIOS', ['id' => $id, 'nombre' => $nombre, 'usuario' => strtolower($nombre), 'rol' => $rol, 'activo' => 'si', 'area' => '', 'email' => strtolower($nombre) . '@ejemplo.test', 'salario_bruto' => '1800']);
};
$super = $usr('U-000001', 'Super', 'superadmin');
$ruben = $usr('U-000002', 'Ruben', 'admin');
$fer   = $usr('U-000003', 'Fernando', 'admin');
$nando = $usr('U-000004', 'Nando', 'admin');
$adm   = $usr('U-000105', 'Administrativa', 'admin');
$com   = $usr('U-000106', 'Comercial', 'comercial');
$age   = $usr('U-000107', 'Agente', 'agente');

echo "Permisos\n";
foreach ([$super, $ruben, $fer, $nando] as $d) $ok(!empty(permisos_($d)['finanzas']) && !empty(permisos_($d)['nominasAjenas']), $d['nombre'] . ' conserva finanzas y nóminas ajenas');
$ok(empty(permisos_($adm)['finanzas']), 'la administrativa (admin, no dirección) ya NO tiene finanzas');
$ok(empty(permisos_($adm)['nominasAjenas']), 'ni nóminas ajenas');
$ok(!empty(permisos_($adm)['vacacionesAjenas']), 'pero sigue viendo las vacaciones de los demás');
$ok(permisos_($adm)['alcance'] === 'todo' && !empty(permisos_($adm)['editarTodo']), 'y conserva el resto (alcance todo, editar)');
$ok(!empty(permisos_($age)['finanzas']), 'el agente automático no cambia');
$ok(empty(permisos_($com)['finanzas']) && empty(permisos_($com)['vacacionesAjenas']), 'el comercial sigue sin nada de eso');

echo "Acciones contables\n";
$cli = insertar_('CLIENTES', ['nombre' => 'Cliente Prueba', 'direccion' => 'Calle Prueba 1', 'municipio' => 'Madrid']);
insertar_('COBROS', ['cliente_id' => $cli['id'], 'importe' => '1000', 'fecha' => '2026-12-01']);
$r = $intenta(fn() => accFinanzas_($adm, []));
$ok(empty($r['ok']), 'la administrativa no abre finanzas');
$r = $intenta(fn() => accBanco_($adm, []));
$ok(empty($r['ok']), 'ni el banco');
$r = $intenta(fn() => accFacturasDoc_($adm, []));
$ok(empty($r['ok']), 'ni las facturas de contabilidad');
$r = $intenta(fn() => accGuardarCobro_($adm, ['cobro' => ['cliente_id' => $cli['id'], 'importe' => '5']]));
$ok(empty($r['ok']), 'ni guarda cobros');
$r = $intenta(fn() => accFinanzas_($nando, []));
$ok(!empty($r['ok']), 'Nando sí abre finanzas');
$r = $intenta(fn() => accFinanzas_($ruben, []));
$ok(!empty($r['ok']), 'Rubén también');

echo "Carga y configuración\n";
$c = $intenta(fn() => accDatos_($adm, []));
$ok(!empty($c['ok']) && empty($c['cobros']) && empty($c['facturas']) && empty($c['gastos']), 'al cargar, la administrativa no recibe cobros, facturas ni gastos');
$c = $intenta(fn() => accDatos_($nando, []));
$ok(!empty($c['ok']) && count($c['cobros']) === 1, 'Nando sí');
$cv = configVisible_($adm);
$ok(!array_key_exists('margen_aviso_pct', $cv) && !array_key_exists('coste_estructura_mes', $cv), 'la configuración de dinero no le llega a la administrativa');

echo "Nóminas y vacaciones\n";
$r = $intenta(fn() => accUsuarios_($adm, []));
$otro = array_values(array_filter($r['usuarios'] ?? [], fn($x) => $x['id'] === 'U-000106'))[0] ?? [];
$propio = array_values(array_filter($r['usuarios'] ?? [], fn($x) => $x['id'] === 'U-000105'))[0] ?? [];
$ok(!array_key_exists('salario_bruto', $otro), 'la administrativa no ve el sueldo de los demás');
$ok(array_key_exists('salario_bruto', $propio), 'sí el suyo');
$r = $intenta(fn() => accUsuarios_($nando, []));
$otro = array_values(array_filter($r['usuarios'] ?? [], fn($x) => $x['id'] === 'U-000106'))[0] ?? [];
$ok(array_key_exists('salario_bruto', $otro), 'Nando sí');
$r = $intenta(fn() => accNominas_($adm, ['usuario_id' => 'U-000106']));
$ok(empty($r['ok']), 'la administrativa no abre la nómina de otro');
insertar_('VACACIONES', ['usuario_id' => 'U-000106', 'desde' => '2027-03-01', 'hasta' => '2027-03-03', 'estado' => 'pendiente', 'anio' => '2027']);
$r = $intenta(fn() => accVacaciones_($adm, ['anio' => '2027']));
$deOtros = array_filter($r['vacaciones'] ?? [], fn($v) => ($v['usuario_id'] ?? '') === 'U-000106');
$ok(!empty($r['ok']) && $deOtros, 'la administrativa sigue viendo las vacaciones del equipo');
$ok(empty($r['puede_aprobar']), 'pero no las aprueba');

echo $fallos ? "\n$fallos FALLOS\n" : "\nTodo bien\n";
exit($fallos ? 1 : 0);
