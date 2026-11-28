<?php

namespace App\Jobs;

use App\Services\ProductoIndexCacheService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Recalienta la caché del listado de Productos.
 *
 * Corre por dos caminos:
 *  - Programado cada hora, para que la caché vuelva a leer la base aunque
 *    nadie haya escrito (precios de materiales, ventas, recepciones).
 *  - Encolado desde ReconstruirListadoProductos tras una escritura, con un
 *    retraso y solo uno por tanda.
 *
 * Antes de recalentar vuelve a subir la versión. Si la escritura que lo
 * disparó estaba metida en una transacción larga, algún request pudo armar y
 * cachear un listado que no la veía; el segundo corte deja afuera esa ventana.
 */
class ReconstruirCacheProductosJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Llave que dice que ya hay una recarga programada para la tanda actual. */
    public const CLAVE_PENDIENTE = 'producto_reconstruccion_pendiente';

    /** Sin reintentos: recalentar es idempotente y la caché se reconstruye sola. */
    public int $tries = 1;

    public int $timeout = 120;

    public function handle(ProductoIndexCacheService $cache): void
    {
        // Libre desde aquí: lo que se escriba mientras dura esta recarga
        // programa su propia ronda, en vez de perderse detrás de una marca
        // vieja.
        Cache::forget(self::CLAVE_PENDIENTE);

        $cache->invalidar();

        Log::info('Caché del listado de Productos recalentada', $cache->recalentar());
    }
}
