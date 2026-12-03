<?php

use App\Models\Producto as Product;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str as StrHelper;

/*
 * Asocia las imágenes de storage/app/public/produc_photos con el producto de
 * nombre similar y las reparte entre las columnas de ángulo del modelo:
 *
 *   "... Bailarinas 1.webp" -> foto_frente   (Frontal)
 *   "... Bailarinas 2.webp" -> foto_perfil   (Perfil)
 *   "... Bailarinas 3.webp" -> foto_trasera  (Trasera)
 *   "... Bailarinas 4.webp" -> foto_superior (Superior)
 *
 * POR DEFECTO ESCRIBE EN LA BASE. Para solo ver qué haría, sin tocar nada:
 *
 *   php artisan tinker --execute="putenv('FOTOS_SIMULAR=1'); include 'aatinker/simulaciones/llnarfotos.php';"
 *
 * (El modo queda marcado arriba del resumen, y este script siempre relee la
 * base al final: el número de "verificadas_en_bd" es la prueba de que quedó
 * guardado, no una suposición a partir del dump.)
 *
 * El emparejamiento normaliza los dos lados (sin tildes, sin signos, en
 * minúsculas) y compara por palabras: primero el título exacto y, si no lo hay,
 * el producto que mejor cubra el nombre del archivo. Si dos productos empatan,
 * el grupo queda marcado como ambiguo y no se toca, para no poner la foto
 * equivocada. Nunca pisa una columna que ya tenga foto, así que se puede correr
 * varias veces y solo completa lo que falta.
 */

// ---------------------------------------------------------------------------
// Modo de ejecución. Se acepta por variable de entorno (putenv / $env:) o por
// argumento. Nada de "set VAR=1 &&", que en PowerShell no exporta nada.
// ---------------------------------------------------------------------------
$simular = filter_var(getenv('FOTOS_SIMULAR') ?: '', FILTER_VALIDATE_BOOLEAN)
    || in_array('--simular', $_SERVER['argv'] ?? [], true)
    || in_array('--simular', $GLOBALS['argv'] ?? [], true);

$aplicar = ! $simular;

$dir = storage_path('app/public/produc_photos');

if (! File::isDirectory($dir)) {
    dump("No existe la carpeta {$dir}");

    return;
}

/** Columnas de ángulo, en el orden en que las numera el nombre del archivo. */
$angulos = array_keys(Product::FOTOS);

/* -------------------------------------------------------------------------
 * Normalización y comparación
 * ----------------------------------------------------------------------- */

$normalizar = fn (?string $t) => trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', StrHelper::lower(StrHelper::ascii($t ?? '')))));

// Palabras vacías: no distinguen un producto de otro y sí generan falsos positivos.
$vacias = ['de', 'del', 'la', 'el', 'los', 'las', 'y', 'e', 'en', 'para', 'con', 'por', 'un', 'una', 'al'];

$tokens = function (?string $texto) use ($normalizar, $vacias): array {
    $norm = $normalizar($texto);

    if ($norm === '') {
        return [];
    }

    return array_values(array_filter(
        array_unique(explode(' ', $norm)),
        fn ($p) => mb_strlen($p) > 1 && ! in_array($p, $vacias, true),
    ));
};

/**
 * Parecido 0..1 entre el nombre del archivo y el título del producto.
 * 1.0 = mismos tokens tras normalizar. 0 = no comparten ninguna palabra.
 */
$puntuar = function (array $claveTokens, string $claveNorm, ?string $titulo) use ($normalizar, $tokens): float {
    $norm = $normalizar($titulo);

    if ($norm === '' || $claveNorm === '' || ! $claveTokens) {
        return 0.0;
    }

    if ($norm === $claveNorm) {
        return 1.0;
    }

    $delTitulo = $tokens($titulo);

    if (! $delTitulo) {
        return 0.0;
    }

    $comunes = count(array_intersect($claveTokens, $delTitulo));

    if ($comunes === 0) {
        return 0.0;
    }

    // Lo que importa es que el nombre del archivo quede cubierto por el título;
    // que el título tenga palabras extra (colección, categoría) pesa menos.
    $cubreArchivo = $comunes / count($claveTokens);
    $cubreTitulo = $comunes / count($delTitulo);

    $score = 0.65 * $cubreArchivo + 0.35 * $cubreTitulo;

    // Los archivos suelen nacer del título del producto y agregarle el ángulo al
    // final, así que compartir el comienzo es buena señal. El bono se escala con
    // la cobertura: una sola palabra en común con un título largo no basta.
    if (str_starts_with($norm, $claveNorm) || str_starts_with($claveNorm, $norm)) {
        $score = min(0.99, $score + 0.10 * $cubreTitulo);
    }

    return $score;
};

