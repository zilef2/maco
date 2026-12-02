<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Material;
use App\Models\MaterialPrice;
use Illuminate\Support\Facades\DB;

echo (new MaterialPrice)->getTable() . PHP_EOL;

$total = Material::count();
$malFormados = Material::query()->pluck('codigo_material')
    ->filter(fn ($c) => Material::normalizarCodigo($c) !== trim((string) $c))->count();
echo "materiales: $total | codigo distinto a su forma canonica: $malFormados" . PHP_EOL;

$bases = Material::query()->where('generico', true)->pluck('codigo_material')->all();
echo 'bases marcadas: ' . count($bases) . PHP_EOL;

// Familias (prefijo) con base arriba y mas de un miembro
$porFamilia = [];
foreach (Material::query()->get(['id', 'codigo_material', 'generico']) as $m) {
    $familia = Material::familiaDeCodigo($m->codigo_material);
    if ($familia === null) {
        continue;
    }
    $porFamilia[$familia][] = $m;
}
$sinPadre = array_filter($porFamilia, fn ($miembros) => count($miembros) > 1);
echo 'familias con >1 material: ' . count($sinPadre) . PHP_EOL;

// cuantas de esas familias tienen la base marcada como generica
$conBase = 0;
$distintos = 0;
$hermanosSinPrecio = 0;
foreach ($sinPadre as $familia => $miembros) {
    $tieneBase = Material::query()->where('generico', true)->where('codigo_material', $familia)->exists();
    if (!$tieneBase) {
        continue;
    }
    $conBase++;
    $precios = [];
    foreach ($miembros as $m) {
        $ultimo = MaterialPrice::query()->where('material_id', $m->id)
            ->orderByDesc('fecha')->orderByDesc('id')->first();
        $precios[$m->id] = $ultimo ? round((float) $ultimo->precio, 2) : null;
    }
    $unicos = array_unique(array_values($precios));
    if (count($unicos) > 1) {
        $distintos++;
    }
    if (in_array(null, $precios, true)) {
        $hermanosSinPrecio++;
    }
}
echo "familias con base y >1 miembro: $conBase | con ultimos precios distintos: $distintos | con hermanos sin precio: $hermanosSinPrecio" . PHP_EOL;

// ejemplo concreto
$ejemplo = DB::table('materials')->where('codigo_material', 'like', 'SUE-CAJ-015%')->orderBy('codigo_material')->get(['id', 'codigo_material', 'generico']);
foreach ($ejemplo as $e) {
    $ultimo = MaterialPrice::query()->where('material_id', $e->id)->orderByDesc('fecha')->orderByDesc('id')->first();
    echo '  ' . $e->codigo_material . ' generico=' . var_export((bool) $e->generico, true)
        . ' precios=' . MaterialPrice::where('material_id', $e->id)->count()
        . ' ultimo=' . ($ultimo ? $ultimo->precio . ' el ' . $ultimo->fecha : 'NINGUNO') . PHP_EOL;
}
