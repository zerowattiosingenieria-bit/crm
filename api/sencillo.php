<?php
/**
 * sencillo.php — Lo que el servidor le da al CRM nuevo (crm.zerowattios.com/nuevo). 27/12/2026, Nando.
 *
 * Cuatro cosas, todas ADITIVAS (el CRM de siempre no nota nada: solo hay campos y acciones nuevas):
 *
 *   1. «Sal a las HH:MM»: cada visita de hoy lleva `hora_salida`, `minutos_viaje` y `hora_salida_aprox`.
 *   2. Ahorro del proyecto: `ahorro` {anual_eur, mensual_eur, reduccion_pct, retorno_anios} en la ficha
 *      y en el proyecto que recibe el comercial. Es el ahorro DEL CLIENTE: no lleva margen ni coste.
 *   3. `avisosProyectos`: margen estimado < 35 % y reducción del gasto < 74 %. SOLO dirección.
 *   4. `confirmarCita`: confirmar una cita de un toque, por el mismo camino que guardarCaptacion.
 *
 * Aquí no se crea ninguna tabla ni ninguna columna (el espejo nocturno de Google Sheets vuelca
 * las tablas tal cual: no se le añade nada). El ahorro del proyecto va en la descripción del
 * proyecto, entre dos marcas, igual que el bloque de la cotización.
 */

require_once __DIR__ . '/base.php';

/* =====================================================================
   1 · «Sal a las HH:MM»
   ===================================================================== */

/* La oficina: Ronda de Poniente 15, Tres Cantos. Se puede cambiar en CONFIG con «oficina_coordenadas» (lat,lon). */
const OFICINA_COORDENADAS = [40.6007, -3.7090];
const VIAJE_FACTOR_RECTA = 1.35;   // de línea recta a carretera
const VIAJE_KMH = 40;              // velocidad media
const VIAJE_MINIMO_MIN = 10;
const VIAJE_MARGEN_MIN = 10;       // para aparcar y llegar con calma
const VIAJE_TOPE_MIN = 240;        // más de 4 h: la coordenada está mal, no se manda nada

function oficinaCoordenadas_(): array {
  $c = function_exists('coordenadas_') ? coordenadas_(config_()['oficina_coordenadas'] ?? '') : null;
  return $c ?: OFICINA_COORDENADAS;
}

/** Minutos en coche, estimados: línea recta × 1,35 a 40 km/h, redondeado a 5 min y con un mínimo de 10. */
function minutosViajeRecta_(array $a, array $b): int {
  $km = metrosEntre_($a, $b) / 1000 * VIAJE_FACTOR_RECTA;
  $min = $km / VIAJE_KMH * 60;
  return max(VIAJE_MINIMO_MIN, (int)(round($min / 5) * 5));
}

/**
 * La salida de cada visita de un día: id de la cita => {hora_salida, minutos_viaje, hora_salida_aprox, salida_desde}.
 * Origen: la visita anterior del mismo comercial ese día si tiene coordenadas; si no, la oficina.
 * Una visita sin coordenadas no sale en la lista (no se inventa nada) y tampoco se busca fuera:
 * esto va dentro de «datos» y no puede hacer llamadas a Google.
 */
