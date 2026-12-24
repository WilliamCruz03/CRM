<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\CatalogoGeneral;
use App\Models\Sucursal;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;

final class InventarioContactoComercial
{
    public function sucursal(Authenticatable $usuario, ?int $seleccionada): int
    {
        $asignada = (int) ($usuario->sucursal_asignada ?? 0);
        $id = $asignada === 0 ? (int) $seleccionada : $asignada;
        if ($id < 1 || !Sucursal::query()->activas()->where('id_sucursal', '<>', 9)->where('id_sucursal', $id)->exists()) {
            throw ValidationException::withMessages(['id_sucursal_mensaje' => 'Selecciona una sucursal activa para consultar sus existencias.']);
        }
        return $id;
    }

    public static function aplicar($query, string $columnaEan, int $sucursal)
    {
        if ($sucursal < 1) return $query->whereRaw('1 = 0');
        $catalogo = new CatalogoGeneral;
        $conexion = $catalogo->getConnection();
        $tabla = $conexion->getDriverName() === 'sqlsrv'
            ? $conexion->getDatabaseName().'.dbo.'.$catalogo->getTable()
            : $catalogo->getTable();

        // EXISTS evita duplicar ventas por filas del catálogo y filtra antes del TOP.
        // Comparar directamente EAN y sucursal permite aprovechar los índices existentes.
        return $query->whereExists(function ($inventario) use ($tabla, $columnaEan, $sucursal) {
            $inventario->selectRaw('1')->from($tabla.' as inventario_contacto')
                ->whereColumn('inventario_contacto.ean', $columnaEan)
                ->where('inventario_contacto.id_sucursal', $sucursal)
                ->where('inventario_contacto.inventario', '>', 0);
        });
    }
}
