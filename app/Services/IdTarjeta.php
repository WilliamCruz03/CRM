<?php

namespace App\Services;

use App\Models\Cliente;

class IdTarjeta
{
    public static function crearCliente(array $datos): Cliente
    {
        return (new Cliente)->getConnection()->transaction(function () use ($datos) {
            $datos['idtarjetaclientefrecuente'] = self::ClaveDisponible();

            return Cliente::create($datos);
        }, 3);
    }

    public static function ClaveDisponible(): string
    {
        $claves = Cliente::query()->lockForUpdate()->pluck('idtarjetaclientefrecuente')
            ->filter(fn ($c) => is_numeric($c))
            ->map(fn ($c) => (int) $c)
            ->sort();

        $disponible = $claves->first() ?? 1;

        foreach ($claves as $clave) {
            if ($clave > $disponible) {
                break;
            }

            if ($clave === $disponible) {
                $disponible++;
            }
        }

        return str_pad((string) $disponible, 13, '0', STR_PAD_LEFT);
    }
}