function salidasDelDia_(string $fecha, ?array $captaciones = null, ?array $clientes = null): array {
  $fecha = substr($fecha, 0, 10);
  if ($fecha === '') return [];
  $captaciones = $captaciones ?? leer_('CAPTACIONES');
  $clientes = $clientes ?? indexar_(leer_('CLIENTES'));
  $porComercial = [];
  foreach ($captaciones as $k) {
    if (substr(txt_($k['fecha'] ?? ''), 0, 10) !== $fecha) continue;
    $com = txt_($k['comercial_id'] ?? '');
    $ini = minutosHora_($k['hora_cita'] ?? '');
    if ($com === '' || $ini < 0) continue;
    if (in_array(normal_($k['resultado'] ?? ''), ['no_sentada', 'cancelada'], true)) continue;
    $cli = $clientes[txt_($k['cliente_id'] ?? '')] ?? null;
    $porComercial[$com][] = ['id' => txt_($k['id']), 'ini' => $ini, 'co' => $cli ? coordenadas_($cli['coordenadas'] ?? '') : null];
  }
  $oficina = oficinaCoordenadas_();
  $out = [];
  foreach ($porComercial as $citas) {
    usort($citas, fn($a, $b) => ($a['ini'] <=> $b['ini']) ?: strcmp($a['id'], $b['id']));
    $anterior = null;
    foreach ($citas as $c) {
      if ($c['co']) {
        $desdeVisita = $anterior && $anterior['co'];
        $min = minutosViajeRecta_($desdeVisita ? $anterior['co'] : $oficina, $c['co']);
        $sale = $c['ini'] - $min - VIAJE_MARGEN_MIN;
        if ($min <= VIAJE_TOPE_MIN && $sale >= 0) {
          $out[$c['id']] = ['hora_salida' => hhmm_($sale), 'minutos_viaje' => $min, 'hora_salida_aprox' => true,
                            'salida_desde' => $desdeVisita ? 'visita_anterior' : 'oficina'];
        }
      }
      $anterior = $c;
    }
  }
  return $out;
}

/** Añade la salida a las citas de hoy de una lista (filas de CAPTACIONES o de «visitasRecientes»). Nunca rompe. */
function ponerSalidas_(array $u, array $citas): array {
  try {
    if (normal_($u['rol'] ?? '') === 'captador') return $citas;      // es para quien va a la visita
    $hoy = hoyISO_();
    $hay = false;
    foreach ($citas as $k) if (substr(txt_($k['fecha'] ?? ''), 0, 10) === $hoy) { $hay = true; break; }
    if (!$hay) return $citas;
    $salidas = salidasDelDia_($hoy);
    if (!$salidas) return $citas;
    foreach ($citas as $i => $k) {
      $s = $salidas[txt_($k['id'] ?? '')] ?? null;
      if ($s && substr(txt_($k['fecha'] ?? ''), 0, 10) === $hoy) $citas[$i] = $k + $s;
    }
  } catch (Throwable $e) { /* sin hora de salida: todo lo demás sigue igual */ }
  return $citas;
}

/* =====================================================================
   2 · Ahorro del proyecto (el del cliente)
   ===================================================================== */

const AHORRO_RE = '/⟦Ahorro del proyecto[^⟧\n]*⟧\n(.*?)\n?⟦fin ahorro⟧/su';
const FICHA_INICIO = '=== FICHA DE DIMENSIONADO ===';
const FICHA_FIN = '=== FIN DE LA FICHA ===';

/** «3.200», «6,5», «78 %» → número (formato español). null si no hay número. */
function numEs_($s): ?float {
  $s = preg_replace('/[^\d.,]/u', '', (string)$s);
  if ($s === '' || !preg_match('/\d/', $s)) return null;
  return (float)str_replace(',', '.', str_replace('.', '', $s));
}
function txtEs_($n, int $dec = 0): string { return number_format((float)$n, $dec, ',', '.'); }

/**
 * Lo que trae la petición (guardarProyecto / entregarProyecto): `ahorro_anual` (€ al año, IVA incluido),
 * `reduccion_pct` (0–100) y `retorno_anios`. Los tres son opcionales. Devuelve [datos, avisos]:
 * lo que no es un número con sentido no se guarda y se dice.
 */
function ahorroPedido_(array $p): array {
  $datos = []; $avisos = [];
  $mira = function (string $clave, string $destino, float $min, float $max, int $dec) use ($p, &$datos, &$avisos) {
    if (!array_key_exists($clave, $p) || $p[$clave] === null || txt_($p[$clave]) === '') return;
    $n = is_int($p[$clave]) || is_float($p[$clave]) ? (float)$p[$clave] : (is_numeric(txt_($p[$clave])) ? (float)txt_($p[$clave]) : (float)num_($p[$clave]));
    if (!is_finite($n) || $n <= $min || $n > $max) { $avisos[] = $clave . ' no se ha guardado: tiene que ser un número mayor que ' . txtEs_($min) . ' y como mucho ' . txtEs_($max) . '.'; return; }
    $datos[$destino] = round($n, $dec);
  };
  $mira('ahorro_anual', 'anual_eur', 0, 200000, 0);
  $mira('reduccion_pct', 'reduccion_pct', 0, 100, 1);
  $mira('retorno_anios', 'retorno_anios', 0, 60, 1);
  return [$datos, $avisos];
}

