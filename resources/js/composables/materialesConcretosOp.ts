/**
 * Material que la OP va a gastar por cada línea de la ficha.
 *
 * La ficha declara la base de la familia (COM-CAP-055) porque allí solo importa
 * el consumo por par; lo que se gasta es el hijo de la talla que la orden pidió
 * (COM-CAP-055-34 para la talla 34). No hay nada que elegir: la distribución por
 * tallas de la OP lo decide, así que acá se deriva el hijo de cada talla, se
 * avisan las tallas que no tienen el suyo y se suman consumo, inventario y costo
 * con los hijos. Un material sin base arriba (huérfano) se consume tal como está.
 */
export type LineaFicha = {
    material_id: number;
    nombre: string;
    generico?: boolean;
    familia?: string;
    unidad_medida?: string | null;
    consumo_estandar?: number | string;
    precio_unitario?: number | string | null;
    costo_asociado_teorico?: number | string | null;
    [clave: string]: any;
};

/** Producto o material procesado de la OP con las unidades que pide por talla. */
export type ObjetivoConcreto = {
    id: number;
    nombre: string;
    esMaterial?: boolean;
    lineas: LineaFicha[];
    /** [talla] = unidades pedidas. La talla vacía son unidades sin talla. */
    unidades: Record<string, number>;
};

export type HijoPorTalla = {
    talla: string;
    unidades: number;
    hijo: any | null;
};

export type LineaResuelta = {
    material_id: number;
    nombre: string;
    familia: string;
    consumo_estandar: number;
    unidad: string;
    porTalla: HijoPorTalla[];
};

export type ObjetivoResuelto = {
    id: number;
    nombre: string;
    esMaterial: boolean;
    /** La orden aún no pide ninguna talla: no se sabe qué hijo se gasta. */
    sinTallas: boolean;
    lineas: LineaResuelta[];
};

export type FilaConsumo = {
    material_id: number;
    nombre: string;
    unidad: string;
    necesita: number;
    precio_unitario: number;
    costo: number;
    fisico: number;
    pendiente: number;
    comprometido: number;
    proyectado: number;
    productores: any[];
};

export type TallaSinHijo = { objetivo: string; familia: string; talla: string };

/**
 * Ajuste del inventario de una fila ya resuelta, con el material del que salen
 * los números. La edición de una OP lo usa para que lo que la propia orden tiene
 * reservado no compita contra ella.
 */
export type AjusteInventario = (fila: FilaConsumo, material: any) => void;

export type Resolucion = {
    objetivos: ObjetivoResuelto[];
    filas: FilaConsumo[];
    tallasSinHijo: TallaSinHijo[];
    sinTallas: string[];
    sinPrecio: string[];
    costo: number;
};

/** Forma de comparar tallas: la 33 y la 033 son la misma; "única" solo coincide con otra igual. */
export const normalizarTalla = (talla: unknown): string => String(talla ?? '').trim().toLowerCase();

const mismaTalla = (una: string, otra: string): boolean =>
    una === otra || (/^\d+$/.test(una) && /^\d+$/.test(otra) && Number(una) === Number(otra));

/**
 * La talla que trae un material objetivo: la que declara en su variante y, si no
 * tiene, el número final de su código (COM-CAP-078-33 es la talla 33). Una base no
 * trae ninguna —se produce en todas y las pone la distribución—, así que sus
 * unidades quedan bajo la talla vacía.
 */
export const tallaDeMaterial = (material: any): string => {
    if (!material) return '';
    if (typeof material.talla === 'string') return normalizarTalla(material.talla);

    const declarada = String(material.talla_tamano ?? '').trim();
    if (declarada) return normalizarTalla(declarada.split(',')[0]);

    const tramos = String(material.codigo_material ?? '').trim().toUpperCase().split('-');
    const ultimo = tramos[tramos.length - 1] ?? '';

    return tramos.length >= 4 && /^\d+$/.test(ultimo) ? normalizarTalla(ultimo) : '';
};

