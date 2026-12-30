<?php
/**
 * hojaspedido.php — Hoja de pedido de materiales de cada venta firmada (30/12/2026, Nando).
 *
 * «Quiero que cada vez que firmo un proyecto me hagas una hoja de pedido de materiales, una de
 * aerotermia y otra de fotovoltaica, en dos PDFs, y me la mandes por email.»
 *
 *  - Solo sale la hoja de lo que lleva la obra (fotovoltaica, aerotermia o las dos).
 *  - NUNCA lleva precios: es para el proveedor.
 *  - Lo que no consta en el CRM sale como «POR CONFIRMAR» y se lista en el correo. No se inventa nada.
 *  - Si salió con datos por confirmar, se vuelve a mandar UNA vez cuando están completos.
 */

const HOJAS_PARA = 'fernandogarcia@zerowattios.com';
/* Firmas desde este día. Vacío = apagado. */
const HOJAS_DESDE = '2026-12-30';
/* Bomba de circulación más potente a partir de estos m² de casa o de estos kW de máquina (cambiable en la propiedad
   HOJAS_PEDIDO_BOMBA = «m2;kW»). Nando 30/12/2026: «la tirada larga tiene que ver con la potencia y los metros de la casa». */
const HOJAS_BOMBA_M2 = 200;
const HOJAS_BOMBA_KW = 19;
const HOJAS_POR_CONFIRMAR = 'POR CONFIRMAR';
const HOJAS_CLAUSULA = 'Todo el material debe ser NUEVO. No se admite material reparado, reacondicionado ni usado. '
  . 'Si algún equipo o pieza solo se pudiera servir reparado, hay que consultarlo antes con ZERO WATTIOS INGENIERÍA, S.L. '
  . 'y no se enviará hasta tener la aprobación por escrito.';

/** ¿Lleva fotovoltaica / aerotermia? Mismo criterio que assets/js/materiales.js. */
function hojaLleva_(array $o, string $que): bool {
  $t = normal_($o['tipo'] ?? '');
  if ($que === 'fv') return num_($o['paneles_num'] ?? 0) > 0 || $t === 'fv' || $t === 'fv_aero';
  return num_($o['aero_kw'] ?? 0) > 0 || txt_($o['aero_modelo'] ?? '') !== '' || $t === 'aero' || $t === 'fv_aero';
}

function hojaFase_(string $modelo): string {
  $m = normal_($modelo);
  if (preg_match('/trif|\bx3\b|x3-|\bstu3/', $m)) return 'Trifásica';
  if (preg_match('/monof|\bx1\b|x1-|\bstu1/', $m)) return 'Monofásica';
  return '';
}

function hojaNum_($n, int $dec = 2): string {
  $s = number_format((float)$n, $dec, ',', '.');
  return $dec ? rtrim(rtrim($s, '0'), ',') : $s;
}

function hojaLitros_($v): string {
  $v = txt_($v);
  if ($v === '' || $v === '0') return '';
  return preg_match('/^\d+([.,]\d+)?$/', $v) ? $v . ' L' : $v;
}

