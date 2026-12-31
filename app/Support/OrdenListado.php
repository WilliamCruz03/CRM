<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\CatAgendaTipo;
use App\Models\Cotizaciones\CatClasificacion;
use App\Models\Cotizaciones\Cotizacion;
use App\Models\PersonalEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrdenListado
{
    private const COLUMNAS = [
        'agenda' => ['fecha' => ['fecha', 'hora'], 'cliente' => [], 'asunto' => ['asunto'], 'tipo' => [], 'estado' => ['estado']],
        'clientes' => ['id' => ['id_Cliente'], 'cliente' => ['Nombre', 'apPaterno', 'apMaterno'], 'contacto' => ['telefono1'], 'direccion' => ['Domicilio'], 'estado' => ['status']],
        'patologias' => ['id' => ['id_patologia'], 'descripcion' => ['descripcion'], 'fecha' => ['fecha_creacion']],
        'intereses' => ['id' => ['id_interes'], 'descripcion' => ['Descripcion'], 'fecha' => ['fecha_creacion']],
        'seguridad' => ['id' => ['id_personal_empresa'], 'nombre' => ['Nombre', 'ApPaterno', 'ApMaterno'], 'usuario' => ['usuario'], 'estado' => ['Activo']],
        'cotizaciones' => ['folio' => ['folio'], 'cliente' => [], 'fecha' => ['fecha_creacion'], 'importe' => ['importe_total'], 'clasificacion' => [], 'certeza' => ['certeza'], 'estado' => ['id_fase']],
        'pedidos' => ['folio' => ['folio_pedido'], 'cotizacion' => [], 'cliente' => [], 'fecha' => ['fecha_pedido'], 'repartidor' => [], 'estado' => ['status']],
    ];

    public static function estado(Request $request, string $modulo): array
    {
        $orden = $request->query('orden');
        $permitidas = self::COLUMNAS[$modulo] ?? [];

        return [
            is_string($orden) && array_key_exists($orden, $permitidas) ? $orden : '',
            $request->query('direccion') === 'desc' ? 'desc' : 'asc',
        ];
    }

    public static function aplicar(Builder $query, Request $request, string $modulo): Builder
    {
        [$orden, $direccion] = self::estado($request, $modulo);
        if ($orden === '') return $query; // Conservar la prioridad y el orden originales al entrar.

        $modelo = $query->getModel();
        $tabla = $modelo->getTable();
        $columnas = self::COLUMNAS[$modulo][$orden];
        $query->reorder();

        // Solo unir catálogos por su clave cuando se ordena por un nombre relacionado.
        // No se ejecuta una consulta adicional ni se multiplican las filas del listado.
        if (in_array($modulo, ['cotizaciones', 'agenda'], true) && $orden === 'cliente') {
            $query->leftJoinSub(self::catalogo(new Cliente, ['id_Cliente as orden_cliente_id', 'Nombre', 'apPaterno', 'apMaterno']), 'orden_cliente', 'orden_cliente.orden_cliente_id', '=', $tabla.'.id_cliente');
            $columnas = ['orden_cliente.Nombre', 'orden_cliente.apPaterno', 'orden_cliente.apMaterno'];
        } elseif ($modulo === 'agenda' && $orden === 'tipo') {
            $query->leftJoinSub(self::catalogo(new CatAgendaTipo, ['id_tipo as orden_tipo_id', 'nombre']), 'orden_tipo', 'orden_tipo.orden_tipo_id', '=', $tabla.'.tipo');
            $columnas = ['orden_tipo.nombre'];
        } elseif ($modulo === 'cotizaciones' && $orden === 'clasificacion') {
            $query->leftJoinSub(self::catalogo(new CatClasificacion, ['id_clasificacion as orden_clasificacion_id', 'clasificacion']), 'orden_clasificacion', 'orden_clasificacion.orden_clasificacion_id', '=', $tabla.'.id_clasificacion');
            $columnas = ['orden_clasificacion.clasificacion'];
        } elseif ($modulo === 'pedidos' && in_array($orden, ['cliente', 'cotizacion'], true)) {
            $query->leftJoinSub(self::catalogo(new Cotizacion, ['id_cotizacion as orden_cotizacion_id', 'id_cliente as orden_cotizacion_cliente', 'folio']), 'orden_cotizacion', 'orden_cotizacion.orden_cotizacion_id', '=', $tabla.'.id_cotizacion');
            if ($orden === 'cotizacion') {
                $columnas = ['orden_cotizacion.folio'];
            } else {
                $query->leftJoinSub(self::catalogo(new Cliente, ['id_Cliente as orden_cliente_id', 'Nombre', 'apPaterno', 'apMaterno']), 'orden_cliente', 'orden_cliente.orden_cliente_id', '=',
                    DB::raw("CASE WHEN {$tabla}.sobre_pedido = 1 THEN {$tabla}.id_cliente ELSE orden_cotizacion.orden_cotizacion_cliente END"));
                $columnas = ['orden_cliente.Nombre', 'orden_cliente.apPaterno', 'orden_cliente.apMaterno'];
            }
        } elseif ($modulo === 'pedidos' && $orden === 'repartidor') {
            $query->leftJoinSub(self::catalogo(new PersonalEmpresa, ['id_personal_empresa as orden_repartidor_id', 'Nombre', 'ApPaterno', 'ApMaterno']), 'orden_repartidor', 'orden_repartidor.orden_repartidor_id', '=', $tabla.'.id_repartidor');
            $columnas = ['orden_repartidor.Nombre', 'orden_repartidor.ApPaterno', 'orden_repartidor.ApMaterno'];
        }

        if (in_array($modulo, ['cotizaciones', 'pedidos', 'agenda'], true) && self::COLUMNAS[$modulo][$orden] === []) {
            $query->select($tabla.'.*');
        }
        foreach ($columnas as $columna) {
            $query->orderBy(str_contains($columna, '.') ? $columna : $tabla.'.'.$columna, $direccion);
        }
        // Desempate estable: evita saltos o repeticiones entre páginas con nombres/fechas iguales.
        if (!in_array($modelo->getKeyName(), $columnas, true)) $query->orderBy($modelo->getQualifiedKeyName());

        return $query;
    }

    private static function catalogo(Model $modelo, array $columnas): QueryBuilder
    {
        $tabla = $modelo->getConnection()->getDatabaseName().'.dbo.'.$modelo->getTable();

        // Proyectar solo claves y nombres: no introducir columnas ambiguas como activo o status.
        return $modelo->getConnection()->table($tabla)->select($columnas);
    }
}
