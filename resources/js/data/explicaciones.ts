/**
 * Explicaciones del sistema (contenido de la pantalla /Explicaciones).
 *
 * El contenido vive aquí, separado de la vista, para que sea legible tanto por
 * personas como por una IA: cada explicación es un objeto plano, con tipos
 * cerrados y sin HTML, que se puede serializar, buscar y copiar.
 *
 * PARA AGREGAR UNA EXPLICACIÓN NUEVA
 * 1. Elija `categoria` (p. ej. 'OP', 'Material', 'Producto') y `subcategoria`
 *    (p. ej. 'Estado de la OP'). Si la categoría ya existe, reutilice el nombre
 *    exacto: la pantalla agrupa por categoría y subcategoría.
 * 2. Cree un objeto `Explicacion` con `id` en kebab-case y único (es el ancla
 *    `#id` que se enlaza desde otras pantallas).
 * 3. Escriba `resumen` en una frase y luego los `bloques` en el orden de lectura.
 * 4. `etiquetas` es para la búsqueda: incluya sinónimos y términos que usaría
 *    alguien (o un modelo) al buscar el tema.
 * 5. `fuentes` apunta los archivos/SQL donde está implementada la regla: así la
 *    explicación se puede verificar contra el código.
 */

export type BloqueExplicacion =
    | { tipo: 'texto'; texto: string }
    | { tipo: 'subtitulo'; texto: string }
    | { tipo: 'lista'; items: string[] }
    | { tipo: 'pasos'; items: string[] }
    | { tipo: 'tabla'; columnas: string[]; filas: string[][] }
    | { tipo: 'preguntas'; pares: { pregunta: string; respuesta: string }[] }
    | { tipo: 'nota'; tono: 'info' | 'alerta' | 'ok'; texto: string };

export type Explicacion = {
    /** Slug estable y único; sirve de ancla y de identificador para una IA. */
    id: string;
    /** Agrupación de primer nivel, tal como se ve en la pantalla. */
    categoria: string;
    /** Nombre largo de la categoría, para títulos y para buscar. */
    categoriaLabel: string;
    /** Agrupación de segundo nivel dentro de la categoría. */
    subcategoria: string;
    titulo: string;
    /** Una frase: qué resuelve esta explicación. */
    resumen: string;
    /** Términos de búsqueda, incluidos sinónimos y formas coloquiales. */
    etiquetas: string[];
    /** Fecha del último cambio relevante, en YYYY-MM-DD. */
    actualizada: string;
    bloques: BloqueExplicacion[];
    /** Archivos, controladores o tablas donde la regla está implementada. */
    fuentes?: string[];
};