/** Filas [etiqueta, valor] de cada hoja. Valor '' = por confirmar. */
function hojaFilas_(array $o, string $que, array $cli = []): array {
  if ($que === 'fv') {
    $n = (int)num_($o['paneles_num'] ?? 0); $wp = num_($o['panel_wp'] ?? 0); $mod = txt_($o['panel_modelo'] ?? '');
    $panel = $mod;
    if ($wp > 0 && !str_contains($mod, (string)(int)$wp)) $panel = trim($panel . ' ' . hojaNum_($wp, 0) . ' W');
    $inv = txt_($o['inversor_modelo'] ?? ''); $ikw = num_($o['inversor_kw'] ?? 0);
    if ($inv !== '' && $ikw > 0 && !preg_match('/\d\s*k/i', $inv)) $inv .= ' · ' . hojaNum_($ikw) . ' kW';
    $bkwh = num_($o['bateria_kwh'] ?? 0); $bmod = txt_($o['bateria_modelo'] ?? '');
    $bat = $bmod !== '' ? $bmod . ($bkwh > 0 && !preg_match('/kwh/i', $bmod) ? ' · ' . hojaNum_($bkwh) . ' kWh' : '')
      : ($bkwh > 0 ? hojaNum_($bkwh) . ' kWh (modelo por confirmar)' : 'NO LLEVA');
    $est = hojaEstructura_($o);
    $f = [
      ['Paneles', $n > 0 && $panel !== '' ? $n . ' uds · ' . $panel : ''],
      ['Potencia total', $n > 0 && $wp > 0 ? hojaNum_($n * $wp / 1000) . ' kWp' : ''],
      ['Inversor', $inv],
      ['Conexión', hojaFase_($inv)],
      ['Batería', $bat],
      ['Estructura', $est],
    ];
    if (txt_($o['cargador_modelo'] ?? '') !== '') $f[] = ['Cargador', txt_($o['cargador_modelo'])];
    return $f;
  }
  $mod = txt_($o['aero_modelo'] ?? ''); $kw = num_($o['aero_kw'] ?? 0); $uds = 1;
  if (preg_match('/^\s*(\d)\s*[x×]\s*(.+)$/iu', $mod, $m)) { $uds = (int)$m[1]; $mod = trim($m[2]); }
  $maq = $mod === '' ? '' : $uds . ($uds > 1 ? ' uds · ' : ' ud · ') . $mod . ($kw > 0 && $uds === 1 && !preg_match('/\d/', $mod) ? ' · ' . hojaNum_($kw) . ' kW' : '');
  $m2 = num_($cli['m2'] ?? 0); $kwTot = $kw > 0 && $uds > 1 && $kw < 23 ? $kw * $uds : $kw;
  $te = ['no' => 'NO HACE FALTA', 'inalambrico' => 'SÍ · INALÁMBRICO', 'cableado' => 'SÍ · CABLEADO'][normal_($o['termostato'] ?? '')] ?? '';
  return [
    ['Máquina', $maq],
    ['Conexión', hojaFase_($mod)],
    ['Depósito de ACS', hojaLitros_($o['deposito_acs'] ?? '')],
    ['Depósito de inercia', hojaLitros_($o['deposito_inercia'] ?? '')],
    ['Superficie de la casa', $m2 > 0 ? hojaNum_($m2, 0) . ' m²' : ''],
    ['Bomba de circulación', hojaBomba_($o, $m2, $kwTot)],
    ['Termostato', $te],
  ];
}

/** Bomba estándar o más potente: lo marcado a mano; si no, por los m² de la casa y los kW de la máquina. '' = faltan datos. */
function hojaBomba_(array $o, float $m2, float $kw): string {
  $e = normal_($o['bomba_circulacion'] ?? '');
  $lim = array_map('num_', explode(';', function_exists('prop_') ? (string)(prop_('HOJAS_PEDIDO_BOMBA') ?? '') : ''));
  $lm = ($lim[0] ?? 0) > 0 ? $lim[0] : HOJAS_BOMBA_M2; $lk = ($lim[1] ?? 0) > 0 ? $lim[1] : HOJAS_BOMBA_KW;
  if ($e === '') $e = $m2 >= $lm || $kw >= $lk ? 'potente' : ($m2 > 0 && $kw > 0 ? 'estandar' : '');
  if ($e === '') return '';
  $por = implode(' y ', array_filter([$m2 > 0 ? 'casa de ' . hojaNum_($m2, 0) . ' m²' : '', $kw > 0 ? 'máquina de ' . hojaNum_($kw) . ' kW' : '']));
  return ($e === 'potente' ? 'MÁS POTENTE QUE LA ESTÁNDAR' : 'ESTÁNDAR') . ($por !== '' ? ' (' . $por . ')' : '');
}

