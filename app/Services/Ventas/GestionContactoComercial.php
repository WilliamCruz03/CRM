<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\CatalogoMaestro;
use App\Models\Cliente;
use App\Models\Sucursal;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class GestionContactoComercial
{
    public const TIPOS = ['recompra' => 'Recompra', 'complementarios' => 'Complementarios', 'general' => 'General'];
    public const RESULTADOS = [
        'pendiente' => 'Pendiente de verificar', 'no_entregado' => 'No entregado',
        'entregado_sin_leer' => 'Entregado, sin leer', 'leido_sin_respuesta' => 'Leído, sin respuesta', 'respondio' => 'Respondió',
    ];
    public const PREFERENCIAS_CLIENTE = [
        'sin_preferencia' => 'Sin preferencia registrada', 'no_contactar' => 'No desea ser contactado',
        'acepta_futuros_contactos' => 'Desea ser contactado nuevamente',
    ];
    private const RESULTADOS_ANTERIORES = [
        'acepta_mensajes' => 'Sí contestó · acepta mensajes', 'contactar_despues' => 'Sí contestó · contactar después',
        'no_respuesta' => 'Sin respuesta', 'interesado' => 'Interesado', 'no_interesado' => 'No interesado', 'no_contactar' => 'No desea ser contactado',
    ];
    public const COLORES_RESULTADO = [
        'pendiente' => 'secondary', 'no_entregado' => 'danger', 'entregado_sin_leer' => 'warning text-dark',
        'leido_sin_respuesta' => 'info text-dark', 'respondio' => 'success',
    ];
    private ?bool $tablasDisponibles = null;

    public function __construct(private readonly PieMensajeContacto $pies) {}

    public function disponible(): bool
    {
        return $this->tablasDisponibles ??= collect([
            'crm_contactos_comerciales', 'crm_contacto_articulos', 'crm_contacto_historial', 'crm_contacto_plantillas',
            'cat_contacto_resultados', 'cat_contacto_preferencias', 'crm_contacto_anotaciones',
        ])->every(fn ($tabla) => Schema::connection('sqlsrv')->hasTable($tabla));
    }

    public function requerirTablas(): void
    {
        abort_unless($this->disponible(), 503, 'Falta ejecutar el script de tablas de Seguimiento comercial.');
    }

    public function estados($ids)
    {
        if (!$this->disponible()) return collect();
        $nombres = $this->nombresResultados();
        return $this->conMarcaContactado(DB::connection('sqlsrv')->table('crm_contactos_comerciales')->whereIn('id_cliente', $ids)
            ->select(['id_cliente', 'estado', 'no_contactar', 'resultado', 'preferencia_contacto']))->get()
            ->each(function ($estado) use ($nombres) { $estado->resultado_nombre = $nombres->get($estado->resultado, $estado->resultado); })
            ->keyBy('id_cliente');
    }

    public function resultados()
    {
        return DB::connection('sqlsrv')->table('cat_contacto_resultados')->where('activo', 1)
            ->whereIn('codigo', array_keys(self::RESULTADOS))->orderBy('orden')->get(['codigo', 'nombre']);
    }

    public function nombresResultados()
    {
        return collect(self::RESULTADOS_ANTERIORES)->merge(DB::connection('sqlsrv')->table('cat_contacto_resultados')->pluck('nombre', 'codigo'));
    }

    public function preferenciasCliente()
    {
        return DB::connection('sqlsrv')->table('cat_contacto_preferencias')->where('activo', 1)
            ->whereIn('codigo', array_keys(self::PREFERENCIAS_CLIENTE))->orderBy('orden')->get(['codigo', 'nombre']);
    }

    public function contacto(int $cliente): ?object
    {
        return $this->disponible() ? $this->conMarcaContactado(DB::connection('sqlsrv')->table('crm_contactos_comerciales')
            ->select('crm_contactos_comerciales.*'))->where('id_cliente', $cliente)->first() : null;
    }

    private function conMarcaContactado($query)
    {
        return $query->selectRaw("CASE WHEN crm_contactos_comerciales.estado = 'confirmado' OR EXISTS (
            SELECT 1 FROM crm_contacto_historial h WHERE h.id_contacto = crm_contactos_comerciales.id
            AND h.evento IN ('envio_confirmado', 'recontacto_iniciado')) THEN 1 ELSE 0 END AS contactado");
    }

    public function puedePreparar(?object $contacto): bool
    {
        return !$contacto || $contacto->preferencia_contacto !== 'no_contactar';
    }

    public function articulos(?object $contacto)
    {
        return $contacto ? DB::connection('sqlsrv')->table('crm_contacto_articulos')->where('id_contacto', $contacto->id)->orderBy('id')->get() : collect();
    }

    public function historial(?object $contacto)
    {
        if (!$contacto) {
            return null;
        }
        $historial = DB::connection('sqlsrv')->table('crm_contacto_historial')->where('id_contacto', $contacto->id)
            ->orderByDesc('registrado_en')->orderByDesc('id')->paginate(10, ['*'], 'historial_page')->withQueryString();
        return $this->identificarColaboradores($historial);
    }

    public function anotaciones(?object $contacto)
    {
        if (!$contacto) return null;
        $anotaciones = DB::connection('sqlsrv')->table('crm_contacto_anotaciones')->where('id_contacto', $contacto->id)
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(10, ['*'], 'anotaciones_page')->withQueryString();
        return $this->identificarColaboradores($anotaciones);
    }

    private function identificarColaboradores($historial)
    {
        $operadores = DB::connection('sqlsrvM')->table('personal_empresa')
            ->whereIn('id_personal_empresa', $historial->getCollection()->pluck('id_colaborador')->unique())
            ->get(['id_personal_empresa', 'Nombre', 'ApPaterno', 'ApMaterno'])->keyBy('id_personal_empresa');
        $sucursales = Sucursal::query()->whereIn('id_sucursal', $historial->getCollection()->pluck('id_sucursal')->unique())
            ->pluck('nombre', 'id_sucursal');
        foreach ($historial as $evento) {
            $operador = $operadores->get($evento->id_colaborador);
            $evento->operador = $operador ? trim($operador->Nombre.' '.$operador->ApPaterno.' '.$operador->ApMaterno) : 'Colaborador #'.$evento->id_colaborador;
            $evento->sucursal = $sucursales->get($evento->id_sucursal, (int) $evento->id_sucursal === 0 ? 'CRM / General' : 'Sucursal #'.$evento->id_sucursal);
        }
        return $historial;
    }

    public function preferencias()
    {
        return Schema::connection('sqlsrv')->hasTable('cat_agenda_tipos')
            ? DB::connection('sqlsrv')->table('cat_agenda_tipos')->where('activo', 1)->orderBy('orden')->get(['id_tipo', 'nombre'])
            : collect();
    }

    public function plantillas()
    {
        return DB::connection('sqlsrv')->table('crm_contacto_plantillas')->where('activo', 1)
            ->get(['id', 'tipo', 'texto', 'nombre'])->keyBy('tipo');
    }

    public function telefonos(Cliente $cliente): array
    {
        $telefonos = [];
        foreach (['telefono1', 'telefono2'] as $campo) {
            $original = trim((string) $cliente->{$campo});
            // WhatsApp recibe solo dígitos, sin el asterisco final usado para
            // distinguir clientes. Conservar el original para mostrarlo y auditarlo.
            $numero = preg_replace('/\D/', '', $original);
            if (strlen($numero) === 10) {
                $numero = '52'.$numero;
            } elseif (!(strlen($numero) === 12 && str_starts_with($numero, '52'))
                && !(str_starts_with($original, '+') && strlen($numero) >= 8 && strlen($numero) <= 15)) {
                continue;
            }
            if (!preg_match('/^[1-9][0-9]{7,14}$/', $numero) || preg_match('/^0+$/', preg_replace('/\D/', '', $original))) {
                continue;
            }
            $telefonos[$campo] = ['original' => $original, 'numero' => $numero];
        }
        return $telefonos;
    }

    private function conBloqueo(int $cliente, callable $accion)
    {
        $this->requerirTablas();
        $db = DB::connection('sqlsrv');
        return $db->transaction(function () use ($db, $cliente, $accion) {
            if ($db->getDriverName() === 'sqlsrv') {
                // Serializa incluso el primer registro, cuando todavía no existe fila.
                $lock = $db->selectOne("DECLARE @r int; EXEC @r = sys.sp_getapplock @Resource = ?, @LockMode = 'Exclusive', @LockOwner = 'Transaction', @LockTimeout = 5000; SELECT @r AS resultado;", ['crm:contacto-comercial:'.$cliente], false);
                if (!$lock || (int) $lock->resultado < 0) {
                    throw ValidationException::withMessages(['contacto' => 'Otro colaborador está trabajando con este cliente. Intenta de nuevo.']);
                }
            }
            $contacto = $this->conMarcaContactado($db->table('crm_contactos_comerciales')->select('crm_contactos_comerciales.*'))
                ->where('id_cliente', $cliente)->lockForUpdate()->first();
            return $accion($db, $contacto);
        }, 3);
    }

    private function validarVersion(?object $contacto, int $version): void
    {
        if ((int) ($contacto->version ?? 0) !== $version) {
            throw ValidationException::withMessages(['version' => 'La gestión cambió desde otra ventana o por otro colaborador. Recarga la ficha antes de continuar.']);
        }
    }

    private function hayCambios(object $actual, array $propuestos): bool
    {
        // SQL Server puede devolver IDs y bits como strings. Comparar su valor,
        // sin incluir fechas o versión, que solo cambian después de esta decisión.
        $ids = ['preparado_por', 'id_plantilla', 'id_preferencia'];
        foreach ($propuestos as $campo => $valor) {
            $anterior = $actual->{$campo} ?? null;
            if (in_array($campo, $ids, true)) {
                $anterior = $anterior === null || $anterior === '' ? null : (int) $anterior;
                $valor = $valor === null || $valor === '' ? null : (int) $valor;
            } elseif ($campo === 'no_contactar') {
                $anterior = (bool) $anterior;
                $valor = (bool) $valor;
            }
            // No recortar ni normalizar el mensaje: los espacios editados cuentan.
            if ($anterior !== $valor) return true;
        }
        return false;
    }

    private function articulosComparables($articulos): array
    {
        // El orden de lectura de SQL no implica un cambio en los artículos.
        return collect($articulos)->map(fn ($articulo) => [
            'ean' => (string) ($articulo->ean ?? $articulo->EAN),
            'descripcion' => trim((string) $articulo->descripcion),
        ])->sort(fn ($a, $b) => strcmp($a['ean'], $b['ean']))->values()->all();
    }

    private function borradorSinCambios($db, object $contacto, array $cambios, $articulos, array $compuesto): bool
    {
        if ($this->hayCambios($contacto, $cambios)) return false;
        $guardados = $db->table('crm_contacto_articulos')->where('id_contacto', $contacto->id)->get(['ean', 'descripcion']);
        if ($this->articulosComparables($guardados) !== $this->articulosComparables($articulos)) return false;

        // La sucursal elegida por CRM y el pie se conservan en el último borrador,
        // no en id_sucursal de la tabla principal (que identifica el origen).
        $detalle = $db->table('crm_contacto_historial')->where('id_contacto', $contacto->id)
            ->where('evento', 'borrador_guardado')->orderByDesc('id')->value('detalle');
        if ($detalle === null) return false; // Conservar la primera evidencia del borrador.
        $contexto = json_decode($detalle, true);
        if (!is_array($contexto)) return false;
        $sucursal = $contexto['id_sucursal_mensaje'] ?? $contacto->id_sucursal;
        $pie = $contexto['id_pie_mensaje'] ?? null;
        return (int) $sucursal === (int) $compuesto['id_sucursal_mensaje']
            && ($pie === null ? null : (int) $pie) === ($compuesto['id_pie_mensaje'] === null ? null : (int) $compuesto['id_pie_mensaje']);
    }

    private function registrarEvento($db, object $contacto, Authenticatable $usuario, string $evento, array $contexto = []): void
    {
        $articulos = $db->table('crm_contacto_articulos')->where('id_contacto', $contacto->id)->get(['ean', 'descripcion']);
        $db->table('crm_contacto_historial')->insert([
            'id_contacto' => $contacto->id, 'id_colaborador' => $usuario->getAuthIdentifier(),
            'id_sucursal' => (int) ($usuario->sucursal_asignada ?? 0), 'evento' => $evento,
            'resultado' => $contacto->resultado, 'registrado_en' => now(),
            'detalle' => json_encode(['tipo' => $contacto->tipo, 'telefono' => $contacto->telefono_original,
                'mensaje' => $contacto->mensaje, 'id_preferencia' => $contacto->id_preferencia,
                'estado' => $contacto->estado, 'envio_confirmado_en' => $contacto->envio_confirmado_en,
                'confirmado_por' => $contacto->confirmado_por, 'preparado_por' => $contacto->preparado_por,
                'id_plantilla' => $contacto->id_plantilla,
                'no_contactar' => (bool) $contacto->no_contactar, 'preferencia_contacto' => $contacto->preferencia_contacto, 'articulos' => $articulos] + $contexto, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    private function nuevo(Cliente $cliente, Authenticatable $usuario): array
    {
        return ['id_cliente' => $cliente->id_Cliente, 'creado_por' => $usuario->getAuthIdentifier(),
            'id_sucursal' => (int) ($usuario->sucursal_asignada ?? 0), 'estado' => 'borrador', 'resultado' => 'pendiente',
            'no_contactar' => false, 'preferencia_contacto' => 'sin_preferencia', 'version' => 1, 'creado_en' => now(), 'actualizado_en' => now()];
    }

    public function preparar(Cliente $cliente, Authenticatable $usuario, array $datos): object
    {
        $tipo = $datos['tipo'];
        $codigos = collect($datos['articulos'] ?? [])->unique()->values();
        if (($tipo === 'recompra' && $codigos->count() !== 1) || ($tipo === 'complementarios' && $codigos->isEmpty())) {
            throw ValidationException::withMessages(['articulos' => $tipo === 'recompra' ? 'Selecciona exactamente un artículo para recompra.' : 'Selecciona al menos un artículo complementario.']);
        }
        $sucursal = (new InventarioContactoComercial)->sucursal($usuario, isset($datos['id_sucursal_mensaje']) ? (int) $datos['id_sucursal_mensaje'] : null);
        $articulos = $codigos->isEmpty() ? collect() : CatalogoMaestro::query()->whereIn('EAN', $codigos)
            ->select('EAN')->selectRaw('MAX(descripcion) AS descripcion')->groupBy('EAN')->get();
        if ($articulos->count() !== $codigos->count()) {
            throw ValidationException::withMessages(['articulos' => 'Alguno de los artículos ya no existe en el catálogo. Revisa la selección.']);
        }
        if ($codigos->isNotEmpty()) {
            $conInventario = InventarioContactoComercial::aplicar(CatalogoMaestro::query(), 'catalogo_maestro.EAN', $sucursal)
                ->whereIn('EAN', $codigos)->distinct()->pluck('EAN');
            $agotados = $codigos->diff($conInventario);
            // El historial permite ofrecer recompra aunque hoy no haya stock.
            // Los demás artículos conservan el requisito de inventario del buscador.
            $comprados = (new ComprasSeguimientoComercial)->codigosComprados($cliente, $agotados, now());
            if ($agotados->diff($comprados)->isNotEmpty()) {
                throw ValidationException::withMessages(['articulos' => 'Los artículos sin inventario deben pertenecer al historial de compras de este cliente desde 2025.']);
            }
        }
        $porCodigo = $articulos->keyBy('EAN');
        $articulos = $codigos->map(fn ($codigo) => $porCodigo->get($codigo));
        $telefono = $this->telefonos($cliente)[$datos['telefono_campo']] ?? null;
        if (!$telefono) {
            throw ValidationException::withMessages(['telefono_campo' => 'Selecciona un teléfono válido registrado en el cliente.']);
        }
        // Conservar el cuerpo editado; únicamente el pie se compone en el servidor.
        $compuesto = $this->pies->componer($usuario, $datos);
        $mensaje = $compuesto['mensaje'];
        $base = $datos['mensaje_base'];
        if (trim($base) === '') {
            throw ValidationException::withMessages(['mensaje_base' => 'El mensaje final no puede quedar vacío.']);
        }
        if (mb_strlen($mensaje) > 3000) {
            throw ValidationException::withMessages(['mensaje_base' => 'El mensaje final no puede superar los 3000 caracteres.']);
        }
        $plantilla = empty($datos['id_plantilla']) ? null : DB::connection('sqlsrv')->table('crm_contacto_plantillas')
            ->where('id', $datos['id_plantilla'])->where('tipo', $tipo)->where('activo', 1)->first();
        if (!empty($datos['id_plantilla']) && !$plantilla) {
            throw ValidationException::withMessages(['id_plantilla' => 'La plantilla cambió o se desactivó. Recarga la página.']);
        }
        $this->validarPreferencia($datos['id_preferencia'] ?? null);

        return $this->conBloqueo((int) $cliente->id_Cliente, function ($db, $contacto) use ($cliente, $usuario, $datos, $tipo, $telefono, $mensaje, $base, $plantilla, $articulos, $compuesto) {
            if (!$this->puedePreparar($contacto)) {
                throw ValidationException::withMessages(['contacto' => 'Este cliente tiene la preferencia No desea ser contactado. Actualízala antes de preparar otro mensaje.']);
            }
            $this->validarVersion($contacto, (int) $datos['version']);
            $nuevoContacto = $contacto && $contacto->estado === 'confirmado';
            $cambios = ['preparado_por' => $usuario->getAuthIdentifier(), 'tipo' => $tipo, 'id_plantilla' => $plantilla->id ?? null,
                'telefono_campo' => $datos['telefono_campo'], 'telefono_original' => $telefono['original'], 'telefono_destino' => $telefono['numero'],
                'mensaje' => $mensaje, 'mensaje_base' => $base, 'id_preferencia' => $datos['id_preferencia'] ?? null];
            if ($contacto && !$nuevoContacto && $this->borradorSinCambios($db, $contacto, $cambios, $articulos, $compuesto)) {
                $contacto->pie_mensaje = $compuesto['pie'];
                return $contacto;
            }
            if ($nuevoContacto) {
                // Otro ciclo es un evento real aunque reutilice el mismo texto.
                // Conservar el cierre anterior antes de reemplazar sus datos.
                $this->registrarEvento($db, $contacto, $usuario, 'recontacto_iniciado');
            }
            $cambios += ['actualizado_en' => now(), 'version' => (int) ($contacto->version ?? 0) + 1];
            if ($nuevoContacto) {
                $cambios += ['estado' => 'borrador', 'resultado' => 'pendiente', 'confirmado_por' => null, 'envio_confirmado_en' => null];
            }
            if ($contacto) {
                $db->table('crm_contactos_comerciales')->where('id', $contacto->id)->update($cambios);
                $id = $contacto->id;
            } else {
                $id = $db->table('crm_contactos_comerciales')->insertGetId(array_merge($this->nuevo($cliente, $usuario), $cambios));
            }
            $db->table('crm_contacto_articulos')->where('id_contacto', $id)->delete();
            foreach ($articulos as $articulo) {
                $db->table('crm_contacto_articulos')->insert(['id_contacto' => $id, 'ean' => $articulo->EAN, 'descripcion' => trim((string) $articulo->descripcion)]);
            }
            $contacto = $db->table('crm_contactos_comerciales')->find($id);
            $this->registrarEvento($db, $contacto, $usuario, 'borrador_guardado', [
                'id_sucursal_mensaje' => $compuesto['id_sucursal_mensaje'], 'id_pie_mensaje' => $compuesto['id_pie_mensaje'],
            ]);
            $contacto->pie_mensaje = $compuesto['pie'];
            return $contacto;
        });
    }

    public function confirmar(Cliente $cliente, Authenticatable $usuario, int $version): object
    {
        return $this->conBloqueo((int) $cliente->id_Cliente, function ($db, $contacto) use ($usuario, $version) {
            if ($contacto && $contacto->estado === 'confirmado') {
                return $contacto; // Reintentar una confirmación no duplica el historial.
            }
            if (!$contacto || !$this->puedePreparar($contacto) || !$contacto->mensaje || !$contacto->telefono_destino) {
                throw ValidationException::withMessages(['contacto' => 'No hay un mensaje preparado para confirmar o el cliente no desea contacto.']);
            }
            $this->validarVersion($contacto, $version);
            if ((int) $contacto->preparado_por !== (int) $usuario->getAuthIdentifier()) {
                throw ValidationException::withMessages(['contacto' => 'Solo quien preparó el mensaje puede confirmar este envío.']);
            }
            $db->table('crm_contactos_comerciales')->where('id', $contacto->id)->update([
                'estado' => 'confirmado', 'confirmado_por' => $usuario->getAuthIdentifier(),
                'envio_confirmado_en' => now(), 'actualizado_en' => now(), 'version' => $contacto->version + 1,
            ]);
            $contacto = $db->table('crm_contactos_comerciales')->find($contacto->id);
            $this->registrarEvento($db, $contacto, $usuario, 'envio_confirmado');
            return $contacto;
        });
    }

    private function validarPreferencia($id): void
    {
        if ($id && !$this->preferencias()->contains('id_tipo', (int) $id)) {
            throw ValidationException::withMessages(['id_preferencia' => 'Selecciona una preferencia válida del listado.']);
        }
    }

    public function resultado(Cliente $cliente, Authenticatable $usuario, array $datos): object
    {
        $this->requerirTablas();
        $this->validarPreferencia($datos['id_preferencia'] ?? null);
        if (!$this->resultados()->contains('codigo', $datos['resultado'])) {
            throw ValidationException::withMessages(['resultado' => 'Selecciona un resultado activo del listado.']);
        }
        if (isset($datos['preferencia_contacto']) && !$this->preferenciasCliente()->contains('codigo', $datos['preferencia_contacto'])) {
            throw ValidationException::withMessages(['preferencia_contacto' => 'Selecciona una preferencia válida del listado.']);
        }
        return $this->conBloqueo((int) $cliente->id_Cliente, function ($db, $contacto) use ($cliente, $usuario, $datos) {
            $this->validarVersion($contacto, (int) $datos['version']);
            // Antes de confirmar un envío no se puede registrar entrega, lectura ni respuesta.
            if ((!$contacto || $contacto->estado !== 'confirmado') && $datos['resultado'] !== 'pendiente') {
                throw ValidationException::withMessages(['resultado' => 'Confirma primero el envío para registrar una respuesta.']);
            }
            $preferencia = $datos['preferencia_contacto'] ?? ($contacto->preferencia_contacto ?? 'sin_preferencia');
            $noContactar = $preferencia === 'no_contactar';
            $cambios = ['resultado' => $datos['resultado'],
                'id_preferencia' => array_key_exists('id_preferencia', $datos) ? $datos['id_preferencia'] : ($contacto->id_preferencia ?? null),
                'preferencia_contacto' => $noContactar ? 'no_contactar' : $preferencia,
                'no_contactar' => $noContactar];
            if ($contacto && !$this->hayCambios($contacto, $cambios)) return $contacto;
            $cambios += ['actualizado_en' => now(), 'version' => (int) ($contacto->version ?? 0) + 1];
            if ($contacto) {
                $db->table('crm_contactos_comerciales')->where('id', $contacto->id)->update($cambios);
                $id = $contacto->id;
            } else {
                $id = $db->table('crm_contactos_comerciales')->insertGetId(array_merge($this->nuevo($cliente, $usuario), $cambios));
            }
            $contacto = $db->table('crm_contactos_comerciales')->find($id);
            $this->registrarEvento($db, $contacto, $usuario, 'resultado_actualizado');
            return $contacto;
        });
    }
    public function anotar(Cliente $cliente, Authenticatable $usuario, string $texto): void
    {
        $this->conBloqueo((int) $cliente->id_Cliente, function ($db, $contacto) use ($cliente, $usuario, $texto) {
            if (!$contacto) {
                // Contenedor del cliente, sin preparar un mensaje ni modificar el estado comercial.
                $id = $db->table('crm_contactos_comerciales')->insertGetId(array_merge($this->nuevo($cliente, $usuario), ['version' => 0]));
            } else $id = $contacto->id;
            $db->table('crm_contacto_anotaciones')->insert([
                'id_contacto' => $id, 'anotacion' => $texto, 'id_colaborador' => $usuario->getAuthIdentifier(),
                'id_sucursal' => (int) ($usuario->sucursal_asignada ?? 0), 'created_at' => now(),
            ]);
        });
    }

}
