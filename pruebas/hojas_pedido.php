<?php
/* Hojas de pedido (30/12/2026). Contra una base DE PRUEBA, como pruebas/solo_direccion.php. */
$dsn = getenv('ZW_PRUEBA_DSN') ?: '';
if (!preg_match('/dbname=[^;]*prueba/i', $dsn)) { fwrite(STDERR, "Falta ZW_PRUEBA_DSN de prueba.\n"); exit(2); }
$GLOBALS['ZW_PRUEBAS'] = true; $GLOBALS['ZW_CORREOS'] = [];
$GLOBALS['ZW_DB_CFG'] = ['dsn' => $dsn, 'usuario' => getenv('ZW_PRUEBA_USUARIO') ?: '', 'clave' => getenv('ZW_PRUEBA_CLAVE') ?: ''];
$im = imagecreatetruecolor(400, 300); ob_start(); imagejpeg($im); $JPG = ob_get_clean();
$GLOBALS['ZW_GOOGLE'] = fn($s, $p) => ['ok' => true, 'id' => 'drive-' . uniqid(), 'existe' => true, 'base64' => base64_encode($JPG), 'mime' => 'image/jpeg', 'nombre' => 'd.jpg', 'resultado' => [],
  'archivo' => ['id' => 'drive-' . uniqid(), 'bytes' => 1]];
require __DIR__ . '/../api/cargar.php';
$fallos = 0; $ok = function ($c, $n) use (&$fallos) { echo ($c ? '  ok · ' : '  FALLA · ') . $n . "\n"; if (!$c) $fallos++; };
foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_(); olvidarTodo_();
insertar_('USUARIOS', ['id' => 'U-000001', 'nombre' => 'Super', 'usuario' => 'super', 'rol' => 'superadmin', 'activo' => 'si']);
$cli = fn($n, $d) => insertar_('CLIENTES', ['nombre' => $n, 'direccion' => $d, 'municipio' => 'Madrid', 'estado' => 'ganado']);
$viejo = ahoraDT_()->modify('-40 minutes')->format('Y-m-d H:i:s');
$op = fn($c, $x) => insertar_('OPERACIONES', $x + ['cliente_id' => $c['id'], 'estado' => 'firmada', 'fecha_firma' => '2026-12-30', 'creado' => '2026-12-30', 'modificado' => $viejo, 'total' => 12345.67, 'importe_fv' => 9999]);
$tic = function () { olvidarTodo_(); $GLOBALS['ZW_CORREOS'] = []; $h = ticHojasPedido_(); olvidarTodo_(); return [$h, $GLOBALS['ZW_CORREOS']]; };
$fv = ['tipo' => 'fv', 'paneles_num' => 12, 'panel_modelo' => 'Hanersun bifacial', 'panel_wp' => 630, 'inversor_modelo' => 'SolaX X1-VAST', 'inversor_kw' => 10, 'tejado' => 'teja'];
$ae = ['aero_modelo' => 'Domusa Dual Clima 16 HT monofásica', 'aero_kw' => 16, 'deposito_acs' => 200, 'deposito_inercia' => 100];

$a = $cli('Ana', 'C. Uno, 1'); $oa = $op($a, $ae + ['tipo' => 'fv_aero'] + $fv);
$b = $cli('Antigua', 'C. Dos, 2'); $op($b, $fv);
$vieja = $op($cli('Vieja', 'C. Tres, 3'), $fv); actualizar_('OPERACIONES', $vieja['id'], ['fecha_firma' => '2026-12-22']);
$rec = $op($cli('Reciente', 'C. Cuatro, 4'), $fv); actualizar_('OPERACIONES', $rec['id'], ['modificado' => ahora_()]);
$pro = $op($cli('Propuesta', 'C. Cinco, 5'), $fv); actualizar_('OPERACIONES', $pro['id'], ['estado' => 'propuesta']);
[$h, $m] = $tic();
$ok(count($h) === 2, 'salen solo las dos firmadas que tocan (ni antiguas, ni recién tocadas, ni propuestas): ' . implode(',', $h));
$ma = array_values(array_filter($m, fn($x) => str_contains($x['subject'], 'Ana')))[0] ?? [];
$ok(count($ma['attachments'] ?? []) === 2, 'FV + aerotermia: dos PDF');
$ok(($ma['to'] ?? '') === 'fernandogarcia@zerowattios.com' && empty($ma['cc']) && empty($ma['bcc']), 'solo a Nando');
$ok(str_contains($ma['body'] ?? '', 'Termostato') && str_contains($ma['body'], 'Superficie de la casa') && str_contains($ma['body'], 'OpenSolar'), 'el correo dice lo que falta');
foreach ($ma['attachments'] ?? [] as $x) {
  $f = tempnam('/tmp', 'h'); file_put_contents($f, base64_decode($x['base64'])); $t = (string)shell_exec('pdftotext -layout ' . escapeshellarg($f) . ' - 2>/dev/null');
  $ok(str_contains($t, 'NO REPARADO') && str_contains($t, 'por escrito'), $x['nombre'] . ': lleva la cláusula');
  $ok(!preg_match('/€|12\.?345|9\.?999/', $t), $x['nombre'] . ': sin precios');
}
$ok(count(filtrar_('ARCHIVOS', fn($x) => mismo_($x['cliente_id'], $a['id']) && $x['clase'] === 'documento')) === 2, 'copia en la ficha');
[$h] = $tic(); $ok($h === [], 'no se repite');
actualizar_('OPERACIONES', $oa['id'], ['termostato' => 'inalambrico']); actualizar_('CLIENTES', $a['id'], ['m2' => 150]);
[$h] = $tic(); $ok($h === [], 'sigue faltando la foto: no se manda');
insertar_('ARCHIVOS', ['cliente_id' => $a['id'], 'clase' => 'distribucion_placas', 'nombre' => 'd.jpg', 'archivo_id' => 'x', 'subido' => ahora_()]);
[$h, $m] = $tic(); $ok($h === [$oa['id']] && !str_contains($m[0]['subject'], 'faltan') && str_contains($m[0]['body'], 'completas'), 'con todo relleno llega la versión completa');
[$h] = $tic(); $ok($h === [], 'y ya no se repite más');
$b = fn($m2, $kw, $x = []) => hojaBomba_($x, $m2, $kw);
$ok(str_starts_with($b(150, 16), 'ESTÁNDAR') && str_starts_with($b(250, 16), 'MÁS') && str_starts_with($b(150, 19), 'MÁS') && str_starts_with($b(0, 22), 'MÁS') && $b(0, 16) === '', 'bomba según m² y kW');
$ok(str_starts_with($b(150, 16, ['bomba_circulacion' => 'potente']), 'MÁS'), 'lo marcado a mano manda');
echo $fallos ? "\n$fallos FALLOS\n" : "\nTodo bien\n"; exit($fallos ? 1 : 0);
