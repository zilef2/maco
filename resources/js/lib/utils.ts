import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/** Las vocales con tilde cuentan como su versión sin tilde. */
const SIN_TILDES: Record<string, string> = { á: 'a', é: 'e', í: 'i', ó: 'o', ú: 'u', ü: 'u', ñ: 'n' };

/**
 * Fragmento del código de un material (su categoría o su base): solo
 * mayúsculas, máximo 3 letras. Es la misma regla que aplica el modelo.
 */
export function normalizarFragmentoCodigo(valor: unknown): string {
    return String(valor ?? '')
        .toLowerCase()
        .split('')
        .map((letra) => SIN_TILDES[letra] ?? letra)
        .join('')
        .replace(/[^a-z]/g, '')
        .slice(0, 3)
        .toUpperCase();
}

/**
 * Una celda de variante escrita en el formulario («Rojo, Azul; Verde») son varios
 * valores: se parte por coma o punto y coma, se recorta y se deja uno solo por
 * nombre, sin distinguir mayúsculas. Es la misma regla del servidor.
 */
export function dividirLista(texto: unknown): string[] {
    const vistos = new Set<string>();

    return String(texto ?? '')
        .split(/[,;]/)
        .map((trozo) => trozo.trim())
        .filter((trozo) => {
            const clave = trozo.toLowerCase();
            if (trozo === '' || vistos.has(clave)) return false;
            vistos.add(clave);

            return true;
        });
}

