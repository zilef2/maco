# Materiales: el rol lo declara el archivo, no el código

Resumen de lo que cambió en el sistema de materiales (2026-11-26, el hijo procesado con ficha
heredada y el alta de varios huérfanos el 2026-12-02, el nombre por hijo y las listas de color y
talla parametrizadas el mismo día) y de lo que sigue siendo obligatorio en los formularios
`Material/Create.vue` y `Material/Edit.vue`.

## 1. La regla que se eliminó

Antes, la **forma del código** decidía qué era el registro:

| Escritura | Rol antiguo |
| --- | --- |
| `CAT-BAS-X` (tres tramos) | genérico / familia |
| `CAT-BAS-X-Y` (cuatro tramos) | hijo concreto |

Esa regla ya **no aplica**. Un código `XXX-YYY-011` puede ser base, hijo o huérfano: lo decide
únicamente el booleano `materials.generico`, que se escribe desde

- la columna **«Base si o no»** del Excel de materiales / MPP, y
- el interruptor **«Material base»** de `Material/Create.vue` y `Material/Edit.vue`.

## 2. Los tres roles ahora

| Rol | Cómo se declara | Qué hace |
| --- | --- | --- |
| **Base** (antes «genérico») | `generico = true` | Referente de la familia. Es la línea que se anota en la ficha técnica. No almacena existencia, no declara variantes, no tiene proveedor habitual ni precio de compra. |
| **Hijo** | `generico = false` **y** el código sin su último tramo existe y está marcado como base | Se gasta y se compra. La OP obliga a elegir uno por cada línea base de la ficha. También puede ser **producido** (`material_procesado = 1`): ver 3.3. |
| **Huérfano** | `generico = false` y **no** hay ninguna base marcada sobre su prefijo | Se anota en la ficha tal como está, se reserva y se consume de su propia `existencia_actual`. La OP **no** lo pregunta. En el alta, cada talla o color escrito sale como un huérfano propio (→3.2). |

El vínculo sigue siendo el prefijo: `Material::familiaDeCodigo()` devuelve el código sin el último
tramo y `Material::basesDeHijos()` arma el mapa hijo → base solo para los registros cuya familia
existe **con `generico = true`**. Un `COM-CAP-055-34` sin `COM-CAP-055` base arriba es huérfano.

## 3. Qué se llevó puesto el cambio

| Punto | Antes | Ahora |
| --- | --- | --- |
| `app/Models/Material.php` | `esCodigoFamilia`, `esCodigoHijo`, `tieneNumeroEnCero`, `familiaMasAltaDelPar`, `siguienteNumeroFamilia`, `siguienteNumeroHijo` | Solo `normalizarCodigo`, `normalizarFragmento`, `abreviar`, `familiaDeCodigo`, `basesDeHijos`, `siguienteCodigoDelPar`, `rechazarNumeroEnCero`. |
| Alta de un concreto sin familia | el modelo la creaba o rechazaba («primero registre su familia») | no se crea ni se rechaza nada: sale huérfano |
| Columna del Excel | no existía (el rol se deducía del código) | **«Base si o no» es obligatoria**; sin ella no se importa nada |
| Columna `Nombre del material` | no existía | nueva columna → `materials.nombre_material`; en blanco se muestra `nombre_base` (`Material::nombre_mostrar`) |
| Columna `Inventario Fisico` | `Cantidad` | alias nuevo; sigue escribiendo `existencia_actual` |
| Orden de columnas del Excel | `Procesado` tenía que ir pegada a `Costo`/`Cantidad` | **no importa el orden**: la hoja se lee por rótulos y alias |
| Fila de una base en el Excel | se guardaban color, talla, costo, proveedor e inventario si venían escritos | esas celdas **se ignoran** (igual que en el formulario) |
| Ficha técnica en pantalla | el objetivo de la ficha: solo genéricos | el **objetivo** sigue siendo base o huérfano (nunca un hijo), pero las **líneas** admiten los tres roles: base, hijo concreto o huérfano |
| Ficha desde Excel | creaba el genérico faltante a partir del hijo | **ya no crea materiales**: todo lo citado tiene que existir en la app o venir en la hoja `material` del mismo archivo. La celda de material sí sigue reduciéndose a la base de su familia, porque el archivo nombra a la familia y no al concreto. |
| OP | preguntaba el concreto de **todas** las líneas de la ficha | pregunta solo las líneas **base**; las huérfanas se consumen tal cual, sin selector |
| Registro de compra | — | sigue rechazando las bases: se compra el concreto de su familia, y su precio se anota en toda la familia |