/** El bloque que queda en la descripción del proyecto: lo lee una persona y lo lee el servidor. */
function bloqueAhorro_(array $a, string $fecha = ''): string {
  $l = ['⟦Ahorro del proyecto · ' . ($fecha !== '' ? $fecha : hoyISO_()) . '⟧'];
  if (isset($a['anual_eur'])) $l[] = 'Ahorro anual: ' . txtEs_($a['anual_eur']) . ' € (' . txtEs_(round($a['anual_eur'] / 12)) . ' € al mes)';
  if (isset($a['reduccion_pct'])) $l[] = 'Reducción del gasto en luz y combustible: ' . txtEs_($a['reduccion_pct'], fmod((float)$a['reduccion_pct'], 1.0) != 0.0 ? 1 : 0) . ' %';
  if (isset($a['retorno_anios'])) $l[] = 'Retorno de la inversión: ' . txtEs_($a['retorno_anios'], fmod((float)$a['retorno_anios'], 1.0) != 0.0 ? 1 : 0) . ' años';
  $l[] = '⟦fin ahorro⟧';
  return implode("\n", $l);
}

/** Lee el bloque del ingeniero. null si no lo hay o está vacío. */
function ahorroDeBloque_(string $desc): ?array {
  if (!preg_match(AHORRO_RE, $desc, $m)) return null;
  $a = [];
  if (preg_match('/^Ahorro anual:\s*([\d.,]+)\s*€/mu', $m[1], $x) && ($n = numEs_($x[1])) !== null) $a['anual_eur'] = round($n);
  if (preg_match('/^Reducción del gasto[^:\n]*:\s*([\d.,]+)\s*%/mu', $m[1], $x) && ($n = numEs_($x[1])) !== null) $a['reduccion_pct'] = round($n, 1);
  if (preg_match('/^Retorno[^:\n]*:\s*([\d.,]+)\s*años/mu', $m[1], $x) && ($n = numEs_($x[1])) !== null) $a['retorno_anios'] = round($n, 1);
  if (!$a) return null;
  if (preg_match('/⟦Ahorro del proyecto · (\d{4}-\d{2}-\d{2})⟧/u', $desc, $f)) $a['fecha'] = $f[1];
  return $a;
}

/**
 * Las cifras que ya guarda la ficha de dimensionado del comercial (bloque «=== FICHA DE DIMENSIONADO ===»
 * de la descripción): «Gasto hoy / después: 4.000 €/año → 800 €/año» y
 * «Ahorro: 3.200 €/año (266,67 €/mes) · se paga sola en 6,2 años». No se calcula nada nuevo.
 */
function ahorroDeFicha_(string $desc): ?array {
  $i = strpos($desc, FICHA_INICIO); $j = strpos($desc, FICHA_FIN);
  if ($i === false || $j === false || $j < $i) return null;
  $ficha = substr($desc, $i, $j - $i);
  if (!preg_match_all('/^Ahorro:\s*([\d.]+) €\/año(?:[^\n]*?se paga sola en ([\d,]+) años)?/mu', $ficha, $m, PREG_SET_ORDER)) return null;
  $ult = end($m);
  $anual = numEs_($ult[1]);
  if (!$anual || $anual <= 0) return null;
  $a = ['anual_eur' => round($anual)];
  if (!empty($ult[2]) && ($r = numEs_($ult[2])) !== null && $r > 0) $a['retorno_anios'] = round($r, 1);
  if (preg_match_all('/^Gasto hoy \/ después:\s*([\d.]+) €\/año → ([\d.]+) €\/año/mu', $ficha, $g, PREG_SET_ORDER)) {
    $u = end($g); $hoy = numEs_($u[1]); $fut = numEs_($u[2]);
    if ($hoy && $hoy > 0 && $fut !== null && $fut <= $hoy) $a['reduccion_pct'] = round(($hoy - $fut) * 100 / $hoy, 1);
  }
  return $a;
}