/** Coplanar o plana: lo que se marque en la operación; si no, por el tipo de cubierta. */
function hojaEstructura_(array $o): string {
  $e = normal_($o['estructura_tipo'] ?? '');
  $t = normal_($o['tejado'] ?? '');
  $cub = ['teja' => 'cubierta de teja', 'pizarra' => 'cubierta de pizarra', 'chapa' => 'cubierta de chapa', 'plana' => 'cubierta plana', 'suelo' => 'en suelo'][$t] ?? '';
  if ($e === '') $e = in_array($t, ['teja', 'pizarra', 'chapa'], true) ? 'coplanar' : (in_array($t, ['plana', 'suelo'], true) ? 'plana' : '');
  if ($e === '') return '';
  return ($e === 'plana' ? 'PLANA (inclinada con lastre)' : 'COPLANAR') . ($cub !== '' && !($e === 'plana' && $t === 'plana') ? ' · ' . $cub : '');
}

/** Lo que falta por confirmar en una hoja. */
function hojaFaltan_(array $filas, string $que, array $fotos): array {
  $r = array_values(array_map(fn($f) => $f[0], array_filter($filas, fn($f) => $f[1] === '')));
  if ($que === 'fv' && !$fotos) $r[] = 'Foto de OpenSolar con la distribución';
  return $r;
}

/** «Calle Nº Municipio», para el nombre del archivo. */
function hojaNombreObra_(array $cli, array $o): string {
  $calle = trim(explode(',', txt_($cli['direccion'] ?? ''))[0]);
  if (preg_match('/^[^,]+,\s*(\d+\w?)\b/u', txt_($cli['direccion'] ?? ''), $m)) $calle .= ' ' . $m[1];
  return trim(preg_replace('/[^\p{L}\p{N} ._-]+/u', ' ', trim($calle . ' ' . txt_($cli['municipio'] ?? '')))) ?: txt_($o['id']);
}

/** Imagen lista para el PDF: [ruta JPG/PNG, ancho, alto] o null si no es una imagen que se pueda poner. */
function hojaImagen_(string $bytes, int $lado = 1800): ?array {
  $i = @getimagesizefromstring($bytes);
  if (!$i) return null;
  $tmp = tempnam(sys_get_temp_dir(), 'zwhoja');
  if (function_exists('imagecreatefromstring')) {
    $im = @imagecreatefromstring($bytes);
    if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im); $k = min(1, $lado / max($w, $h));
    $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $o = imagecreatetruecolor($nw, $nh);
    imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255));
    imagecopyresampled($o, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagejpeg($o, $tmp . '.jpg', 88); imagedestroy($im); imagedestroy($o); @unlink($tmp);
    return [$tmp . '.jpg', $nw, $nh];
  }
  $ext = [IMAGETYPE_JPEG => '.jpg', IMAGETYPE_PNG => '.png'][$i[2]] ?? null;
  if (!$ext) return null;
  file_put_contents($tmp . $ext, $bytes); @unlink($tmp);
  return [$tmp . $ext, $i[0], $i[1]];
}

