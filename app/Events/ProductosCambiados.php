<?php

namespace App\Events;

/**
 * Aviso de que algo del listado de Productos cambió.
 *
 * Lo dispara el propio modelo (creado, actualizado, eliminado) y las rutas que
 * escriben solo en los pivotes (tallas, procesos, ficha), que no tocan la fila
 * del producto y por eso no sueltan el evento de Eloquent. El evento no hace
 * nada por sí solo: lo escucha ReconstruirListadoProductos, que invalida el
 * listado y programa la recarga en la cola.
 */
class ProductosCambiados
{
    public function __construct(
        public string $origen = 'producto',
        public ?int $productoId = null,
    ) {
    }
}