/** Con forma de respuesta: siempre las cuatro claves (null si una cifra no se sabe) y de dónde sale. */
function ahorroComoRespuesta_(array $a, string $fuente): array {
  $n = fn($v) => $v === null ? null : ((float)$v == floor((float)$v) ? (int)$v : (float)$v);
  $anual = $a['anual_eur'] ?? null;
  return ['anual_eur' => $n($anual), 'mensual_eur' => $anual === null ? null : (int)round($anual / 12),
          'reduccion_pct' => $n($a['reduccion_pct'] ?? null), 'retorno_anios' => $n($a['retorno_anios'] ?? null),
          'fuente' => $fuente, 'fecha' => txt_($a['fecha'] ?? '')];
}

/**
 * El ahorro de un proyecto, o null si el servidor no tiene esas cifras (no se inventan).
 * Manda lo que ha puesto el ingeniero (`fuente: proyecto`); si no, lo de la ficha de dimensionado (`fuente: ficha`).
 */
function ahorroProyecto_(?array $proy): ?array {
  if (!$proy) return null;
  try {
    $desc = txt_($proy['descripcion'] ?? '');
    if ($desc === '') return null;
    $a = ahorroDeBloque_($desc);
    if ($a) return ahorroComoRespuesta_($a, 'proyecto');
    $a = ahorroDeFicha_($desc);
    return $a ? ahorroComoRespuesta_($a, 'ficha') : null;
  } catch (Throwable $e) { return null; }
}

/** El ahorro del proyecto de un cliente (o null). */
function ahorroCliente_($clienteId): ?array {
  return ahorroProyecto_(buscar1_('PROYECTOS', fn($x) => mismo_($x['cliente_id'], $clienteId)));
}

/**
 * La descripción que hay que guardar: la nueva, con el bloque de ahorro al día.
 *  - si la petición trae cifras, se escriben (las que no vengan se conservan de lo que hubiera);
 *  - si no trae y la descripción nueva ha perdido el bloque que había, se vuelve a poner
 *    (un pedido de proyecto redactado de cero no borra el ahorro);
 *  - con `borrar_ahorro`, se quita.
 * Devuelve [descripcion, avisos].
 */
function descripcionConAhorro_(string $nueva, string $anterior, array $p): array {
  [$pedido, $avisos] = ahorroPedido_($p);
  $sinBloque = trim(preg_replace(AHORRO_RE, '', $nueva));
  if (!empty($p['borrar_ahorro'])) return [$sinBloque, $avisos];
  $habia = ahorroDeBloque_($nueva) ?: ahorroDeBloque_($anterior);
  if ($pedido) {
    $datos = array_merge($habia ?: [], $pedido);
    unset($datos['fecha']);
    return [trim($sinBloque . "\n\n" . bloqueAhorro_($datos)), $avisos];
  }
  if (!preg_match(AHORRO_RE, $nueva) && preg_match(AHORRO_RE, $anterior, $m)) return [trim($nueva . "\n\n" . $m[0]), $avisos];
  return [$nueva, $avisos];
}

/* =====================================================================
   3 · Avisos de proyectos a revisar (solo dirección)
   ===================================================================== */

/* Los mismos estados que vigila «Materiales y costes» (assets/js/materiales.js): aún se puede corregir. */
const AVISO_ESTADOS_VIGILAR = ['propuesta', 'financiacion', 'firmada', 'tramite', 'material', 'instalacion'];

function umbralMargen_(): float { $v = configNum_('margen_aviso_pct', 35); return $v > 0 && $v < 100 ? (float)$v : 35.0; }
function umbralReduccion_(): float { $v = configNum_('reduccion_aviso_pct', 74); return $v > 0 && $v <= 100 ? (float)$v : 74.0; }