/** El PDF de una hoja (bytes). $fotos = lista de imágenes en bytes. */
function hojaPdf_(array $o, array $cli, string $que, array $fotos = []): string {
  require_once __DIR__ . '/lib/fpdf/fpdf.php';
  $L = fn($s) => (string)@iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', str_replace(['→', '≈', 'm²'], ['->', '~', 'm2'], (string)$s));
  $NEGRO = [36, 36, 34]; $LIMA = [180, 250, 30]; $VERDE = [94, 140, 0]; $GRIS = [107, 107, 102];
  $pdf = new FPDF('P', 'mm', 'A4');
  $pdf->SetAutoPageBreak(false); $pdf->SetMargins(15, 12, 15);
  $titulo = $que === 'fv' ? 'FOTOVOLTAICA' : 'AEROTERMIA';
  $pdf->SetTitle($L('Hoja de pedido ' . $titulo . ' · ' . txt_($cli['direccion'] ?? ''))); $pdf->SetAuthor('ZERO WATTIOS');
  $cab = function () use ($pdf, $L, $LIMA, $GRIS) {
    $logo = __DIR__ . '/../assets/img/logo-h96.png';
    if (is_file($logo)) $pdf->Image($logo, 15, 11, 0, 9); else { $pdf->SetFont('Helvetica', 'B', 16); $pdf->Text(15, 18, 'ZERO WATTIOS'); }
    $pdf->SetFont('Helvetica', '', 8.5); $pdf->SetTextColor(...$GRIS);
    $pdf->SetXY(110, 11); $pdf->Cell(85, 4.5, $L('ZERO WATTIOS INGENIERÍA, S.L. · B25935073'), 0, 2, 'R');
    $pdf->Cell(85, 4.5, $L('fernandogarcia@zerowattios.com · 614 883 551'), 0, 0, 'R');
    $pdf->SetFillColor(...$LIMA); $pdf->Rect(15, 23, 180, 1.2, 'F');
  };
  $pdf->AddPage(); $cab();
  $pdf->SetFillColor(...$NEGRO); $pdf->Rect(15, 28, 180, 17, 'F');
  $pdf->SetXY(20, 30); $pdf->SetFont('Helvetica', '', 9.5); $pdf->SetTextColor(255, 255, 255); $pdf->Cell(120, 5, $L('HOJA DE PEDIDO DE MATERIALES'), 0, 2);
  $pdf->SetFont('Helvetica', 'B', 18); $pdf->SetTextColor(...$LIMA); $pdf->Cell(120, 8, $titulo);
  $fecha = fn($f) => preg_match('/^(\d{4})-(\d\d)-(\d\d)/', txt_($f), $m) ? "$m[3]/$m[2]/$m[1]" : '';
  $pdf->SetFont('Helvetica', '', 9); $pdf->SetTextColor(255, 255, 255);
  $pdf->SetXY(130, 31); $pdf->Cell(60, 5, $L('Ref. ' . (txt_($o['referencia'] ?? '') ?: txt_($o['id'] ?? ''))), 0, 2, 'R');
  $pdf->Cell(60, 5, $L('Firmado el ' . ($fecha($o['fecha_firma'] ?? '') ?: '-')), 0, 0, 'R');

  /* obra */
  $dir = txt_($cli['direccion'] ?? ''); $mun = txt_($cli['municipio'] ?? ''); $cp = txt_($cli['cp'] ?? '');
  if ($mun !== '' && !str_contains(normal_($dir), normal_($mun))) $dir .= ', ' . ($cp !== '' && !str_contains($dir, $cp) ? $cp . ' ' : '') . $mun;
  $pdf->SetXY(15, 49); $pdf->SetTextColor(...$NEGRO); $pdf->SetFont('Helvetica', 'B', 11); $pdf->MultiCell(180, 5.5, $L('Obra: ' . $dir));
  $pdf->SetX(15); $pdf->SetFont('Helvetica', '', 10); $pdf->SetTextColor(...$GRIS);
  $inst = $fecha($o['fecha_prevista_instalacion'] ?? '');
  $pdf->Cell(180, 5.5, $L('Cliente: ' . txt_($cli['nombre'] ?? '') . '   ·   Instalación prevista: ' . ($inst ?: 'por confirmar')), 0, 1);
  $pdf->Ln(2);

  /* materiales */
  $par = false;
  foreach (hojaFilas_($o, $que, $cli) as [$et, $val]) {
    $y = $pdf->GetY(); $falta = $val === '';
    $pdf->SetFont('Helvetica', 'B', 11);
    $txt = $L($falta ? HOJAS_POR_CONFIRMAR : $val);
    $lineas = max(1, (int)ceil($pdf->GetStringWidth($txt) / 122)); $alto = max(9.5, 5.5 * $lineas + 4);
    if ($falta) $pdf->SetFillColor(255, 236, 190); elseif ($par) $pdf->SetFillColor(255, 255, 255); else $pdf->SetFillColor(241, 250, 223);
    $pdf->Rect(15, $y, 180, $alto, 'F');
    $pdf->SetXY(18, $y); $pdf->SetFont('Helvetica', '', 10); $pdf->SetTextColor(...$GRIS); $pdf->Cell(48, $alto, $L($et));
    $pdf->SetFont('Helvetica', 'B', 11); if ($falta) $pdf->SetTextColor(160, 80, 0); else $pdf->SetTextColor(...$NEGRO);
    $pdf->SetXY(68, $y + ($alto - 5.5 * $lineas) / 2); $pdf->MultiCell(125, 5.5, $txt);
    $pdf->SetDrawColor(220, 224, 210); $pdf->Line(15, $y + $alto, 195, $y + $alto);
    $pdf->SetY($y + $alto); $par = !$par;
  }
  $pdf->Ln(4);

  $clausula = function () use ($pdf, $L, $LIMA, $NEGRO) {
    $y = 252;
    $pdf->SetFillColor(...$NEGRO); $pdf->Rect(15, $y, 180, 25, 'F'); $pdf->SetFillColor(...$LIMA); $pdf->Rect(15, $y, 2.5, 25, 'F');
    $pdf->SetXY(21, $y + 2.5); $pdf->SetFont('Helvetica', 'B', 11); $pdf->SetTextColor(...$LIMA); $pdf->Cell(170, 5, $L('CONDICIÓN DEL PEDIDO: MATERIAL NUEVO, NO REPARADO'), 0, 2);
    $pdf->SetFont('Helvetica', '', 9.2); $pdf->SetTextColor(255, 255, 255); $pdf->MultiCell(170, 4.7, $L(HOJAS_CLAUSULA));
  };
  $pie = function (int $n, int $de) use ($pdf, $L, $GRIS) {
    $pdf->SetXY(15, 281); $pdf->SetFont('Helvetica', '', 8); $pdf->SetTextColor(...$GRIS);
    $pdf->Cell(180, 5, $L('Zero Wattios · hoja de pedido generada el ' . date('d/m/Y') . ' · página ' . $n . ' de ' . $de), 0, 0, 'C');
  };

  $imgs = array_values(array_filter(array_map('hojaImagen_', $fotos)));
  $paginas = $que === 'fv' ? max(1, count($imgs)) : 1;
  $poner = function (array $im, float $y, float $altoMax) use ($pdf) {
    $k = min(180 / $im[1], $altoMax / $im[2]); $w = $im[1] * $k; $h = $im[2] * $k;
    $pdf->Image($im[0], 15 + (180 - $w) / 2, $y, $w, $h);
  };
  if ($que === 'fv') {
    $pdf->SetX(15); $pdf->SetFont('Helvetica', 'B', 11.5); $pdf->SetTextColor(...$NEGRO); $pdf->Cell(180, 5.5, $L('Distribución de los paneles (OpenSolar)'), 0, 1);
    $pdf->SetFont('Helvetica', '', 9.5); $pdf->SetTextColor(...$GRIS);
    $pdf->MultiCell(180, 4.7, $L('La estructura la calcula el proveedor con esta distribución y el tipo indicado arriba. Que nos envíe el cálculo antes de servir.'));
    $y = $pdf->GetY() + 2; $h = 249 - $y;
    if ($imgs) $poner($imgs[0], $y, $h);
    else {
      $pdf->SetFillColor(255, 236, 190); $pdf->Rect(15, $y, 180, 30, 'F'); $pdf->SetXY(15, $y + 12);
      $pdf->SetFont('Helvetica', 'B', 11); $pdf->SetTextColor(160, 80, 0); $pdf->Cell(180, 6, $L('FALTA LA FOTO DE OPENSOLAR CON LA DISTRIBUCIÓN'), 0, 0, 'C');
    }
  } else {
    $nota = 'Notas: ' . 'la potencia de la bomba de circulación la calcula el proveedor con los metros de la casa y la potencia de la máquina. Que nos diga el modelo antes de servir.';
    $pdf->SetX(15); $pdf->SetFont('Helvetica', '', 9.5); $pdf->SetTextColor(...$GRIS); $pdf->MultiCell(180, 4.7, $L($nota));
  }
  $clausula(); $pie(1, $paginas);
  for ($i = 1; $i < $paginas; $i++) {
    $pdf->AddPage(); $cab(); $pdf->SetXY(15, 28); $pdf->SetFont('Helvetica', 'B', 11.5); $pdf->SetTextColor(...$NEGRO);
    $pdf->Cell(180, 6, $L('Distribución de los paneles (OpenSolar) · ' . ($i + 1))); $poner($imgs[$i], 37, 210); $clausula(); $pie($i + 1, $paginas);
  }
  $r = $pdf->Output('S');
  foreach ($imgs as $im) @unlink($im[0]);
  return $r;
}

