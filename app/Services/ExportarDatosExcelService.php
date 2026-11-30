<?php

namespace App\Services;

use App\Models\Material;
use App\Models\MaterialVariant;
use App\Models\Producto;
use App\Models\Tercero;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Descarga los datos que ya están en la app con el formato de importación de
 * su entidad: los títulos son los mismos que lee el importador, así que el
 * archivo se puede editar y volver a subir sin cambiarle la estructura.
 */
class ExportarDatosExcelService
{
    /** Entidades con descarga de datos: Productos, Materiales y Proveedores. */
    public const CLAVES = ['producto', 'material', 'taller'];

    /** El tipo de la ficha es el valor que la subida lee en su columna destino. */
    private const DESTINOS = [
        'Proveedor' => 'proveedor',
        'Taller' => 'macondas',
        'Empresa externa' => 'taller de proceso externo',
    ];

    /** Registros por tanda de consulta. */
    private const TANDA = 250;

    public function __construct(private PlantillasExcelService $plantillas)
    {
    }

    public function puede(string $clave): bool
    {
        return in_array($clave, self::CLAVES, true);
    }

    /**
     * Nombre del archivo: el mismo de la plantilla, pero diciendo que trae datos.
     */
    public function nombreArchivo(string $clave): string
    {
        return str_replace('plantilla-', 'datos-', $this->plantillas->nombreArchivo($clave));
    }

    /**
     * Libro con la hoja de datos de la entidad y una hoja que aclara que las
     * filas son las de la app, no ejemplos.
     */
    public function spreadsheet(string $clave): ?Spreadsheet
    {
        $plantilla = $this->puede($clave) ? $this->plantillas->definicion($clave) : null;
        if ($plantilla === null) {
            return null;
        }

        $titulos = array_column($plantilla['columnas'], 'titulo');

        $spreadsheet = new Spreadsheet();
        $hoja = $spreadsheet->getActiveSheet();
        $hoja->setTitle($plantilla['hoja']);
        $hoja->fromArray($titulos, null, 'A1');

        match ($clave) {
            'producto' => $this->llenarProductos($hoja, $titulos),
            'material' => $this->llenarMateriales($hoja, $titulos),
            default => $this->llenarTerceros($hoja, $titulos),
        };

        $this->darFormato($hoja, $titulos);

        return $spreadsheet;
    }

    /**
     * @return Xlsx|null null si la entidad no tiene descarga de datos
     */
    public function escribir(string $clave): ?Xlsx
    {
        $spreadsheet = $this->spreadsheet($clave);

        return $spreadsheet === null ? null : new Xlsx($spreadsheet);
    }

    /**
     * @param  array<int, string>  $titulos
     */
    private function llenarProductos(Worksheet $hoja, array $titulos): void
    {
        $numero = 2;

        Producto::query()
            ->with('distribucionesPorTallas')
            ->orderBy('id')
            ->chunkById(self::TANDA, function ($productos) use ($hoja, $titulos, &$numero): void {
                foreach ($productos as $producto) {
                    $this->escribirFila($hoja, $titulos, [
                        'Codigo interno' => $producto->Codigo_interno,
                        'Titulo Shopify' => $producto->Titulo_Shopify,
                        'ID producto Shopify' => $producto->ID_producto_Shopify,
                        'Categoria original' => $producto->Categoria_original,
                        'Familia normalizada' => $producto->Familia_normalizada,
                        'Control de variante' => $producto->Control_de_variante,
                        'Opciones' => $producto->Opciones,
                        'Estado' => $producto->Estado,
                        'Observaciones' => $producto->Observaciones,
                        'Descripcion' => $producto->descripcion,
                        'Precio predicho' => $producto->costo_anticipado,
                        'Precio preventa' => $producto->precio_venta_producto,
                        // La existencia vive por talla y el archivo trae un solo
                        // número: se exporta la suma, que es lo que la subida lee.
                        'Cantidad' => $producto->distribucionesPorTallas->sum('cantidad_recibida_buena'),
                    ], $numero);
                    $numero++;
                }
            });
    }

    /**
     * @param  array<int, string>  $titulos
     */
    private function llenarMateriales(Worksheet $hoja, array $titulos): void
    {
        // La columna «Proveedor habitual» reconoce al tercero por su NIT.
        $nitPorTercero = Tercero::query()->pluck('nit', 'id')->all();

        $numero = 2;

        Material::query()
            ->with(['lastPrice', 'variants'])
            ->orderBy('id')
            ->chunkById(self::TANDA, function ($materiales) use ($hoja, $titulos, $nitPorTercero, &$numero): void {
                foreach ($materiales as $material) {
                    // Una base no tiene color, talla, proveedor, costo ni
                    // inventario propios: la subida ignora esas celdas de su fila.
                    $esBase = (bool) $material->generico;
                    $precio = $material->lastPrice;

                    $this->escribirFila($hoja, $titulos, [
                        'Código material' => $material->codigo_material,
                        'Código categoría' => $material->codigo_categoria,
                        'Categoría' => $material->categoria,
                        'Código base' => $material->codigo_base,
                        'Nombre base' => $material->nombre_base,
                        'Modelo / diseño / acabado' => $material->modelo_diseno_acabado,
                        'Color' => $esBase ? '' : $this->listaDe($material, MaterialVariant::TIPO_COLOR),
                        'Talla / tamaño' => $esBase ? '' : $this->listaDe($material, MaterialVariant::TIPO_VARIANTE),
                        'Base si o no' => $esBase ? 'si' : 'no',
                        'Nombre del material' => $material->nombre_material,
                        'Unidad inventario' => $material->unidad_inventario,
                        'Proveedor habitual' => ($esBase || $material->proveedor_habitual === null)
                            ? ''
                            : (string) ($nitPorTercero[$material->proveedor_habitual] ?? ''),
                        'Estado' => $material->estado,
                        'Costo' => ($esBase || $precio === null) ? '' : $this->numero($precio->precio),
                        'Procesado' => (int) $material->material_procesado === 1 ? 'si' : 'no',
                        'Inventario Fisico' => ($esBase || $material->existencia_actual === null)
                            ? ''
                            : $this->numero($material->existencia_actual),
                        'Observaciones' => $material->observaciones,
                    ], $numero);
                    $numero++;
                }
            });
    }

