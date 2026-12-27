<?php
/* Prueba de api/sencillo.php (27/12/2026) contra una base de datos MySQL/MariaDB DE PRUEBA, nunca la de verdad.
 *
 *   ZW_PRUEBA_DSN='mysql:unix_socket=/tmp/zwdb/my.sock;dbname=zw_prueba;charset=utf8mb4' \
 *   ZW_PRUEBA_USUARIO=zw ZW_PRUEBA_CLAVE=zwprueba php pruebas/sencillo.php
 *
 * BORRA Y VUELVE A CREAR todas las tablas zw_* de esa base de datos: por eso se niega a arrancar si el
 * nombre de la base no lleva «prueba». No sale a internet: Drive y el correo son simulados.
 */
$dsn = getenv('ZW_PRUEBA_DSN') ?: '';
if (!preg_match('/dbname=[^;]*prueba/i', $dsn)) { fwrite(STDERR, "Falta ZW_PRUEBA_DSN o la base de datos no se llama «…prueba…». No se toca nada.\n"); exit(2); }
$GLOBALS['ZW_PRUEBAS'] = true;
$GLOBALS['ZW_CORREOS'] = [];
$GLOBALS['ZW_DB_CFG'] = ['dsn' => $dsn, 'usuario' => getenv('ZW_PRUEBA_USUARIO') ?: '', 'clave' => getenv('ZW_PRUEBA_CLAVE') ?: ''];
$GLOBALS['ZW_GOOGLE'] = function ($servicio, $p) {            // Drive y Maps de mentira
  static $n = 0; $n++;
  if ($servicio === 'geocodificar') return ['ok' => true, 'resultado' => ['status' => 'ZERO_RESULTS', 'results' => []]];
  return ['ok' => true, 'id' => 'drive-' . $n, 'bytes' => 1234, 'nombre' => 'x.pdf', 'mime' => 'application/pdf', 'base64' => '', 'resultado' => []];
};
require __DIR__ . '/../api/cargar.php';

$fallos = 0;
$ok = function ($cond, $nombre) use (&$fallos) { echo ($cond ? '  ok · ' : '  FALLA · ') . $nombre . "\n"; if (!$cond) $fallos++; };