/** Imágenes de «Distribución de las placas» (captura de OpenSolar) de la ficha: [bytes, adjuntos PDF]. */
function hojaFotos_(string $clienteId): array {
  $fotos = []; $pdfs = [];
  $as = array_values(array_filter(leer_('ARCHIVOS'), fn($a) => mismo_($a['cliente_id'] ?? '', $clienteId)
    && (normal_($a['clase'] ?? '') === 'distribucion_placas' || normal_($a['tipo_doc'] ?? '') === 'distribucion_placas')));
  usort($as, fn($a, $b) => strcmp(txt_($b['subido'] ?? ''), txt_($a['subido'] ?? '')));
  foreach (array_slice($as, 0, 3) as $a) {
    $d = driveDescargar_(txt_($a['archivo_id'] ?? ''));   // si Drive falla, salta la excepción y se reintenta en el siguiente tic
    $b = base64_decode((string)($d['base64'] ?? '')) ?: '';
    if ($b === '') continue;
    if (str_starts_with($b, '%PDF')) $pdfs[] = ['nombre' => txt_($a['nombre']) ?: 'Distribucion.pdf', 'base64' => base64_encode($b), 'mime' => 'application/pdf'];
    elseif (@getimagesizefromstring($b)) $fotos[] = $b;
  }
  return [$fotos, $pdfs];
}

