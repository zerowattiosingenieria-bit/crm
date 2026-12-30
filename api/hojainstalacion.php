<?php
/**
 * hojainstalacion.php — Hoja de instalación de cada venta firmada (30/12/2026, Nando).
 *
 * «Otro PDF con todas las fotos con anotaciones, indicaciones de dónde se pone la máquina, por dónde se pasan los tubos,
 *  foto de OpenSolar, potencia de su cuadro, potencia contratada, a cuánto se le recomienda subir, trifásica o monofásica,
 *  tipo de materiales que le van a llegar. Todo a los dos días de haber firmado teniendo toda esta documentación y, si no,
 *  preguntándosela al comercial por mail con lo que falta para que lo meta en el CRM.»
 *
 *  - A los 2 días de la firma: si está todo, sale el PDF a Nando y queda copia en la ficha.
 *  - Si falta algo, UN correo al comercial con todas sus obras (sin recordatorios: a Rober no se le insiste) y copia a Nando.
 *  - Si a los 3 días del aviso sigue faltando, se avisa solo a Nando.
 *  - Sin precios ni datos personales más allá de nombre y dirección. No se inventa nada.
 */

const INST_DIAS = 2;
const INST_DIAS_AVISO = 3;
/* Lo que el comercial marca sobre las fotos (assets/js/vistas/anotar-foto.js). Mismos textos en los dos sitios. */
const INST_MARCAS = [
  'aero' => ['Máquina exterior' => 'dónde va la máquina', 'Tubos de aerotermia' => 'por dónde van los tubos', 'Depósitos' => 'dónde van los depósitos'],
  'fv' => ['Inversor' => 'dónde va el inversor', 'Cable solar' => 'por dónde baja el cable de las placas'],
];
/* Fotos que entran en la hoja. Nunca facturas, DNI, IBI ni contratos. */
const INST_FOTOS = ['foto_fachada', 'foto_tejado', 'foto_cuadro', 'foto_contador', 'foto_caldera', 'pegatina_equipo', 'foto_aerotermia',
  'foto_placas', 'foto_inversor', 'foto_bateria', 'foto_antes', 'ubicacion', 'plano', ''];
const INST_MAX_FOTOS = 16;

function instArchivos_(string $clienteId): array {
  $as = array_values(array_filter(leer_('ARCHIVOS'), fn($a) => mismo_($a['cliente_id'] ?? '', $clienteId)));
  usort($as, fn($a, $b) => strcmp(txt_($a['subido'] ?? ''), txt_($b['subido'] ?? '')));
  return $as;
}

function instTipo_(array $a): string {
  $t = normal_($a['tipo_doc'] ?? '');
  return isset(TIPOS_DOC[$t]) ? $t : tipoDocDetectado_($a);
}

/** ['anotadas' => [...], 'placas' => [...], 'otras' => [...]] con las filas de ARCHIVOS. */
function instFotos_(array $archivos): array {
  $r = ['anotadas' => [], 'placas' => [], 'otras' => []];
  foreach ($archivos as $a) {
    $t = instTipo_($a); $c = normal_($a['clase'] ?? '');
    if ($t === 'distribucion_placas' || $c === 'distribucion_placas') { $r['placas'][] = $a; continue; }
    if ($c !== 'foto' || !str_starts_with(normal_($a['mime'] ?? 'image/'), 'image/')) continue;
    if ($t === 'foto_anotada') { $r['anotadas'][] = $a; continue; }
    if (!in_array($t, INST_FOTOS, true)) continue;
    if (preg_match('/factura|recibo|\bibi\b|\bdni\b|\bnie\b|contrato|presupuesto/', normal_(txt_($a['nombre'] ?? '') . ' ' . txt_($a['notas'] ?? '')))) continue;
    $r['otras'][] = $a;
  }
  return $r;
}

