<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Diccionario de los códigos cortos que forman el prefijo de un material
     * (COM-CAP): la abreviatura de hasta 3 letras y el nombre largo al que
     * pertenece, separados por el juego al que sirven — «categoria» para el primer
     * tramo y «base» para el segundo, porque una misma abreviatura puede valer para
     * los dos y no deben pisarse.
     *
     * Los formularios eligen de aquí y, si falta, escriben uno nuevo que se registra
     * solo al guardar.
     */
    public function up(): void
    {
        Schema::create('material_codigos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->enum('categoria_base', ['categoria', 'base']);
            $table->string('abreviatura', 3);
            $table->timestamps();

            $table->unique(['abreviatura', 'categoria_base'], 'material_codigos_abreviatura_por_juego_unique');
            $table->index('categoria_base');
        });

        $this->sembrarDesdeMateriales();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('material_codigos');
    }

    /**
     * Los códigos que los materiales ya usan, con el nombre más repetido de cada
     * uno: nadie empieza con la lista vacía.
     */
    private function sembrarDesdeMateriales(): void
    {
        $ahora = now();

        foreach ([
            'categoria' => ['codigo_categoria', 'categoria'],
            'base' => ['codigo_base', 'nombre_base'],
        ] as $juego => [$columnaCodigo, $columnaNombre]) {
            $mezcladas = DB::table('materials')
                ->selectRaw('UPPER(' . $columnaCodigo . ') AS abreviatura, ' . $columnaNombre . ' AS nombre, COUNT(*) AS total')
                ->whereNotNull($columnaCodigo)
                ->groupBy(DB::raw('UPPER(' . $columnaCodigo . ')'), $columnaNombre)
                ->orderByDesc('total')
                ->get();

            $elegidos = [];

            foreach ($mezcladas as $fila) {
                $abreviatura = substr((string) preg_replace('/[^A-Z]/', '', $fila->abreviatura), 0, 3);
                $nombre = trim(strip_tags((string) $fila->nombre));

                if ($abreviatura === '' || $nombre === '' || isset($elegidos[$abreviatura])) {
                    continue;
                }

                $elegidos[$abreviatura] = mb_substr($nombre, 0, 255);
            }

            foreach ($elegidos as $abreviatura => $nombre) {
                DB::table('material_codigos')->insert([
                    'abreviatura' => $abreviatura,
                    'nombre' => $nombre,
                    'categoria_base' => $juego,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        }
    }
};