function catalogoCostes_(): array {
  $crudo = config_()['catalogo_costes'] ?? '';
  $lista = is_array($crudo) ? $crudo : (json_decode(txt_($crudo), true) ?: []);
  $o = [];
  foreach (is_array($lista) ? $lista : [] as $x) if (is_array($x) && txt_($x['clave'] ?? '') !== '') $o[txt_($x['clave'])] = $x;
  return $o;
}

/**
 * Coste estimado de una operación con el catálogo de costes (sin IVA). Es la MISMA cuenta que
 * `materialesDe` de assets/js/materiales.js (la de «Materiales y costes»), pieza por pieza:
 * si se cambia allí, hay que cambiarla aquí (pruebas/sencillo.php compara las dos).
 * Devuelve ['base' => €, 'lineas' => n, 'faltan' => n sin precio].
 */
function costeCatalogo_(array $o, array $cat): array {
  $tiene = function ($t, string ...$pal): bool { $n = normal_($t); foreach ($pal as $p) if ($p !== '' && str_contains($n, normal_($p))) return true; return false; };
  $base = 0.0; $lineas = 0; $faltan = 0;
  $pon = function (string $clave, $cantidad, ?float $unitario = null) use (&$base, &$lineas, &$faltan, $cat) {
    if (!($cantidad > 0)) return;
    $c = $cat[$clave] ?? null;
    $u = $unitario !== null ? $unitario : (float)num_($c['coste'] ?? 0);
    $base += round($u * $cantidad * 100) / 100;
    $lineas++;
    if (!$c && $unitario === null) $faltan++;
  };
  $modelo = txt_($o['aero_modelo'] ?? ''); $kw = num_($o['aero_kw'] ?? '');
  $claveAero = (function () use ($modelo, $kw, $tiene) {
    if ($tiene($modelo, 'solax')) {
      if ($tiene($modelo, 'alture', 'alt0')) return 'aero_solax_alture';
      $tri = $tiene($modelo, 'stu3', 'trif');
      if (preg_match('/C(08|10|12|14|16)R290/i', $modelo, $m)) $cod = $m[1];
      else { $cod = 16; foreach ([8, 10, 12, 14, 16] as $k) if ($k >= ($kw ?: 10)) { $cod = $k; break; } $cod = str_pad((string)$cod, 2, '0', STR_PAD_LEFT); }
      return 'aero_solax_stu' . ($tri ? 3 : 1) . '_c' . $cod;
    }
    if ($tiene($modelo, 'saunier')) return 'aero_saunier_15';
    if ($tiene($modelo, 'panasonic')) return 'aero_panasonic';
    if ($kw >= 21 || $tiene($modelo, '22')) return 'aero_22';
    if ($kw >= 18 || $tiene($modelo, '19')) return 'aero_19';
    return 'aero_16';
  })();
  $inv = txt_($o['inversor_modelo'] ?? '');
  $trifasica = $tiene($inv, 'x3', 'trif', 'tri ') ? true : ($tiene($inv, 'x1', 'monof') ? false : ($claveAero === 'aero_22' || str_starts_with($claveAero, 'aero_solax_stu3')));
  $claveInv = $tiene($inv, 'deye') ? 'inv_deye_10' : ($trifasica ? ((num_($o['inversor_kw'] ?? '') && num_($o['inversor_kw']) <= 6) ? 'inv_tri_5' : 'inv_tri_10') : 'inv_mono_10');
  $t = normal_($o['tipo'] ?? '');
  $llevaFv = num_($o['paneles_num'] ?? '') > 0 || $t === 'fv' || $t === 'fv_aero';
  $llevaAero = $kw > 0 || $modelo !== '' || $t === 'aero' || $t === 'fv_aero';
  $llevaBat = num_($o['bateria_kwh'] ?? '') > 0 || $t === 'bateria';
  $llevaCar = txt_($o['cargador_modelo'] ?? '') !== '' || num_($o['importe_cargador'] ?? '') > 0 || $t === 'cargador';

  if ($llevaFv) {
    $n = num_($o['paneles_num'] ?? ''); $wp = num_($o['panel_wp'] ?? '');
    if ($n) {
      if ($wp && isset($cat['fv_wp']) && !($wp >= 615 && $wp <= 640 && isset($cat['fv_modulo_630']))) $pon('fv_wp', $n, round(num_($cat['fv_wp']['coste'] ?? 0) * $wp * 100) / 100);
      else $pon('fv_modulo_630', $n);
      $pon($tiene($o['tejado'] ?? '', 'plan', 'suelo', 'inclin') ? 'estructura_inclinada_modulo' : 'estructura_modulo', $n);
      $pon('fv_optimizador', (int)ceil($n / 3));
    }
    $pon($claveInv, 1);
    if ($trifasica) $pon('meter_tri', 1);
    $pon('fv_pequeno_material', 1); $pon('mo_fv_montaje', 1); $pon('transporte_material', 1); $pon('legal_fv', 1);
  }
  if ($llevaBat) {
    $kwh = num_($o['bateria_kwh'] ?? '') ?: 5.8;
    $mod = max(1, (int)round($kwh / 5.8));
    $pon('bat_master', 1); $pon('bat_esclava', $mod - 1);
  }
  if ($llevaCar) {
    $pon($trifasica || $tiene($o['cargador_modelo'] ?? '', '22', 'x3') ? 'cargador_tri' : 'cargador_mono', 1);
    $pon('mo_cargador', 1);
  }
  if ($llevaAero) {
    $pon($claveAero, preg_match('/^\s*(\d)\s*[×x]/u', $modelo, $m) && (int)$m[1] > 0 ? (int)$m[1] : 1);
    $acs = num_($o['deposito_acs'] ?? ''); $inercia = num_($o['deposito_inercia'] ?? '');
    $kAcs = fn($v) => $v <= 160 ? 'acs_150' : ($v <= 250 ? 'acs_200' : 'acs_300');
    $kIne = fn($v) => $v <= 120 ? 'inercia_100' : ($v <= 170 ? 'inercia_150' : 'inercia_200');
    if (str_starts_with($claveAero, 'aero_solax')) {
      if ($claveAero !== 'aero_solax_alture') {
        $pon(str_starts_with($claveAero, 'aero_solax_stu3') ? 'aero_solax_stn3_c03' : 'aero_solax_stn1_c03', 1);
        $pon($kIne($inercia ?: 100), 1);
      }
      if ($acs && $claveAero === 'aero_solax_alture') $pon($kAcs($acs), 1);
      if ($inercia && $claveAero === 'aero_solax_alture') $pon($kIne($inercia), 1);
    } elseif ($tiene($modelo, 'trio', 'fusion', 'fusión')) {
      $pon('modulo_hidraulico_trio', 1);
    } else {
      if ($acs) $pon($kAcs($acs), 1);
      if ($inercia) $pon($kIne($inercia), 1);
    }
    $pon('kit_hidraulico', 1); $pon('termostato', 1);
    if ((str_starts_with($claveAero, 'aero_1') || $claveAero === 'aero_22') && !$tiene($modelo, 'solax')) $pon('easy_connect', 1);
    $pon('mo_aero', 1); $pon('mo_aero_electricidad', 1); $pon('cite', 1); $pon('cite_tasas', 1); $pon('cee', 2);
  }
  return ['base' => round($base * 100) / 100, 'lineas' => $lineas, 'faltan' => $faltan];
}