/** Datos de la luz de la casa: [etiqueta, valor]. '' = falta. */
function instLuz_(array $o, array $cli): array {
  $pc = num_($cli['potencia_contratada'] ?? 0); $pr = num_($o['potencia_recomendada'] ?? 0);
  $fase = ['mono' => 'MONOFÁSICO', 'tri' => 'TRIFÁSICO'][normal_($o['suministro_fase'] ?? '')] ?? '';
  $rec = $pr <= 0 ? '' : ($pc > 0 && $pr <= $pc ? 'Se queda en ' . hojaNum_($pc) . ' kW (no hace falta subir)'
    : 'SUBIR A ' . hojaNum_($pr) . ' kW' . ($pc > 0 ? ' (ahora ' . hojaNum_($pc) . ' kW)' : ''));
  $cu = txt_($o['cuadro_potencia'] ?? '');
  return [
    ['Suministro', $fase],
    ['Potencia del cuadro', $cu !== '' && preg_match('/^\d+([.,]\d+)?$/', $cu) ? $cu . ' kW' : $cu],
    ['Potencia contratada', $pc > 0 ? hojaNum_($pc) . ' kW' : ''],
    ['Potencia recomendada', $rec],
  ];
}

/** Choques entre el suministro y los equipos: se avisan, no se corrigen. */
function instChoques_(array $o): array {
  if (normal_($o['suministro_fase'] ?? '') !== 'mono') return [];
  $r = [];
  if (hojaLleva_($o, 'fv') && hojaFase_(txt_($o['inversor_modelo'] ?? '')) === 'Trifásica') $r[] = 'La casa es monofásica y el inversor es trifásico';
  if (hojaLleva_($o, 'aero') && hojaFase_(txt_($o['aero_modelo'] ?? '')) === 'Trifásica') $r[] = 'La casa es monofásica y la máquina de aerotermia es trifásica';
  return $r;
}

/** Todo lo que falta para la hoja de instalación, en frases para el comercial. */
function instFaltan_(array $o, array $cli, array $archivos): array {
  $f = instFotos_($archivos); $r = [];
  $marcas = normal_(implode(' | ', array_map(fn($a) => txt_($a['notas'] ?? ''), $f['anotadas'])));
  foreach (INST_MARCAS as $que => $lista) {
    if (!hojaLleva_($o, $que)) continue;
    foreach ($lista as $m => $dice) {
      if ($m === 'Depósitos' && hojaLitros_($o['deposito_acs'] ?? '') === '' && hojaLitros_($o['deposito_inercia'] ?? '') === '') continue;
      if (!str_contains($marcas, normal_($m))) $r[] = 'Marcar en una foto ' . $dice;
    }
  }
  if (hojaLleva_($o, 'fv') && !$f['placas']) $r[] = 'Foto de OpenSolar con la distribución de las placas';
  if (!array_filter(array_merge($f['otras'], $f['anotadas']), fn($a) => instTipo_($a) === 'foto_cuadro' || str_contains(normal_($a['notas'] ?? ''), 'cuadro'))) $r[] = 'Foto del cuadro eléctrico abierto';
  $luz = ['Suministro' => 'Si la casa es monofásica o trifásica', 'Potencia del cuadro' => 'Potencia que aguanta el cuadro (interruptor general)',
    'Potencia contratada' => 'Potencia contratada', 'Potencia recomendada' => 'A cuánta potencia se le recomienda subir'];
  foreach (instLuz_($o, $cli) as [$et, $v]) if ($v === '') $r[] = $luz[$et];
  foreach (['fv' => 'Fotovoltaica', 'aero' => 'Aerotermia'] as $k => $n) {
    if (!hojaLleva_($o, $k)) continue;
    foreach (hojaFilas_($o, $k, $cli) as [$et, $v]) if ($v === '' && $et !== 'Potencia total') $r[] = $n . ': ' . mb_strtolower(mb_substr($et, 0, 1)) . mb_substr($et, 1);
  }
  return $r;
}

