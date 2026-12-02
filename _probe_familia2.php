<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Material;
use App\Models\MaterialPrice;

echo 'filas material_prices: ' . MaterialPrice::count()
    . ' | materiales con precios: ' . MaterialPrice::distinct()->count('material_id') . PHP_EOL;

$porFamilia = [];
foreach (Material::query()->get(['id', 'codigo_material', 'generico']) as $m) {
    $familia = Material::familiaDeCodigo($m->codigo_material);
    if ($familia !== null) {
        $porFamilia[$familia][] = $m;
    }
}

$ultima = MaterialPrice::query()
    ->orderByDesc('fecha')->orderByDesc('id')
    ->get(['material_id', 'precio', 'fecha'])
    ->unique('material_id')
    ->keyBy('material_id');

$conPrecio = 0;
$huerfanosDePrecio = 0;
$filasQueFaltan = 0;
$ejemplos = [];

foreach ($porFamilia as $familia => $miembros) {
    if (count($miembros) < 2) {
        continue;
    }
    $con = [];
    foreach ($miembros as $m) {
        if (isset($ultima[$m->id])) {
            $con[$m->id] = $ultima[$m->id];
        }
    }
    if ($con === []) {
        continue;
    }
    $conPrecio++;
    $mejor = reset($con);
    foreach ($miembros as $m) {
        if (!isset($con[$m->id]) || round((float) $con[$m->id]->precio, 2) !== round((float) $mejor->precio, 2)) {
            $filasQueFaltan++;
            if (count($ejemplos) < 8) {
                $ejemplos[] = $m->codigo_material . ' <- ' . $mejor->precio . ' del ' . $mejor->fecha
                    . ' (hoy: ' . (isset($con[$m->id]) ? $con[$m->id]->precio : 'sin precio') . ')';
            }
        }
    }
}

echo "familias con al menos un miembro con precio: $conPrecio | miembros a alinear: $filasQueFaltan" . PHP_EOL;
foreach ($ejemplos as $e) {
    echo '  ' . $e . PHP_EOL;
}
