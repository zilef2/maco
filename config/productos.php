<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Listado de Productos
|--------------------------------------------------------------------------
|
| El Index de Productos ya no hidrata la tabla completa: sirve la vista al
| instante y baja el listado en bloques pequeños. Los tamaños viven aquí y se
| mueven por .env, igual que en Materiales, para que crecer el catálogo no
| obligue a tocar código.
|
*/

return [

    /*
    | De cuántos en cuántos se baja el listado en segundo plano. Es el tamaño
    | que la vista usa para pedir el siguiente bloque.
    */
    'batch_size' => max(1, (int) env('PRODUCTOS_BATCH_SIZE', 10)),

    /*
    | Productos que llegan en la primera respuesta. Por defecto es el mismo
    | tamaño del bloque: la vista pinta su esqueleto al instante y el primer
    | lote llega enseguida.
    */
    'primera_carga' => max(
        max(1, (int) env('PRODUCTOS_BATCH_SIZE', 10)),
        max(1, (int) env('PRODUCTOS_PRIMERA_CARGA', 10)),
    ),

    /*
    | Segundos que se dejan acumular las escrituras antes de recalentar la
    | caché: una importación de Excel o una edición masiva cuestan una sola
    | reconstrucción, no una por fila.
    */
    'reconstruccion_espera' => max(1, (int) env('PRODUCTOS_RECONSTRUCCION_ESPERA', 10)),

    /*
    | Cuánto vive cada trozo del listado en caché. La versión del listado ya lo
    | invalida al escribir, así que esto solo limita cuánto envejece un listado
    | que nadie tocó. Se deja por encima de la hora del job programado para que
    | el recalentamiento horario siempre encuentre la caché viva.
    */
    'cache_minutos' => max(1, (int) env('PRODUCTOS_CACHE_MINUTOS', 65)),

];