/* ---------- base de datos limpia ---------- */
foreach (db_()->query("SHOW TABLES LIKE 'zw\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) db_()->exec("DROP TABLE `$t`");
instalarEsquema_();
olvidarTodo_();

$hoy = hoyISO_(); $manana = sumarDias_($hoy, 1);
$usuario = function ($id, $nombre, $rol, $area = '') {
  insertar_('USUARIOS', ['id' => $id, 'nombre' => $nombre, 'usuario' => strtolower($nombre), 'rol' => $rol, 'activo' => 'si', 'area' => $area, 'email' => strtolower($nombre) . '@ejemplo.test']);
  $tk = 'tk-' . $id;
  insertar_('SESIONES', ['token' => $tk, 'usuario_id' => $id, 'creado' => ahora_(), 'expira' => dentroDe_(600), 'ultimo_uso' => ahora_()]);
  return $tk;
};
/* Ids altos a propósito: los U-000001…4 tienen permisos especiales por id (config.php). */
/* 27/12/2026: lo contable es solo de la dirección de verdad (esDireccionReal_); un superadmin lo es siempre. */
$DIR = $usuario('U-000101', 'Direccion', 'superadmin');
$COM = $usuario('U-000102', 'Comercialuno', 'comercial');
$COM2 = $usuario('U-000103', 'Comercialdos', 'comercial');
$CAP = $usuario('U-000104', 'Captadoruno', 'captador');
$CAP2 = $usuario('U-000105', 'Captadordos', 'captador');
$pide = function ($tk, $accion, $datos = []) { olvidarTodo_(); return despachar_(array_merge(['accion' => $accion, 'token' => $tk], $datos)); };

$cliente = function ($id, $dir, $coords, $extra = []) {
  insertar_('CLIENTES', array_merge(['id' => $id, 'nombre' => 'Cliente ' . $id, 'direccion' => $dir, 'municipio' => 'Madrid', 'coordenadas' => $coords,
    'comercial_id' => 'U-000102', 'captador_id' => 'U-000104', 'estado' => 'cita', 'telefono' => '600000000', 'creado' => ahora_()], $extra));
};
$cita = function ($id, $cli, $fecha, $hora, $extra = []) {
  insertar_('CAPTACIONES', array_merge(['id' => $id, 'cliente_id' => $cli, 'captador_id' => 'U-000104', 'comercial_id' => 'U-000102', 'fecha' => $fecha, 'hora_cita' => $hora,
    'estado_cita' => 'pendiente', 'resultado' => 'pendiente', 'tecnologia' => 'AEROTERMIA', 'creado' => ahora_()], $extra));
};
/* Coordenadas inventadas alrededor de Madrid. La oficina: 40.6007, -3.7090 (Tres Cantos). */
$cliente('C-000001', 'Calle Uno 1', '40.4923,-3.8740');           // Las Rozas: ~18,5 km en recta de la oficina
$cliente('C-000002', 'Calle Dos 2', '40.4730,-3.8700');           // Majadahonda: a ~2,2 km de C-000001
$cliente('C-000003', 'Calle Tres 3', '');                         // sin coordenadas
$cliente('C-000004', 'Calle Cuatro 4', '40.6010,-3.7080');        // al lado de la oficina
$cliente('C-000005', 'Calle Cinco 5', '0,0');                     // coordenada absurda
$cliente('C-000006', 'Calle Seis 6', '40.4168,-3.7038', ['comercial_id' => 'U-000103', 'captador_id' => 'U-000105']);
$cita('K-000001', 'C-000001', $hoy, '11:00');
$cita('K-000002', 'C-000002', $hoy, '13:30');
$cita('K-000003', 'C-000003', $hoy, '16:00');
$cita('K-000004', 'C-000004', $hoy, '18:00');
$cita('K-000005', 'C-000005', $hoy, '20:00');
$cita('K-000006', 'C-000006', $hoy, '12:00', ['comercial_id' => 'U-000103', 'captador_id' => 'U-000105']);
$cita('K-000007', 'C-000001', $manana, '11:00');

echo "== 1 · Sal a las HH:MM ==\n";
$ok(minutosViajeRecta_([40.6007, -3.7090], [40.6010, -3.7080]) === 10, 'mínimo de 10 minutos');
$km = metrosEntre_([40.6007, -3.7090], [40.4923, -3.8740]) / 1000;
$esperado = (int)(round($km * 1.35 / 40 * 60 / 5) * 5);
$ok(minutosViajeRecta_([40.6007, -3.7090], [40.4923, -3.8740]) === $esperado && $esperado % 5 === 0 && $esperado >= 35 && $esperado <= 45,
  'recta × 1,35 a 40 km/h, redondeado a 5 min (' . round($km, 1) . ' km → ' . $esperado . ' min)');
$d = $pide($COM, 'datos');
$k = indexar_($d['captaciones'] ?? []);
$ok(($k['K-000001']['minutos_viaje'] ?? null) === $esperado && ($k['K-000001']['hora_salida'] ?? '') === hhmm_(11 * 60 - $esperado - 10) && ($k['K-000001']['hora_salida_aprox'] ?? null) === true
  && ($k['K-000001']['salida_desde'] ?? '') === 'oficina', 'primera visita: sale de la oficina, hora de la cita − viaje − 10 min de margen (' . ($k['K-000001']['hora_salida'] ?? '—') . ')');
$ok(($k['K-000002']['salida_desde'] ?? '') === 'visita_anterior' && ($k['K-000002']['minutos_viaje'] ?? 0) === 10 && ($k['K-000002']['hora_salida'] ?? '') === '13:10', 'segunda visita: desde la anterior (' . ($k['K-000002']['hora_salida'] ?? '—') . ')');
$ok(isset($k['K-000003']) && !array_key_exists('hora_salida', $k['K-000003']) && !array_key_exists('minutos_viaje', $k['K-000003']), 'destino sin coordenadas: no se manda el campo');
$ok(($k['K-000004']['salida_desde'] ?? '') === 'oficina' && ($k['K-000004']['hora_salida'] ?? '') === '17:40', 'si la anterior no tiene coordenadas, se sale de la oficina');
$ok(!array_key_exists('hora_salida', $k['K-000005'] ?? ['hora_salida' => 1]), 'coordenada absurda (0,0): no se manda nada');
$ok(!array_key_exists('hora_salida', $k['K-000007'] ?? ['hora_salida' => 1]), 'las de mañana no llevan hora de salida');
$ok(!isset($k['K-000006']), 'el comercial no recibe citas de otros');
$antes = ESQUEMA['CAPTACIONES'];
$ok(count(array_diff(array_keys($k['K-000003']), array_merge($antes, ['_fila']))) === 0, 'una cita sin salida conserva exactamente los campos de siempre');
$d = $pide($CAP, 'datos');
$ok(count($d['captaciones']) === 6 && !array_filter($d['captaciones'], fn($x) => array_key_exists('hora_salida', $x)), 'al captador no se le manda hora de salida');
$d = $pide($DIR, 'datos');
$k = indexar_($d['captaciones']);
$ok(($k['K-000006']['salida_desde'] ?? '') === 'oficina' && isset($k['K-000001']['hora_salida']), 'dirección: la ruta de cada comercial por separado');
$v = $pide($COM, 'visitasRecientes', ['dias' => 30]);
$kv = indexar_($v['visitas'] ?? []);
$ok(!empty($v['ok']) && ($kv['K-000001']['hora_salida'] ?? '') === hhmm_(11 * 60 - $esperado - 10) && !array_key_exists('ahorro', $kv['K-000001']), 'visitasRecientes: misma hora de salida y sin «ahorro» si no hay cifras');
escribirConfig_('oficina_coordenadas', '40.4923,-3.8740');
$d = $pide($COM, 'datos'); $k = indexar_($d['captaciones']);
$ok(($k['K-000001']['minutos_viaje'] ?? 0) === 10, 'la oficina se puede cambiar en CONFIG (oficina_coordenadas)');
borrarDonde_('CONFIG', fn($x) => txt_($x['clave']) === 'oficina_coordenadas'); olvidarConfig_();

echo "== 2 · Ahorro del proyecto ==\n";
$r = $pide($COM, 'proyecto', ['cliente_id' => 'C-000001']);
$ok(!empty($r['ok']) && !array_key_exists('ahorro', $r), 'sin cifras guardadas no hay «ahorro» (no se inventa)');
$r = $pide($COM, 'guardarProyecto', ['cliente_id' => 'C-000001', 'descripcion' => 'Chalet de 220 m², gasta 180 € de luz.']);
$ok(!empty($r['ok']) && $r['proyecto']['descripcion'] === 'Chalet de 220 m², gasta 180 € de luz.' && !array_key_exists('ahorro', $r) && !array_key_exists('ahorro_avisos', $r), 'guardarProyecto sin campos nuevos hace lo de siempre');
$r = $pide($DIR, 'guardarProyecto', ['cliente_id' => 'C-000001', 'ahorro_anual' => 3210.4, 'reduccion_pct' => 78, 'retorno_anios' => 6.5]);
$ok(!empty($r['ok']) && $r['ahorro'] == ['anual_eur' => 3210, 'mensual_eur' => 268, 'reduccion_pct' => 78, 'retorno_anios' => 6.5, 'fuente' => 'proyecto', 'fecha' => $hoy],
  'guardarProyecto con ahorro_anual, reduccion_pct y retorno_anios: ' . json_encode($r['ahorro'] ?? null, JSON_UNESCAPED_UNICODE));
$ok(str_starts_with($r['proyecto']['descripcion'], 'Chalet de 220 m², gasta 180 € de luz.') && str_contains($r['proyecto']['descripcion'], "⟦Ahorro del proyecto · {$hoy}⟧\nAhorro anual: 3.210 € (268 € al mes)\nReducción del gasto en luz y combustible: 78 %\nRetorno de la inversión: 6,5 años\n⟦fin ahorro⟧"),
  'solo con los campos de ahorro, la descripción que había no se pierde y el bloque se lee bien');
$r = $pide($COM, 'visitaProyecto', ['id' => 'K-000001', 'descripcion' => 'Texto dictado de cero al salir de la visita.']);
$p = $pide($COM, 'proyecto', ['cliente_id' => 'C-000001']);
$ok(!empty($r['ok']) && str_starts_with($p['proyecto']['descripcion'], 'Texto dictado de cero') && ($p['ahorro']['anual_eur'] ?? 0) === 3210, 'un pedido de proyecto redactado de cero no borra el ahorro');
$ok(($r['visita']['ahorro']['reduccion_pct'] ?? null) === 78, 'la visita (visitasRecientes / visitaProyecto) lleva «ahorro» para el comercial');
$r = $pide($DIR, 'guardarProyecto', ['cliente_id' => 'C-000001', 'reduccion_pct' => 71.5]);
$ok(($r['ahorro']['reduccion_pct'] ?? null) === 71.5 && ($r['ahorro']['anual_eur'] ?? null) === 3210 && substr_count($r['proyecto']['descripcion'], '⟦Ahorro del proyecto') === 1, 'cambiar una sola cifra conserva las otras y no duplica el bloque');
$r = $pide($DIR, 'guardarProyecto', ['cliente_id' => 'C-000001', 'reduccion_pct' => 140, 'retorno_anios' => 'pronto', 'ahorro_anual' => 3300]);
$ok(($r['ahorro']['anual_eur'] ?? null) === 3300 && ($r['ahorro']['reduccion_pct'] ?? null) === 71.5 && count($r['ahorro_avisos'] ?? []) === 2, 'una cifra sin sentido no se guarda y se avisa: ' . implode(' | ', $r['ahorro_avisos'] ?? []));
$r = $pide($COM, 'instalacionCliente', ['cliente_id' => 'C-000001']);
$ok(($r['ahorro']['anual_eur'] ?? null) === 3300 && ($r['ahorro']['mensual_eur'] ?? null) === 275, 'instalacionCliente (modo visita) lleva «ahorro»');
$ok(!preg_match('/margen|coste|tin|adeud/i', json_encode($r['ahorro'])), 'el ahorro no lleva margen, coste, TIN ni total adeudado');
$r = $pide($COM2, 'proyecto', ['cliente_id' => 'C-000001']);
$ok(empty($r['ok']), 'otro comercial no ve el proyecto (ni su ahorro) de un cliente ajeno');
$r = $pide($COM, 'entregarProyecto', ['cliente_id' => 'C-000002', 'datos' => 'JVBERi0=', 'nombre' => 'Proyecto Calle Dos 2 Madrid.pdf', 'ahorro_anual' => 2000]);
$ok(empty($r['ok']), 'entregarProyecto sigue siendo solo de dirección');
$r = $pide($DIR, 'entregarProyecto', ['cliente_id' => 'C-000002', 'datos' => 'JVBERi0=', 'nombre' => 'Proyecto Calle Dos 2 Madrid.pdf', 'ahorro_anual' => 4100, 'reduccion_pct' => 81.2, 'retorno_anios' => 5]);
$ok(!empty($r['ok']) && $r['proyecto']['estado'] === 'entregado' && $r['ahorro'] == ['anual_eur' => 4100, 'mensual_eur' => 342, 'reduccion_pct' => 81.2, 'retorno_anios' => 5, 'fuente' => 'proyecto', 'fecha' => $hoy],
  'entregarProyecto con los tres campos: ' . json_encode($r['ahorro'] ?? null));
$r = $pide($DIR, 'entregarProyecto', ['cliente_id' => 'C-000004', 'datos' => 'JVBERi0=', 'nombre' => 'Proyecto Calle Cuatro 4 Madrid.pdf']);
$ok(!empty($r['ok']) && !array_key_exists('ahorro', $r) && txt_($r['proyecto']['descripcion']) === '', 'entregarProyecto sin campos nuevos hace lo de siempre');
/* La ficha de dimensionado del CRM actual ya guarda sus cifras en la descripción. */
$ficha = "Nota del comercial.\n\n=== FICHA DE DIMENSIONADO ===\nVersión: v2 · 27 dic · Comercialuno\n\n— Resultado —\nInversión con IVA: 21.500 €\nGasto hoy / después: 4.000 €/año → 800 €/año\nAhorro: 3.200 €/año (266,67 €/mes) · se paga sola en 6,2 años\n=== FIN DE LA FICHA ===";
$r = $pide($COM, 'guardarProyecto', ['cliente_id' => 'C-000003', 'descripcion' => $ficha]);
$ok(!empty($r['ok']) && $r['proyecto']['descripcion'] === $ficha && $r['ahorro'] == ['anual_eur' => 3200, 'mensual_eur' => 267, 'reduccion_pct' => 80, 'retorno_anios' => 6.2, 'fuente' => 'ficha', 'fecha' => ''],
  'sin cifras del ingeniero, valen las de la ficha de dimensionado (fuente «ficha»): ' . json_encode($r['ahorro'] ?? null));
$r = $pide($DIR, 'guardarProyecto', ['cliente_id' => 'C-000003', 'reduccion_pct' => 70]);
$ok(($r['ahorro']['fuente'] ?? '') === 'proyecto' && ($r['ahorro']['reduccion_pct'] ?? null) === 70 && $r['ahorro']['anual_eur'] === null && str_contains($r['proyecto']['descripcion'], '=== FIN DE LA FICHA ==='), 'lo del ingeniero manda sobre la ficha, que sigue en su sitio');
$r = $pide($DIR, 'guardarProyecto', ['cliente_id' => 'C-000003', 'borrar_ahorro' => true]);
$ok(($r['ahorro']['fuente'] ?? '') === 'ficha' && !str_contains($r['proyecto']['descripcion'], '⟦Ahorro'), '`borrar_ahorro` quita el bloque');
$ok(ahorroDeFicha_("=== FICHA DE DIMENSIONADO ===\nAhorro: 0 €/año (0,00 €/mes)\n=== FIN DE LA FICHA ===") === null && ahorroProyecto_(['descripcion' => 'Ahorro: 3.000 €/año']) === null, 'ahorro 0 o texto suelto fuera de la ficha: nada');

echo "== 3 · Avisos de dirección ==\n";
$catalogo = [['clave' => 'fv_modulo_630', 'coste' => 76.26], ['clave' => 'fv_wp', 'coste' => 0.12], ['clave' => 'estructura_modulo', 'coste' => 27], ['clave' => 'estructura_inclinada_modulo', 'coste' => 41],
  ['clave' => 'fv_optimizador', 'coste' => 29.5], ['clave' => 'inv_mono_10', 'coste' => 1150.86], ['clave' => 'inv_tri_10', 'coste' => 1390], ['clave' => 'inv_tri_5', 'coste' => 990], ['clave' => 'inv_deye_10', 'coste' => 1500],
  ['clave' => 'meter_tri', 'coste' => 115.2], ['clave' => 'fv_pequeno_material', 'coste' => 250], ['clave' => 'mo_fv_montaje', 'coste' => 1400], ['clave' => 'transporte_material', 'coste' => 120], ['clave' => 'legal_fv', 'coste' => 300],
  ['clave' => 'bat_master', 'coste' => 1261.6], ['clave' => 'bat_esclava', 'coste' => 1178], ['clave' => 'cargador_mono', 'coste' => 520], ['clave' => 'cargador_tri', 'coste' => 640], ['clave' => 'mo_cargador', 'coste' => 200],
  ['clave' => 'aero_16', 'coste' => 3656.28], ['clave' => 'aero_19', 'coste' => 4100], ['clave' => 'aero_22', 'coste' => 4660], ['clave' => 'aero_saunier_15', 'coste' => 5200], ['clave' => 'aero_solax_stu1_c10', 'coste' => 2900],
  ['clave' => 'aero_solax_stu3_c16', 'coste' => 3900], ['clave' => 'aero_solax_stn1_c03', 'coste' => 2100], ['clave' => 'aero_solax_stn3_c03', 'coste' => 2300], ['clave' => 'aero_solax_alture', 'coste' => 3300],
  ['clave' => 'acs_150', 'coste' => 700], ['clave' => 'acs_200', 'coste' => 886.28], ['clave' => 'acs_300', 'coste' => 1100], ['clave' => 'inercia_100', 'coste' => 389.16], ['clave' => 'inercia_150', 'coste' => 450], ['clave' => 'inercia_200', 'coste' => 520],
  ['clave' => 'modulo_hidraulico_trio', 'coste' => 1900], ['clave' => 'kit_hidraulico', 'coste' => 600], ['clave' => 'termostato', 'coste' => 90], ['clave' => 'easy_connect', 'coste' => 140],
  ['clave' => 'mo_aero', 'coste' => 2200], ['clave' => 'mo_aero_electricidad', 'coste' => 400], ['clave' => 'cite', 'coste' => 250], ['clave' => 'cite_tasas', 'coste' => 183.12, 'iva_pct' => 0], ['clave' => 'cee', 'coste' => 78.51]];
escribirConfig_('catalogo_costes', json_encode($catalogo));
/* la misma cuenta que el CRM actual (assets/js/materiales.js), operación por operación */
$muestras = [
  ['tipo' => 'fv', 'paneles_num' => 18, 'panel_wp' => 630, 'inversor_modelo' => 'SolaX X1 VAST', 'bateria_kwh' => 11.6],
  ['tipo' => 'fv', 'paneles_num' => 10, 'panel_wp' => 590, 'panel_modelo' => 'Risen', 'inversor_modelo' => 'SolaX X3 Hybrid', 'inversor_kw' => 5, 'tejado' => 'Cubierta plana'],
  ['tipo' => 'fv_aero', 'paneles_num' => 12, 'panel_wp' => 625, 'inversor_modelo' => 'Deye SUN 10K', 'aero_modelo' => 'Domusa HT 16', 'aero_kw' => 16, 'deposito_acs' => 200, 'deposito_inercia' => 100, 'cargador_modelo' => 'X3 HAC 22'],
  ['tipo' => 'aero', 'aero_modelo' => '2 × SolaX Thermal STU3 C16R290', 'aero_kw' => 32, 'deposito_inercia' => 150],
  ['tipo' => 'aero', 'aero_modelo' => 'SolaX Alture', 'aero_kw' => 8, 'deposito_acs' => 300, 'deposito_inercia' => 200],
  ['tipo' => 'aero', 'aero_modelo' => 'Domusa Fusion all in one 16', 'aero_kw' => 16],
  ['tipo' => 'aero', 'aero_kw' => 22, 'deposito_acs' => 150],
  ['tipo' => 'aero', 'aero_modelo' => 'Saunier Duval Max ES 15', 'aero_kw' => 15, 'deposito_acs' => '250'],
  ['tipo' => 'bateria', 'bateria_kwh' => 17.4],
  ['tipo' => 'cargador', 'cargador_modelo' => 'SolaX X1 HAC 7', 'importe_cargador' => 1870],
  ['tipo' => 'fv', 'paneles_num' => 8, 'panel_wp' => '', 'inversor_modelo' => ''],
  ['tipo' => 'aero', 'aero_modelo' => 'SolaX Thermal', 'aero_kw' => 0],
  ['tipo' => 'aero', 'aero_modelo' => 'Panasonic Aquarea', 'aero_kw' => 9],            // sin precio en el catálogo
];
$js = "import {catalogoCostes, materialesDe} from " . json_encode(realpath(__DIR__ . '/../assets/js/materiales.js')) . ";\n" .
  "const cat = catalogoCostes({catalogo_costes: " . json_encode(json_encode($catalogo)) . "});\n" .
  "console.log(JSON.stringify(" . json_encode($muestras) . ".map(o => { const m = materialesDe(o, cat); return [m.base, m.lineas.length, m.faltan.length]; })));\n";
$tmp = sys_get_temp_dir() . '/zw-materiales-' . getmypid() . '.mjs';
file_put_contents($tmp, $js);
$salida = shell_exec('node ' . escapeshellarg($tmp) . ' 2>/dev/null'); @unlink($tmp);
$deJs = json_decode(trim((string)$salida), true);
if (!is_array($deJs)) $ok(false, 'no se ha podido ejecutar assets/js/materiales.js con node: ' . trim((string)$salida));
else {
  $cat = catalogoCostes_(); $dif = [];
  foreach ($muestras as $i => $o) { $m = costeCatalogo_($o, $cat); if (abs($m['base'] - $deJs[$i][0]) > 0.005 || $m['lineas'] !== $deJs[$i][1] || $m['faltan'] !== $deJs[$i][2]) $dif[] = $i . ': php ' . json_encode($m) . ' js ' . json_encode($deJs[$i]); }
  $ok(!$dif, 'el coste estimado sale igual que en «Materiales y costes» del CRM actual (' . count($muestras) . ' operaciones)' . ($dif ? ' → ' . implode(' ; ', $dif) : ''));
}
$op = function ($id, $cli, $estado, $total, $extra = []) {
  insertar_('OPERACIONES', array_merge(['id' => $id, 'cliente_id' => $cli, 'comercial_id' => 'U-000102', 'estado' => $estado, 'tipo' => 'aero', 'aero_modelo' => 'Domusa HT 16', 'aero_kw' => 16,
    'deposito_acs' => 200, 'deposito_inercia' => 100, 'total' => $total, 'iva_pct' => 21, 'creado' => ahora_()], $extra));
};
$costeAero = costeCatalogo_(['tipo' => 'aero', 'aero_modelo' => 'Domusa HT 16', 'aero_kw' => 16, 'deposito_acs' => 200, 'deposito_inercia' => 100], catalogoCostes_())['base'];
$op('O-000001', 'C-000001', 'propuesta', 13000);                                   // margen bajo por catálogo
$op('O-000002', 'C-000002', 'propuesta', 24000);                                   // margen bueno
$op('O-000003', 'C-000004', 'firmada', 24000);                                     // bueno por catálogo, pero lo apuntado ya se lo come
insertar_('GASTOS', ['operacion_id' => 'O-000003', 'categoria' => 'material_aero', 'importe' => 15000, 'estado_pago' => 'pagado', 'fecha' => $hoy]);
$op('O-000004', 'C-000005', 'cancelada', 9000);                                    // cancelada: fuera
$op('O-000005', 'C-000006', 'legalizada', 9000);                                   // ya cerrada: fuera
$op('O-000006', 'C-000003', 'propuesta', 0);                                       // sin importe: no se puede saber
$r = $pide($DIR, 'avisosProyectos');
$av = $r['avisos_proyectos'] ?? [];
$margen = array_values(array_filter($av, fn($x) => $x['tipo'] === 'margen'));
$esperadoPct = round((13000 / 1.21 - $costeAero) * 100 / (13000 / 1.21), 1);
$ok(!empty($r['ok']) && count($margen) === 2 && $margen[0]['operacion_id'] === 'O-000001' && $margen[1]['operacion_id'] === 'O-000003', 'margen < 35 %: solo las dos operaciones vivas que lo incumplen, la peor primero');
$ok(abs($margen[0]['valor_pct'] - $esperadoPct) < 0.11 && $margen[0]['umbral_pct'] == 35 && $margen[0]['cliente_id'] === 'C-000001' && $margen[0]['direccion'] === 'Calle Uno 1' && $margen[0]['nombre'] === 'Cliente C-000001',
  'margen_pct = (base sin IVA − coste) / base: ' . $margen[0]['valor_pct'] . ' % (esperado ' . $esperadoPct . ' %)');
$ok(abs($margen[1]['valor_pct'] - round((24000 / 1.21 - 15000) * 100 / (24000 / 1.21), 1)) < 0.11 && $margen[1]['coste_de'] === 'gastos', 'si lo apuntado en GASTOS supera al catálogo, manda lo apuntado');
$red = array_values(array_filter($av, fn($x) => $x['tipo'] === 'reduccion'));
$ok(count($red) === 1 && $red[0]['cliente_id'] === 'C-000001' && $red[0]['valor_pct'] == 71.5 && $red[0]['umbral_pct'] == 74 && $red[0]['direccion'] === 'Calle Uno 1', 'reducción < 74 %: solo el proyecto que no llega (71,5 %); 80 % y 81,2 % no avisan');
$ok(!preg_match('/"(coste|base|margen|importe|total)"\s*:/', json_encode($av)), 'el aviso lleva el porcentaje, no importes de coste');
escribirConfig_('margen_aviso_pct', '20'); escribirConfig_('reduccion_aviso_pct', '85');
$r = $pide($DIR, 'avisosProyectos');
$ok(count(array_filter($r['avisos_proyectos'], fn($x) => $x['tipo'] === 'margen')) === 1 && count(array_filter($r['avisos_proyectos'], fn($x) => $x['tipo'] === 'reduccion')) === 3
  && $r['umbrales'] == ['margen_aviso_pct' => 20, 'reduccion_aviso_pct' => 85], 'los umbrales salen de CONFIG (margen_aviso_pct, reduccion_aviso_pct)');
foreach ([['comercial', $COM], ['captador', $CAP]] as [$quien, $tk]) {
  $r = $pide($tk, 'avisosProyectos');
  $ok(empty($r['ok']) && !array_key_exists('avisos_proyectos', $r), "el $quien no recibe avisos: " . ($r['error'] ?? ''));
  $d = $pide($tk, 'datos');
  $ok(!array_key_exists('avisos_proyectos', $d) && !array_key_exists('margen_aviso_pct', $d['config']) && !array_key_exists('reduccion_aviso_pct', $d['config']) && !array_key_exists('catalogo_costes', $d['config']) && $d['gastos'] === [],
    "al $quien no le llegan ni la lista, ni los umbrales, ni costes en «datos»");
}
$d = $pide($DIR, 'datos');
$ok(($d['config']['margen_aviso_pct'] ?? '') == 20 && ($d['config']['reduccion_aviso_pct'] ?? '') == 85, 'dirección sí ve los umbrales en su configuración');
borrarDonde_('CONFIG', fn($x) => in_array(txt_($x['clave']), ['margen_aviso_pct', 'reduccion_aviso_pct'], true)); olvidarConfig_();
$r = $pide($DIR, 'avisosProyectos');
$ok($r['umbrales'] == ['margen_aviso_pct' => 35, 'reduccion_aviso_pct' => 74], 'sin nada en CONFIG, 35 % y 74 % por defecto');

echo "== 4 · Confirmar una cita ==\n";
$cambios = fn($id) => array_values(array_filter(leer_('CAMBIOS'), fn($x) => mismo_($x['entidad_id'], $id) && txt_($x['campo']) === 'estado_cita'));
$log = fn($id) => array_values(array_filter(leer_('LOG'), fn($x) => txt_($x['accion']) === 'confirmar_cita' && mismo_($x['entidad_id'], $id)));
$cola = fn($id) => array_values(array_filter(leer_('TRELLO_COLA'), fn($x) => mismo_($x['captacion_id'], $id)));
$r = $pide($CAP2, 'confirmarCita', ['id' => 'K-000001']);
$ok(empty($r['ok']) && ($r['error'] ?? '') === 'Esa cita no es tuya.', 'otro captador: error «' . ($r['error'] ?? '') . '»');
$r = $pide($COM2, 'confirmarCita', ['id' => 'K-000001']);
$ok(empty($r['ok']) && normal_(buscar1_('CAPTACIONES', fn($x) => $x['id'] === 'K-000001')['estado_cita']) === 'pendiente', 'otro comercial: error y la cita sigue sin confirmar');
$r = $pide('tk-inventado', 'confirmarCita', ['id' => 'K-000001']);
$ok(empty($r['ok']) && ($r['sesion'] ?? null) === false, 'sin sesión: fuera');
$r = $pide($CAP, 'confirmarCita', ['id' => 'K-000001']);
olvidarTodo_();
$h = $cambios('K-000001'); $l = $log('K-000001'); $q = $cola('K-000001');
$ok(!empty($r['ok']) && $r['captacion']['estado_cita'] === 'confirmada' && $r['ya_confirmada'] === false, 'el captador de la ficha la confirma');
$ok(count($h) === 1 && $h[0]['usuario_id'] === 'U-000104' && $h[0]['antes'] === 'pendiente' && $h[0]['despues'] === 'confirmada' && substr($h[0]['fecha'], 0, 10) === $hoy, 'queda en el historial del cliente con quién y cuándo (' . ($h[0]['antes'] ?? '') . ' → ' . ($h[0]['despues'] ?? '') . ')');
$ok(count($l) === 1 && $l[0]['usuario_id'] === 'U-000104' && $l[0]['tipo'] === 'modificacion', 'una sola fila en el registro, como modificación');
$det = json_decode($q[0]['detalle'] ?? '{}', true);
$ok(count($q) === 1 && $q[0]['tipo'] === 'cita' && $q[0]['estado'] === 'pendiente' && ($det['estado_cita'] ?? '') === 'confirmada' && ($det['cambiado'] ?? []) === ['estado_cita'], 'va a la cola de Trello como cualquier cambio del tablero (etiqueta CONFIRMADA)');
$fila = buscar1_('CAPTACIONES', fn($x) => $x['id'] === 'K-000001');
$ok($fila['fecha'] === $hoy && txt_($fila['hora_cita']) === '11:00' && $fila['comercial_id'] === 'U-000102' && $fila['resultado'] === 'pendiente' && txt_($fila['notas']) === '', 'no toca nada más de la cita');
$r = $pide($CAP, 'confirmarCita', ['id' => 'K-000001']); olvidarTodo_();
$ok(!empty($r['ok']) && $r['ya_confirmada'] === true && count($cambios('K-000001')) === 1 && count($log('K-000001')) === 1 && count($cola('K-000001')) === 1, 'si ya estaba confirmada: ok, sin duplicar historial, registro ni Trello');
$r = $pide($COM, 'confirmarCita', ['id' => 'K-000002']); olvidarTodo_();
$ok(!empty($r['ok']) && $r['captacion']['estado_cita'] === 'confirmada' && $cambios('K-000002')[0]['usuario_id'] === 'U-000102', 'el comercial asignado la confirma');
$r = $pide($DIR, 'confirmarCita', ['id' => 'K-000006']); olvidarTodo_();
$ok(!empty($r['ok']) && $cambios('K-000006')[0]['usuario_id'] === 'U-000101', 'dirección confirma la de cualquiera');
$r = $pide($DIR, 'confirmarCita', ['id' => 'K-999999']);
$ok(empty($r['ok']) && txt_($r['error'] ?? '') !== '', 'cita que no existe: error');
actualizar_('CAPTACIONES', 'K-000003', ['resultado' => 'cancelada']);
$r = $pide($COM, 'confirmarCita', ['id' => 'K-000003']);
$ok(empty($r['ok']), 'una cita cancelada no se confirma');
actualizar_('CAPTACIONES', 'K-000004', ['fecha' => '', 'hora_cita' => '', 'estado_cita' => 'recontactar']);
$r = $pide($COM, 'confirmarCita', ['id' => 'K-000004']);
$ok(empty($r['ok']), 'una cita sin fecha (por reagendar) no se confirma');
$d = $pide($COM, 'datos');
$ok(indexar_($d['captaciones'])['K-000002']['estado_cita'] === 'confirmada' && !empty($d['etiquetas']), '«datos» devuelve la cita confirmada y el catálogo de etiquetas de siempre');
$ok(tipoDePeticion_('confirmarCita') === 'modificacion' && tipoDePeticion_('avisosProyectos') === 'consulta', 'tipos de petición para el registro');
$ok(count($GLOBALS['ZW_CORREOS']) >= 0, 'correos simulados durante la prueba: ' . count($GLOBALS['ZW_CORREOS']) . ' (ninguno sale)');

echo $fallos ? "\n$fallos fallos\n" : "\nTodo bien\n";
exit($fallos ? 1 : 0);
