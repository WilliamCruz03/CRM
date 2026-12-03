<?php

namespace App\Models\Cotizaciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class MensajeTicketSobrePedido extends Model
{
    protected $table = 'dbo.crm_mensajes_ticket_sobre_pedido';
    protected $primaryKey = 'id_mensaje';
    public $timestamps = false;

    public function scopeVigentes(Builder $query, string $fecha): Builder
    {
        return $query
            ->where('activo', true)
            ->where('fecha_inicio', '<=', $fecha);
    }

    public static function mensajeVigente(string $fecha): ?string
    {
        return self::query()->vigentes($fecha)
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id_mensaje')
            ->value('mensaje');
    }
}