/** "Colibrí Esmeralda – ... Bailarinas 2.webp" -> ["... Bailarinas", 2] */
$partirNombre = function (string $nombre): array {
    if (preg_match('/^(.*)\s+(\d+)$/u', $nombre, $m) && trim($m[1]) !== '') {
        return [trim($m[1]), (int) $m[2]];
    }

    return [trim($nombre), 1];
};

/* -------------------------------------------------------------------------
 * Inventario de archivos, agrupados por nombre de producto
 * ----------------------------------------------------------------------- */

$res = [
    'asignadas' => [],
    'ya_tenia_foto' => [],
    'sin_producto' => [],
    'ambiguo' => [],
    'conflicto' => [],
    'angulo_fuera_de_rango' => [],
    'error_al_guardar' => [],
];

$grupos = [];

foreach (File::files($dir) as $archivo) {
    if (! in_array(StrHelper::lower($archivo->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
        continue;
    }

    [$base, $numero] = $partirNombre(pathinfo($archivo->getFilename(), PATHINFO_FILENAME));
    $clave = $normalizar($base);

    if ($clave === '') {
        continue;
    }

    if (isset($grupos[$clave]['archivos'][$numero])) {
        // Dos archivos con el mismo número (una .jpg y una .png): no se elige
        // uno al azar, se reporta para revisarlo a mano.
        $res['conflicto'][] = $base . ': ' . $grupos[$clave]['archivos'][$numero] . ' / ' . $archivo->getFilename();

        continue;
    }

    $grupos[$clave]['base'] = $base;
    $grupos[$clave]['archivos'][$numero] = $archivo->getFilename();
}

// Productos que pueden recibir fotos: todos los que tienen título.
$productos = Product::query()
    ->whereNotNull('Titulo_Shopify')
    ->get(['id', 'Codigo_interno', 'Titulo_Shopify', 'foto_frente', 'foto_perfil', 'foto_trasera', 'foto_superior']);

// Foto del estado de partida, para poder comparar contra el final.
$columnasFoto = array_keys(Product::FOTOS);

$conFoto = fn ($p) => collect($columnasFoto)
    ->contains(fn ($columna) => trim((string) ($p->{$columna} ?? '')) !== '');

$antes = [
    'productos_con_alguna_foto' => $productos->filter($conFoto)->count(),
    'productos_sin_ninguna_foto' => $productos->reject($conFoto)->count(),
];

/* -------------------------------------------------------------------------
 * Emparejamiento y asignación
 * ----------------------------------------------------------------------- */

// Parecido mínimo para aceptar una coincidencia que no es exacta, y ventaja
// mínima sobre el segundo producto para que la elección no sea una adivinanza.
$umbral = 0.75;
$margen = 0.10;

/** Ids que se van a escribir, para releerlos desde la base al final. */
$tocados = [];

ksort($grupos);

foreach ($grupos as $clave => $grupo) {
    $claveTokens = $tokens($grupo['base']);

    $candidatos = [];

    foreach ($productos as $producto) {
        $score = $puntuar($claveTokens, $clave, $producto->Titulo_Shopify);

        if ($score > 0) {
            $candidatos[] = ['producto' => $producto, 'score' => $score];
        }
    }

    if (! $candidatos) {
        $res['sin_producto'][] = $grupo['base'];

        continue;
    }

    usort($candidatos, fn ($a, $b) => $b['score'] <=> $a['score']);

    $mejor = $candidatos[0];
    $segundo = $candidatos[1] ?? null;
    $esExacto = $mejor['score'] === 1.0;

    if (! $esExacto && $mejor['score'] < $umbral) {
        $res['sin_producto'][] = $grupo['base'] . ' (el más parecido: '
            . $mejor['producto']->Titulo_Shopify . ' = ' . round($mejor['score'], 2) . ')';

        continue;
    }

    if (! $esExacto && $segundo && $segundo['score'] >= $umbral
        && ($mejor['score'] - $segundo['score']) < $margen) {
        $res['ambiguo'][] = $grupo['base'] . ' -> '
            . $mejor['producto']->Titulo_Shopify . ' (' . round($mejor['score'], 2) . ') / '
            . $segundo['producto']->Titulo_Shopify . ' (' . round($segundo['score'], 2) . ')';

        continue;
    }

    $producto = $mejor['producto'];
    $cambios = [];

    ksort($grupo['archivos']);

    foreach ($grupo['archivos'] as $numero => $archivo) {
        $columna = $angulos[$numero - 1] ?? null;

        if ($columna === null) {
            $res['angulo_fuera_de_rango'][] = $archivo . ' (' . ($producto->Codigo_interno ?: $producto->id) . ')';

            continue;
        }

        if (trim((string) $producto->{$columna}) !== '') {
            $res['ya_tenia_foto'][] = ($producto->Codigo_interno ?: $producto->id) . ' ' . $columna . ' -> ' . $archivo;

            continue;
        }

        // La columna guarda SOLO el nombre del archivo: el accesor del modelo
        // arma la ruta /storage/produc_photos/<archivo>.
        $producto->{$columna} = $archivo;
        $cambios[] = $columna;
        $res['asignadas'][] = ($producto->Codigo_interno ?: $producto->id) . ' [' . $columna . '] <- ' . $archivo;
    }

    if ($cambios) {
        if ($aplicar) {
            // save() respeta la conexión y dispara el evento del modelo, que
            // corta el listado en caché. Si algo falla, se reporta: un guardado
            // que revienta no puede quedar disfrazado de éxito.
            try {
                $producto->save();
            } catch (\Throwable $e) {
                $res['error_al_guardar'][] = ($producto->Codigo_interno ?: $producto->id)
                    . ': ' . $e->getMessage();

                continue;
            }
        }

        $tocados[$producto->id] = true;
    }
}

/* -------------------------------------------------------------------------
 * Verificación: se relee la base, sin confiar en lo que quedó en memoria
 * ----------------------------------------------------------------------- */

$verificacion = [
    'productos_tocados' => count($tocados),
    'verificadas_en_bd' => 0,
    'columnas_guardadas' => 0,
    'discrepancias' => [],
];

$despues = $antes;

if ($aplicar && $tocados) {
    // El listado del Index se sirve desde caché por versión. El listener del
    // modelo ya la corta, pero aquí se corta otra vez de forma explícita para
    // que la vista no pueda mostrar filas viejas aunque el evento no llegue.
    app(\App\Services\ProductoIndexCacheService::class)->invalidar();

    $enBd = Product::query()
        ->whereIn('id', array_keys($tocados))
        ->get(['id', 'Codigo_interno', 'foto_frente', 'foto_perfil', 'foto_trasera', 'foto_superior']);

    foreach ($enBd as $producto) {
        $llenas = collect($columnasFoto)
            ->filter(fn ($columna) => trim((string) $producto->{$columna}) !== '')
            ->count();

        $verificacion['columnas_guardadas'] += $llenas;

        if ($llenas > 0) {
            $verificacion['verificadas_en_bd']++;
        } else {
            $verificacion['discrepancias'][] = ($producto->Codigo_interno ?: $producto->id)
                . ': se asignó pero la base sigue vacía';
        }
    }

    // Conteo global releído de la base, no de la colección en memoria.
    $todos = Product::query()
        ->whereNotNull('Titulo_Shopify')
        ->get(['id', 'foto_frente', 'foto_perfil', 'foto_trasera', 'foto_superior']);

    $despues = [
        'productos_con_alguna_foto' => $todos->filter($conFoto)->count(),
        'productos_sin_ninguna_foto' => $todos->reject($conFoto)->count(),
    ];
}

// Muestra puntual para comparar contra lo que ve la vista.
$muestra = Product::query()
    ->whereIn('Codigo_interno', ['PT-001'])
    ->get(['id', 'Codigo_interno', 'foto_frente', 'foto_perfil', 'foto_trasera', 'foto_superior'])
    ->map(fn ($p) => [
        'codigo' => $p->Codigo_interno,
        'foto_frente' => $p->foto_frente,
        'foto_perfil' => $p->foto_perfil,
        'foto_trasera' => $p->foto_trasera,
        'foto_superior' => $p->foto_superior,
    ])
    ->all();

/* -------------------------------------------------------------------------
 * Resumen
 * ----------------------------------------------------------------------- */

foreach (['asignadas', 'ya_tenia_foto', 'sin_producto', 'ambiguo', 'conflicto', 'angulo_fuera_de_rango', 'error_al_guardar'] as $lista) {
    sort($res[$lista]);
}

dump([
    'modo' => $aplicar ? 'APLICADO' : 'SIMULACIÓN (no se escribió nada)',
    'carpeta' => $dir,
    'grupos' => count($grupos),
    'productos_candidatos' => $productos->count(),
    'asignadas' => count($res['asignadas']),
    'ya_tenia_foto' => count($res['ya_tenia_foto']),
    'sin_producto' => count($res['sin_producto']),
    'ambiguo' => count($res['ambiguo']),
    'conflicto' => count($res['conflicto']),
    'angulo_fuera_de_rango' => count($res['angulo_fuera_de_rango']),
    'error_al_guardar' => count($res['error_al_guardar']),
    'antes' => $antes,
    'despues' => $despues,
    'verificacion' => $verificacion,
    'muestra_PT-001' => $muestra,
]);

dump($res);
/*
pa tinker aatinker\simulaciones\llnarfotos.php
pa tinker aatinker\procesoo.php
pa tinker aatinker\simulaciones\llnarfotos.php && pa tinker aatinker\procesoo.php

*/