    /**
     * @param  array<int, string>  $titulos
     */
    private function llenarTerceros(Worksheet $hoja, array $titulos): void
    {
        $numero = 2;

        Tercero::query()
            ->orderBy('id')
            ->chunkById(self::TANDA, function ($terceros) use ($hoja, $titulos, &$numero): void {
                foreach ($terceros as $tercero) {
                    $this->escribirFila($hoja, $titulos, [
                        'Código_proveedor' => $tercero->codigo,
                        'NIT' => $tercero->nit,
                        'Nombre' => $tercero->nombre_comercial ?: $tercero->nombre,
                        'Razón social' => $tercero->razon_social,
                        'Dirección' => $tercero->direccion,
                        'Observaciones' => $tercero->observaciones_direccion,
                        'Correo' => $tercero->correo_electronico,
                        'Ciudad' => $tercero->ciudad,
                        'Teléfono' => $tercero->telefono_principal,
                        // La subida exige la columna fila por fila y «Otro» es un
                        // valor del catálogo: una ficha sin tipo exporta «Otro».
                        'Tipo proveedor' => $tercero->tipo_proveedor ?: 'Otro',
                        'Qué suministra' => $tercero->que_suministra,
                        'Persona de contacto' => $tercero->persona_contacto,
                        'Celular' => $tercero->celular_contacto,
                        'plazo de pago' => $tercero->forma_pago,
                        'Tiempo habitual de entrega' => $tercero->tiempo_entrega,
                        'Estado' => $tercero->estado ?: 'Activo',
                        'Observaciones generales' => $tercero->observaciones_generales,
                        'proveedor o externa o macondas' => self::DESTINOS[$tercero->tipo] ?? 'proveedor',
                    ], $numero);
                    $numero++;
                }
            });
    }

    /**
     * La lista de variantes de la columna o, si la celda quedó vacía, la de la
     * tabla material_variants: el archivo admite varios valores separados por coma.
     */
    private function listaDe(Material $material, string $tipo): string
    {
        $campo = $tipo === MaterialVariant::TIPO_COLOR ? 'color' : 'talla_tamano';
        $texto = trim((string) $material->getAttribute($campo));
        if ($texto !== '') {
            return $texto;
        }

        return $material->variants
            ->where('tipo', $tipo)
            ->sortBy('orden')
            ->pluck('nombre')
            ->implode(', ');
    }

    /**
     * Número sin ceros de más: 120 y 120.5, no 120.00.
     */
    private function numero(mixed $valor): string
    {
        $decimales = rtrim(rtrim(number_format((float) $valor, 2, '.', ''), '0'), '.');

        return $decimales === '' ? '0' : $decimales;
    }

    /**
     * Escribe la fila en el orden de los títulos de la plantilla. Todo va como
     * texto: un teléfono o un NIT guardado como número pierde sus ceros y Excel
     * lo muestra en notación científica.
     *
     * @param  array<int, string>  $titulos
     * @param  array<string, mixed>  $valores
     */
    private function escribirFila(Worksheet $hoja, array $titulos, array $valores, int $numero): void
    {
        foreach ($titulos as $indice => $titulo) {
            $valor = $valores[$titulo] ?? '';

            $hoja->setCellValueExplicit(
                Coordinate::stringFromColumnIndex($indice + 1) . $numero,
                $valor === null ? '' : (string) $valor,
                DataType::TYPE_STRING,
            );
        }
    }

    /**
     * @param  array<int, string>  $titulos
     */
    private function darFormato(Worksheet $hoja, array $titulos): void
    {
        $ultimaColumna = Coordinate::stringFromColumnIndex(max(count($titulos), 1));

        $encabezado = $hoja->getStyle("A1:{$ultimaColumna}1");
        $encabezado->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $encabezado->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('111827');

        $hoja->freezePane('A2');

        // Ancho fijo en vez de autosize: medir 1.000 filas por columna congela
        // la descarga y el título ya dice cuánto necesita la columna.
        foreach ($titulos as $indice => $titulo) {
            $letra = Coordinate::stringFromColumnIndex($indice + 1);
            $hoja->getColumnDimension($letra)->setWidth(min(max(mb_strlen($titulo) + 6, 14), 45));
        }
    }
}
