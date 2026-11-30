<?php

namespace App\Http\Requests;

use App\Models\Proveedor;
use App\Models\Tercero;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProveedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Ni de más ni de menos: la app guarda el teléfono tal cual se marca.
        $telefono = ['nullable', 'string', 'regex:/^\d{'.Proveedor::LARGO_TELEFONO.'}$/'];

        return [
            'tipo' => ['required', 'string', Rule::in(Tercero::TIPOS_FICHA)],
            'nit' => [
                'nullable',
                'string',
                'max:255',
                // Solo dígitos con los puntos y el guion del formato colombiano.
                'regex:/^[\d.\-]+$/',
                function (string $campo, ?string $valor, callable $falla): void {
                    if (preg_match_all('/\d/', (string) $valor) < Proveedor::DIGITOS_MINIMOS_NIT) {
                        $falla('El NIT debe tener al menos '.Proveedor::DIGITOS_MINIMOS_NIT.' dígitos. Ej. 900.123.456-7.');
                    }
                },
            ],
            'nombre_comercial' => ['required', 'string', 'max:255'],
            'razon_social' => ['nullable', 'string', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'observaciones_direccion' => ['nullable', 'string', 'max:1000'],
            'correo_electronico' => ['nullable', 'email', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:255'],
            'telefono_principal' => $telefono,
            // Se acepta cualquier texto porque "Otro" permite escribir el tipo.
            'tipo_proveedor' => ['nullable', 'string', 'max:255'],
            'que_suministra' => ['nullable', 'string', 'max:1000'],
            'persona_contacto' => ['nullable', 'string', 'max:255'],
            'celular_contacto' => $telefono,
            // Se acepta cualquier texto porque "Otro" permite escribir el plazo.
            'forma_pago' => ['nullable', 'string', 'max:255'],
            // Cuero, telas, herrajes…: la categoría de lo que suministra.
            'categoria' => ['nullable', 'string', 'max:255'],
            'tiempo_entrega' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', 'string', Rule::in(Proveedor::ESTADOS)],
            'observaciones_generales' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'telefono_principal.regex' => 'El teléfono debe tener exactamente '.Proveedor::LARGO_TELEFONO.' dígitos.',
            'celular_contacto.regex' => 'El celular debe tener exactamente '.Proveedor::LARGO_TELEFONO.' dígitos.',
            'nit.regex' => 'El NIT solo admite números, puntos y guiones.',
        ];
    }
}
