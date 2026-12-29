<?php
/* Prueba del 29/12/2026 (Nando): las facturas duplicadas o sustituidas no suman en Dinero, IVA, libros ni gestoría,
 * y las duplicadas seguras se marcan solas. Contra una base DE PRUEBA (como solo_direccion.php). */
$dsn = getenv('ZW_PRUEBA_DSN') ?: '';
if (!preg_match('/dbname=[^;]*prueba/i', $dsn)) { fwrite(STDERR, "Falta ZW_PRUEBA_DSN de prueba.\n"); exit(2); }
$GLOBALS['ZW_PRUEBAS'] = true; $GLOBALS['ZW_CORREOS'] = [];
$GLOBALS['ZW_DB_CFG'] = ['dsn' => $dsn, 'usuario' => getenv('ZW_PRUEBA_USUARIO') ?: '', 'clave' => getenv('ZW_PRUEBA_CLAVE') ?: ''];
$GLOBALS['ZW_GOOGLE'] = fn($s, $p) => ['ok' => true, 'id' => 'drive-x', 'resultado' => []];
require __DIR__ . '/../api/cargar.php';
$fallos = 0;
$ok = function ($cond, $nombre) use (&$fallos) { echo ($cond ? '  ok · ' : '  FALLA · ') . $nombre . "\n"; if (!$cond) $fallos++; };
foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_(); olvidarTodo_(); asegurarCasados_();
$u = insertar_('USUARIOS', ['id' => 'U-000001', 'nombre' => 'Super', 'usuario' => 'super', 'rol' => 'superadmin', 'activo' => 'si', 'area' => '', 'email' => 's@e.test']);
$fd = fn($tipo, $num, $fecha, $base, $mas = []) => insertar_('FACTURAS_DOC', ['tipo' => $tipo, 'numero' => $num, 'fecha' => $fecha, 'base' => $base, 'iva_pct' => 21, 'iva' => round($base * .21, 2),
  'total' => round($base * 1.21, 2), 'casada' => 'no', 'origen' => 'drive', 'emisor' => $tipo === 'emitida' ? '' : 'Proveedor X', 'receptor' => $tipo === 'emitida' ? 'Cliente Y' : ''] + $mas)['id'];
