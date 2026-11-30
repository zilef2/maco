<?php 

use App\Models\Producto as Product;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;

$aplicar = false;

$dir = storage_path('app/public/produc_photos');

$normalizar = fn (?string $t) => trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($t ?? '')))));

$fotos = collect(File::files($dir))
    ->filter(fn ($f) => in_array(Str::lower($f->getExtension()), ['jpg', 'jpeg', 'png', 'webp']))
    ->filter(fn ($f) => preg_match('/\s1$/', pathinfo($f->getFilename(), PATHINFO_FILENAME)))
    ->mapWithKeys(fn ($f) => [
        $normalizar(preg_replace('/\s*\d+$/', '', pathinfo($f->getFilename(), PATHINFO_FILENAME))) => $f->getFilename(),
    ]);

$productos = Product::whereNotNull('Titulo_Shopify')->get()
    ->keyBy(fn ($p) => $normalizar($p->Titulo_Shopify));

$res = ['ok' => [], 'sin_producto' => [], 'ambiguo' => [], 'ya_tenia_foto' => []];

foreach ($fotos as $clave => $archivo) {
    $coinc = $productos->has($clave)
        ? collect([$productos[$clave]])
        : $productos->filter(fn ($p, $k) => str_starts_with($k, $clave));

    if ($coinc->isEmpty()) { $res['sin_producto'][] = $archivo; continue; }
    if ($coinc->count() > 1) { $res['ambiguo'][] = $archivo; continue; }

    $producto = $coinc->first();

    if (! empty($producto->foto_frente)) { $res['ya_tenia_foto'][] = $producto->Titulo_Shopify; continue; }

    $res['ok'][] = $producto->Titulo_Shopify . ' <- ' . $archivo;

    if ($aplicar) {
        $producto->foto_frente = 'produc_photos/' . $archivo;
        $producto->save();
    }
}

dump($res);