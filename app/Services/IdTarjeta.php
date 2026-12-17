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

  public static function ClaveDisponible()
    {
        $inicio = 23000; // Despues se cambiara por 1000

        $claves = Cliente::query()->lockForUpdate()->pluck('idtarjetaclientefrecuente')
            ->filter(fn ($c) => is_numeric($c))
            ->map(fn ($c) => (int) $c)
            ->filter(fn ($c) => $c >= $inicio);

        $numero = $inicio;

        while ($claves->contains($numero)) {
            $numero++;
        }

        return str_pad($numero, 13, '0', STR_PAD_LEFT);
    }
}