/**
 * Las hojas de una operación, por correo a Nando y guardadas en la ficha. Devuelve ['faltan' => [...]].
 */
function enviarHojasPedido_(array $o, bool $completa = false): array {
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $o['cliente_id'] ?? ''));
  if (!$cli) return ['error' => 'sin cliente'];
  $limpio = hojaNombreObra_($cli, $o);
  $adj = []; $faltan = []; $que = [];
  foreach (['fv' => 'fotovoltaica', 'aero' => 'aerotermia'] as $k => $nombre) {
    if (!hojaLleva_($o, $k)) continue;
    [$fotos, $pdfs] = $k === 'fv' ? hojaFotos_(txt_($cli['id'])) : [[], []];
    $f = hojaFaltan_(hojaFilas_($o, $k, $cli), $k, $fotos ?: $pdfs);
    if ($f) $faltan[$nombre] = $f;
    $adj[] = ['nombre' => "Pedido $nombre $limpio.pdf", 'base64' => base64_encode(hojaPdf_($o, $cli, $k, $fotos)), 'mime' => 'application/pdf'];
    foreach ($pdfs as $x) $adj[] = $x;
    $que[] = $nombre;
  }
  if (!$que) return ['nada' => true];
  $ref = txt_($cli['direccion'] ?? '') . ' · ' . txt_($cli['nombre'] ?? '');
  $t = "Hola Nando,\n\n" . ($completa ? 'Ya están todos los datos: estas son las hojas de pedido completas de ' : 'Se ha firmado ') . $ref . ".\n\n"
    . 'Te adjunto ' . (count($que) > 1 ? 'las hojas de pedido de ' : 'la hoja de pedido de ') . implode(' y ', $que) . ".\n";
  if ($faltan) {
    $t .= "\nFalta por confirmar antes de mandarla al proveedor:\n";
    foreach ($faltan as $n => $l) $t .= '- ' . mb_strtoupper(mb_substr($n, 0, 1)) . mb_substr($n, 1) . ': ' . implode(', ', $l) . ".\n";
    $t .= "\nSe rellena en el CRM, en la instalación del cliente (la foto, en «Distribución de las placas»). Cuando esté todo, te llegan otra vez ya completas.\n";
  }
  correo_(['to' => HOJAS_PARA, 'subject' => 'Hoja de pedido · ' . $ref . ($faltan ? ' · faltan datos' : '') . ' | ZERO WATTIOS INGENIERIA |', 'body' => $t, 'name' => 'CRM Zero Wattios', 'attachments' => $adj]);
  /* Copia en la ficha (clase «documento»: no la ven ni el cliente ni el instalador). Si falla, el correo ya ha salido. */
  foreach ($adj as $a) {
    if (!str_starts_with($a['nombre'], 'Pedido ')) continue;
    try { accSubirArchivo_(['id' => 'U-000001', 'rol' => 'superadmin', 'nombre' => 'Hojas de pedido'], ['cliente_id' => $cli['id'], 'clase' => 'documento', 'nombre' => $a['nombre'],
      'mime' => $a['mime'], 'datos' => $a['base64'], 'notas' => 'Hoja de pedido de materiales' . ($faltan ? ' (con datos por confirmar)' : '')]); }
    catch (Throwable $e) { error_log('CRM hoja de pedido: ' . $e->getMessage()); }
  }
  return ['faltan' => $faltan];
}