/**
 * Margen estimado de una operación: (base sin IVA − coste) / base, como en finanzas.php.
 * El coste es el estimado del catálogo o, si lo ya apuntado en GASTOS es más, lo apuntado.
 * null si no hay con qué estimarlo (sin importe o sin ningún coste): no se inventa.
 */
function margenEstimadoOp_(array $op, array $gastosDeLaOp, array $cat): ?array {
  $ingreso = num_($op['total'] ?? '');
  $base = num_($op['base'] ?? '') ?: redondear_($ingreso / (1 + (num_($op['iva_pct'] ?? '') ?: 21) / 100), 2);
  if (!($base > 0)) return null;
  $apuntado = 0;
  foreach ($gastosDeLaOp as $g) $apuntado += num_($g['importe'] ?? '');
  $m = $cat ? costeCatalogo_($op, $cat) : ['base' => 0, 'lineas' => 0, 'faltan' => 0];
  $coste = max((float)$m['base'], (float)$apuntado);
  if (!($coste > 0)) return null;
  return ['base' => $base, 'coste' => redondear_($coste, 2), 'margen_pct' => round(($base - $coste) * 100 / $base, 1),
          'coste_de' => $apuntado > $m['base'] ? 'gastos' : 'catalogo', 'sin_precio' => $apuntado > $m['base'] ? 0 : (int)$m['faltan']];
}