export function useMaterialesConcretos(opcionesPorFamilia: () => Record<string, any[]>) {
    const hijosDe = (familia?: string | null): any[] => (familia ? opcionesPorFamilia()[familia] ?? [] : []);

    const hijoDeTalla = (familia: string | undefined | null, talla: string): any | null =>
        talla ? hijosDe(familia).find((hijo: any) => mismaTalla(normalizarTalla(hijo.talla), talla)) ?? null : null;

    // El precio del hijo es el que usa el parámetro costos_promedio; el de un
    // huérfano sale de su propia línea y, si no tiene, del costo teórico de la ficha.
    const precioDe = (linea: LineaFicha, material: any): number => {
        if (material !== linea) return Number(material?.precio_unitario) || 0;

        return linea.precio_unitario !== undefined && linea.precio_unitario !== null
            ? Number(linea.precio_unitario) || 0
            : Number(linea.costo_asociado_teorico) || 0;
    };

    const resolver = (objetivos: ObjetivoConcreto[], ajustar?: AjusteInventario): Resolucion => {
        const resueltos: ObjetivoResuelto[] = [];
        const filas = new Map<number, FilaConsumo>();
        const tallasSinHijo = new Map<string, TallaSinHijo>();
        const sinTallas = new Set<string>();

        const sumar = (linea: LineaFicha, material: any, unidades: number) => {
            const materialId = Number(material?.material_id ?? material?.id) || 0;
            if (materialId <= 0 || unidades <= 0) return;

            let fila = filas.get(materialId);
            if (!fila) {
                fila = {
                    material_id: materialId,
                    nombre: String(material.nombre ?? material.name ?? linea.nombre ?? `material #${materialId}`),
                    unidad: linea.unidad_medida || material.unidad_inventario || '',
                    necesita: 0,
                    precio_unitario: precioDe(linea, material),
                    costo: 0,
                    fisico: Number(material.fisico ?? material.existencia_actual) || 0,
                    pendiente: Number(material.pendiente) || 0,
                    comprometido: Number(material.comprometido) || 0,
                    proyectado: Number(material.proyectado ?? material.fisico ?? material.existencia_actual) || 0,
                    productores: (material.productores || []).filter((p: any) => Number(p.pendiente) > 0),
                };
                ajustar?.(fila, material);
            }

            fila.necesita += (Number(linea.consumo_estandar) || 0) * unidades;
            fila.costo = fila.necesita * fila.precio_unitario;
            filas.set(materialId, fila);
        };

        for (const objetivo of objetivos) {
            const genericas = (objetivo.lineas ?? []).filter((linea) => linea.generico && linea.familia);
            if (!genericas.length) continue;

            // Las unidades sin talla (la cantidad de un material procesado o una
            // distribución sin tallas) no dicen qué hijo se gasta.
            const tallas = Object.entries(objetivo.unidades ?? {})
                .map(([talla, unidades]) => ({ talla: normalizarTalla(talla), unidades: Number(unidades) || 0 }))
                .filter((entrada) => entrada.unidades > 0 && entrada.talla !== '');

            if (!tallas.length) sinTallas.add(objetivo.nombre);

            const resuelto: ObjetivoResuelto = {
                id: objetivo.id,
                nombre: objetivo.nombre,
                esMaterial: Boolean(objetivo.esMaterial),
                sinTallas: tallas.length === 0,
                lineas: [],
            };

            for (const linea of genericas) {
                const porTalla: HijoPorTalla[] = tallas.map(({ talla, unidades }) => {
                    const hijo = hijoDeTalla(linea.familia, talla);

                    if (!hijo) {
                        tallasSinHijo.set(`${objetivo.nombre}|${linea.familia}|${talla}`, {
                            objetivo: objetivo.nombre,
                            familia: String(linea.familia),
                            talla,
                        });
                    } else {
                        sumar(linea, hijo, unidades);
                    }

                    return { talla, unidades, hijo };
                });

                resuelto.lineas.push({
                    material_id: Number(linea.material_id),
                    nombre: linea.nombre,
                    familia: String(linea.familia),
                    consumo_estandar: Number(linea.consumo_estandar) || 0,
                    unidad: linea.unidad_medida || '',
                    porTalla,
                });
            }

            resueltos.push(resuelto);
        }

        // Los huérfanos no tienen hijos: se gastan tal cual en todas las unidades.
        for (const objetivo of objetivos) {
            const unidades = Object.values(objetivo.unidades ?? {}).reduce(
                (suma: number, cantidad) => suma + (Number(cantidad) || 0),
                0,
            );
            if (unidades <= 0) continue;

            for (const linea of objetivo.lineas ?? []) {
                if (linea.generico && linea.familia) continue;

                sumar(linea, linea, unidades);
            }
        }

        const todas = Array.from(filas.values());

        return {
            objetivos: resueltos,
            filas: todas,
            tallasSinHijo: Array.from(tallasSinHijo.values()),
            sinTallas: Array.from(sinTallas),
            sinPrecio: todas
                .filter((fila) => fila.necesita > 0 && fila.precio_unitario <= 0)
                .map((fila) => fila.nombre),
            costo: todas.reduce((suma, fila) => suma + fila.costo, 0),
        };
    };

    return { resolver, hijoDeTalla, hijosDe };
}