/** El PDF (bytes). $fotos = ['anotadas'|'placas'|'otras' => [[bytes, pie], …]]. */
function instPdf_(array $o, array $cli, array $fotos, int $sinPoner = 0): string {
  require_once __DIR__ . '/lib/fpdf/fpdf.php';
  $L = fn($s) => (string)@iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', str_replace(['→', '≈', 'm²'], ['->', '~', 'm2'], (string)$s));
  $NEGRO = [36, 36, 34]; $LIMA = [180, 250, 30]; $GRIS = [107, 107, 102];
  $pdf = new FPDF('P', 'mm', 'A4');
  $pdf->AliasNbPages('{nb}'); $pdf->SetAutoPageBreak(false); $pdf->SetMargins(15, 12, 15);
  $dir = txt_($cli['direccion'] ?? ''); $mun = txt_($cli['municipio'] ?? ''); $cp = txt_($cli['cp'] ?? '');
  if ($mun !== '' && !str_contains(normal_($dir), normal_($mun))) $dir .= ', ' . ($cp !== '' && !str_contains($dir, $cp) ? $cp . ' ' : '') . $mun;
  $pdf->SetTitle($L('Hoja de instalación · ' . $dir)); $pdf->SetAuthor('ZERO WATTIOS');
  $tmp = [];
  $pagina = function (string $titulo = '') use ($pdf, $L, $NEGRO, $LIMA, $GRIS, $dir) {
    $pdf->AddPage();
    $logo = __DIR__ . '/../assets/img/logo-h96.png';
    if (is_file($logo)) $pdf->Image($logo, 15, 11, 0, 9);
    $pdf->SetFont('Helvetica', '', 8.5); $pdf->SetTextColor(...$GRIS);
    $pdf->SetXY(100, 11); $pdf->Cell(95, 4.5, $L('ZERO WATTIOS INGENIERÍA, S.L.'), 0, 2, 'R'); $pdf->Cell(95, 4.5, $L('fernandogarcia@zerowattios.com · 614 883 551'), 0, 0, 'R');
    $pdf->SetFillColor(...$LIMA); $pdf->Rect(15, 23, 180, 1.2, 'F');
    $pdf->SetXY(15, 283); $pdf->SetFont('Helvetica', '', 8);
    $pdf->Cell(180, 5, $L('Hoja de instalación · ' . (mb_strlen($dir) > 70 ? mb_substr($dir, 0, 69) . '…' : $dir) . ' · ' . date('d/m/Y') . ' · página ') . $pdf->PageNo() . ' de {nb}', 0, 0, 'C');
    if ($titulo !== '') { $pdf->SetXY(15, 28); $pdf->SetFont('Helvetica', 'B', 13); $pdf->SetTextColor(...$NEGRO); $pdf->Cell(180, 7, $L($titulo), 0, 1); }
  };
  $tabla = function (string $titulo, array $filas) use ($pdf, $L, $NEGRO, $LIMA, $GRIS, $pagina) {
    if ($pdf->GetY() > 235) { $pagina(); $pdf->SetY(29); }
    $pdf->SetX(15); $pdf->SetFillColor(...$NEGRO); $pdf->SetTextColor(...$LIMA); $pdf->SetFont('Helvetica', 'B', 10.5);
    $pdf->Cell(180, 7, $L('  ' . $titulo), 0, 1, 'L', true);
    $par = false;
    foreach ($filas as [$et, $val]) {
      $falta = $val === ''; $pdf->SetFont('Helvetica', 'B', 10.5); $txt = $L($falta ? HOJAS_POR_CONFIRMAR : $val);
      $n = max(1, (int)ceil($pdf->GetStringWidth($txt) / 118)); $alto = 5 * $n + 2.4;
      if ($pdf->GetY() + $alto > 276) { $pagina(); $pdf->SetY(29); }
      $y = $pdf->GetY();
      if ($falta) $pdf->SetFillColor(255, 236, 190); elseif ($par) $pdf->SetFillColor(255, 255, 255); else $pdf->SetFillColor(241, 250, 223);
      $pdf->Rect(15, $y, 180, $alto, 'F');
      $pdf->SetXY(18, $y); $pdf->SetFont('Helvetica', '', 10); $pdf->SetTextColor(...$GRIS); $pdf->Cell(48, $alto, $L($et));
      $pdf->SetFont('Helvetica', 'B', 10.5); if ($falta) $pdf->SetTextColor(160, 80, 0); else $pdf->SetTextColor(...$NEGRO);
      $pdf->SetXY(68, $y + 1.2); $pdf->MultiCell(125, 5, $txt, 0, 'L');
      $pdf->SetY($y + $alto); $par = !$par;
    }
    $pdf->Ln(3.5);
  };
  $fecha = fn($f) => preg_match('/^(\d{4})-(\d\d)-(\d\d)/', txt_($f), $m) ? "$m[3]/$m[2]/$m[1]" : '';

  /* 1 · datos */
  $pagina();
  $pdf->SetFillColor(...$NEGRO); $pdf->Rect(15, 28, 180, 17, 'F');
  $que = array_filter([hojaLleva_($o, 'aero') ? 'AEROTERMIA' : '', hojaLleva_($o, 'fv') ? 'FOTOVOLTAICA' : '']);
  $pdf->SetXY(20, 30); $pdf->SetFont('Helvetica', '', 9.5); $pdf->SetTextColor(255, 255, 255); $pdf->Cell(110, 5, $L('HOJA DE INSTALACIÓN'), 0, 2);
  $pdf->SetFont('Helvetica', 'B', 16); $pdf->SetTextColor(...$LIMA); $pdf->Cell(110, 8, $L(implode(' + ', $que)));
  $pdf->SetFont('Helvetica', '', 9); $pdf->SetTextColor(255, 255, 255); $pdf->SetXY(130, 31);
  $pdf->Cell(60, 5, $L('Ref. ' . (txt_($o['referencia'] ?? '') ?: txt_($o['id'] ?? ''))), 0, 2, 'R'); $pdf->Cell(60, 5, $L('Firmado el ' . ($fecha($o['fecha_firma'] ?? '') ?: '-')), 0, 0, 'R');
  $pdf->SetXY(15, 48); $pdf->SetTextColor(...$NEGRO); $pdf->SetFont('Helvetica', 'B', 11); $pdf->MultiCell(180, 5.5, $L('Obra: ' . $dir));
  $pdf->SetX(15); $pdf->SetFont('Helvetica', '', 10); $pdf->SetTextColor(...$GRIS);
  $pdf->Cell(180, 5.5, $L('Cliente: ' . txt_($cli['nombre'] ?? '') . '   ·   Instalación prevista: ' . ($fecha($o['fecha_prevista_instalacion'] ?? '') ?: 'por confirmar')), 0, 1); $pdf->Ln(2);
  foreach (instChoques_($o) as $c) {
    $pdf->SetX(15); $pdf->SetFillColor(200, 40, 30); $pdf->SetTextColor(255, 255, 255); $pdf->SetFont('Helvetica', 'B', 10.5); $pdf->Cell(180, 8, $L('  REVISAR ANTES DE INSTALAR: ' . $c), 0, 1, 'L', true); $pdf->Ln(1.5);
  }
  $tabla('LUZ DE LA CASA', instLuz_($o, $cli));
  if (hojaLleva_($o, 'aero')) $tabla('MATERIAL QUE LLEGA · AEROTERMIA', hojaFilas_($o, 'aero', $cli));
  if (hojaLleva_($o, 'fv')) $tabla('MATERIAL QUE LLEGA · FOTOVOLTAICA', hojaFilas_($o, 'fv', $cli));
  $pdf->SetX(15); $pdf->SetFont('Helvetica', '', 9.2); $pdf->SetTextColor(...$GRIS);
  $pdf->MultiCell(180, 4.6, $L('Comprobar al recibirlo que el material es nuevo y coincide con esta hoja. Si algo no cuadra con lo indicado o con las fotos, no se instala: se llama antes a Zero Wattios.'));

  /* 2 · indicaciones, 3 · placas: una por página */
  $grande = function (string $tit, array $f) use ($pdf, $L, $NEGRO, $pagina, &$tmp) {
    $im = hojaImagen_($f[0]); if (!$im) return; $tmp[] = $im[0];
    $pagina($tit); $y = 37;
    if ($f[1] !== '') { $pdf->SetXY(15, 36); $pdf->SetFont('Helvetica', '', 10.5); $pdf->SetTextColor(...$NEGRO); $pdf->MultiCell(180, 5.2, $L($f[1]), 0, 'L'); $y = $pdf->GetY() + 3; }
    $k = min(180 / $im[1], (278 - $y) / $im[2]); $pdf->Image($im[0], 15 + (180 - $im[1] * $k) / 2, $y, $im[1] * $k, $im[2] * $k);
  };
  $n = count($fotos['anotadas'] ?? []);
  foreach ($fotos['anotadas'] ?? [] as $i => $f) $grande('Indicaciones de montaje' . ($n > 1 ? ' · ' . ($i + 1) . ' de ' . $n : ''), $f);
  foreach ($fotos['placas'] ?? [] as $f) $grande('Distribución de las placas (OpenSolar)', $f);

  /* 4 · resto de fotos, cuatro por página */
  $i = 0;
  foreach ($fotos['otras'] ?? [] as $f) {
    $im = hojaImagen_($f[0], 1100); if (!$im) continue; $tmp[] = $im[0];
    if ($i % 4 === 0) $pagina('Fotos de la casa');
    $x = 15 + ($i % 2) * 92; $y = 38 + intdiv($i % 4, 2) * 120;
    $k = min(88 / $im[1], 106 / $im[2]); $w = $im[1] * $k; $h = $im[2] * $k;
    $pdf->Image($im[0], $x + (88 - $w) / 2, $y, $w, $h);
    $pdf->SetXY($x, $y + $h + 1); $pdf->SetFont('Helvetica', '', 9); $pdf->SetTextColor(...$GRIS); $pdf->Cell(88, 5, $L(mb_strimwidth($f[1], 0, 52, '…')), 0, 0, 'C'); $i++;
  }
  if ($sinPoner > 0 && $i) { $pdf->SetXY(15, 277); $pdf->SetFont('Helvetica', '', 9); $pdf->Cell(180, 5, $L('Hay ' . $sinPoner . ' fotos más en la ficha del CRM.'), 0, 0, 'C'); }
  $r = $pdf->Output('S'); foreach ($tmp as $t) @unlink($t);
  return $r;
}

