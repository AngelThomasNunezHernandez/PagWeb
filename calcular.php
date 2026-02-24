<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode(['status' => 'ok', 'service' => 'fiscal-backend']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

$montoRaw = $_POST['montoBruto'] ?? '';
$regimenRaw = $_POST['regimen'] ?? '';

$montoSanitized = filter_var((string)$montoRaw, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
$regimen = htmlspecialchars(trim((string)$regimenRaw), ENT_QUOTES, 'UTF-8');

if ($montoSanitized === '' || !is_numeric($montoSanitized)) {
    http_response_code(422);
    echo json_encode(['error' => 'Monto inválido']);
    exit;
}

if (!preg_match('/^\d+(\.\d{1,6})?$/', $montoSanitized)) {
    http_response_code(422);
    echo json_encode(['error' => 'Solo se permiten hasta 6 decimales en el monto']);
    exit;
}

$montoBruto = (float)$montoSanitized;
if ($montoBruto < 0) {
    http_response_code(422);
    echo json_encode(['error' => 'El monto no puede ser negativo']);
    exit;
}

if (!in_array($regimen, ['sueldos', 'honorarios'], true)) {
    http_response_code(422);
    echo json_encode(['error' => 'Régimen inválido']);
    exit;
}

$isrTable = [
    ['limiteInferior' => 0.01, 'limiteSuperior' => 746.04, 'cuotaFija' => 0.00, 'porcentaje' => 0.0192],
    ['limiteInferior' => 746.05, 'limiteSuperior' => 6332.05, 'cuotaFija' => 14.32, 'porcentaje' => 0.0640],
    ['limiteInferior' => 6332.06, 'limiteSuperior' => 11128.01, 'cuotaFija' => 371.83, 'porcentaje' => 0.1088],
    ['limiteInferior' => 11128.02, 'limiteSuperior' => 12935.82, 'cuotaFija' => 893.63, 'porcentaje' => 0.16],
    ['limiteInferior' => 12935.83, 'limiteSuperior' => 15487.71, 'cuotaFija' => 1182.88, 'porcentaje' => 0.1792],
    ['limiteInferior' => 15487.72, 'limiteSuperior' => 31236.49, 'cuotaFija' => 1640.18, 'porcentaje' => 0.2136],
    ['limiteInferior' => 31236.50, 'limiteSuperior' => 49233.00, 'cuotaFija' => 5004.12, 'porcentaje' => 0.2352],
    ['limiteInferior' => 49233.01, 'limiteSuperior' => 93993.90, 'cuotaFija' => 9236.89, 'porcentaje' => 0.30],
    ['limiteInferior' => 93993.91, 'limiteSuperior' => 125325.20, 'cuotaFija' => 22665.17, 'porcentaje' => 0.32],
    ['limiteInferior' => 125325.21, 'limiteSuperior' => 375975.61, 'cuotaFija' => 32691.18, 'porcentaje' => 0.34],
    ['limiteInferior' => 375975.62, 'limiteSuperior' => INF, 'cuotaFija' => 117912.32, 'porcentaje' => 0.35],
];

function calculateIsr(float $monto, array $table): float
{
    foreach ($table as $row) {
        if ($monto >= $row['limiteInferior'] && $monto <= $row['limiteSuperior']) {
            $base = $monto - $row['limiteInferior'];
            return $row['cuotaFija'] + ($base * $row['porcentaje']);
        }
    }

    return 0.0;
}

$ivaTrasladado = $regimen === 'honorarios' ? $montoBruto * 0.16 : 0.0;
$isrCargo = calculateIsr($montoBruto, $isrTable);
$retencionIsr = $regimen === 'honorarios' ? $montoBruto * 0.10 : 0.0;
$retencionIva = $regimen === 'honorarios' ? $montoBruto * 0.106667 : 0.0;
$ingresoNeto = $montoBruto + $ivaTrasladado - $retencionIsr - $retencionIva - $isrCargo;

$resultado = [
    'monto_bruto' => round($montoBruto, 2),
    'regimen' => $regimen,
    'iva_trasladado' => round($ivaTrasladado, 2),
    'isr_cargo' => round($isrCargo, 2),
    'retencion_isr' => round($retencionIsr, 2),
    'retencion_iva' => round($retencionIva, 2),
    'ingreso_neto' => round($ingresoNeto, 2),
];

echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
