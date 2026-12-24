<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Sucursal;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PieMensajeContacto
{
    public function configuracion(): array
    {
        $disponible = Schema::connection('sqlsrv')->hasTable('crm_contacto_pies_mensaje');
        $fila = $disponible ? DB::connection('sqlsrv')->table('crm_contacto_pies_mensaje')
            ->orderByDesc('activo')->orderByDesc('id')->first() : null;
        $datos = ['id' => $fila->id ?? null, 'mensaje' => (string) ($fila->mensaje ?? ''), 'activo' => (bool) ($fila->activo ?? false)];
        return $datos + ['disponible' => $fila !== null, 'version' => hash('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))];
    }

    public function sucursales()
    {
        return Sucursal::query()->activas()->where('id_sucursal', '<>', 9)->orderBy('id_sucursal')->get(['id_sucursal', 'nombre']);
    }

    public function nombreColaborador(Authenticatable $usuario): string
    {
        $nombre = trim((string) ($usuario->nombre_completo ?? ''));
        if ($nombre !== '') return $nombre;
        $persona = DB::connection('sqlsrvM')->table('personal_empresa')->where('id_personal_empresa', $usuario->getAuthIdentifier())
            ->first(['Nombre', 'ApPaterno', 'ApMaterno']);
        return $persona ? trim($persona->Nombre.' '.$persona->ApPaterno.' '.$persona->ApMaterno) : '';
    }

    public function sucursalAnterior(?object $contacto): ?int
    {
        if (!$contacto) return null;
        $detalle = DB::connection('sqlsrv')->table('crm_contacto_historial')->where('id_contacto', $contacto->id)
            ->where('evento', 'borrador_guardado')->orderByDesc('id')->value('detalle');
        $datos = json_decode($detalle ?? '{}', true);
        return isset($datos['id_sucursal_mensaje']) ? (int) $datos['id_sucursal_mensaje'] : null;
    }

    public function componer(Authenticatable $usuario, array $datos): array
    {
        $asignada = (int) ($usuario->sucursal_asignada ?? 0);
        $id = $asignada === 0 ? (int) ($datos['id_sucursal_mensaje'] ?? 0) : $asignada;
        $sucursal = $this->sucursales()->firstWhere('id_sucursal', $id);
        if (!$sucursal) {
            throw ValidationException::withMessages(['id_sucursal_mensaje' => $asignada === 0
                ? 'Selecciona una sucursal activa para el mensaje.' : 'Tu sucursal asignada no está disponible. Solicita su revisión.']);
        }
        $config = $this->configuracion();
        if (isset($datos['pie_version']) && !hash_equals($config['version'], $datos['pie_version'])) {
            throw ValidationException::withMessages(['pie_version' => 'La configuración del pie cambió. Recarga la página y revisa el mensaje antes de continuar.']);
        }
        $pie = '';
        if ($config['activo']) {
            $nombre = $this->nombreColaborador($usuario);
            if ($nombre === '') throw ValidationException::withMessages(['pie' => 'No se pudo identificar el nombre del colaborador. Solicita su revisión.']);
            $pie = trim(strtr($config['mensaje'], ['{nombre}' => $nombre, '{sucursal}' => trim($sucursal->nombre)]));
        }
        $mensaje = $datos['mensaje_base'].($pie !== '' ? "\n\n".$pie : '');
        if (mb_strlen($mensaje) > 3000) {
            throw ValidationException::withMessages(['mensaje_base' => 'El mensaje completo, incluido el pie, no puede superar los 3000 caracteres.']);
        }
        return ['mensaje' => $mensaje, 'pie' => $pie, 'id_sucursal_mensaje' => $id, 'id_pie_mensaje' => $config['activo'] ? $config['id'] : null];
    }

    public function activar(Authenticatable $usuario, bool $activo): array
    {
        abort_unless(in_array($usuario->sucursal_asignada, [0, '0'], true), 403);
        if (!$this->configuracion()['disponible']) {
            throw ValidationException::withMessages(['activo' => 'Falta ejecutar el script del pie de mensaje.']);
        }
        DB::connection('sqlsrv')->transaction(function () use ($activo) {
            $tabla = DB::connection('sqlsrv')->table('crm_contacto_pies_mensaje');
            $fila = (clone $tabla)->orderByDesc('activo')->orderByDesc('id')->lockForUpdate()->first();
            $tabla->update(['activo' => false]);
            if ($activo) DB::connection('sqlsrv')->table('crm_contacto_pies_mensaje')->where('id', $fila->id)->update(['activo' => true]);
        });
        return $this->configuracion();
    }
}