/** Pie de una foto: las indicaciones o, si no, qué es. */
function instPie_(array $a): string {
  $t = instTipo_($a); $n = trim(preg_replace('/^(Indicaciones:|Foto para el ingeniero ·)\s*/u', '', txt_($a['notas'] ?? '')));
  return $t === 'foto_anotada' || $n !== '' ? $n : trim(preg_replace('/^Foto de\s+/u', '', TIPOS_DOC[$t] ?? ''));
}

/** Genera la hoja, la manda a Nando y la guarda en la ficha. Si Drive falla en una foto, salta y se reintenta en el siguiente tic. */
function instEnviar_(array $o, array $cli, array $archivos): void {
  @set_time_limit(280);
  $f = instFotos_($archivos); $total = count($f['otras']); $f['otras'] = array_slice($f['otras'], 0, INST_MAX_FOTOS); $f['placas'] = array_slice(array_reverse($f['placas']), 0, 3);
  $b = ['anotadas' => [], 'placas' => [], 'otras' => []]; $adj = [];
  foreach ($f as $g => $as) foreach ($as as $a) {
    $x = base64_decode((string)(driveDescargar_(txt_($a['archivo_id'] ?? ''))['base64'] ?? '')) ?: '';
    if ($x === '') throw new Exception('No se ha podido leer ' . txt_($a['nombre']));
    if (str_starts_with($x, '%PDF')) { if ($g === 'placas') $adj[] = ['nombre' => 'Distribucion de placas.pdf', 'base64' => base64_encode($x), 'mime' => 'application/pdf']; continue; }
    if (@getimagesizefromstring($x)) $b[$g][] = [$x, $g === 'placas' ? '' : instPie_($a)];
  }
  $limpio = hojaNombreObra_($cli, $o);
  $pdf = ['nombre' => "Instalacion $limpio.pdf", 'base64' => base64_encode(instPdf_($o, $cli, $b, max(0, $total - INST_MAX_FOTOS))), 'mime' => 'application/pdf'];
  $ref = txt_($cli['direccion'] ?? '') . ' · ' . txt_($cli['nombre'] ?? ''); $ch = instChoques_($o);
  correo_(['to' => HOJAS_PARA, 'subject' => 'Hoja de instalación · ' . $ref . ($ch ? ' · REVISAR' : '') . ' | ZERO WATTIOS INGENIERIA |', 'name' => 'CRM Zero Wattios',
    'body' => "Hola Nando,\n\nYa está todo lo de $ref: te adjunto la hoja de instalación, con las indicaciones sobre las fotos, los datos de la luz y el material que va a llegar.\n"
      . ($ch ? "\nOjo, revisa esto antes de instalar:\n- " . implode("\n- ", $ch) . "\n" : ''), 'attachments' => array_merge([$pdf], $adj)]);
  try { accSubirArchivo_(['id' => 'U-000001', 'rol' => 'superadmin', 'nombre' => 'Hoja de instalación'], ['cliente_id' => $cli['id'], 'clase' => 'documento', 'nombre' => $pdf['nombre'], 'mime' => $pdf['mime'], 'datos' => $pdf['base64'], 'notas' => 'Hoja de instalación']); }
  catch (Throwable $e) { error_log('CRM hoja de instalación: ' . $e->getMessage()); }
}

