<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Código corto de un material: la abreviatura de hasta 3 letras que forma el prefijo
 * del código (COM-CAP) y el nombre largo que representa. `categoria_base` separa los
 * dos juegos — el primero sale de la categoría y el segundo del nombre base —, así
 * que CAP puede ser código de base sin chocar con un código de categoría igual.
 *
 * Es solo un diccionario para los formularios: el material guarda su abreviatura en
 * su propia columna y no tiene una relación hacia acá.
 */
class MaterialCodigo extends Model
{
    public const CATEGORIA = 'categoria';

    public const BASE = 'base';

    protected $table = 'material_codigos';

    protected $fillable = [
        'nombre',
        'categoria_base',
        'abreviatura',
    ];

    /**
     * Anota el código que usó un material para que la próxima vez esté entre las
     * opciones. El nombre de un código ya registrado no se reescribe: lo que se
     * ofrece en la lista es lo que alguien eligió, no lo último que se digitó.
     */
    public static function registrar(?string $juego, ?string $abreviatura, ?string $nombre): void
    {
        if (!in_array($juego, [self::CATEGORIA, self::BASE], true)) {
            return;
        }

        $abreviatura = Material::normalizarFragmento((string) $abreviatura);
        $nombre = trim(strip_tags((string) $nombre));

        if ($abreviatura === '') {
            return;
        }

        $existente = static::query()
            ->where('categoria_base', $juego)
            ->where('abreviatura', $abreviatura)
            ->first();

        if ($existente) {
            if (trim((string) $existente->nombre) === '' && $nombre !== '') {
                $existente->update(['nombre' => mb_substr($nombre, 0, 255)]);
            }

            return;
        }

        // Sin nombre no hay nada que sugerir después: el código se registró con el
        // material igual, pero la lista se llena cuando alguien lo nombra.
        if ($nombre === '') {
            return;
        }

        static::query()->create([
            'abreviatura' => $abreviatura,
            'nombre' => mb_substr($nombre, 0, 255),
            'categoria_base' => $juego,
        ]);
    }

    /**
     * Las opciones de un juego, ordenadas por nombre para encontrarlas escribiendo.
     *
     * @return list<array{abreviatura: string, nombre: string}>
     */
    public static function opciones(string $juego): array
    {
        return static::query()
            ->where('categoria_base', $juego)
            ->orderBy('nombre')
            ->orderBy('abreviatura')
            ->get(['abreviatura', 'nombre'])
            ->map(fn (self $codigo): array => [
                'abreviatura' => Material::normalizarFragmento($codigo->abreviatura),
                'nombre' => (string) $codigo->nombre,
            ])
            ->all();
    }
}