### 3.1 El precio lo comparte la familia

`material_prices` sigue siendo una fila por cambio de precio de un material, pero el
precio **se escribe en todo el grupo**: `Material::registrarPrecioEnFamilia()` lo copia
en la base y en todos sus hijos (los materiales cuyo código cuelga del prefijo con
`generico = true`). Si la fecha ya tenía precio anotado en alguno, se reemplaza en vez
de duplicar la fila.

| Punto | Regla |
| --- | --- |
| Familia | `Material::familiaDePrecio()` → la base + sus hijos. Un huérfano es su propia familia. |
| Quién la escribe | `registrarCompra`, `guardarPreciosOrdenCompra`, `store`, `crearHermanos` y la columna «Costo» del Excel (`ExcelMaterialesService::registrarPrecioImportado`). |
| Sugerencia al comprar | el precio más reciente del grupo (`ultimoPrecio` en `RegistrarCompra.vue`), aunque el concreto nunca se haya comprado; dos filas de la misma base quedan sincronizadas. |
| Costos de las OPs | cada escritura llama `CostoMaterialOpService::recalcularPorMateriales()` con los ids tocados, así que cambiar el precio de una talla mueve el costo de las OPs abiertas que gasten a cualquier hermana. |
| Datos antiguos | `2026_12_01_120000_unificar_precio_de_familia_materiales` alinea cada familia con su último precio, con la fecha en que se registró. |
| Histórico en «Editar material» | el modal pinta el precio vigente y las filas con las que se calcula el promedio. El listado oculta la relación `prices` (hace `makeHidden` para no inflar el JSON), así que `MaterialIndexCacheService::filas()` manda `price_history` —`id`, `precio`, `fecha`— y `Edit.vue` lo lee antes que `prices`. |

### 3.2 La variante se distingue por su par color · talla

Lo único que no se repite dentro de una base es la **combinación**, no cada atributo
por separado: Negro puede vestir la talla 41 y la 42, y la 41 puede venir en Negro y en
Blanco, pero no puede existir dos 41-Negro. `MaterialController::variantasTomadasDeLaBase()`
devuelve el mapa `«color|talla» => código` de los hijos y `rechazarVariantesRepetidas()`
solo falla contra esa clave.

| Punto | Regla |
| --- | --- |
| Alta de hijos | `crearHijosDeBase()` expande `combinacionesDeVariantes(tallas, colores)`: «41, 42» con «Negro» crea COM-CAP-055-41 y COM-CAP-055-42, ambos Negro; «S, M» con «Rojo, Azul» crea cuatro. Cada hijo escribe su color y su talla y `sincronizarVariantes()` replica el par en `material_variants`. |
| Alta de huérfanos | `crearHuerfanos()` usa **la misma expansión**: «Rojo, Azul» sin base son dos materiales, cada uno con el siguiente número libre del par (`ZZZ-STF-001`, `ZZZ-STF-002`) y su `nombre_material` formado con su propio color. No hay base arriba ni familia con qué comparar, así que ningún valor choca; la existencia del formulario queda en el primero y los demás arrancan en cero. |
| Ficha de una tanda | Si los huérfanos del formulario están marcados como procesados, `store()` guarda **una sola** ficha con todos como objetivos (`materiales_procesados`), igual que la receta de una familia cubre a sus hijos. Con un solo material la ficha sigue llevando su nombre. |
| «Agregar variantes» | `crearHermanos()` usa `presentacionesNuevas()`: cada talla nueva hereda el color del material abierto y cada color nuevo su talla, para que los hermanos nacan con la misma forma que su par. |
| Edición | un hijo y un huérfano admiten **un solo valor** de talla y de color en la ficha que se está editando (`rechazarVariantesMultiples`), porque la celda describe a ese registro; otra presentación se crea desde «Agregar variantes». |
| Avisos en pantalla | `Create.vue` y `Edit.vue` calculan los mismos pares antes de enviar y muestran la banda roja solo con el par exacto tomado («El color Negro en la talla 41 ya lo tiene el material COM-COR-002-41»). |