/**
 * Cada tic: ventas firmadas desde que se activó (config HOJAS_PEDIDO_DESDE, AAAA-MM-DD). Sin esa fecha no hace nada.
 * Espera 15 minutos desde el último cambio para no mandar una operación a medio rellenar.
 */
function ticHojasPedido_(): array {
  $desde = txt_(prop_('HOJAS_PEDIDO_DESDE') ?? '') ?: HOJAS_DESDE;
  if (!preg_match('/^\d{4}-\d\d-\d\d$/', $desde)) return [];
  $hecho = [];
  foreach (leer_('OPERACIONES') as $o) {
    if (!in_array(normal_($o['estado'] ?? ''), ['firmada', 'financiacion', 'tramite', 'material'], true)) continue;
    if (normal_($o['estado']) === 'financiacion' && txt_($o['fecha_firma'] ?? '') === '') continue;
    if (txt_($o['fecha_firma'] ?? '') === '' || strcmp(substr(txt_($o['fecha_firma']), 0, 10), $desde) < 0) continue;
    $clave = 'HOJA_PEDIDO_' . txt_($o['id']);
    $antes = json_decode(prop_($clave) ?? '', true) ?: null;
    if ($antes && (empty($antes['faltan']) || !empty($antes['completa']))) continue;
    if (minutosDesde_(txt_($o['modificado'] ?? '') ?: txt_($o['creado'] ?? '')) < 15) continue;
    if (!hojaLleva_($o, 'fv') && !hojaLleva_($o, 'aero')) continue;
    if ($antes) {   // ya salió con huecos: solo se repite cuando no falta nada
      $hayFoto = (bool)array_filter(leer_('ARCHIVOS'), fn($a) => mismo_($a['cliente_id'] ?? '', $o['cliente_id'])
        && (normal_($a['clase'] ?? '') === 'distribucion_placas' || normal_($a['tipo_doc'] ?? '') === 'distribucion_placas'));
      $f = array_merge(hojaLleva_($o, 'fv') ? hojaFaltan_(hojaFilas_($o, 'fv'), 'fv', $hayFoto ? [1] : []) : [], hojaLleva_($o, 'aero') ? hojaFaltan_(hojaFilas_($o, 'aero', buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $o['cliente_id'])) ?: []), 'aero', []) : []);
      if ($f) continue;
    }
    try {
      $r = enviarHojasPedido_($o, (bool)$antes);
      if (isset($r['error']) || isset($r['nada'])) continue;
      setProp_($clave, aJson_(['fecha' => ahora_(), 'faltan' => $r['faltan'], 'completa' => (bool)$antes || !$r['faltan']]));
      $hecho[] = txt_($o['id']);
    } catch (Throwable $e) { error_log('CRM hoja de pedido ' . $o['id'] . ': ' . $e->getMessage()); $hecho[] = $o['id'] . ' ERROR ' . $e->getMessage(); }
  }
  return $hecho;
}