/** Obras que tocan: [operación, cliente] vendidas desde que se activó y sin instalar. */
function instOperaciones_(): array {
  $desde = txt_(prop_('HOJAS_PEDIDO_DESDE') ?? '') ?: HOJAS_DESDE;
  if (!preg_match('/^\d{4}-\d\d-\d\d$/', $desde)) return [];
  return array_values(array_filter(leer_('OPERACIONES'), fn($o) => in_array(normal_($o['estado'] ?? ''), ['firmada', 'financiacion', 'tramite', 'material', 'instalacion'], true)
    && txt_($o['fecha_firma'] ?? '') !== '' && strcmp(substr(txt_($o['fecha_firma']), 0, 10), $desde) >= 0 && (hojaLleva_($o, 'fv') || hojaLleva_($o, 'aero'))));
}

/** Cada tic del reloj. Una hoja por tic como mucho (baja muchas fotos). */
function ticHojaInstalacion_(?DateTime $ahora = null): array {
  $ahora = $ahora ?: ahoraDT_(); $hoy = $ahora->format('Y-m-d'); $hecho = []; $pedir = []; $avisar = [];
  $laborable = (int)$ahora->format('N') <= 5 && (int)$ahora->format('G') >= 9 && (int)$ahora->format('G') < 19 && !in_array($hoy, festivos_(), true);
  foreach (instOperaciones_() as $o) {
    if (strcmp($hoy, sumarDias_(substr(txt_($o['fecha_firma']), 0, 10), INST_DIAS)) < 0) continue;
    $clave = 'HOJA_INSTALACION_' . txt_($o['id']); $est = json_decode(prop_($clave) ?? '', true) ?: [];
    if (!empty($est['enviada'])) continue;
    $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $o['cliente_id'] ?? '')); if (!$cli) continue;
    $as = instArchivos_(txt_($cli['id'])); $faltan = instFaltan_($o, $cli, $as);
    if (!$faltan) {
      $ultimo = max(txt_($o['modificado'] ?? ''), txt_($cli['modificado'] ?? ''), ...array_map(fn($a) => txt_($a['subido'] ?? ''), $as));
      if ($hecho || ($ultimo !== '' && minutosDesde_($ultimo) < 15)) continue;
      try { instEnviar_($o, $cli, $as); setProp_($clave, aJson_($est + ['enviada' => ahora_()])); $hecho[] = txt_($o['id']); }
      catch (Throwable $e) { error_log('CRM hoja de instalación ' . $o['id'] . ': ' . $e->getMessage()); $hecho[] = $o['id'] . ' ERROR ' . $e->getMessage(); }
      continue;
    }
    if (!$laborable) continue;
    if (empty($est['pedida'])) {
      $u = buscar1_('USUARIOS', fn($x) => mismo_($x['id'], txt_($o['comercial_id'] ?? '') ?: txt_($cli['comercial_id'] ?? '')));
      $ok = $u && normal_($u['activo'] ?? '') === 'si' && str_contains(txt_($u['email'] ?? ''), '@');
      $para = $ok ? txt_($u['email']) : HOJAS_PARA;
      $pedir[$para]['nombre'] = $ok ? explode(' ', txt_($u['nombre']))[0] : 'Nando'; $pedir[$para]['obras'][] = [$o, $cli, $faltan, $clave, $est];
    } elseif (empty($est['avisado']) && strcmp($hoy, sumarDias_(substr($est['pedida'], 0, 10), INST_DIAS_AVISO)) >= 0) $avisar[] = [$o, $cli, $faltan, $clave, $est];
  }
  $lista = function (array $obras): string {
    $t = '';
    foreach ($obras as [$o, $cli, $faltan]) $t .= "\n" . txt_($cli['direccion']) . ' · ' . txt_($cli['nombre']) . "\n- " . implode("\n- ", $faltan) . "\nFicha: " . WEB_CRM . '#cliente/' . txt_($cli['id']) . "\n";
    return $t;
  };
  foreach ($pedir as $para => $p) {
    $una = count($p['obras']) === 1;
    correo_(['to' => $para, 'cc' => strcasecmp($para, HOJAS_PARA) === 0 ? '' : HOJAS_PARA, 'name' => 'CRM Zero Wattios',
      'subject' => 'Datos para la instalación · ' . ($una ? txt_($p['obras'][0][1]['direccion']) : count($p['obras']) . ' obras') . ' | ZERO WATTIOS INGENIERIA |',
      'body' => "Hola " . $p['nombre'] . ",\n\nEnhorabuena por la venta. Para que los instaladores lleguen sabiendo dónde va cada cosa, falta completar en el CRM:\n" . $lista($p['obras'])
        . "\nLas fotos se marcan en la ficha del cliente, pestaña Proyecto, con el botón «Marcar indicaciones». En cuanto esté todo, la hoja de instalación sale sola.\n\nGracias.\n"]);
    foreach ($p['obras'] as [$o, , $faltan, $clave, $est]) setProp_($clave, aJson_($est + ['pedida' => $ahora->format('Y-m-d H:i:s'), 'a' => $para]));
    $hecho[] = 'pedido a ' . $para;
  }
  if ($avisar) {
    correo_(['to' => HOJAS_PARA, 'name' => 'CRM Zero Wattios', 'subject' => 'Siguen faltando datos de instalación | ZERO WATTIOS INGENIERIA |',
      'body' => "Hola Nando,\n\nSe pidió al comercial hace " . INST_DIAS_AVISO . " días y esto sigue sin estar en el CRM. No se le ha vuelto a escribir.\n" . $lista($avisar)]);
    foreach ($avisar as [$o, , , $clave, $est]) setProp_($clave, aJson_($est + ['avisado' => ahora_()]));
    $hecho[] = 'aviso a Nando';
  }
  return $hecho;
}