/** La lista de avisos. Quien llama ya ha comprobado que es dirección. */
function avisosProyectos_(): array {
  $umM = umbralMargen_(); $umR = umbralReduccion_();
  $clientes = indexar_(leer_('CLIENTES'));
  $usuarios = indexar_(leer_('USUARIOS'));
  $fuera = fn($cli) => !$cli || in_array(normal_($cli['estado'] ?? ''), ['ko', 'perdido'], true);
  $base = function (array $cli) use ($usuarios) {
    return ['cliente_id' => txt_($cli['id']), 'direccion' => txt_($cli['direccion']), 'nombre' => txt_($cli['nombre']), 'municipio' => txt_($cli['municipio']),
            'comercial' => txt_(($usuarios[txt_($cli['comercial_id'])] ?? [])['nombre'] ?? '')];
  };
  $avisos = [];

  /* margen estimado por debajo del mínimo */
  $cat = catalogoCostes_();
  $gastosPorOp = [];
  foreach (leer_('GASTOS') as $g) if (txt_($g['operacion_id']) !== '') $gastosPorOp[txt_($g['operacion_id'])][] = $g;
  foreach (leer_('OPERACIONES') as $op) {
    if (!in_array(normal_($op['estado'] ?? ''), AVISO_ESTADOS_VIGILAR, true)) continue;
    $cli = $clientes[txt_($op['cliente_id'])] ?? null;
    if ($fuera($cli)) continue;
    $m = margenEstimadoOp_($op, $gastosPorOp[txt_($op['id'])] ?? [], $cat);
    if (!$m || $m['margen_pct'] >= $umM) continue;
    $avisos[] = $base($cli) + ['tipo' => 'margen', 'valor_pct' => $m['margen_pct'], 'umbral_pct' => redondear_($umM, 1),
      'operacion_id' => txt_($op['id']), 'operacion_estado' => txt_($op['estado']), 'coste_de' => $m['coste_de'], 'sin_precio' => $m['sin_precio']];
  }

  /* reducción del gasto por debajo del mínimo: proyectos en marcha, no los ya instalados */
  $instalado = [];
  foreach (leer_('OPERACIONES') as $op) if (in_array(normal_($op['estado'] ?? ''), ['instalada', 'legalizada', 'cerrada'], true)) $instalado[txt_($op['cliente_id'])] = true;
  foreach (leer_('PROYECTOS') as $proy) {
    $cli = $clientes[txt_($proy['cliente_id'])] ?? null;
    if ($fuera($cli) || isset($instalado[txt_($cli['id'])])) continue;
    $a = ahorroProyecto_($proy);
    if (!$a || $a['reduccion_pct'] === null || $a['reduccion_pct'] >= $umR) continue;
    $avisos[] = $base($cli) + ['tipo' => 'reduccion', 'valor_pct' => $a['reduccion_pct'], 'umbral_pct' => redondear_($umR, 1),
      'fuente' => $a['fuente'], 'proyecto_estado' => txt_($proy['estado'])];
  }

  usort($avisos, fn($a, $b) => strcmp($a['tipo'], $b['tipo']) ?: ($a['valor_pct'] <=> $b['valor_pct']));
  return $avisos;
}