### 3.3 Un hijo también puede ser material procesado (y hereda la receta de su base)

`materials.material_procesado` es un booleano suelto: un hijo de una base puede estar marcado y una
orden de producción lo fabrica. Lo que **no** cambia es dónde se escribe la receta —una sola vez, en
la familia—, así que el hijo no lleva ficha propia: la toma de su base.

| Punto | Regla |
| --- | --- |
| Quién la escribe | `MaterialController::asegurarBaseProcesada()` marca procesada a la base cuando se marca a uno de sus hijos, para que la familia tenga dónde anotar el consumo. El editor de líneas nunca aparece en el hijo: `MaterialController::rechazarFichaEnHijo()` rechaza el guardado si el formulario manda líneas («La receta de un hijo se anota en su base COM-COR-002…»). |
| Dónde se lee | `Material::fichaAplicable()` —la ficha propia y, si no tiene, la de su base— y su versión en lote `Material::fichasAplicables()`. La tabla `ficha_tecnica_material` no se duplica: sigue apuntando al material donde se escribió la receta. |
| Quién la usa | `FichaTecnicaService::opcionesMateriales()` (la bandera `tiene_ficha` del selector), `OrdenProduccionController` (las opciones `materiales_procesados`, `necesidadMateriales` y el kit del listado), `MaterialIndexCacheService` (`ficha_id`, `ficha_nombre`, `ficha_materiales`), `FichaTecnicaMaterialesController::materialesSinFicha()` y los servicios de costos de la OP. |
| Objetivo de una ficha | `FichaTecnicaService::guardar()` rechaza un hijo como material procesado objetivo de su propia ficha, y `opcionesFicha()` los saca de la lista: su receta ya vive en la base. Las **líneas** de la ficha sí admiten base, hijo y huérfano. |
| Qué puede producir una OP | `Material::idsProducibles()` = marcado procesado **y** con ficha aplicable. Un procesado sin receta en ningún lado no se puede registrar (`StoreOrdenProduccionRequest` y `OrdenProduccionController::update()`), porque la orden no sabría qué gasta ni cuánto cuesta. |
| La talla del objetivo | `MaterialConcretoOpService::tallaDelObjetivo()` (y `tallasDeObjetivos()` en lote): un hijo aporta su propia talla, una base o un huérfano no aportan ninguna. `unidadesPorTallaDesdeRequest()` reescribe las unidades del material con esa talla, así que el request no puede derivar un hijo distinto; en pantalla `tallaDeMaterial()` del composable replica la regla. La fila de `distribucion_por_tallas` del material objetivo sigue guardando `talla = null` con la cantidad de la orden. |
| Consecuencia | una OP que produce a `COM-COR-002-36` gasta, por cada línea base de la receta de `COM-COR-002`, el hijo de la talla **36**; no necesita distribución por tallas. Una OP que produce a una base o a un huérfano cuya ficha declara bases queda bloqueada por «Sin tallas asignadas…». |

### 3.4 El nombre del material: nombre base + su color + su talla

`materials.nombre_material` es el nombre que muestra el listado y **nunca lleva la lista
de colores del formulario**: «Badana ele Rojo, Azul» no existe, lo que hay es «Badana ele
Rojo» y «Badana ele Azul».

| Punto | Regla |
| --- | --- |
| La regla | `Material::formarNombreMaterial($nombreBase, $color, $talla)`. Las tallas que no distinguen —`No aplica`, `Única`— no entran en el nombre, así que la horma 41 sale «Badana ele Rojo 41» y un cordón de talla única sale solo «Cordón Nude». Es el mismo criterio que traía el Excel (`Plantilla Badana y espuma Eduin Champaña 41`). |
| Quién la aplica | `Material::aplicarNombreMaterial()`, enganchado al `saving`. El nombre se recalcula solo mientras sea el automático (estaba vacío, o coincide con el automático viejo o el nuevo); un nombre comercial escrito a mano no se pisa. |
| Nombre base | **se digita** en `Create.vue` (con el `rol = hijo` la base solo lo sugiere como punto de partida) y en `Edit.vue`. Un hijo hereda el de su base si se deja vacío. |
| Alta de hijos | `MaterialController::datosDelHijo()` forma el nombre **por presentación**: el color y la talla de ese hijo, no los campos del request. Por eso 9 colores × 1 talla dan 9 nombres distintos y ninguno repite la lista. |
| Alta de huérfanos y hermanos | `crearHuerfanos()` quita `nombre_material` de los datos y `crearHermanos()` lo manda `null`: lo arma el modelo con el color y la talla del registro que nace. |
| Edición de un hijo | `update()` deja que gane el `nombre_base` del request sobre el de la base; si no, editar un hijo lo devolvía al nombre de la familia. El campo «Nombre del material» llega con el nombre guardado y su sugerencia es la de su par actual. |
| El diccionario no se degrada | `MaterialCodigo::registrar()` nunca reescribe el nombre largo de un código ya registrado, así que escribir un nombre base propio en un hijo no cambia el nombre de la familia en `material_codigos`. |