$a1 = $fd('emitida', 'FZW2026-900', '2026-12-10', 1000); $a2 = $fd('emitida', 'FZW2026-900', '2026-12-10', 1000);   /* duplicada segura */
$b1 = $fd('recibida', '26/8.237', '2026-12-07', 500);  $b2 = $fd('recibida', '26 / 8.237', '2026-12-08', 500);       /* mismo número escrito distinto */
$c1 = $fd('recibida', '260159', '2026-11-30', 1085);   $c2 = $fd('recibida', '260160', '2026-11-30', 1085);           /* mismo importe, número distinto: SON DOS */
$d1 = $fd('recibida', '28760', '2026-12-01', 91.72);   $d2 = $fd('recibida', '28760', '2026-12-04', 91.72);           /* código postal mal leído: no se toca */
$e1 = $fd('recibida', '260167', '2026-12-14', 1250);   $e2 = $fd('recibida', '260167', '2026-12-14', 1150);           /* versión corregida, a mano */
$f1 = $fd('emitida', 'FZW2026-102', '2026-12-02', 300); $f2 = $fd('emitida', 'ABZW2026-100', '2026-12-03', -300);     /* anulada y su rectificativa: cuentan las dos */
$g1 = $fd('recibida', 'ABC1234', '2026-10-01', 10);    $g2 = $fd('recibida', 'ABC1234', '2026-12-01', 10);            /* lejos en fecha: no se toca sola */
accCasarFacturaDoc_($u, ['id' => $e1, 'medio' => 'otro', 'nota' => 'Versión anterior de 260167, sustituida. No contar.']);
accCasarFacturaDoc_($u, ['id' => $f1, 'medio' => 'otro', 'nota' => 'Anulada por la rectificativa ABZW2026-100']);
accCasarFacturaDoc_($u, ['id' => $f2, 'medio' => 'otro', 'nota' => 'Rectificativa que anula FZW2026-102']);
insertar_('BANCO', ['cuenta' => 'Caixa', 'fecha' => '2026-12-12', 'concepto' => 'TRANSF CLIENTE Y', 'importe' => 1210, 'saldo' => 1210, 'tipo' => 'ingreso']);
$r = accAutoCasar_($u, []);
echo "Marcado automático\n";
$ok($r['duplicadas'] === 2, 'marca 2 duplicadas (' . $r['duplicadas'] . ')');
$no = facturasQueNoCuentan_();
$ok(isset($no[$a2]) && !isset($no[$a1]), 'se queda la primera y aparta la segunda');
$ok(isset($no[$b2]) && !isset($no[$b1]), 'reconoce el número escrito con espacios');
$ok(!isset($no[$c1]) && !isset($no[$c2]), 'mismo importe con distinto número: son dos facturas');
$ok(!isset($no[$d1]) && !isset($no[$d2]), 'el código postal leído como número no cuenta como número');
$ok(!isset($no[$g1]) && !isset($no[$g2]), 'a más de 10 días no se marca sola');
$ok(isset($no[$e1]) && !isset($no[$e2]), 'la versión sustituida no cuenta');
$ok(!isset($no[$f1]) && !isset($no[$f2]), 'anulada y rectificativa sí cuentan');
$ok(accAutoCasar_($u, [])['duplicadas'] === 0, 'la segunda pasada no repite');
$ok(txt_(buscar1_('FACTURAS_DOC', fn($x) => $x['id'] === $a1)['banco_id']) !== '', 'la buena se casa con el banco');
echo "Totales del trimestre\n";
$rango = ['desde' => '2026-10-01', 'hasta' => '2026-12-31'];
$bRec = 500 + 1085 * 2 + 91.72 * 2 + 1150 + 20; $ivaRec = 105 + 227.85 * 2 + 19.26 * 2 + 241.5 + 4.2;
$q = accCuadreContable_($u, $rango);
$ok(abs($q['emitidas']['total'] - 1210) < .01 && $q['emitidas']['n'] === 3, 'cuadre: emitidas sin duplicar (' . $q['emitidas']['total'] . ')');
$ok(abs(array_sum(array_column($q['iva'], 'repercutido')) - 210) < .01, 'cuadre: IVA repercutido 210');
$ok(abs(array_sum(array_column($q['iva'], 'soportado')) - $ivaRec) < .03, 'cuadre: IVA soportado ' . round($ivaRec, 2));
$m = cuadreModelo_(['titular' => 'empresa', 'modelo' => '303', 'ejercicio' => '2026', 'periodo' => '4T', 'casillas' => '{}']);
$ok(abs($m[0]['crm'] - 1000) < .01 && abs($m[2]['crm'] - $bRec) < .01, 'modelo 303: bases sin duplicar');
$as = librosAsientos_(); $v = 0; foreach ($as as $x) foreach ($x['lineas'] as $l) if ($l[0] === '700') $v += $l[3] - $l[2];
$n = count(array_filter($as, fn($x) => in_array($x['doc'], [$a2, $b2, $e1], true)));
$ok($n === 0, 'libros: las apartadas no generan asiento');
$l = accFacturasDoc_($u, $rango)['facturas']; $ids = array_column($l, 'no_cuenta', 'id');
$ok(count($l) === 14 && $ids[$a2] !== '' && $ids[$a1] === '', 'la lista las enseña y las señala');
$gs = gestoriaFacturas_(['id' => 'X', 'usuario' => 'g', 'nombre' => 'G'], $rango + ['silencio' => 1]);
$ok(count($gs['facturas']) === 11, 'gestoría: 11 facturas, sin las 3 apartadas (' . count($gs['facturas']) . ')');
$gr = gestoriaResumen_(['id' => 'X', 'usuario' => 'g', 'nombre' => 'G'], $rango + ['silencio' => 1]);
$ok(abs($gr['totales']['emi_base'] - 1000) < .01 && abs($gr['totales']['rec_base'] - $bRec) < .01, 'gestoría: totales sin duplicar');
echo $fallos ? "\n$fallos FALLOS\n" : "\nTodo bien\n"; exit($fallos ? 1 : 0);
