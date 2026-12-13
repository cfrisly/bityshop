<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Agrupa los permisos ("create bank accounts", "list orders"...) por sección
 * y les pone nombre en español para la pantalla Configuración → Permisos.
 */
class NombresPermisos
{
    public const ACCIONES = [
        'list' => 'Ver listado',
        'view' => 'Ver detalle',
        'create' => 'Crear',
        'edit' => 'Modificar',
        'delete' => 'Eliminar',
        'approve' => 'Autorizar',
    ];

    public const SECCIONES = [
        'bank accounts' => 'Cuentas bancarias',
        'orders' => 'Pedidos',
        'customers' => 'Clientes',
        'addresses' => 'Direcciones',
        'customer purchases' => 'Compras de clientes',
        'products' => 'Productos',
        'media' => 'Imágenes y archivos',
        'properties' => 'Propiedades',
        'property values' => 'Valores de propiedades',
        'taxonomies' => 'Taxonomías',
        'taxons' => 'Categorías',
        'promotions' => 'Promociones',
        'coupons' => 'Cupones',
        'gift cards' => 'Tarjetas de regalo',
        'payment methods' => 'Formas de pago',
        'shipping methods' => 'Métodos de envío',
        'shipping categories' => 'Categorías de envío',
        'carriers' => 'Transportistas',
        'zones' => 'Zonas',
        'countries' => 'Países',
        'provinces' => 'Departamentos',
        'tax categories' => 'Categorías de impuestos',
        'tax rates' => 'Tasas de impuestos',
        'channels' => 'Canales',
        'logos' => 'Logos de temporada',
        'videos' => 'Videos',
        'users' => 'Usuarios',
        'invitations' => 'Invitaciones',
        'roles' => 'Roles y permisos',
        'settings' => 'Configuración',
        'dashboard' => 'Tablero',
    ];

    /** [sección => [ 'nombre' => 'Cuentas bancarias', 'permisos' => [[permiso, 'Crear'], ...] ]] en el orden de SECCIONES */
    public static function agrupar(Collection $permisos): array
    {
        $grupos = [];
        foreach ($permisos as $permiso) {
            [$accion, $recurso] = array_pad(explode(' ', $permiso->name, 2), 2, '');
            if (!isset(self::ACCIONES[$accion])) {
                $accion = null;
                $recurso = $permiso->name;
            }
            // "approve gift cards" → sección Tarjetas de regalo
            $grupos[$recurso]['permisos'][] = [$permiso, $accion ? __(self::ACCIONES[$accion]) : $permiso->name, $accion];
        }

        $orden = array_flip(array_merge(array_keys(self::SECCIONES), array_keys(self::ACCIONES)));
        $acciones = array_flip(array_keys(self::ACCIONES));
        uksort($grupos, fn ($a, $b) => ($orden[$a] ?? 999) <=> ($orden[$b] ?? 999) ?: strcmp($a, $b));
        foreach ($grupos as $recurso => &$g) {
            $g['nombre'] = isset(self::SECCIONES[$recurso]) ? __(self::SECCIONES[$recurso]) : ucfirst($recurso);
            usort($g['permisos'], fn ($a, $b) => ($acciones[$a[2]] ?? 99) <=> ($acciones[$b[2]] ?? 99));
        }

        return $grupos;
    }
}