**Las variantes se eligen, no se escriben.** `database/seeders/ListaDesplegableSeeder.php`
parametriza los valores (`categoria = material`, subcategorías `color` y `talla_tamano`) y
`MaterialController::variantasDelFormulario()` los mezcla con los valores distintos que ya
usan los materiales, natural-ordenados y sin repetir por mayúsculas, para que un material
importado con un color raro siga apareciendo como opción. De ahí salen
`losSelect.color` y `losSelect.talla_tamano`:

- **Color**: un `v-select` (`Material/SelectorColores.vue`), multiple en el alta —cada color
  crea un material— y de un solo valor en la ficha que se edita.
- **Talla / tamaño**: fichas siempre visibles (`Material/SelectorTallas.vue`), no un
  desplegable, para ver de una vez cuántos materiales se van a crear y cuál falta. Un valor
  que no esté en la lista —una medida de cordón— se queda visible como ficha si ya estaba
  guardado en el material, para que se pueda quitar sin reescribirlo. El selector trae filtro
  de tipo: **Alfabética** marca varias fichas y **Numérica** las reemplaza por un rango
  «desde–hasta» (30 a 41) que se expande a una talla por número —cada número es un material,
  que es como la OP deriva al hijo de su talla—. **«No aplica» es exclusiva**: al marcarla se
  bloquean las demás fichas y las cajas del rango.

Los dos componentes caen a un campo de texto cuando `losSelect` todavía no llegó (es un prop
diferido del listado), así que el formulario no se queda sin opción de escribir.

## 4. Formularios de material: obligatorio / opcional

Los campos del formulario los genera `Material::getFillableWithTypes()` (las columnas reales de la
tabla ∩ `$fillable`), así que cualquier columna nueva aparece sola. Los textos van en
`lang/es/app.php`.

### `Material/Create.vue`

| Campo | Base (`generico = true`) | No base |
| --- | --- | --- |
| **Categoría** | obligatorio | obligatorio |
| **Nombre base** | obligatorio | obligatorio. En un hijo se digita (la base lo sugiere) y de él salen los nombres de los materiales creados: nombre base + su color + su talla (3.4) |
| **Unidad inventario** | obligatorio | obligatorio |
| **Estado** | obligatorio (toggle Activo/Inactivo) | obligatorio |
| **Precio de última compra** + fecha | **no se pide**: la base no recibe compra | obligatorio (`last_purchase_price ≥ 0`) |
| **Código material** | nunca se digita: se arma con el par y el primer número libre del prefijo | igual |
| **Código categoría** / **Código base** | opcionales; si quedan vacíos se abrevia Categoría / Nombre base (hasta 3 letras) | igual |
| **Nombre del material** | **opcional** (está en `camposIgnorados`); en blanco se muestra el Nombre base | igual |
| **Modelo / diseño / acabado**, **Variante sugerida** | ocultos, limpiados y **no se envían** | opcionales |
| **Color**, **Talla / tamaño** | ocultos, limpiados y **no se envían** | se **eligen** de `losSelect` (3.4): el color en un `v-select` y las tallas en fichas visibles; en el alta admiten varios valores y crean un material por cada uno, en la edición un solo valor |
| **Proveedor habitual** | oculto y **no se envía** (el formulario ni siquiera exige que existan proveedores para crear una base) | **opcional** en la interfaz, obligatorio solo si hay proveedores cargados |
| **Existencia actual** | oculto y forzado a 0 (el modelo lo deja en `null`) | opcional, arranca en 0 |
| **Maneja color / otra variante / talla** | el toggle de talla se oculta y los tres se fuerzan a falso | opcionales |
| **Procesado** | opcional (0/1) | opcional; en un hijo, marcarlo arrastra a su base (3.3) |
| **Observaciones** | opcional | opcional |
| **Ficha de materiales** (`EditorMateriales`) | opcional | opcional en una base y en un huérfano; en un hijo el editor se reemplaza por la banda que manda a anotar la receta en su base |