/** Para la ficha: qué falta en cada obra vendida de este cliente. */
function accFaltaInstalacion_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $as = instArchivos_(txt_($v['cliente']['id'])); $r = [];
  foreach (instOperaciones_() as $o) {
    if (!mismo_($o['cliente_id'], $v['cliente']['id'])) continue;
    $est = json_decode(prop_('HOJA_INSTALACION_' . txt_($o['id'])) ?? '', true) ?: [];
    $r[] = ['operacion_id' => $o['id'], 'aero' => hojaLleva_($o, 'aero'), 'fv' => hojaLleva_($o, 'fv'), 'faltan' => instFaltan_($o, $v['cliente'], $as), 'choques' => instChoques_($o),
      'enviada' => txt_($est['enviada'] ?? ''), 'suministro_fase' => txt_($o['suministro_fase'] ?? ''), 'cuadro_potencia' => txt_($o['cuadro_potencia'] ?? ''),
      'potencia_recomendada' => txt_($o['potencia_recomendada'] ?? ''), 'termostato' => txt_($o['termostato'] ?? ''), 'potencia_contratada' => txt_($v['cliente']['potencia_contratada'] ?? '')];
  }
  return ['ok' => true, 'obras' => $r];
}

/** Guarda solo los datos técnicos de la instalación, sin tocar importes ni estado. */
function accGuardarDatosInstalacion_(array $u, array $p): array {
  $o = buscar1_('OPERACIONES', fn($x) => mismo_($x['id'], $p['operacion_id'] ?? ''));
  if (!$o) return ['ok' => false, 'error' => 'Esa operación no existe.'];
  $v = clienteVisible_($u, $o['cliente_id']);
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $c = [];
  foreach (['suministro_fase' => ['', 'mono', 'tri'], 'termostato' => ['', 'no', 'inalambrico', 'cableado']] as $k => $vale) if (isset($p[$k]) && in_array(normal_($p[$k]), $vale, true)) $c[$k] = normal_($p[$k]);
  if (isset($p['cuadro_potencia'])) $c['cuadro_potencia'] = trozo_(txt_($p['cuadro_potencia']), 0, 60);
  foreach (['potencia_recomendada', 'potencia_contratada'] as $k) if (isset($p[$k])) {
    $x = txt_($p[$k]) === '' ? '' : num_($p[$k]);
    if ($x !== '' && ($x <= 0 || $x > 1000)) return ['ok' => false, 'error' => 'Revisa la potencia: tiene que ir en kW.'];
    if ($k === 'potencia_recomendada') $c[$k] = $x; elseif ($x !== '') actualizar_('CLIENTES', $v['cliente']['id'], [$k => $x, 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
  }
  if ($c) actualizar_('OPERACIONES', $o['id'], $c + ['modificado' => ahora_(), 'modificado_por' => $u['id']]);
  registrar_($u, 'datos_instalacion', 'OPERACIONES', $o['id'], $v['cliente']['nombre']);
  return ['ok' => true];
}