/** Proyectos a revisar: margen estimado bajo y reducción del gasto baja. SOLO dirección (alcance «todo» y finanzas). */
function accAvisosProyectos_(array $u, array $p): array {
  $per = permisos_($u);
  if (($per['alcance'] ?? '') !== 'todo' || empty($per['finanzas'])) throw new Exception('Tu usuario no tiene acceso a esta parte del CRM.');
  return ['ok' => true, 'avisos_proyectos' => avisosProyectos_(),
          'umbrales' => ['margen_aviso_pct' => redondear_(umbralMargen_(), 1), 'reduccion_aviso_pct' => redondear_(umbralReduccion_(), 1)]];
}

/* =====================================================================
   4 · Confirmar una cita de un toque
   ===================================================================== */

/**
 * p.id = la cita. La deja «confirmada» por el mismo camino que cuando alguien lo cambia en el tablero
 * de fichas (accGuardarCaptacion_ con estado_cita y origen «tablero»): mismo historial (CAMBIOS, con quién
 * y cuándo), misma etiqueta CONFIRMADA (sale sola del estado) y misma cola de Trello.
 * Puede: el captador de la ficha, el comercial asignado y dirección. Si ya estaba confirmada: ok, sin repetir nada.
 */
function accConfirmarCita_(array $u, array $p): array {
  $cap = buscar1_('CAPTACIONES', fn($x) => mismo_($x['id'], $p['id'] ?? ''));
  if (!$cap || txt_($p['id'] ?? '') === '') return ['ok' => false, 'error' => 'No existe esa cita.'];
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $cap['cliente_id']));
  if (!$cli) return ['ok' => false, 'error' => 'Falta el cliente de la cita.'];
  $per = permisos_($u);
  $rol = normal_($u['rol'] ?? '');
  $puede = !empty($per['editarTodo'])
    || ($rol === 'captador' && (mismo_($cap['captador_id'] ?? '', $u['id']) || mismo_($cli['captador_id'] ?? '', $u['id'])))
    || ($rol === 'comercial' && (mismo_($cap['comercial_id'] ?? '', $u['id']) || esComercialDe_($u, $cli)));
  if (!$puede) return ['ok' => false, 'error' => 'Esa cita no es tuya.'];

  if (normal_($cap['estado_cita'] ?? '') === 'confirmada') return ['ok' => true, 'captacion' => $cap, 'ya_confirmada' => true];
  if (in_array(normal_($cap['resultado'] ?? ''), ['cancelada', 'no_sentada'], true)) return ['ok' => false, 'error' => 'Esa cita está cancelada: no se puede confirmar.'];
  if (in_array(normal_($cap['resultado'] ?? ''), ['venta', 'sentada', 'potencial'], true)) return ['ok' => false, 'error' => 'Esa cita ya se hizo.'];
  if (txt_($cap['fecha'] ?? '') === '' || normal_($cap['estado_cita'] ?? '') === 'recontactar') return ['ok' => false, 'error' => 'Esa cita no tiene fecha: ponle fecha antes de confirmarla.'];

  $interna = ['captacion' => ['id' => $cap['id'], 'cliente_id' => $cap['cliente_id'], 'estado_cita' => 'confirmada',
                              '_origen' => 'tablero', '_cambiado' => ['estado_cita']]];
  /* Quien llega aquí ya ha pasado el permiso de arriba. guardarCaptacionSinReglas_ pide además ver al cliente:
     el comercial o el captador de la cita que no figure en la ficha del cliente recibe su mismo error. */
  $r = accGuardarCaptacion_($u, $interna);
  if (empty($r['ok'])) return $r;
  registrar_($u, 'confirmar_cita', 'CAPTACIONES', $cap['id'], function_exists('etiquetaCliente_') ? etiquetaCliente_($cli) : txt_($cli['nombre']));
  if (function_exists('trelloEncolar_')) trelloEncolar_($u, 'guardarCaptacion', $interna, $r);   // la etiqueta CONFIRMADA, también en Trello
  return ['ok' => true, 'captacion' => $r['captacion'] ?? null, 'ya_confirmada' => false];
}