Servidor (`MaterialController::store`): `last_purchase_price` / `last_purchase_date` son
`nullable` cuando `generico` es verdadero y `required` en caso contrario; `codigo_categoria` y
`codigo_base` admiten solo letras; `codigo_material` **se descarta del request** y lo forma el
modelo. Además `Material::aplicarReglaDelCodigo()` rechaza un número 0 en el código y un código ya
usado por otro material.

### `Material/Edit.vue`

Mismos campos, con tres diferencias:

- `codigo_material` y `existencia_actual` están **bloqueados** (la existencia se mueve con
  «Registrar compra» o con el Excel).
- `last_purchase_price` y `last_purchase_date` **nunca** se envían desde este formulario: los
  escribe solo el registro de compra.
- Cuando el registro es base se suman a la lista de no-enviados `existencia_actual`,
  `modelo_diseno_acabado`, `color`, `talla_tamano`, `variante_atributo_sugerido` y
  `proveedor_habitual`, para no pisar lo que ya tenían.

Para pasar un material a base hay que desocupar primero sus variantes: el `saving` del modelo
borra `material_variants` del registro cuando `generico = true`.

## 5. Excel de materiales (17 columnas de la plantilla)

`Código material · Código categoría · Categoría · Código base · Nombre base ·
Modelo / diseño / acabado · Color · Talla / tamaño · Base si o no · Nombre del material ·
Unidad inventario · Proveedor habitual · Estado · Costo · Procesado · Inventario Fisico ·
Observaciones`

Obligatorias: **Código material, Nombre base, Base si o no, Estado, Procesado**.
Todo lo demás se puede dejar fuera del archivo o en blanco.

Detalles que vale la pena tener presentes:

- Los rótulos se normalizan (sin mayúsculas, tildes ni puntuación) y se aceptan alias:
  `Inventario` / `Existencia` / `Cantidad` → existencia actual; `Base` / `Es base` / `Material base` /
  `Generico` → Base si o no; `Nombre` / `Nombre comercial` → según el caso.
- Sí/no admite `si, sí, s, 1, true, verdadero, v, x` y `no, n, 0, false, falso`; vacío = no.
  Cualquier otro texto cancela la subida avisando la fila exacta.
- Una fila base no escribe Color, Talla, Modelo, Proveedor, Costo ni Inventario Fisico; el
  proveedor de una fila base ni siquiera se valida, así que un nombre inexistente no cancela
  la subida por esa fila.
- `Costo` es el **Precio** de la app (va a `material_prices` con la fecha de hoy), no un campo del
  material.
- Volver a subir el mismo archivo no duplica: las filas se emparejan por `codigo_material`
  normalizado.

## 6. Dónde vive cada regla