export const explicaciones: Explicacion[] = [
    {
        id: 'op-estado-de-la-op',
        categoria: 'OP',
        categoriaLabel: 'Órdenes de producción',
        subcategoria: 'Estado de la OP',
        titulo: 'Flujo de estados y edición de una OP',
        resumen:
            'Una OP recorre 7 estados; el número, tipo y responsable nunca cambian, y el plan (productos, tallas) se congela al entrar a «En taller» porque el kit ya descontó inventario.',
        etiquetas: [
            'estado op',
            'flujo de producción',
            'editar orden de producción',
            'campos bloqueados',
            'en taller',
            'cerrada',
            'máquina de estados',
        ],
        actualizada: '2026-11-17',
        bloques: [
            {
                tipo: 'pasos',
                items: [
                    'Borrador → Preparación → Esperando materiales → Lista para taller → En taller → Recibiendo → Cerrada.',
                    'Al registrar la OP con «Guardar» no pasa por Preparación: entra directo a la cola de «Esperando materiales» con su turno. Con el material completo existe el atajo «Lista para taller».',
                    'Antes de «En taller» el plan está abierto (productos, tallas, taller, fecha de envío). Después se congela.',
                    'Cada OP tiene un solo estado: ya no hay estados simultáneos ni estado de «Procesos externos».',
                    'La OP se cierra sola cuando la recepción queda completa y no hay pares en reparación.',
                ],
            },
            {
                tipo: 'nota',
                tono: 'alerta',
                texto:
                    'Al pasar a «En taller» el kit descuenta inventario. Si necesita corregir algo, retroceda la OP a un estado anterior, edite y vuelva a avanzar.',
            },
            {
                tipo: 'lista',
                items: [
                    'Campos fijos siempre: número OP, tipo (taller/externa), responsable.',
                    'Campos editables hasta «En taller»: productos, tallas, taller, fecha de envío.',
                    'Campos editables siempre: ID Shopify, observaciones.',
                    'Las transiciones permitidas salen de la columna puede_pasar_a en estado_operacions.',
                ],
            },
        ],
        fuentes: [
            'resources/js/composables/flujoEstadosOp.ts',
            'resources/js/pages/OrdenProduccion/Edit.vue',
            'resources/js/pages/OrdenProduccion/CambiarEstadoModal.vue',
            'app/Http/Controllers/OrdenProduccionController.php (update, cambiarEstado)',
        ],
    },
    {
        id: 'op-cola-esperando-materiales',
        categoria: 'OP',
        categoriaLabel: 'Órdenes de producción',
        subcategoria: 'Estado de la OP',
        titulo: 'Cola de «Esperando materiales» y salto a «Lista para taller»',
        resumen:
            'Las OP con faltantes esperan en una cola por orden de llegada y pasan solas a «Lista para taller» cuando una compra completa su kit; nadie puede saltar a ese estado con materiales incompletos.',
        etiquetas: [
            'esperando materiales',
            'lista para taller',
            'cola',
            'fifo',
            'turno',
            'faltan materiales',
            'kit completo',
            'registrar compra',
            'promoción automática',
            'guardar op',
            'turno de la cola',
        ],
        actualizada: '2026-11-17',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    '«Esperando materiales» es una lista de espera: la primera OP que entró es la primera que sale. El turno se ordena por la fecha y hora en que la OP entró al estado (esperando_materiales_desde) y, si dos coinciden, por el id. Al salir del estado esa fecha se borra; si la OP vuelve a entrar, empieza un turno nuevo.',
            },
            {
                tipo: 'subtitulo',
                texto: 'Cómo entra una OP a la cola',
            },
            {
                tipo: 'lista',
                items: [
                    'Al registrar la OP con «Guardar» (y al continuar un borrador con «Guardar»): la orden queda en «Esperando materiales» y recibe su turno en ese instante.',
                    'Manualmente, eligiendo «Esperando materiales» en el modal de estado: si el kit ya está completo, el mismo modal ofrece saltar a «Lista para taller».',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'Cómo se llega a «Lista para taller»',
            },
            {
                tipo: 'lista',
                items: [
                    'Botón «Lista para taller» al crear la OP: registra la orden y la deja directamente en ese estado, sin hacer turno en la cola. Solo se habilita cuando la existencia actual de cada material del kit alcanza para la cantidad producida; con faltantes el botón queda deshabilitado y el aviso de abajo dice cuánto falta de cada uno.',
                    'Si la orden ya está en la cola: «Lista para taller» se puede pedir desde el modal de estado, con la misma comprobación. Si falta algún material el cambio se rechaza y el detalle dice cuánto falta de cada uno.',
                    'Promoción automática al registrar una compra en Materiales: se recorre la cola de la más antigua a la más nueva y cada OP cuyo kit quede completo pasa sola a «Lista para taller».',
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'Si la compra no alcanza para todas las OP en cola, el stock se reserva en orden: se descuenta mentalmente lo que consume la OP promovida antes de evaluar la siguiente. Así dos OP nunca quedan «listas» peleando por el mismo material.',
            },
            {
                tipo: 'subtitulo',
                texto: 'Cuándo se descuenta el inventario',
            },
            {
                tipo: 'texto',
                texto:
                    'Estar en «Lista para taller» no descuenta nada: el material sigue en bodega. El único descuento ocurre al entrar a «En taller», y aplica a todas las OP, incluidas las externas. En ese momento se resta la cantidad requerida de cada material del kit y queda un movimiento de salida en el histórico.',
            },
            {
                tipo: 'nota',
                tono: 'alerta',
                texto:
                    'Antes existía la acción «Sacar materiales al taller», que descontaba el kit y luego «En taller» lo volvía a descontar. Esa acción se retiró: el descuento es uno solo.',
            },
        ],
        fuentes: [
            'app/Services/ColaMaterialesOpService.php',
            'app/Http/Controllers/MaterialController.php (registrarCompra)',
            'app/Http/Controllers/OrdenProduccionController.php (cambiarEstado, descontarMaterialesTaller)',
            'app/Http/Controllers/OrdenProduccionController.php (store y update: registran la OP en la cola con esperando_materiales_desde)',
            'app/Http/Controllers/OrdenProduccionController.php (saltarALista, llamada desde store y update con pasar_a_lista)',
            'resources/js/pages/OrdenProduccion/Create.vue (botones «Guardar» y «Lista para taller»)',
            'resources/js/pages/OrdenProduccion/CambiarEstadoModal.vue',
            'database/migrations/2026_11_06_000000_reestructura_estados_op.php',
        ],
    },
    {
        id: 'op-recepcion-y-cierre-automatico',
        categoria: 'OP',
        categoriaLabel: 'Órdenes de producción',
        subcategoria: 'Estado de la OP',
        titulo: 'Recepción de calidad y cierre automático',
        resumen:
            'En «Recibiendo» se registra por talla: aprobada (entra a inventario), en reparación (compromiso con avisos) y no recuperable (merma). La OP se cierra sola cuando todo cuadra.',
        etiquetas: [
            'recepción de calidad',
            'recibiendo',
            'cierre automático',
            'compromiso de reparación',
            'no recuperable',
            'merma',
            'boton ok',
            'ok a todas',
        ],
        actualizada: '2026-11-17',
        bloques: [
            {
                tipo: 'lista',
                items: [
                    'Aprobada: entra al inventario disponible.',
                    'En reparación: vuelve al taller; se registra una fecha de compromiso pendiente con avisos (2 días antes y el mismo día).',
                    'No recuperable: sale de la cuenta y genera un registro de merma.',
                    'La suma de las tres debe igualar la cantidad esperada de la talla.',
                    'El botón «OK» de una talla —y «OK a todas»— aprueba solo las unidades que aún no tienen asignación: 10 aprobadas + 10 no recuperables + 5 sin clasificar pasan a 15 aprobadas y 10 no recuperables. Lo ya digitado en «En reparación» o «No recuperable» se mueve únicamente con sus botones.',
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'La OP se cierra automáticamente al guardar cuando todas las tallas cuadran y no hay pares en reparación. «Guardar avance» permite registrar parcialmente sin exigir el cuadre.',
            },
        ],
        fuentes: [
            'app/Http/Controllers/OrdenProduccionController.php (cambiarEstado)',
            'app/Models/CompromisoReparacion.php',
            'resources/js/pages/OrdenProduccion/CambiarEstadoModal.vue',
        ],
    },
    {
        id: 'op-merma-desde-no-recuperable',
        categoria: 'OP',
        categoriaLabel: 'Órdenes de producción',
        subcategoria: 'Merma',
        titulo: 'La merma nace del «No recuperable»',
        resumen:
            'Cada talla con pares «No recuperable» en la recepción deja un registro de merma automático. La pantalla /Merma es de solo lectura.',
        etiquetas: ['merma', 'no recuperable', 'pares perdidos', 'valor perdido'],
        actualizada: '2026-11-03',
        bloques: [
            {
                tipo: 'lista',
                items: [
                    'Al guardar la recepción, cada talla con «No recuperable» deja un registro de merma (llave única por recepción, no duplica).',
                    'Re-guardar ajusta el registro; si queda en cero, se borra.',
                    'El valor perdido = piezas × costo unitario del producto según la ficha técnica.',
                    '/Merma totaliza por mes y periodo (30d, 60d, todo). No se edita ni se agrega desde ahí; se corrige desde la OP.',
                ],
            },
        ],
        fuentes: [
            'app/Services/MermaRecepcionService.php',
            'app/Http/Controllers/MermaController.php',
            'resources/js/pages/Merma/Index.vue',
        ],
    },
    {
        id: 'op-costos-materiales-parametro',
        categoria: 'OP',
        categoriaLabel: 'Órdenes de producción',
        subcategoria: 'Costos de materiales',
        titulo: 'Cómo se toma el precio de un material al costear una OP',
        resumen:
            'El parámetro entero «costos_promedio» de /parametros decide si el costo de un producto usa el promedio de los cambios de precio de sus materiales (1) o el último precio digitado (2). El precio usado queda guardado en la OP y cada cambio se anota en su historial.',
        etiquetas: [
            'costos_promedio',
            'costo de la op',
            'precio promedio',
            'ultimo precio del material',
            'costo de materiales',
            'ficha de Producto costo',
            'costo_asociado_teorico',
            'material prices',
            'porque cambio el costo',
            'parametro de costos',
            'historial de existencias',
            'costo del movimiento',
            'grafica de precios',
            'costo del material en el tiempo',
            'precio de la familia',
            'precio compartido entre tallas',
            'precio del hijo por talla',
            'costo ponderado por talla',
        ],
        actualizada: '2026-12-01',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'El costo de un producto sale de su ficha técnica: cada línea aporta el consumo estándar del material multiplicado por el precio unitario del material. Como el precio de un material cambia con las compras, el parámetro «costos_promedio» define de dónde se toma ese precio.',
            },
            {
                tipo: 'tabla',
                columnas: ['costos_promedio', 'Precio unitario que se usa', 'De dónde sale'],
                filas: [
                    ['1', 'Promedio de los cambios de precio del material', 'Promedio de todas las filas del material en material_prices'],
                    ['2', 'Último precio digitado del material', 'El precio más reciente registrado en la app'],
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'El precio queda guardado en la OP',
            },
            {
                tipo: 'lista',
                items: [
                    'Al crear, guardar como borrador o editar una OP se calcula el precio de cada material y se guarda en orden_produccion_costos_materiales (precio unitario, cantidad y costo), con el método (1 o 2) que lo produjo.',
                    'Si el precio guardado de un material cambia, el cambio se anota en orden_produccion_costos_cambios con el precio anterior, el nuevo, el método, la fecha y quién lo registró. La primera vez que se guarda un precio se anota sin precio anterior.',
                    'El total de la columna «Costo fichas» de la tabla de OPs es la suma de esos costos guardados.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'Cuándo se recalcula solo',
            },
            {
                tipo: 'lista',
                items: [
                    'Al guardar una OP (nueva, borrador o edición).',
                    'Al cambiar el precio de un material en su ficha de Material: se renuevan las OPs abiertas que lo usan y queda el cambio en el historial de cada OP.',
                    'Al registrar una compra o escribir un precio en la orden de compra: el precio es de la familia (la base y sus hijos), así que se renuevan las OPs abiertas que gasten a cualquiera de esos materiales.',
                    'Al cambiar el parámetro costos_promedio en /parametros: se renuevan todas las OPs abiertas.',
                    'Las OPs cerradas no se recalculan: conservan el precio con el que cerraron.',
                ],
            },
            {
                tipo: 'preguntas',
                pares: [
                    {
                        pregunta: '¿Dónde veo el precio guardado y sus cambios?',
                        respuesta:
                            'En la tabla de OPs, haciendo clic en el chip del estado: el detalle muestra «Costo de los materiales» con el precio y el método usado, y «Cambios de precio en esta OP» con el historial.',
                    },
                    {
                        pregunta: 'Una OP antigua no tiene precios guardados. ¿Qué muestra?',
                        respuesta:
                            'Muestra el costo calculado en vivo con el método vigente. El precio queda guardado en cuanto esa OP se guarda de nuevo o le cambian el precio a uno de sus materiales.',
                    },
                    {
                        pregunta: '¿El «costo teórico» de la ficha técnica todavía sirve?',
                        respuesta:
                            'Sí, es el valor digitado en la ficha para cada línea. El parámetro solo decide si, al costear una OP, se usa ese precio o el promedio/último precio histórico del material; la vista previa de nueva OP y de edición usan el precio del método vigente.',
                    },
                    {
                        pregunta: '¿Dónde veo el histórico de precios de un material?',
                        respuesta:
                            'En Materiales → «Editar material», debajo de «Precio de última compra»: la lista completa de material_prices con su fecha, la marca «último» en la primera fila y el promedio de todas. En el listado de Materiales, la columna «Último precio» muestra el vigente y los anteriores con su fecha. En «Historial de Existencias» (el reloj de la fila) cada movimiento trae su Costo y una gráfica mini con la serie de precios por fecha; al abrir el historial de varios materiales seleccionados, cada material muestra su propia gráfica.',
                    },
                    {
                        pregunta: '¿De dónde sale el «Costo» del historial de existencias si los movimientos no guardan precio?',
                        respuesta:
                            'Se resuelve al leer: el costo de un movimiento es el último precio del material con fecha igual o anterior a la de ese movimiento. Por eso puede quedar vacío —un movimiento más viejo que el primer precio registrado no tiene costo— y por eso, si se anota un precio con fecha pasada, el histórico lo muestra en los movimientos desde ese día.',
                    },
                    {
                        pregunta: '¿El precio es del material o de su familia?',
                        respuesta:
                            'De la familia. Comprar SUE-CAJ-015-41 anota el mismo precio en la base SUE-CAJ-015 y en todos sus hermanos, porque son el mismo artículo en otra presentación; el costo de las OPs abiertas que gasten a cualquier hermano se recalcula con ese precio. Un huérfano (sin base marcada arriba) es su propia familia: cada uno guarda el suyo.',
                    },
                    {
                        pregunta: '¿Y en el producto se ven los dos costos?',
                        respuesta:
                            'Sí: «Nuevo producto» y «Editar producto» muestran el coste con promedio y el coste con último precio a la vez. Los dos quedan guardados en productos.coste_produccion_promedio y productos.coste_produccion_ultimo; el que está vigente según el parámetro es el que alimenta el precio de venta y la ganancia.',
                    },
                    {
                        pregunta: 'La ficha declara la base pero la OP gasta un hijo por talla. ¿Con qué precio se costea?',
                        respuesta:
                            'Con el de los hijos que la orden va a gastar de verdad: el snapshot guarda una fila por cada hijo con sus unidades, y cuando una línea reparte unidades entre hijos de tallas distintas el costo por unidad es el promedio ponderado por esas unidades. Como el precio es de la familia, todos los hermanos valen lo mismo y el resultado coincide con el precio de la base; la diferencia es que el costo queda atribuido al hijo, que es el que sale de bodega.',
                    },
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'El parámetro es un entero (valor_int del registro costos_promedio de la tabla parametros) y se edita en /parametros, en la tarjeta «Costos de materiales en las OPs».',
            },
        ],
        fuentes: [
            'app/Services/CostoMaterialOpService.php',
            'app/Services/MaterialConcretoOpService.php (repartir y precioPonderado: las unidades de una línea base se reparten entre los hijos de cada talla y el costo por unidad es su promedio ponderado)',
            'app/Models/Material.php (familiaDePrecio y registrarPrecioEnFamilia: el precio se anota en la base y en todos sus hijos)',
            'database/migrations/2026_12_01_120000_unificar_precio_de_familia_materiales.php',
            'app/Models/Parametro.php (COSTOS_PROMEDIO, entero)',
            'app/Models/Material.php (costoUnitarioPromedio, costoUnitarioActual)',
            'app/Http/Controllers/ParametrosController.php (actualizarCostosPromedio)',
            'tablas orden_produccion_costos_materiales, orden_produccion_costos_cambios, material_prices',
            'resources/js/pages/parametro/Index.vue y resources/js/pages/OrdenProduccion/DetalleEstadoModal.vue',
            'resources/js/pages/Material/Edit.vue (histórico de precios) y resources/js/pages/Material/Index.vue',
            'app/Traits/MaterialMovimientoTrait.php (historicoMovimientos: preciosDelMaterial y anotarCostoEnMovimientos resuelven el costo de cada movimiento)',
            'resources/js/pages/Material/HistorialMovimientos.vue (columna «Costo» con su variación) y GraficaPreciosMini.vue (la franja con la serie de precios y su sparkline), que también usa HistorialMultiples.vue por cada material de la selección',
        ],
    },
    {
        id: 'producto-coste-produccion-ganancia',
        categoria: 'Producto',
        categoriaLabel: 'Productos',
        subcategoria: 'Costos',
        titulo: 'Coste producción, precio venta automático y ganancia',
        resumen:
            'El coste producción se guarda con los dos métodos de precio (promedio y último precio del material) y se ve a la vez en el formulario; el precio venta es un 300% del coste vigente redondeado al millar superior y la ganancia es la diferencia. El coste vigente y el precio venta aparecen como columnas en el listado de Productos.',
        etiquetas: [
            'coste produccion',
            'coste promedio',
            'coste ultimo precio',
            'precio venta automatico',
            '300 por ciento',
            'redondeo al millar',
            'ganancia producto',
            'costo anticipado',
            'diferencia precio costo',
            'margen del producto',
            'costo por unidad',
        ],
        actualizada: '2026-11-11',
        bloques: [
            {
                tipo: 'tabla',
                columnas: ['Campo', '¿Quién lo escribe?', 'Qué es'],
                filas: [
                    ['Coste · promedio', 'Nadie: se deriva solo', 'Materiales de la ficha al promedio de los precios registrados del material (material_prices) × consumo estándar, + procesos, por unidad.'],
                    ['Coste · último precio', 'Nadie: se deriva solo', 'Los mismos materiales al precio de su compra más reciente, + procesos, por unidad.'],
                    ['Coste producción', 'Nadie: se deriva solo', 'El de los dos anteriores que esté vigente según el parámetro costos_promedio. Es el que alimenta el precio venta y la ganancia.'],
                    ['Precio venta', 'Nadie: se deriva solo', 'Un 300% del coste vigente, redondeado hacia arriba al millar más cercano. Ya no se digita.'],
                    ['Ganancia', 'Nadie: se deriva solo', 'Precio venta − coste vigente, en dinero y como porcentaje del coste; con la regla del 300% queda alrededor del doble del coste.'],
                    ['Costo anticipado', 'Nadie: el campo está oculto', 'Se digitaba a mano para especular. Sigue guardado en la BD y se muestra debajo del coste en el listado.'],
                ],
            },
            {
                tipo: 'lista',
                items: [
                    'En «Nuevo producto» y «Editar producto» se ven los dos costes a la vez, como cajas de solo lectura: el del método vigente lleva la marca «Vigente» y el otro «Referencia». Debajo van el precio venta («300% del coste») y la ganancia con su porcentaje.',
                    'Los dos costes se guardan siempre, sin depender del parámetro: productos.coste_produccion_promedio y productos.coste_produccion_ultimo. El canónico (coste_produccion) es una copia del vigente.',
                    'La regla del precio vive en un solo lugar del backend (CostoMaterialOpService::MULTIPLICADOR_PRECIO_VENTA, REDONDEO_PRECIO_VENTA y precioVentaAutomatico()) y los dos formularios aplican exactamente la misma cuenta, para que lo que se vea sea lo que se guarda.',
                    'Los cinco campos se escriben al crear o editar el producto y cada vez que una OP que usa el producto recalcula su coste.',
                    'El coste canónico de una OP usa el precio congelado en esa orden; los dos costes por método se recalculan con los precios actuales del material, porque son la referencia del producto.',
                    'Mientras un material tenga un solo precio registrado, sus dos costes coinciden; empiezan a diferir en cuanto se registra otra compra.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'En el listado de Productos',
            },
            {
                tipo: 'lista',
                items: [
                    'La columna «Coste» muestra el coste vivo (con el método vigente del parámetro costos_promedio) y debajo el costo anticipado.',
                    'La columna «Precio venta» muestra el precio automático y debajo la ganancia en dinero.',
                    'Un producto sin ficha ni procesos queda con coste 0; en ese caso se conserva el precio venta histórico que tuviera guardado.',
                    'Ordenar o filtrar por esas columnas usa exactamente el valor que se muestra en la celda.',
                ],
            },
        ],
        fuentes: [
            'app/Services/CostoMaterialOpService.php (MULTIPLICADOR_PRECIO_VENTA, REDONDEO_PRECIO_VENTA, precioVentaAutomatico, costeProduccionPorMetodo, actualizarCosteProduccion)',
            'app/Http/Controllers/ProductoController.php (sincronizarCosteProduccionSugerido, index: coste_produccion_promedio_vivo, coste_produccion_ultimo_vivo, metodo_costos)',
            'app/Services/FichaTecnicaService.php (opcionesMateriales: costo_unitario y costo_unitario_promedio)',
            'tablas productos.coste_produccion, coste_produccion_promedio, coste_produccion_ultimo, precio_venta_producto y ganancia_producto',
            'tabla material_prices (histórico visible en Material/Edit.vue)',
            'resources/js/pages/Producto/Create.vue, Edit.vue e Index.vue',
        ],
    },
    {
        id: 'producto-tallas-solo-lectura',
        categoria: 'Producto',
        categoriaLabel: 'Productos',
        subcategoria: 'Tallas',
        titulo: 'Las tallas de un producto solo se pueden ver desde Productos',
        resumen:
            'El botón «Tallas» del listado de Productos abre la distribución por tallas en modo solo lectura e informa en qué órdenes de producción se está usando; los cambios se hacen desde Órdenes de Producción.',
        etiquetas: [
            'tallas',
            'distribución por tallas',
            'cantidades planificadas',
            'plantilla de tallas',
            'solo lectura',
            'producto',
            'OP que usa las tallas',
        ],
        actualizada: '2026-12-01',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'La distribución por tallas del producto es la plantilla que toman las órdenes de producción. Cuando una talla ya está usada por una OP, modificarla desde Productos cambiaría algo que forma parte de una orden en curso, así que la pantalla solo la muestra.',
            },
            {
                tipo: 'subtitulo',
                texto: 'Qué se ve en el modal',
            },
            {
                tipo: 'lista',
                items: [
                    'Cada talla con su cantidad planificada y el total planificado del producto.',
                    'El historial de cambios de tallas (quién, cuándo y qué cambió).',
                    'Un resumen al pie con las OPs que pertenecen a esas tallas, por ejemplo «Estas tallas pertenecen a 3 órdenes de producción (OP-100, OP-101, OP-102). Si desea modificarlas, diríjase al apartado de Órdenes de Producción.».',
                ],
            },
            {
                tipo: 'preguntas',
                pares: [
                    {
                        pregunta: 'Entonces, ¿dónde cambio las cantidades por talla?',
                        respuesta:
                            'En la orden de producción: el formulario de nueva OP y de edición tienen su propio editor de distribución por tallas, que es donde se ajusta lo que cada OP va a fabricar.',
                    },
                    {
                        pregunta: 'El resumen dice que no hay ninguna OP usando las tallas. ¿Pasa algo?',
                        respuesta:
                            'No. Significa que la plantilla todavía no está comprometida en ninguna orden; sigue sin editarse desde Productos, pero no hay riesgo de tocar una orden en curso.',
                    },
                    {
                        pregunta: '¿Y si el producto necesita tallas nuevas?',
                        respuesta:
                            'Las tallas disponibles salen del control de variante del producto; se configuran ahí y la distribución se materializa al usar el producto en una OP.',
                    },
                    {
                        pregunta: '¿Para qué más sirven las tallas de la OP?',
                        respuesta:
                            'Para saber qué material se gasta: cada talla pedida consume el material hijo de esa talla (2 pares de la 33 gastan 2 COM-CAP-078-33), así que una talla sin hijo registrado bloquea el registro de la orden. Ver la explicación de «Material genérico».',
                    },
                ],
            },
        ],
        fuentes: [
            'resources/js/pages/Producto/DistribucionTallas.vue (modal de solo lectura y aviso de OPs)',
            'app/Http/Controllers/ProductoController.php (index: ordenes_con_tallas)',
            'app/Http/Controllers/FichaTecnicaMaterialesController.php (index de productos sin ficha: ordenes_con_tallas)',
            'tablas distribucion_por_tallas, distribucion_producto, distribucion_orden_produccion',
            'resources/js/pages/OrdenProduccion/DistribucionTallasEditor.vue (edición desde la OP)',
        ],
    },
    {
        id: 'material-carga-por-lotes',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Carga del listado',
        titulo: 'El listado arranca con pocos materiales y se completa solo',
        resumen:
            'Materiales ya no espera a los ~1.100 materiales ni a todo lo pesado: Laravel devuelve los primeros 50 desde caché y el resto baja en bloques de 30 mientras Vue pinta esqueletos.',
        etiquetas: [
            'carga',
            'lote',
            'bloques',
            'rendimiento',
            'primera carga',
            'caché',
            'defer',
            'skeleton',
            'MATERIALES_BATCH_SIZE',
            'filtros locales',
            'Material.lote',
            'listado',
        ],
        actualizada: '2026-11-27',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'La tabla filtra, ordena y pagina en el navegador, así que necesita los materiales completos en memoria; lo que no hacía falta mandar de golpe era la primera respuesta ni todo lo que no depende de ellos. El Index sale con los 50 materiales más recientes ya armados, y desde ahí pide el resto por partes mientras los filtros, la previsión y las proyecciones llegan aparte. El contador de arriba aclara cuántos van cargados («cargando 310 de 1.127»); cuando todavía hay datos diferidos en camino, aparece «completando filtros y previsión».',
            },
            {
                tipo: 'pasos',
                items: [
                    'Primera respuesta: los 50 materiales más recientes, con todos los campos que lee la tabla (proveedor, últimos precios, variantes y predicción de compra). Sale de la caché, así que no arma filas.',
                    'Lo pesado va diferido (Inertia::defer) en dos grupos: previsión, órdenes abiertas y proyecciones en uno, y las listas de los modales —que son lo más grande del payload— en otro. Los dos se piden en paralelo y en ningún caso bloquean la tabla.',
                    'Mientras eso baja, la vista no se queda en blanco: la banda de previsión, el filtro de orden de producción, la columna «Proyectado» y las filas del listado muestran su esqueleto.',
                    'Vue pide bloques de 30 a Material/lote, uno detrás de otro, y los va agregando al array; nunca reemplaza lo que ya tiene ni repite una petición en vuelo.',
                    'Buscar, filtrar y ordenar es siempre sobre el array local, sin preguntar a Laravel. Cuando el array llega al total se acaban las peticiones.',
                    'Cada bloque es una ventana cacheada por su propio id inicial, y los cortes salen del mismo listado ordenado por actualización y desempatado por id, así que un bloque no pisa al siguiente; si aun así un id se repite, la vista lo descarta.',
                    'Al guardar, borrar o recargar, Inertia repone la primera pantalla y la tanda de bloques vuelve a empezar con la lista nueva.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'Cómo se mantiene la caché sin desactualizarse',
            },
            {
                tipo: 'pasos',
                items: [
                    'Tamaño de bloque, primera carga, espera de reconstrucción y minutos de vida viven en config/materiales.php; el único que se mueve por .env es MATERIALES_BATCH_SIZE (30 por default). La vista lo recibe ya resuelto en el prop carga, así que ningún archivo vuelve a escribir el número a mano.',
                    'Crear, actualizar o eliminar un material lanza el evento MaterialesCambiados, que llega al listener ReconstruirListadoMateriales: primero sube la versión del listado, y como cada clave de caché lleva la versión dentro, lo viejo queda huérfano al instante — nunca se sirve una fila anterior.',
                    'Después programa el job ReconstruirCacheMaterialesJob con retraso. Diez guardados seguidos (un Excel, una carga de OPs) valen una sola reconstrucción: el job solo se encola si gana el slot en caché, cuyo reloj dura exactamente lo mismo que el retraso.',
                    'El job recalienta las ids y la primera pantalla, y antes de eso sube otra vez la versión, para que ninguna ventana armada durante el debounce quede sobreviviendo al commit.',
                    'Un fallo del worker no congela nada: el slot expira solo y la siguiente escritura vuelve a programar la ronda; mientras tanto Cache::remember reconstruye la ventana que falte.',
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'Para armar el payload se recortó el JSON: las relaciones de precios y de ficha ya no viajan (la tabla lee los campos derivados) y «proveedor_habitual» vuelve a ser el número del proveedor, no el objeto completo — con el objeto, el filtro por proveedor y su lista de opciones no coincidían nunca. Con eso, la primera respuesta pesa ~60 KB en vez de ~1.5 MB.',
            },
        ],
        fuentes: [
            'app/Services/MaterialIndexCacheService.php (ids, primera, ventana, recalentar y las claves por versión)',
            'app/Http/Controllers/MaterialController.php (index con los props diferidos y lote)',
            'config/materiales.php + .env (MATERIALES_BATCH_SIZE, MATERIALES_PRIMERA_CARGA)',
            'app/Events/MaterialesCambiados.php, app/Listeners/ReconstruirListadoMateriales.php, app/Jobs/ReconstruirCacheMaterialesJob.php',
            'routes/web.php (Material.lote, declarada antes del resource para que no se la lleve el show)',
            'resources/js/pages/Material/Index.vue (filas, totalMaterial, cargandoResto y los esqueletos)',
        ],
    },
    {
        id: 'material-prevision-de-existencias',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Previsión de existencias',
        titulo: 'Banner de previsión: para cuántos días alcanza cada material',
        resumen:
            'En Materiales, debajo del contador, un banner avisa los materiales cuyo stock no alcanza los días de previsión configurados, mostrando cómo se calculó.',
        etiquetas: [
            'previsión',
            'prevision',
            'banner',
            'faltantes',
            'dias restantes',
            'gasto por dia',
            'consumo diario',
            'existencia',
            'stock',
            'salida a taller',
            'en taller',
            'dias_prevision_stock',
        ],
        actualizada: '2026-10-28',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'Cuando una OP pasa a «En taller», el kit sale de bodega: se descuenta la existencia de cada material y queda un movimiento de salida con el motivo «Salida de materiales a taller». Esas salidas son la base del gasto diario: promedio de los últimos 30 días (total salido ÷ 30).',
            },
            {
                tipo: 'pasos',
                items: [
                    'Gasto por día = sumatoria de las salidas a taller del material en los últimos 30 días ÷ 30.',
                    'Días que alcanzan = existencia actual ÷ gasto por día (se toma el entero hacia abajo).',
                    'Si quedan «días de previsión» o menos, el material aparece en el banner rojo de Materiales con el cálculo completo.',
                    'Si el material con proceso ya está encargado como resultado de una OP activa, la alerta informa que llegará con esa OP.',
                    'El banner arranca minimizado: se ve el título, el material más urgente y nada más. «Ver los N restantes» despliega el resto de la lista y las tres notas del cálculo.',
                    'El umbral se configura en Parámetros → Días de previsión de existencias (dias_prevision_stock); por defecto son 2 días.',
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'Ejemplo: si se gastan 100 unidades de Ajiné Grueso por día y la existencia es 299, el banner avisa que solo queda ajiné para 2 días.',
            },
        ],
        fuentes: [
            'app/Http/Controllers/MaterialController.php (prevision: gasto diario, días restantes y OPs que producen el material)',
            'app/Http/Controllers/OrdenProduccionController.php (descontarMaterialesTaller al pasar a «En taller»)',
            'app/Http/Controllers/ParametrosController.php (actualizarDiasPrevision)',
            'app/Models/Parametro.php (DIAS_PREVISION_STOCK)',
            'resources/js/pages/Material/Index.vue (banner bajo el contador, previsiónDesplegada y previsiónVisible)',
            'resources/js/pages/parametro/Index.vue (card Días de previsión de existencias)',
            'tabla material_movimientos (tipo_movimiento salida, motivo «Salida de materiales a taller…»)',
        ],
    },
    {
        id: 'material-codigo-del-material',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Código del material',
        titulo: 'Cómo se forma el código CAT-BAS-X y qué significa',
        resumen:
            'El código del material no es un consecutivo global (MAT-30): se arma con el código de la categoría, el código base y sus números con relleno. Los dos códigos se eligen de un diccionario —o se escribe uno nuevo con «Otro»— y del código base se deduce el nombre base, que junto al color forma el nombre automático del material. Lo que identifica es el material y el vínculo de familia —CAT-BAS-X-1 cuelga de CAT-BAS-X—; si el registro es base, hijo u huérfano lo dice la columna «Base si o no» del Excel, no la forma del código.',
        etiquetas: [
            'codigo material',
            'codigo categoria',
            'codigo base',
            'consecutivo',
            'prefijo',
            'TEX-LFI-004',
            'MAT-30',
            'ceros a la izquierda',
            'abreviatura',
            'formato del codigo',
            'familia',
            'hijo',
            'huerfano',
            'base si o no',
            'diccionario de codigos',
            'material_codigos',
            'otro codigo',
            'nombre material',
            'nombre del material',
            'nombre base sugerido',
            'selector de categoria',
            'todas las categorias',
            'parametros material',
            'nombre base se digita',
            'un nombre por hijo',
            'badana ele rojo azul',
            'nombre del material con la talla',
            'nombre del material editable',
            'lista de colores',
            'lista de tallas',
            'parametros color talla',
            'fichas de tallas',
            'selector de colores',
            'nombre del material bloqueado',
            'estado en el listado',
            'punto verde rojo',
            'color y talla fusionados',
            'observaciones modal',
        ],
        actualizada: '2026-12-02',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'El par «código de categoría + código base» define el prefijo. Después va el número de la empresa dueña de esa familia (COM-CAP-055) y, si la fila es un concreto de esa familia, su consecutivo (COM-CAP-055-01, COM-CAP-055-02, …). El mismo par puede tener varias familias. Cuando el código viene vacío, el formulario y el Excel asignan el siguiente número libre del prefijo y el servidor es quien lo guarda; el material sale huérfano, porque para ser hijo hace falta que el registro del código sin el último tramo exista y esté marcado como base.',
            },
            {
                tipo: 'lista',
                items: [
                    'Cada fragmento admite hasta 3 letras, siempre en mayúsculas y sin tildes; lo que sobre se corta.',
                    'Si el par queda vacío, se abrevia el nombre: una palabra aporta sus tres primeras letras (Textil → TEX) y varias palabras aportan sus iniciales completadas con las letras siguientes (Lana fibrada → LFA).',
                    'El primer número se guarda con 3 dígitos y el consecutivo que sigue con 2: COM-CAP-55-4 pasa a COM-CAP-055-04. El relleno es formato, no valor.',
                    'Ningún número puede valer 0. COM-CAP-000 y COM-CAP-055-00 se rechazan, tanto en el formulario como en el Excel; COM-CAP-001 sí es válido (es la familia uno).',
                    'Mismo prefijo → número consecutivo; par distinto → el material salta al siguiente número libre del prefijo nuevo y el número que deja vuelve a estar disponible.',
                    'El código es único en la base de datos, así que dos materiales no pueden quedar con el mismo.',
                ],
            },
            {
                tipo: 'preguntas',
                pares: [
                    {
                        pregunta: '¿Se puede escribir el código a mano?',
                        respuesta:
                            'No desde la app: el formulario lo genera y lo deja bloqueado. En el Excel del MPP sí se trae escrito y se respeta, porque el número identifica a la empresa y la app no lo puede deducir. Si el código ya existe, la fila actualiza ese material en vez de crear otro.',
                    },
                    {
                        pregunta: '¿Qué pasó con los MAT-30 antiguos?',
                        respuesta:
                            'La migración los reescribió al formato de prefijo derivando la categoría y el nombre base. Un material cuyo prefijo no tiene arriba un registro marcado como base es simplemente huérfano.',
                    },
                    {
                        pregunta: '¿Por qué una fila nueva quedó con un número distinto al del archivo?',
                        respuesta:
                            'Porque la celda venía vacía: el modelo toma el siguiente número libre. Cuando el archivo trae el código escrito, ese se respeta y, si ya está tomado, la fila actualiza el material que lo tiene.',
                    },
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'El diccionario de códigos (crear y editar)',
            },
            {
                tipo: 'lista',
                items: [
                    'El código de la categoría y el código base se eligen de una lista con los códigos ya usados, mostrados como «LFI — Lona Fidenza Lafayette». La tabla material_codigos guarda nombre, abreviatura y a qué juego sirve cada uno (categoria o base), así un CAP de base no choca con un CAP de categoría.',
                    'La lista se alimenta sola: al guardar un material queda registrado su par con el nombre que tiene arriba (la categoría para el primer tramo, el nombre base para el segundo), y la migración precargó los 59 códigos que ya venían en los materiales.',
                    'Elegir un código trae su nombre largo: con el código de categoría se completa la categoría y con el código base se completa el nombre base. El nombre base igual se puede digitar — es una sugerencia, no un candado.',
                    'La última opción del selector es «Otro: escribir un código nuevo»: cambia a una caja de texto (hasta 3 letras, se normaliza a mayúsculas sin tildes) con un botón para volver a la lista. Lo escrito queda registrado al guardar, así que la próxima vez está entre las opciones.',
                    'El selector de «Categoría» ya no depende solo de lo escrito a mano en Parámetros (categoría: material), que eran tres nombres: la lista se arma con las categorías del diccionario —todas las que tienen materiales— y encima lo parametrizado, sin repetir. Si se eligió «Otro» en el código de categoría, el nombre de la categoría nueva se digita en ese campo.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'El nombre del material: nombre base + color + talla',
            },
            {
                tipo: 'lista',
                items: [
                    'La columna «Material» del listado muestra nombre_material, que se forma con el nombre base, el color del material y su talla: Badana ele + Rojo + 41 = «Badana ele Rojo 41». La talla solo entra cuando distingue (una «Única» o «No aplica» queda fuera), y un material base, que no tiene color ni talla, repite su nombre base.',
                    'Se recalcula solo al guardar (formulario, Excel o ficha), así que cambiar el nombre base, el color o la talla arrastra al nombre del material. «Nombre del material» es editable: arranca con el nombre guardado y su sugerencia es la regla; mientras el texto sea el automático, el servidor lo mantiene al día.',
                    'Al crear hijos, cada material sale con **su** color y **su** talla, nunca con la lista del formulario: «Rojo, Azul» sobre la base Badana ele crea «Badana ele Rojo» y «Badana ele Azul», no un «Badana ele Rojo, Azul» repetido en los dos.',
                    'El nombre base se digita en el formulario (con el rol de hijo, la base lo sugiere como punto de partida). Escribirlo no cambia el diccionario de códigos: material_codigos conserva el nombre largo con el que se registró la familia.',
                    'La única excepción es un nombre escrito a propósito: si «Nombre del material» del Excel trae un nombre comercial que no sale de la regla (por ejemplo «Plantilla espuma verde transfer Macondas»), ese se respeta y no se pisa.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'Colores y tallas: se eligen, no se escriben',
            },
            {
                tipo: 'lista',
                items: [
                    'Los valores vienen de Parámetros (ListaDesplegableSeeder): categoría «material», subcategorías «color» y «talla_tamano». La lista se mezcla con los valores que ya usan los materiales importados, así un color raro que venga del Excel sigue apareciendo como opción.',
                    'El color es un desplegable de selección múltiple (v-select) en el alta y en «Agregar variantes»; en la ficha que se edita es de un solo valor, porque la celda describe a ese material.',
                    'Las tallas se muestran como fichas siempre visibles —no como un desplegable— para ver de una vez cuántos materiales se van a crear y cuál falta. Marcar una talla activa «Maneja talla» sola.',
                    'El selector de tallas tiene filtro de tipo: «Alfabética» (XS, S, M, Única…) deja marcar varias fichas y «Numérica» (la horma) cambia las fichas por un rango «desde–hasta» —30 a 41— que se traduce en una talla por número, que es como la OP deriva el hijo de cada talla.',
                    '«No aplica» es la única talla que no se acompaña: al marcarla se bloquean las demás fichas y las cajas del rango; hay que quitarla para volver a elegir.',
                    'Sin la lista de parámetros a la vista (viaja diferida con el listado), los dos campos vuelven a ser de texto para no dejar de poder crear.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'Cómo se lee la fila del listado',
            },
            {
                tipo: 'lista',
                items: [
                    'El estado no tiene columna: es el punto de color al lado del código — verde si está Activo, rojo si está Inactivo (la leyenda está al pie del listado). Para filtrar sigue arriba el segmento Ambos / Activos / Inactivos y para cambiarlo, el botón del encabezado en «Editar material».',
                    'El código se muestra en tamaño pequeño para dejarle el ancho al nombre: la columna «Material» escribe el nombre completo partiéndolo en varias líneas, mientras «Modelo - diseño - acabado» es la única que se recorta con puntos suspensivos (el título al pasar el mouse dice el valor entero).',
                    'Color y talla comparten la columna «Color / talla»: una fila de chips por grupo, en azul los colores y en violeta las tallas. Salen de las variantes del material y, si no tiene, de lo digitado en sus campos. Se muestran hasta 3 por grupo y el +N esconde el resto en el título.',
                    'Las observaciones se abren con el botón del documento en la columna Acciones — ámbar cuando el material tiene texto, gris cuando está vacío. El modal es solo lectura: se editan en «Editar material».',
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'En los formularios de crear y editar el botón de Activo/Inactivo está en el encabezado del modal, siempre a la vista, para desactivar un material sin bajar hasta el fondo del formulario.',
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'Volver a subir el mismo archivo no duplica materiales: las filas se emparejan por código normalizado, así que la segunda pasada actualiza en vez de crear.',
            },
        ],
        fuentes: [
            'app/Models/Material.php (aplicarReglaDelCodigo, normalizarCodigo, normalizarFragmento, abreviar, siguienteCodigoDelPar, rechazarNumeroEnCero, familiaDeCodigo, basesDeHijos)',
            'app/Models/Material.php (formarNombreMaterial y aplicarNombreMaterial, en el hook saving; registrarCodigosUsados, en el hook saved)',
            'app/Models/MaterialCodigo.php (registrar y opciones) con database/migrations/2026_11_29_100000_create_material_codigos_table.php (tabla material_codigos y su sembrado desde materials)',
            'app/Http/Controllers/MaterialController.php (codigos_categoria y codigos_base viajan en losSelect; categoriasDelFormulario arma el selector de categoría con el diccionario más lo parametrizado; variantasDelFormulario mezcla la lista de parámetros con los colores y tallas ya usados; datosDelHijo forma el nombre con el color y la talla de cada hijo; el código del material no se copia del cliente en store)',
            'database/seeders/ListaDesplegableSeeder.php (los colores y las tallas/tamaño de material: categoria = material, subcategoria = color y talla_tamano)',
            'app/Services/PlantillasExcelService.php (columnas y ejemplos del formato de materiales)',
            'app/Services/ExcelMaterialesService.php (el formato del código y la columna «Base si o no», que es la única que define el rol)',
            'resources/js/pages/Material/Create.vue y Edit.vue (selectores de código con «Otro», nombre base digitable, nombre del material editable, SelectorColores y SelectorTallas, y el toggle de estado en el encabezado)',
            'resources/js/pages/Material/Index.vue (titulos manda los campos del modal; la columna «Material» lee nombre_material antes que nombre_base; el punto de color del código sale de _estado y gruposVariantes fusiona color y talla)',
            'resources/js/pages/Material/ObservacionesMaterialModal.vue (modal de solo lectura abierto desde el botón del documento en Acciones)',
        ],
    },
    {
        id: 'material-proveedor-habitual-del-excel',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Proveedor habitual',
        titulo: 'Cómo reconoce el Excel el proveedor: primero el NIT, después el nombre',
        resumen:
            'La columna «Proveedor habitual» se resuelve contra los proveedores ya registrados; el NIT (900347285-7) es la forma fiable porque el nombre puede estar escrito con un artículo de más o de menos.',
        etiquetas: [
            'proveedor habitual',
            'nit',
            'nit proveedor',
            '900347285-7',
            'proveedor desconocido',
            'nombre comercial',
            'razon social',
            'codigo proveedor',
            'importar excel',
            'no se importó nada',
        ],
        actualizada: '2026-11-03',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'El Excel nunca guarda el nombre del proveedor: la columna «Proveedor habitual» de materiales se convierte al id del proveedor registrado. Si ninguna fila coincide, la subida se cancela en bloque y el aviso lista los proveedores que no se encontraron (máximo 7, con «y N más» al final).',
            },
            {
                tipo: 'pasos',
                items: [
                    'Si la celda trae NIT, se buscan sus dígitos: 900347285-7, 9003472857 y 900.347.285-7 son el mismo proveedor.',
                    'Si no, se prueba el nombre comercial, la razón social o el código (PRV-8 / PROV-8 / el id), sin mayúsculas, tildes ni puntuación.',
                    'El artículo inicial no cuenta: «Casa de los cordones» registra a «LA CASA DE LOS CORDONES».',
                    'De último recurso, si el texto escrito está contenido en el nombre de un solo proveedor (o al revés), se usa ese; con dos candidatos posibles se prefiere avisar antes que asignar el equivocado.',
                    'La columna es opcional: si la dejas vacía el material queda sin proveedor habitual, y en una fila que actualiza un material existente eso le borra el que tuviera.',
                ],
            },
            {
                tipo: 'preguntas',
                pares: [
                    {
                        pregunta: '¿Por qué salió «No se encontró este proveedor…» si el proveedor sí existe?',
                        respuesta:
                            'Porque el nombre registrado tiene una palabra que la hoja no repitió (el artículo «LA», por ejemplo). Escribir el NIT resuelve la duda sin ambigüedad.',
                    },
                    {
                        pregunta: '¿Puedo traer el NIT en su propia columna?',
                        respuesta:
                            'Sí. Si la hoja tiene una columna «NIT proveedor», se usa esa primero y «Proveedor habitual» queda como respaldo.',
                    },
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'En los terceros (talleres, empresas externas y proveedores) el NIT también es la clave con la que se empareja una subida: mismo NIT ⇒ se actualiza el registro existente.',
            },
        ],
        fuentes: [
            'app/Http/Controllers/MaterialController.php (uploadExcel: índices de proveedores y buscarProveedor)',
            'app/Services/PlantillasExcelService.php (descripcion de la columna Proveedor habitual)',
            'app/Http/Controllers/ImportarExcelController.php (tarjeta de materiales del Centro de Importación)',
            'resources/js/pages/Material/ImportarMaterialModal.vue (ayuda visible al subir)',
            'tabla proveedores_maco (nit, nombre_comercial, razon_social, codigo, nombre)',
        ],
    },
    {
        id: 'material-columna-procesado-del-excel',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Importar Excel',
        titulo: 'La columna «Procesado» del Excel de materiales',
        resumen:
            'El archivo de materiales debe traer una columna «Procesado» con sí o no; se reconoce por su rótulo, sin importar en qué orden esté ni qué columnas tenga al lado. La celda vacía se toma como no y cualquier otro texto cancela la subida antes de leer una sola fila.',
        etiquetas: [
            'procesado',
            'material procesado',
            'columna costo',
            'columna cantidad',
            'base si o no',
            'si o no',
            'importar excel',
            'plantilla materiales',
        ],
        actualizada: '2026-11-26',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    '«Procesado» alimenta material_procesado (0 o 1), el dato que decide si el material entra con ficha técnica propia al recibirlo en una OP. Es columna obligatoria del formato: tiene que existir y su celda admitir sí o no. Ya no se exige que vaya pegada a «Costo» ni a «Cantidad» —esa regla de posición existió y fue la primera en caer— porque la hoja se lee por rótulos y el orden de las columnas del archivo real nunca fue fijo.',
            },
            {
                tipo: 'pasos',
                items: [
                    'Se leen los títulos de la fila 1 ignorando mayúsculas, tildes y puntuación: «Costo», «Costo material» o «Procesado (si/no)» se reconocen igual, y una columna no reconocida se reporta como ignorada sin cancelar la subida.',
                    'Falta «Procesado» (o «Código material», «Nombre base», «Base si o no», «Estado»): el aviso de columnas requeridas lista las que faltaron y no se importa nada.',
                    'Celda vacía ⇒ se guarda 0 (no procesado). Cualquier texto que no sea una de las formas de sí o no cancela la subida y avisa la fila exacta (Fila 7: …).',
                    'Lo mismo pasa con «Base si o no»: admite si, sí, 1, true, verdadero o x para el sí, y no, n, 0, false, falso para el no.',
                ],
            },
            {
                tipo: 'preguntas',
                pares: [
                    {
                        pregunta: '¿Puedo reordenar las columnas del archivo?',
                        respuesta:
                            'Sí. Cada columna se busca por su rótulo (y sus alias) en la fila de títulos, así que el orden es libre. Lo que no puede faltar es ninguna de las cinco obligatorias.',
                    },
                    {
                        pregunta: '¿Sirve «Es producido», como en archivos antiguos?',
                        respuesta:
                            'No. Ese rótulo ya no se reconoce; la columna se llama «Procesado», igual que en el listado y en la ficha del material.',
                    },
                    {
                        pregunta: '¿Y si mi archivo no tiene la columna «Cantidad» o «Inventario Fisico»?',
                        respuesta:
                            'Funciona igual: son opcionales. Sin ellas, la existencia actual del material no se toca.',
                    },
                ],
            },
        ],
        fuentes: [
            'app/Services/ExcelMaterialesService.php (COLUMNAS_REQUERIDAS, ALIAS_COLUMNAS y la validación si/no por fila)',
            'app/Services/PlantillasExcelService.php (columnas Costo, Inventario Fisico y Procesado del formato de materiales)',
            'resources/js/pages/Material/ImportarMaterialModal.vue (ayuda visible al subir)',
            'materials.material_procesado',
        ],
    },
    {
        id: 'material-excel-costo-es-precio-y-cantidad-es-existencia',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Importar Excel',
        titulo: 'En el Excel «Costo» es el Precio y «Cantidad» es la Existencia actual',
        resumen:
            'La columna «Costo» del archivo se guarda en el histórico de precios del material (el Precio que muestra la app), y «Cantidad» fija la existencia actual y queda anotada en el histórico de movimientos.',
        etiquetas: [
            'columna costo',
            'columna cantidad',
            'precio del material',
            'existencia actual',
            'historico de precios',
            'material_prices',
            'importar excel',
        ],
        actualizada: '2026-11-04',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'El Excel no tiene campos propios: «Costo» se lee como el Precio de la app y se anota en material_prices con la fecha del día, la misma tabla que alimenta el histórico, el promedio y el costo de las OPs abiertas. «Cantidad» es la Existencia actual del material (materials.existencia_actual).',
            },
            {
                tipo: 'pasos',
                items: [
                    '«Costo» con número ⇒ se crea un precio con la fecha de hoy; si el material ya tiene un precio anotado hoy, esa fila se reemplaza en vez de duplicarse.',
                    'El cambio de precio renueva el costo de las OPs abiertas que usan ese material, igual que al editar el material desde el formulario.',
                    '«Cantidad» con número ⇒ reemplaza la existencia actual y deja el movimiento correspondiente en el histórico («Ajuste de inventario desde Excel», o «Existencia inicial desde Excel» cuando el material se acaba de crear).',
                    'Cualquiera de las dos en blanco ⇒ no toca lo que ya tiene el material: la subida no borra precios ni existencias por escribir una celda vacía.',
                    '«Costo» o «Cantidad» negativas ⇒ se cancela la subida y el aviso dice la fila exacta (Fila 7: …).',
                    'En una fila con «Base si o no» = si las dos celdas se ignoran: la existencia y el precio de una base viven en sus hijos.',
                ],
            },
            {
                tipo: 'preguntas',
                pares: [
                    {
                        pregunta: '¿Por qué «Costo» se guarda como Precio?',
                        respuesta:
                            'Porque en la app el valor unitario de un material es el Precio: de ahí salen el promedio, el último precio del listado y el costo de materiales de las OPs. Guardarlo en un campo aparte dejaba el Excel sin efecto sobre los reportes.',
                    },
                    {
                        pregunta: '¿«Cantidad» suma al inventario o lo reemplaza?',
                        respuesta:
                            'Lo reemplaza: la columna es la existencia actual tal como se ve en la app. Para subir compras y que se sumen se usa el registro de compras de Materiales, no el Excel de materiales.',
                    },
                    {
                        pregunta: '¿Se puede escribir «Precio» en vez de «Costo»? ¿Y «Existencia» en vez de «Cantidad»?',
                        respuesta:
                            'Sí. Los rótulos se reconocen ignorando mayúsculas, tildes y puntuación, así que «Costo», «Costo material» y «Precio» son la misma columna; «Cantidad», «Existencia» y «Existencia actual» son la misma.',
                    },
                ],
            },
        ],
        fuentes: [
            'app/Services/ExcelMaterialesService.php (alias de columnas, registrarPrecioImportado y movimientos de existencia)',
            'app/Services/PlantillasExcelService.php (columnas Costo e Inventario Fisico del formato de materiales)',
            'app/Traits/MaterialMovimientoTrait.php (registrarMovimientoActualizacion / registrarMovimientoCreacion)',
            'tabla material_prices, materials.existencia_actual',
        ],
    },
    {
        id: 'material-colores-y-otras-variantes',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Variantes del material',
        titulo: 'Un material sí puede tener colores y otras variantes al mismo tiempo',
        resumen:
            'Colores y «otras variantes» (tallas, presentaciones) son dos listas independientes del mismo material: se pueden llenar las dos, en el formulario y en el Excel.',
        etiquetas: [
            'colores',
            'variantes',
            'otras variantes',
            'tallas',
            'maneja_color',
            'maneja_otra_variante',
            'material_variants',
            'las dos listas',
            'a la vez',
            'tipo color variante',
        ],
        actualizada: '2026-11-03',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'Cada variante se guarda en material_variants con su tipo: «color» o «variante». Como el tipo distingue las listas, un mismo material puede registrar Rojo, Azul y también S, M, L. Antes se obligaba a elegir una de las dos; esa restricción ya no existe.',
            },
            {
                tipo: 'lista',
                items: [
                    'En el formulario, escribir en una lista no borra la otra; al guardar, cada lista reemplaza por completo a las variantes de su tipo.',
                    'Los indicadores «maneja_color» y «maneja_otra_variante» los recalcula el servidor a partir de las listas, así nunca quedan desincronizados.',
                    'En el Excel, las columnas Color y Talla / tamaño se pueden llenar las dos en la misma fila.',
                    'El orden dentro de cada tipo es el índice de la lista (0, 1, 2…), que es lo que usan los editores de tallas de la OP.',
                    'Una lista vacía sí borra las variantes de ese tipo: si la fila no trae Color, el material se queda sin colores.',
                ],
            },
            {
                tipo: 'preguntas',
                pares: [
                    {
                        pregunta: '¿Y la columna legacy «todas las variantes»?',
                        respuesta:
                            'Solo se usa cuando la fila no trae Color ni Talla / tamaño; si no, se ignora para no registrar dos veces la misma lista.',
                    },
                    {
                        pregunta: '¿Qué error aparecía antes al subir las dos listas?',
                        respuesta:
                            '«Un material no puede tener colores y otras variantes al mismo tiempo». Ese tope se quitó; ahora cualquier fallo al guardar avisa además en qué fila del Excel ocurrió (Fila 7: …).',
                    },
                ],
            },
        ],
        fuentes: [
            'app/Models/Material.php (sincronizarVariantes: dos listas, dos tipos)',
            'app/Models/MaterialVariant.php (TIPO_COLOR / TIPO_VARIANTE)',
            'app/Http/Controllers/MaterialController.php (store, update y uploadExcel; el aviso por fila al insertar)',
            'resources/js/pages/Material/Create.vue y Edit.vue (las listas ya no se limpian entre sí)',
            'app/Services/PlantillasExcelService.php (columnas Color y Talla / tamaño del formato)',
        ],
    },
    {
        id: 'material-generico',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Material genérico',
        titulo: 'El material base: lo decide la columna «Base si o no», no el código',
        resumen:
            'Un material base (antes «genérico») representa a una familia de materiales: es el referente con el que se anota la receta del producto. Los concretos que se gastan son sus hijos y comparten su prefijo (COM-CAP-055 y COM-CAP-055-34), aunque lo que hace base a un registro es el interruptor «Material base» del formulario y la columna «Base si o no» del Excel, nunca la forma de su código. Un material sin base arriba es huérfano: se anota en la ficha y se gasta tal como está; al crearlo, cada talla o color escrito sale como un material propio con su código del par, no como un solo registro con una lista. Un hijo también puede marcarse como material procesado —la orden lo produce y le sube la existencia en su talla—, pero su receta sigue siendo la de la familia y se anota en la base. La base no maneja talla ni color, no tiene existencia ni gasto diario, y el precio que muestra es el de su familia: comprar a un hijo pone precio a toda la base.',
        etiquetas: [
            'genérico',
            'generico',
            'material genérico',
            'material base',
            'base si o no',
            'promedio de precios',
            'categoria base',
            'CAT-BAS-X',
            'familia',
            'hijo',
            'huérfano',
            'huerfano',
            'número de empresa',
            'TEX-LFL-001',
            'sin talla',
            'sin color',
            'sin existencia',
            'proyectado',
            'gasto diario',
            'material concreto',
            'color o talla en la OP',
            'hijo por talla',
            'distribución por tallas',
            'un hijo por cada talla',
            'hijo procesado',
            'material procesado hijo',
            'hijo como material procesado',
            'ficha heredada',
            'la receta va en la base',
            'ficha técnica del hijo',
            'no tienen ficha técnica',
            'la receta de la familia va en su base',
            'dos hijos misma talla',
            'falta el material hijo',
            'sin tallas asignadas',
            'material sin precio',
            'la OP no se registra',
            'precio de la familia',
            'precio compartido',
            'dos tallas mismo precio',
            'comprar un hijo',
            'par color y talla',
            'material sin base lleva un solo valor',
            'varios huérfanos a la vez',
            'un huérfano por cada color',
            'huérfanos del mismo par',
            'color y talla en un solo código',
            'el mismo color en dos tallas',
            'el mismo color en otra talla',
            'todavía no tiene precios registrados',
            'histórico de precios del material',
        ],
        actualizada: '2026-12-02',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'La regla cambió: el código ya no declara el rol. Antes tres tramos (CAT-BAS-X) era familia y cuatro (CAT-BAS-X-Y) era hijo; hoy cualquier forma vale —un código de tres tramos puede ser un huérfano y uno de cuatro puede ser base— y quien decide es la columna «Base si o no» del Excel o la selección de rol del formulario. Lo único que el código sigue diciendo es el vínculo: la familia de un material es su código sin el último tramo, y solo es hijo si ese registro existe y está marcado como base. X del prefijo es el número de la empresa dueña de la familia, así que TEX-LFL-001 y TEX-LFL-002 son dos familias del mismo par; el relleno con ceros sí forma parte del código, así que COM-CAP-055-34 es la escritura correcta del hijo 34.',
            },
            {
                tipo: 'lista',
                items: [
                    'La columna «generico» de la tabla materials guarda el rol; el modelo obliga a que una base no tenga talla ni color: limpia maneja_color, maneja_talla, maneja_otra_variante, color, talla_tamano y borra sus variantes al guardar, venga de donde venga la escritura.',
                    'La escritura del modelo deja el código con su relleno (COM-CAP-55-4 pasa a COM-CAP-055-04), rechaza cualquier número 0 y no permite repetir un código.',
                    'Ningún material necesita una base encima: si el prefijo de su código no apunta a un registro marcado como base, queda huérfano y se maneja solo —se anota en la ficha, se reserva y se gasta— sin que la app cuelgue nada de él ni cree una familia por él.',
                    'El número del código no se deduce: lo define quien crea el material (el formulario deja el siguiente libre del par y el Excel MPP trae el que diga la celda). Ya no existe ninguna acción masiva que cree bases faltantes.',
                    'La base no almacena nada: la misma escritura del modelo deja en null su existencia actual y su gasto diario, y el recálculo del gasto diario de todos empieza limpiando las bases. Por eso tampoco aparece en la proyección de la tabla de Materiales, ni en la previsión de faltantes, y una compra rechazada avisa que se compre el concreto de su familia.',
                    'Lo que es único dentro de la familia es el par color · talla, no cada valor por separado: Negro puede vestir la talla 41 y la 42, y la 41 puede venir en Negro y en Blanco, pero no puede haber dos 41-Negro. Al crear hijos la lista se expande en combinaciones —«41, 42» con «Negro» son dos hijos, 41-Negro y 42-Negro— y cada par se compara con el de los hermanos, así que el aviso solo sale cuando el par exacto ya está tomado y dice qué material lo lleva. Los repetidos dentro de la misma celda los junta el modelo («40, 40» es un solo valor). Al crear huérfanos la lista se expande igual: «Rojo, Azul» sin tallas son dos materiales, cada uno con su código nuevo del par y su nombre con su color —sin base arriba no hay familia con qué comparar, así que ningún valor choca—, la existencia del formulario queda en el primero y los demás arrancan en cero. En la edición la ficha que se abre admite un solo valor de cada uno, sea hijo o huérfano, porque la celda describe a ese registro; las tallas o colores nuevas van en «Agregar variantes», donde cada talla crea un material con el color del abierto y cada color nuevo con su talla, y tampoco repiten el par de un hermano ni el del propio material.',
                ],
            },
            {
                tipo: 'pasos',
                items: [
                    'Traer la hoja «material» del Excel MPP con las bases y sus hijos: la columna «Base si o no» (obligatoria) dice «si» en la fila de COM-CAP-055 y «no» en las de COM-CAP-055-34, COM-CAP-055-35, … En una fila base se ignoran Color, Talla / tamaño, Modelo / diseño / acabado, Proveedor habitual, Costo e Inventario Fisico.',
                    'O crearlos de a uno en Materiales → Nuevo, eligiendo el rol en los tres botones de arriba: «Material base» quita variantes, proveedor, existencia y precio de compra; «Hijo de una base» pide cuál es la base y crea un material por cada combinación de las dos listas (escribir «S, M» en talla y «Rojo, Azul» en color son cuatro hijos: S-Rojo, M-Rojo, S-Azul, M-Azul; «41, 42» con un solo «Negro» son dos: 41-Negro y 42-Negro); «Huérfano» no pide base y expande las mismas listas: «Rojo, Azul» sin tallas son dos materiales con su código del par (ZZZ-STF-001 y ZZZ-STF-002) y el precio anotado en los dos.',
                    'Antes de subir, usar «Verificar» en la tarjeta de Materiales: avisa fila por fila los códigos sin formato, los que usan el 0 y los que se repiten, sin tocar la base de datos.',
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'El formulario de material pregunta el rol en tres botones (base / hijo de una base / huérfano) y eso decide los campos: la base pierde tallas, colores, diseño, proveedor, costo y existencia propios; el hijo toma el par y la unidad de su base, y sus dos listas se expanden en un material por combinación (cada talla con cada color); el huérfano también las expande, pero cada valor sale con su propio código del par y sin base encima. El rol no sigue al código: dos materiales con el mismo prefijo pueden ser uno base y otro huérfano. En la edición se puede reasignar la base —el material recibe el siguiente código libre de esa familia, las OPs lo siguen apuntando por id— y la zona «Agregar variantes» crea materiales hermanos: cada talla nueva nace con el color del material abierto y cada color nuevo con su talla.',
            },
            {
                tipo: 'subtitulo',
                texto: 'El precio es de la familia, no del concreto',
            },
            {
                tipo: 'lista',
                items: [
                    'Comprar SUE-CAJ-015-41 anota el precio en SUE-CAJ-015 y en todos sus hermanos (-40, -42, …): es el mismo artículo en otra presentación, así que no puede costar distinto entre tallas. La fila del histórico queda con la fecha de la compra y, si ese día ya tenía precio anotado, se reemplaza en vez de duplicar.',
                    'La misma regla aplican el precio escrito en «Orden de compra», la columna «Costo» del Excel de materiales, el precio digitado al crear un material y el que hereda un hermano nuevo creado desde «Editar material».',
                    'En el modal «Registrar compra de materiales», dos filas de la misma base llevan el mismo precio: lo que se escriba en una se copia en las demás y el campo lo aclara («Se comparte con SUE-CAJ-015-40»). La sugerencia inicial es el precio más reciente de la familia, aunque ese concreto nunca se haya comprado.',
                    'Como el precio es familiar, el costo de las OPs abiertas que gasten a cualquier hermano se recalcula con el precio nuevo. Un huérfano —sin base marcada sobre su prefijo— sigue pagando lo suyo: sin familia, cada material anota su propio precio.',
                    'Las familias que ya existían con precios distintos entre hermanos se alinearon con la migración 2026_12_01_120000_unificar_precio_de_familia_materiales, que copia el último precio del grupo a todos sus miembros con la fecha en que se registró.',
                    'El modal «Editar material» muestra el precio vigente y, debajo, las fechas y los precios con los que se calcula el promedio: ambos salen de las mismas filas del histórico de la familia, así que un material con precio no puede aparecer como «todavía no tiene precios registrados». El listado lleva ese histórico recortado a fecha y precio (price_history) porque la relación completa inflaría el JSON de la tabla.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'La receta se anota una sola vez: en la base o en el huérfano',
            },
            {
                tipo: 'lista',
                items: [
                    'El objetivo de una ficha —el material procesado que se fabrica— nunca es un hijo: su receta es la de la familia y vive en la base. Al marcar «Material procesado» en un hijo la app marca también su base, para que la familia tenga dónde escribir el consumo; si se intentan anotar líneas desde el formulario del hijo, el aviso manda a la base («La receta de un hijo se anota en su base COM-COR-002. Marque «Material procesado» aquí y edite la ficha en la base.») y el editor de ficha del hijo muestra esa banda en vez del formulario.',
                    'Las líneas de receta, en cambio, admiten los tres roles: una base (cada talla de la orden gasta su hijo), un hijo concreto o un huérfano —los dos últimos se gastan tal cual—. Por eso el select del editor de ficha lista todo el catálogo sin excluir a nadie, y el servidor solo rechaza el rol del objetivo, no el de las filas.',
                    'Un hijo procesado no necesita ficha propia: donde el sistema lee la receta usa «Material::fichaAplicable()» —la suya y, si no tiene ninguna, la de su base—, así que el kit, los costos, la recepción, el listado de Materiales y la OP ven la misma receta heredada sin duplicarla. La tabla ficha_tecnica_material sigue apuntando al material donde se escribió.',
                    'Una OP solo puede producir materiales marcados como procesados y con receta propia o heredada («Material::idsProducibles»): un procesado sin ficha en ningún lado se rechaza al crear y al editar la orden, porque no hay kit que generar y la OP le subiría la existencia de la nada. El formulario ofrece los materiales procesados con su ficha (heredada o no) ya visible.',
                    'El buscador del select funciona por código, por nombre base o por nombre del material, sin distinguir mayúsculas ni tildes (escribir «lfl» o «Florentina» encuentra lo mismo).',
                    'Al dar Enter con el foco en el select de material se agrega otra fila y el foco vuelve al buscador, para encadenar materiales sin usar el ratón.',
                ],
            },
            {
                tipo: 'subtitulo',
                texto: 'La OP deriva el material concreto que se va a gastar de sus tallas',
            },
            {
                tipo: 'texto',
                texto:
                    'La ficha solo dice «se gasta COM-CAP-055» y cuánto se gasta por unidad producida, porque allí solo importa la familia. El hijo que se gasta ya no se elige: lo decide la distribución por tallas de la orden. Si la OP pide 2 PT-049 de la talla 33, se necesitan 2 COM-CAP-078-33; si pide de la 33 a la 41, necesita un hijo por cada una de esas tallas. La tarjeta «Material concreto de la orden» —en la mitad izquierda de la fila, con los productos a la derecha— solo muestra ese derivado: una ficha por talla con el hijo y las unidades que le tocan, o un aviso en rojo cuando la talla pedida no tiene hijo. Una línea huérfana no deriva nada: se consume tal cual, descontando de su propia existencia. Desde ese momento todo el sistema trabaja con el hijo: el kit de proceso, los compromisos con otras OP, los faltantes, la compra, el descuento al pasar a taller y el precio congelado de la orden.',
            },
            {
                tipo: 'lista',
                items: [
                    'La talla de un hijo sale de su variante de talla y, si no la tiene, del último tramo de su código (COM-CAP-078-33 es la talla 33). Se compara en minúscula y sin ceros de más, así que la talla 33 y la 033 son la misma, pero una talla sin número («Única») solo coincide con otra igual.',
                    'El vínculo se guarda en orden_produccion_material_concreto con una fila por objetivo (producto o material producido), línea base de su ficha y talla, así que dos productos de la misma OP pueden gastar hijos distintos de la misma familia y un mismo producto gasta un hijo por talla.',
                    'El registro de la OP no se guarda si falta un hijo: el aviso dice cuál («Cada talla pedida necesita su propio material hijo y falta el de: COM-CAP-078 talla 38 de PT-049»). Si una familia no tiene ningún hijo, el aviso es aparte y pide crearlos con sus tallas antes de registrar la orden. Un borrador guardado con «Terminar después» acepta la orden incompleta.',
                    'Tampoco se guarda si el objetivo no trae ninguna talla: sin talla no se sabe qué hijo se gasta («Sin tallas asignadas no se sabe qué material se gasta: …»). Un material procesado se pide por cantidad y no por distribución, así que la talla la pone el propio material: un hijo objetivo gasta en la suya —una OP de COM-COR-002-36 gasta el -36 de cada línea base de la receta de COM-COR-002—, mientras que una base o un huérfano objetivo no traen talla y quedan bloqueados si su ficha declara una base; la receta de esos sí debe llevar materiales huérfanos.',
                    'La talla del material objetivo manda sobre lo que diga la petición: el servidor reescribe las unidades del material con la talla del registro, así que la orden no puede terminar gastando el hijo de otra talla aunque el formulario la mande.',
                    'La derivación reconoce al hijo por su talla, no por su color: si una familia tiene dos hijos con la misma talla en distinto color, se gasta el de código más chico. Cada par color · talla debe vivir en un solo material.',
                    'Ni se guarda si el precio con el que la orden costeó sale en cero: se mira el precio que da el método vigente del parámetro «costos_promedio» (el promedio de los cambios de precio o el último digitado) sobre los hijos que se van a gastar, así que un material al que nunca se le digitó precio —o al que solo le digitó ceros— bloquea la orden. El aviso los lista («Estos materiales no tienen un precio registrado que la orden pueda costear: …») y el botón «Guardar» queda bloqueado con los mismos nombres. La base no necesita precio porque nunca se gasta: lo que se costea es el hijo.',
                    'Al editar, la derivación viaja con el plan de la orden: desde «En taller» queda congelada junto con los productos y las tallas, porque el kit ya salió de bodega y la tarjeta solo la muestra.',
                    'Las OPs antiguas tienen un único concreto guardado bajo la talla vacía: el kit y los costos siguen gastándolo en todas las unidades hasta que se edita la orden y la distribución por tallas vuelve a derivar los hijos.',
                ],
            },
            {
                tipo: 'pasos',
                items: [
                    'Abrir Orden de producción → Crear y seleccionar el producto.',
                    'Llenar «Distribución por Tallas»: las tallas y las unidades de cada una son las que dicen qué hijo se gasta.',
                    'Mirar la mitad izquierda, «Material concreto de la orden»: cada talla debe tener su ficha con el hijo (33: COM-CAP-078-33 ×2). Una ficha roja o el aviso «sin material hijo» significa que hay que crear ese material con su talla antes de seguir.',
                    'Revisar «Materiales requeridos»: el físico, el proyectado y el faltante ya corresponden a los hijos, no a la base.',
                    'Registrar la orden. Si falta un hijo, si no hay tallas o si algún material gastado está sin precio, el formulario devuelve el aviso con los códigos pendientes.',
                ],
            },
        ],
        fuentes: [
            'database/migrations/2026_11_11_100000_add_generico_to_materials_table.php',
            'app/Models/Material.php (aplicarReglaDelCodigo: relleno, rechazo del 0 y del código tomado; siguienteCodigoDelPar; limpiarVariantesPorGenerico en saving; sincronizarVariantes la respeta)',
            'app/Models/Material.php (normalizarCodigo, familiaDeCodigo, basesDeHijos: el vínculo por prefijo solo vale si la familia está marcada como base)',
            'app/Services/ExcelMaterialesService.php («Base si o no» es columna obligatoria y en una fila base se descartan variante, costo, proveedor e inventario)',
            'app/Services/FichaTecnicaService.php (opcionesMateriales marca base_id, tiene_ficha y manda color y talla_tamano de cada material para que el formulario avise el choque antes de guardar; guardar admite cualquier rol en las líneas y rechaza un hijo como objetivo de la ficha)',
            'app/Models/Material.php (fichaAplicable y fichasAplicables: la ficha del hijo es la de su base; idsProducibles: procesado con receta propia o heredada)',
            'app/Http/Controllers/MaterialController.php (rechazarFichaEnHijo y asegurarBaseProcesada: un hijo se marca procesado pero su receta se escribe en la base, que se marca procesada con él)',
            'app/Http/Controllers/FichaTecnicaMaterialesController.php (materialesSinFicha cubre al hijo procesado con la ficha de su base, resuelta en lote)',
            'app/Services/MaterialIndexCacheService.php (ficha_id, ficha_nombre y ficha_materiales del bloque del listado salen de la ficha aplicable)',
            'app/Http/Requests/StoreOrdenProduccionRequest.php y app/Http/Controllers/OrdenProduccionController.php update (solo materiales de idsProducibles: «Si es hijo de una base, la receta va en su base.»)',
            'resources/js/pages/FichaTecnicaMateriales/EditorMateriales.vue (el select lista todo el catálogo —base, hijo y huérfano—, búsqueda por código/nombre, Enter agrega fila)',
            'app/Http/Controllers/MaterialController.php (combinacionesDeVariantes y variantasTomadasDeLaBase: la clave tomada es el par «color|talla», así que solo choca la combinación exacta de un hermano; rechazarVariantesRepetidas y rechazarVariantesMultiples solo al editar una ficha, que describe a un material)',
            'resources/js/pages/Material/Create.vue y Edit.vue (sección «¿Qué es este material?» con los roles base / hijo / huérfano, selector de base, banda roja con el par repetido y vista previa de los códigos que se van a crear)',
            'app/Http/Controllers/MaterialController.php (rolDelFormulario, crearHijosDeBase y crearHuerfanos —un material por combinación de talla y color, con su código del par y la existencia solo en el primero—, crearHermanos desde nuevas_tallas / nuevos_colores —cada talla con el color del material y cada color con su talla—, el hijo no manda líneas de ficha: se marca procesado y la receta se anota en su base)',
            'app/Http/Controllers/MaterialController.php store (la tanda de huérfanos procesados guarda una sola ficha con todos como materiales_procesados)',
            'app/Models/Material.php (siguienteCodigoHijo: el consecutivo más alto de la familia más uno; base() devuelve la base marcada que tiene arriba el material)',
            'app/Models/Material.php (familiaDePrecio y miembrosDeFamilia: la base y sus hijos; registrarPrecioEnFamilia escribe el precio en el grupo y ultimoPrecioDeFamilia lee el más reciente)',
            'app/Http/Controllers/MaterialController.php (registrarCompra, guardarPreciosOrdenCompra, store y crearHermanos anotan el precio en la familia y recalculan las OPs abiertas)',
            'app/Services/MaterialIndexCacheService.php (last_purchase_price, recent_prices y price_history: el histórico flaco que viaja al modal «Editar material» porque la relación prices viene oculta en el listado)',
            'app/Services/ExcelMaterialesService.php (registrarPrecioImportado propaga el «Costo» del archivo a toda la familia)',
            'database/migrations/2026_12_01_120000_unificar_precio_de_familia_materiales.php (alinea las familias existentes con su último precio)',
            'resources/js/pages/Material/RegistrarCompra.vue (familiaDe, hermanasDe, fijarPrecio y el aviso del campo de precio)',
            'database/migrations/2026_11_14_100000_generico_sin_inventario.php (existencia_actual nullable y null para los genéricos)',
            'app/Models/Material.php (recalcularGastoDiario y recalcularGastoDiarioDeTodos devuelven null en genéricos)',
            'app/Http/Controllers/MaterialController.php (index y previsión excluyen las bases; registrarCompra las rechaza)',
            'resources/js/pages/Material/Index.vue (celdas de existencia, proyectado y gasto diario muestran «no aplica»)',
            'database/migrations/2026_11_14_110000_create_orden_produccion_material_concreto_table.php',
            'database/migrations/2026_12_01_100000_agregar_talla_a_orden_produccion_material_concreto.php (una fila por talla y único por objetivo + base + talla)',
            'app/Models/OrdenProduccionMaterialConcreto.php (objetivo_tipo producto|material)',
            'app/Services/MaterialConcretoOpService.php (tallaDe y hijoDeTalla derivan el hijo de la talla pedida; tallaDelObjetivo y tallasDeObjetivos leen la talla que trae un material objetivo —un hijo la suya, una base ninguna—; lineasDeObjetivo usa la ficha aplicable del material, así que el hijo produce con la receta de su base; tallasPedidas descarta las unidades sin talla; validar exige ficha en el material procesado, un hijo por talla, tallas en la orden y precio; unidadesPorTalla, guardar, mapaDeOrden, repartir, precioPonderado)',
            'app/Services/specialfunctions_fichaproducto.php y ExcelFichasProductoService.php (en el Excel de fichas la celda de material se reanuda a su base si es hijo —el archivo nombra a la familia—, mientras el editor en pantalla anota el hijo tal como está; un huérfano se acepta y no se crea ningún registro)',
            'app/Http/Controllers/OrdenProduccionController.php (obtenerSelects con materiales_familias y los materiales procesados con su ficha —heredada si es hijo— y su talla; unidadesPorTallaDesdeRequest en store/guardarBorrador/update reescribe la talla del material objetivo; necesidadMateriales resuelve el hijo por talla; obtenerListadoOrdenes resuelve las fichas en lote para el kit de la lista)',
            'app/Services/CostoMaterialOpService.php y CostoRecepcionOpService.php (el snapshot de costos usa el id del hijo y precioPonderado cuando cada talla gasta uno distinto)',
            'resources/js/composables/materialesConcretosOp.ts (normalizarTalla, tallaDeMaterial —la misma regla de PHP para el objetivo—, hijoDeTalla, hijosDe y resolver: reparte las unidades de la distribución entre los hijos y devuelve tallasSinHijo, sinTallas, sinPrecio y costo)',
            'resources/js/pages/OrdenProduccion/Create.vue (tarjeta «Material concreto de la orden» en la mitad izquierda de la fila y «Productos de la orden» a la derecha; un material objetivo usa su propia talla como unidades) y Edit.vue (la misma tarjeta, congelada desde «En taller»)',
        ],
    },
    {
        id: 'material-orden-de-compra',
        categoria: 'Material',
        categoriaLabel: 'Materiales',
        subcategoria: 'Orden de compra',
        titulo: 'La pantalla «Orden de compra»: cuánto falta y a cuánto está',
        resumen:
            'Una hoja de compra en pantalla completa que lista, por material, lo que hace falta para cubrir las OPs abiertas. Se puede ver como lista de marcas para el local o como detalle con el precio vigente editable; no registra compras, solo lee la necesidad, actualiza precios y deja imprimir.',
        etiquetas: [
            'orden de compra',
            'cuánto comprar',
            'faltantes',
            'hoja de compra',
            'lista de compras',
            'marcar',
            'imprimir',
            'pdf',
            'precio del material',
            'actualizar precio',
            'total estimado',
            'comprar faltantes',
        ],
        actualizada: '2026-12-01',
        bloques: [
            {
                tipo: 'texto',
                texto:
                    'La lista sale de comparar el kit de cada OP abierta contra la existencia actual del material: «Hay que comprar» es exactamente lo que piden las OPs menos lo que hay en bodega, sin redondeos, sin margen de seguridad y sin días de previsión. Es la misma cuenta que alimenta el botón «Comprar faltantes» de la barra superior, presentada como hoja de compra.',
            },
            {
                tipo: 'lista',
                items: [
                    'Entran las OPs cuyo estado aún no es «En taller», «Recibiendo», «Terminada» ni «Cerrada»; esas ya descontaron su kit del inventario.',
                    'Una fila por material, con la suma de lo que piden todas las OPs; al expandir la fila aparece cada OP con lo que exige.',
                    'El material de la fila es el que la OP va a gastar de verdad: el hijo de cada talla pedida (COM-CAP-078-33), nunca la base. Dos OPs que pidan tallas distintas de la misma familia aparecen como dos filas separadas, aunque el precio que se les escriba sea el mismo por ser de la familia.',
                    'El precio que se muestra es el vigente, o sea el de la compra más reciente del material (material_prices), con la fecha desde la que rige.',
                    'Guardar precios crea una fila nueva de material_prices con la fecha de hoy para cada material cuyo número cambió; un precio igual al vigente no se guarda y ninguna fila anterior se borra.',
                    'Un material sin precio se ve en ámbar y no entra al total de la orden; el botón «Sin precio» de la barra de filtros deja a la vista únicamente esos materiales.',
                    'La orden se puede ordenar por faltante o por importe, y en «Detalle» los materiales que todavía no tienen precio van siempre primero, porque son los únicos que dejan el total incompleto.',
                    'La pantalla tiene dos organizaciones. «Lista» es la hoja de compra: un casillero por material con el nombre, la categoría, la cantidad y el código en gris, sin precios. «Detalle» es la tabla con bodega, precio e importe. La elección queda guardada en el dispositivo.',
                    'En «Lista», tocar la fila marca el material como ya conseguido: el casillero se llena, el nombre se tacha y la fila baja al final de su categoría. Las marcas son locales (se guardan en el navegador de quien compra), no van a la base ni se comparten con otros equipos; «Limpiar marcas» las borra todas.',
                    '«Imprimir / PDF» abre en otra pestaña /Material/orden-compra/imprimir: la misma orden, agrupada por categoría y con un casillero vacío por material, sin barra lateral ni menús. Ahí se puede activar «Con precios» para que entren el precio vigente, el importe y el total estimado.',
                ],
            },
            {
                tipo: 'pasos',
                items: [
                    'Pulsar «Orden de compra» en la barra superior (aparece junto a «Comprar faltantes» mientras haya carencias en las OPs abiertas).',
                    'Revisar o escribir los precios que cambiaron; el total del pie se recalcula mientras se escribe.',
                    'Pulsar «Guardar precios» para dejarlos en el histórico, o «Descartar» para devolverlos al precio vigente.',
                    'Para comprar en el local: dejar la pantalla en «Lista» e ir tocando cada material a medida que se consigue, o imprimir la versión en papel desde «Imprimir / PDF».',
                ],
            },
            {
                tipo: 'nota',
                tono: 'info',
                texto:
                    'Acá no se da ninguna entrada de inventario. Para registrar que la compra ya llegó y hacer que las OPs de la cola pasen a «Lista para taller» se usa «Comprar faltantes», que abre el formulario de compra de Materiales.',
            },
        ],
        fuentes: [
            'app/Services/FaltantesOpService.php (carencias, ordenCompra con precio vigente e importe)',
            'app/Http/Controllers/MaterialController.php (ordenCompra, guardarPreciosOrdenCompra)',
            'routes/web.php (GET /Material/orden-compra, GET /Material/orden-compra/imprimir y POST /Material/orden-compra/precios)',
            'resources/js/pages/Material/OrdenCompra.vue (hoja de compra full-screen, modos Lista y Detalle)',
            'resources/js/pages/Material/OrdenCompraImprimible.vue (versión para papel o PDF)',
            'resources/js/components/OrdenCompraButton.vue (acceso desde la barra superior)',
            'app/Models/Material.php (costoUnitarioActual: la compra más reciente es el precio vigente)',
        ],
    },
];

/** Categorías en el orden en que aparecen, cada una con sus subcategorías. */
function agruparCategorias(): Array<{ categoria: string; categoriaLabel: string; subcategorias: string[] }> {
    const mapa = new Map<string, { categoria: string; categoriaLabel: string; subcategorias: string[] }>();
    explicaciones.forEach((explicacion) => {
        const grupo = mapa.get(explicacion.categoria) ?? {
            categoria: explicacion.categoria,
            categoriaLabel: explicacion.categoriaLabel,
            subcategorias: [],
        };
        if (!grupo.subcategorias.includes(explicacion.subcategoria)) {
            grupo.subcategorias.push(explicacion.subcategoria);
        }
        mapa.set(explicacion.categoria, grupo);
    });
    return Array.from(mapa.values());
}

export const categoriasOrdenadas = agruparCategorias();
