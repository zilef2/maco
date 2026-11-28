<?php

namespace App\Listeners;

use App\Events\ProductosCambiados;
use App\Jobs\ReconstruirCacheProductosJob;
use App\Services\ProductoIndexCacheService;
use Illuminate\Support\Facades\Cache;

/**
 * Escucha los cambios de productos: corta el listado en caché al instante y
 * deja una sola recarga programada para el bloque de escrituras.
 *
 * No hay que registrarlo en ningún provider: Laravel descubre los listeners de
 * app/Listeners por el type-hint de handle().
 *
 * La consistencia no depende del job. Subir la versión antes de cualquier otra
 * cosa hace que todas las ventanas cacheadas del listado queden huérfanas, así
 * que ni la petición que sigue al guardado puede leer filas viejas. El job solo
 * evita que esa reconstrucción la pague el primer usuario que abra la vista.
 *
 * La marca de pendiente se pone con Cache::add, que devuelve false si ya
 * estaba, así que diez guardados seguidos (un Excel, una edición masiva)
 * encolan un solo job.
 */
class ReconstruirListadoProductos
{
    /** Segundos que se dejan acumular las escrituras antes de recalentar. */
    private const ESPERA_POR_DEFECTO = 10;

    public function __construct(private ProductoIndexCacheService $cache)
    {
    }

    public function handle(ProductosCambiados $evento): void
    {
        $espera = max(1, (int) config('productos.reconstruccion_espera', self::ESPERA_POR_DEFECTO));

        // Primero el corte: a partir de aquí ningún request sirve el listado
        // tal como estaba, pase lo que pase con la recarga.
        $this->cache->invalidar();

        // La marca vive lo mismo que el retraso del job: cuando el job corre,
        // la marca ya venció y la siguiente escritura vuelve a programar uno.
        if (!Cache::add(
            ReconstruirCacheProductosJob::CLAVE_PENDIENTE,
            $evento->origen,
            now()->addSeconds($espera)
        )) {
            return;
        }

        ReconstruirCacheProductosJob::dispatch()->afterCommit()->delay(now()->addSeconds($espera));
    }
}