| Regla | Archivo |
| --- | --- |
| Forma del código, relleno, rechazo del 0 y del código tomado | [app/Models/Material.php](file:///C:/laragon/www/maco/app/Models/Material.php) |
| Limpieza de variantes/inventario de una base | `Material::limpiarVariantesPorGenerico()` (evento `saving`) |
| Lectura del Excel de materiales | [app/Services/ExcelMaterialesService.php](file:///C:/laragon/www/maco/app/Services/ExcelMaterialesService.php) |
| Plantilla descargable y textos de columna | [app/Services/PlantillasExcelService.php](file:///C:/laragon/www/maco/app/Services/PlantillasExcelService.php) |
| Ficha en pantalla (select y guardado) | [app/Services/FichaTecnicaService.php](file:///C:/laragon/www/maco/app/Services/FichaTecnicaService.php) |
| La ficha que se lee de un material: la suya o la de su base | `Material::fichaAplicable()`, `Material::fichasAplicables()` (en lote) y `Material::idsProducibles()` en [app/Models/Material.php](file:///C:/laragon/www/maco/app/Models/Material.php) |
| Hijo procesado: su base se marca con él y sus líneas se rechazan | `MaterialController::asegurarBaseProcesada()` y `MaterialController::rechazarFichaEnHijo()` |
| La OP solo produce materiales con receta (propia o heredada) | [app/Http/Requests/StoreOrdenProduccionRequest.php](file:///C:/laragon/www/maco/app/Http/Requests/StoreOrdenProduccionRequest.php) y `OrdenProduccionController::update()` |
| La talla que aporta el material objetivo de la OP | `MaterialConcretoOpService::tallaDelObjetivo()` / `tallasDeObjetivos()` y `tallaDeMaterial()` en [resources/js/composables/materialesConcretosOp.ts](file:///C:/laragon/www/maco/resources/js/composables/materialesConcretosOp.ts) |
| Ficha desde Excel (reapuntar hijo a base, no crear nada) | [app/Services/ExcelFichasProductoService.php](file:///C:/laragon/www/maco/app/Services/ExcelFichasProductoService.php) y [app/Services/specialfunctions_fichaproducto.php](file:///C:/laragon/www/maco/app/Services/specialfunctions_fichaproducto.php) |
| Elección del concreto en la OP | [app/Services/MaterialConcretoOpService.php](file:///C:/laragon/www/maco/app/Services/MaterialConcretoOpService.php) y [resources/js/composables/materialesConcretosOp.ts](file:///C:/laragon/www/maco/resources/js/composables/materialesConcretosOp.ts) |
| El par color · talla único en la familia | [app/Http/Controllers/MaterialController.php](file:///C:/laragon/www/maco/app/Http/Controllers/MaterialController.php) (`combinacionesDeVariantes`, `presentacionesNuevas`, `variantasTomadasDeLaBase`, `rechazarVariantesRepetidas`) |
| Un material nuevo por cada talla o color del formulario | `MaterialController::crearHijosDeBase()` (hijos) y `MaterialController::crearHuerfanos()` (sin base: código del par, nombre con su color, existencia solo en el primero) |
| El nombre de cada material: nombre base + su color + su talla | `Material::formarNombreMaterial()` y `Material::aplicarNombreMaterial()` (evento `saving`) en [app/Models/Material.php](file:///C:/laragon/www/maco/app/Models/Material.php); `MaterialController::datosDelHijo()` lo forma por presentación |
| Las listas de color y talla del formulario | `database/seeders/ListaDesplegableSeeder.php` (`material/color`, `material/talla_tamano`) + `MaterialController::variantasDelFormulario()` → `losSelect.color` / `losSelect.talla_tamano` |
| Los selectores de variante en pantalla | [resources/js/pages/Material/SelectorColores.vue](file:///C:/laragon/www/maco/resources/js/pages/Material/SelectorColores.vue) (v-select) y [SelectorTallas.vue](file:///C:/laragon/www/maco/resources/js/pages/Material/SelectorTallas.vue) (fichas visibles), usados por `Create.vue` y `Edit.vue` |
| El precio del par: la OP sigue derivando **por talla** | `MaterialConcretoOpService::hijoDeTalla()` toma el primer hijo activo cuyo número de talla coincida, ordenado por código. Si una familia llega a tener la misma talla en dos colores, la orden gasta el de código más bajo; la derivación por color aún no está implementada. |
| Histórico de precios que ve «Editar material» | [app/Services/MaterialIndexCacheService.php](file:///C:/laragon/www/maco/app/Services/MaterialIndexCacheService.php) (`price_history`) y [resources/js/pages/Material/Edit.vue](file:///C:/laragon/www/maco/resources/js/pages/Material/Edit.vue) (`historialPrecios`, `precioPromedio`) |
| Textos de ayuda de la pantalla | [resources/js/pages/Material/Create.vue](file:///C:/laragon/www/maco/resources/js/pages/Material/Create.vue), [Edit.vue](file:///C:/laragon/www/maco/resources/js/pages/Material/Edit.vue), [Index.vue](file:///C:/laragon/www/maco/resources/js/pages/Material/Index.vue), [ImportarMaterialModal.vue](file:///C:/laragon/www/maco/resources/js/pages/Material/ImportarMaterialModal.vue) |
| Reglas documentadas en la app | [resources/js/data/explicaciones.ts](file:///C:/laragon/www/maco/resources/js/data/explicaciones.ts) (temas `material-codigo-del-material`, `material-generico`, `material-columna-procesado-del-excel`) |
