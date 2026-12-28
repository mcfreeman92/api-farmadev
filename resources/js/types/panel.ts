export type OpcionSucursal = { id: number; nombre: string };

export type Panel = {
    sucursal: number | null;
    sucursales: OpcionSucursal[];
    puedeElegirSucursal: boolean;
    rol: string | null;
    contadores: {
        pedidos: number;
        solicitudes_acceso: number;
        sin_stock: number;
        facturas: number;
    };
    notificacionesSinLeer: number;
};

export type Notificacion = {
    id: string;
    titulo: string;
    mensaje: string;
    enlace: string | null;
    leida: boolean;
    fecha: string | null;
};
