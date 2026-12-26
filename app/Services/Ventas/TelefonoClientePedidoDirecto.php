<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Cliente;
use App\Services\IdTarjeta;
use App\Support\ClienteFiltro;
use Illuminate\Validation\ValidationException;

final class TelefonoClientePedidoDirecto
{
    // Las columnas telefono1/telefono2 del catálogo son NVARCHAR(50).
    public const LONGITUD_MAXIMA = 50;

    private function columnaSinFormato(string $columna): string
    {
        // Los registros anteriores pueden contener formato o el prefijo +52.
        // La captura nueva solo admite diez dígitos y asteriscos al final.
        $sql = "COALESCE($columna, '')";
        foreach ([' ', '-', '+', '(', ')', '.', '*'] as $signo) $sql = "REPLACE($sql, '$signo', '')";
        return $sql;
    }

    private function numeroBase(string $telefono): string
    {
        $digitos = preg_replace('/[^0-9]/', '', $telefono);
        return strlen($digitos) === 12 && str_starts_with($digitos, '52') ? substr($digitos, 2) : $digitos;
    }

    public function consultar(string $captura): array
    {
        $numero = strtok($captura, '*');
        $completo = strlen($numero) === 10;
        $longitud = (new Cliente)->getConnection()->getDriverName() === 'sqlite' ? 'LENGTH' : 'LEN';
        $prefiltro = '%'.implode('%', str_split($numero)).'%';
        $query = Cliente::query()->where(function ($query) use ($numero, $completo, $longitud, $prefiltro) {
            foreach (['telefono1', 'telefono2'] as $columna) {
                $sinFormato = $this->columnaSinFormato($columna);
                $query->orWhere(function ($telefono) use ($columna, $sinFormato, $numero, $completo, $longitud, $prefiltro) {
                    // Prefiltro barato antes de normalizar: admite separadores sin
                    // repetir el CASE con todas las sustituciones por cada fila.
                    $telefono->where($columna, 'like', $prefiltro);
                    if ($completo) {
                        $telefono->whereRaw("$sinFormato IN (?, ?)", [$numero, '52'.$numero]);
                        return;
                    }
                    $telefono->where(function ($formas) use ($sinFormato, $numero, $longitud) {
                        $formas->where(function ($nacional) use ($sinFormato, $numero, $longitud) {
                            $nacional->whereRaw("$sinFormato LIKE ?", [$numero.'%']);
                            if (str_starts_with($numero, '52')) $nacional->whereRaw("$longitud($sinFormato) <> 12");
                        })->orWhere(function ($conPrefijo) use ($sinFormato, $numero, $longitud) {
                            $conPrefijo->whereRaw("$longitud($sinFormato) = 12")
                                ->whereRaw("$sinFormato LIKE ?", ['52'.$numero.'%']);
                        });
                    });
                });
            }
        })->orderBy('Nombre')->orderBy('apPaterno')->orderBy('apMaterno')->orderBy('id_Cliente');

        // Con siete a nueve dígitos solo se devuelven diez sugerencias. Con el
        // número completo necesitamos todas sus coincidencias para calcular el sufijo.
        if (!$completo) $query->limit(10);
        $coincidencias = $query->get(['id_Cliente','Nombre','apPaterno','apMaterno','telefono1','telefono2','status','idtarjetaclientefrecuente']);
        $visibles = $coincidencias->take(10);
        $seleccionables = $visibles->isEmpty() ? collect() : ClienteFiltro::aplicarActivos(Cliente::query()->whereIn('id_Cliente', $visibles->pluck('id_Cliente')),
            'status', 'idtarjetaclientefrecuente', incluirSinTarjeta: true)->pluck('id_Cliente')->flip();
        $sufijo = -1;
        if ($completo) {
            foreach ($coincidencias as $cliente) {
                foreach ([$cliente->telefono1, $cliente->telefono2] as $telefono) {
                    if ($this->numeroBase((string) $telefono) !== $numero) continue;
                    preg_match('/(\*+)$/', trim((string) $telefono), $asteriscos);
                    $sufijo = max($sufijo, strlen($asteriscos[1] ?? ''));
                }
            }
        }
        $sugerido = $completo ? $numero.str_repeat('*', $sufijo + 1) : null;
        return [
            'telefono_base'=>$numero,
            'clientes' => $visibles->map(fn (Cliente $cliente) => [
                'id'=>$cliente->getKey(), 'nombre'=>$cliente->nombre_completo,
                'telefono'=>$cliente->telefono1 ?: $cliente->telefono2,
                'telefono1'=>$cliente->telefono1, 'telefono2'=>$cliente->telefono2,
                'estado'=>$cliente->status, 'seleccionable'=>$seleccionables->has($cliente->getKey()),
            ])->values()->all(),
            'total'=>$coincidencias->count(), 'telefono_sugerido'=>$sugerido,
            'limite_alcanzado'=>$sugerido !== null && strlen($sugerido) > self::LONGITUD_MAXIMA,
        ];
    }

    public function crear(array $datos): Cliente
    {
        $telefono = (string) $datos['telefono1'];
        if (strlen($telefono) > self::LONGITUD_MAXIMA || !preg_match('/^[0-9]{10}\**$/D', $telefono)) {
            throw ValidationException::withMessages(['telefono1'=>'Ingresa exactamente 10 dígitos; los asteriscos solo pueden ir al final.']);
        }
        $conexion = (new Cliente)->getConnection();
        return $conexion->transaction(function () use ($conexion, $telefono, $datos) {
            if ($conexion->getDriverName() === 'sqlsrv') {
                // Serializar las altas de este mismo teléfono dentro del CRM.
                $bloqueo = $conexion->selectOne("DECLARE @r int; EXEC @r = sys.sp_getapplock @Resource = ?, @LockMode = 'Exclusive', @LockOwner = 'Transaction', @LockTimeout = 5000; SELECT @r AS resultado;",
                    ['crm:cliente:telefono:'.substr($telefono, 0, 10)], false);
                if (!$bloqueo || (int) $bloqueo->resultado < 0) {
                    throw ValidationException::withMessages(['telefono1'=>'Otro colaborador está registrando este teléfono. Intenta guardar nuevamente.']);
                }
            }
            $consulta = $this->consultar($telefono);
            if ($consulta['limite_alcanzado'] || $telefono !== $consulta['telefono_sugerido']) {
                $mensaje = $consulta['limite_alcanzado']
                    ? 'Este teléfono alcanzó el límite de asteriscos del catálogo. Revisa los clientes existentes antes de continuar.'
                    : ($consulta['total'] > 0
                        ? 'Este teléfono ya está registrado. Revisa los nombres; si es otra persona, utiliza '.$consulta['telefono_sugerido'].'.'
                        : 'Este teléfono aún no está registrado. Captura sus 10 dígitos sin asteriscos.');
                $error = ValidationException::withMessages(['telefono1'=>$mensaje]);
                $error->response = response()->json(['message'=>$mensaje, 'errors'=>$error->errors()] + $consulta, 422);
                throw $error;
            }
            // Mantener la asignación de tarjeta y la transacción existentes.
            return IdTarjeta::crearCliente($datos);
        }, 3);
    }
}
