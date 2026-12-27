<?php
/* Prueba del 27/12/2026 (Nando): «Los clientes nunca verán las incidencias» y «los proveedores nunca los datos
 * económicos o proyecto completo», en el servidor (no solo en la pantalla). Base de datos DE PRUEBA.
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
foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_();
olvidarTodo_();
insertar_('USUARIOS', ['id' => 'U-000004', 'nombre' => 'Nando', 'usuario' => 'nando', 'rol' => 'admin', 'activo' => 'si', 'email' => 'nando@ejemplo.test']);
$nando = buscar1_('USUARIOS', fn($x) => $x['id'] === 'U-000004');

$cli = insertar_('CLIENTES', ['nombre' => 'Cliente Prueba', 'direccion' => 'Calle Prueba 1', 'municipio' => 'Madrid']);
$op = insertar_('OPERACIONES', ['cliente_id' => $cli['id'], 'estado' => 'firmada', 'tipo' => 'fv', 'fecha_firma' => '2026-12-01', 'total' => '12000', 'forma_pago' => 'Financiada 10 años TIN 8,95 %']);
$ccli = insertar_('PORTAL_CUENTAS', ['tipo' => 'cliente', 'usuario' => 'cli@ejemplo.test', 'email' => 'cli@ejemplo.test', 'nombre' => 'Cliente Prueba', 'cliente_id' => $cli['id'], 'activo' => 'si']);
$ccon = insertar_('PORTAL_CUENTAS', ['tipo' => 'contrata', 'usuario' => 'con@ejemplo.test', 'email' => 'con@ejemplo.test', 'nombre' => 'Instalador', 'empresa' => 'Montajes SL', 'activo' => 'si']);
$obra = insertar_('OBRAS', ['operacion_id' => $op['id'], 'cliente_id' => $cli['id'], 'contrata_id' => $ccon['id'], 'especialidad' => 'fotovoltaica', 'estado' => 'en_curso']);

echo "Cliente\n";
$r = portalTicket_($ccli, ['titulo' => 'No enciende', 'detalle' => 'El inversor no enciende', 'prioridad' => 'normal']);
$ok(!empty($r['ok']) && !isset($r['ticket']), 'el cliente avisa y solo recibe el acuse, no el ticket');
$ok(count(leer_('TICKETS')) === 1, 'el aviso sí llega a Zero Wattios');
$t = leer_('TICKETS')[0];
$r = portalMensaje_($ccli, ['ticket_id' => $t['id'], 'texto' => 'hola']);
$ok(empty($r['ok']), 'el cliente no puede conversar en el ticket');
$i = portalInicio_($ccli, []);
$ok(!empty($i['ok']) && $i['tickets'] === [], 'al cliente no le llegan tickets');
$ok(!str_contains(json_encode($i, JSON_UNESCAPED_UNICODE), 'TIN') && ($i['instalaciones'][0]['forma_pago'] ?? 'x') === '', 'ni la forma de pago (con el TIN)');
$GLOBALS['ZW_CORREOS'] = [];
try { accResponderTicketPortal_($nando, ['id' => $t['id'], 'texto' => 'Vamos el lunes', 'estado' => 'resuelto']); } catch (Throwable $e) { echo '  (aviso: ' . $e->getMessage() . ")\n"; }
$aCli = array_filter($GLOBALS['ZW_CORREOS'], fn($m) => str_contains((string)($m['to'] ?? ''), 'cli@ejemplo.test'));
$ok(!$aCli, 'responder el ticket no le manda correo al cliente');

echo "Subcontrata\n";
$mk = fn($clase, $nombre) => insertar_('ARCHIVOS', ['cliente_id' => $cli['id'], 'obra_id' => $obra['id'], 'clase' => $clase, 'nombre' => $nombre, 'archivo_id' => 'drive-' . $clase . str_repeat('x', 25)]);
$aFoto = $mk('obra_foto', 'tejado.jpg'); $aDoc = $mk('documento_cliente', 'contrato firmado.pdf'); $aAcep = $mk('aceptacion', 'aceptacion.pdf'); $aPro = $mk('proyecto', 'Proyecto.pdf'); $aIns = $mk('documento_instalador', 'esquema.pdf');
$r = portalObra_($ccon, ['id' => $obra['id']]);
$noms = array_map(fn($a) => $a['nombre'] ?? '', $r['obra']['archivos'] ?? $r['archivos'] ?? []);
$ok(in_array('tejado.jpg', $noms, true) && in_array('esquema.pdf', $noms, true), 've las fotos y lo que es para el instalador');
$ok(!in_array('contrato firmado.pdf', $noms, true) && !in_array('aceptacion.pdf', $noms, true) && !in_array('Proyecto.pdf', $noms, true), 'no ve documentos del cliente, aceptaciones ni el proyecto aunque estén en su obra');
$ok(portalPuedeVerArchivo_($ccon, $aFoto) && !portalPuedeVerArchivo_($ccon, $aDoc) && !portalPuedeVerArchivo_($ccon, $aAcep) && !portalPuedeVerArchivo_($ccon, $aPro), 'ni los puede descargar por id');
$ok(!preg_match('/"(total|importe|cuota|precio|margen)"\s*:\s*[1-9]/', json_encode($r['obra'] ?? $r)), 'la obra no lleva importes');

echo "Diario y eventos\n";
$super = insertar_('USUARIOS', ['id' => 'U-000001', 'nombre' => 'Super', 'usuario' => 'super', 'rol' => 'superadmin', 'activo' => 'si', 'email' => 's@ejemplo.test']);
$fl = insertar_('ARCHIVOS', ['cliente_id' => $cli['id'], 'obra_id' => $obra['id'], 'clase' => 'factura_luz', 'nombre' => 'factura luz enero.pdf', 'archivo_id' => 'drive-fl' . str_repeat('x', 25)]);
accVisibleArchivoPortal_($super, ['id' => $fl['id'], 'visible' => true]);
$ok(!buscar1_('OBRA_EVENTOS', fn($e) => txt_($e['detalle']) === 'factura luz enero.pdf'), 'aprobar un archivo que el cliente no puede ver no lo anuncia en su diario');
$gar = insertar_('ARCHIVOS', ['cliente_id' => $cli['id'], 'obra_id' => $obra['id'], 'clase' => 'garantia', 'nombre' => 'garantia inversor.pdf', 'archivo_id' => 'drive-ga' . str_repeat('x', 25)]);
accVisibleArchivoPortal_($super, ['id' => $gar['id'], 'visible' => true]);
$ev = buscar1_('OBRA_EVENTOS', fn($e) => txt_($e['detalle']) === 'garantia inversor.pdf');
$ok($ev && normal_($ev['visible_cliente']) === 'si', 'una garantía aprobada sí se anuncia');
accVisibleArchivoPortal_($super, ['id' => $gar['id'], 'visible' => false]);
$ev = buscar1_('OBRA_EVENTOS', fn($e) => txt_($e['detalle']) === 'garantia inversor.pdf');
$ok($ev && normal_($ev['visible_cliente']) === 'no', 'al retirarla, el aviso deja de verse');
insertar_('OBRA_EVENTOS', ['obra_id' => $obra['id'], 'fecha' => ahora_(), 'cuenta_id' => 'PC-OTRA', 'autor' => 'Otra Subcontrata', 'tipo' => 'nota', 'detalle' => 'nota de la anterior', 'visible_cliente' => 'no']);
insertar_('OBRA_EVENTOS', ['obra_id' => $obra['id'], 'fecha' => ahora_(), 'cuenta_id' => $ccon['id'], 'autor' => 'Montajes SL', 'tipo' => 'nota', 'detalle' => 'nota mia', 'visible_cliente' => 'no']);
$r = portalObra_($ccon, ['id' => $obra['id']]);
$det = array_map(fn($e) => $e['detalle'], $r['obra']['eventos']);
$ok(in_array('nota mia', $det, true) && !in_array('nota de la anterior', $det, true), 'el instalador no ve lo de una subcontrata anterior');

echo $fallos ? "\n$fallos FALLOS\n" : "\nTodo bien\n";
exit($fallos ? 1 : 0);
