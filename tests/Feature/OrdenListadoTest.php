<?php

namespace Tests\Feature;

use App\Http\Controllers\ClienteController;
use App\Http\Controllers\EnfermedadController;
use App\Http\Controllers\InteresController;
use App\Http\Controllers\PermisoController;
use App\Http\Controllers\UsuarioController;
use App\Models\Cliente;
use App\Models\AgendaContacto\AgendaContacto;
use App\Models\Cotizaciones\Cotizacion;
use App\Models\Pedidos\OrdenPedido;
use App\Support\OrdenListado;
use App\Support\ClienteFiltro;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrdenListadoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlsrv', 'session.driver' => 'array']);
        foreach (['sqlsrv', 'sqlsrvM'] as $conexion) {
            config(['database.connections.'.$conexion => ['driver' => 'sqlite', 'database' => ':memory:']]);
            DB::purge($conexion);
        }
        auth()->setUser(new class(['id' => 1]) extends GenericUser {
            public function puede(...$argumentos): bool { return true; }
        });
        DB::connection('sqlsrvM')->getSchemaBuilder()->create('catalogo_cliente_maestro', function (Blueprint $t) {
            $t->integer('id_Cliente')->primary();
            $t->string('idtarjetaclientefrecuente')->nullable();
            foreach (['Nombre', 'apPaterno', 'apMaterno', 'titulo', 'telefono1', 'telefono2', 'email1', 'Domicilio', 'status'] as $columna) $t->string($columna)->nullable();
        });
        DB::connection('sqlsrvM')->getSchemaBuilder()->create('crm_cat_intereses', function (Blueprint $t) {
            $t->integer('id_interes')->primary(); $t->string('Descripcion');
        });
        DB::connection('sqlsrv')->getSchemaBuilder()->create('crm_patologia_asociada', function (Blueprint $t) {
            $t->increments('id_patologia_asociada'); $t->integer('id_cliente_maestro'); $t->string('patologia'); $t->boolean('status');
        });
        DB::connection('sqlsrv')->getSchemaBuilder()->create('crm_cliente_intereses', function (Blueprint $t) {
            $t->integer('id_cliente'); $t->integer('id_interes'); $t->boolean('activo');
        });
    }

    private function peticion(array $parametros): Request
    {
        $request = Request::create('/clientes', 'GET', $parametros, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->app->instance('request', $request);
        return $request;
    }

    public function test_columna_y_direccion_solo_admiten_la_lista_permitida(): void
    {
        $request = $this->peticion(['orden' => 'Nombre; DROP TABLE clientes', 'direccion' => 'desc;--']);
        $query = Cliente::query()->where('status', 'CLIENTE')->orderBy('id_Cliente');
        $original = $query->toSql();
        OrdenListado::aplicar($query, $request, 'clientes');
        $this->assertSame($original, $query->toSql());
        $this->assertSame(['', 'asc'], OrdenListado::estado($request, 'clientes'));
        $this->assertSame(['', 'asc'], OrdenListado::estado($this->peticion(['orden' => ['id'], 'direccion' => ['desc']]), 'clientes'));
    }

    public function test_el_orden_es_global_y_la_paginacion_tiene_desempate_estable(): void
    {
        foreach (range(1, 40) as $id) {
            DB::connection('sqlsrvM')->table('catalogo_cliente_maestro')->insert([
                'id_Cliente' => $id, 'Nombre' => 'CLIENTE '.str_pad((string) (41 - $id), 2, '0', STR_PAD_LEFT), 'status' => 'CLIENTE',
            ]);
        }
        $request = $this->peticion(['orden' => 'cliente', 'direccion' => 'asc']);
        $query = OrdenListado::aplicar(Cliente::activos()->orderByDesc('id_Cliente'), $request, 'clientes');
        $pagina1 = (clone $query)->paginate(15, ['*'], 'page', 1);
        $pagina2 = (clone $query)->paginate(15, ['*'], 'page', 2);
        $this->assertSame('CLIENTE 01', $pagina1->first()->Nombre);
        $this->assertSame('CLIENTE 16', $pagina2->first()->Nombre);
        $this->assertSame(40, $pagina1->total());
        $this->assertSame(15, $pagina1->count());
        $this->assertEmpty(array_intersect($pagina1->pluck('id_Cliente')->all(), $pagina2->pluck('id_Cliente')->all()));
    }

    public function test_los_ids_se_ordenan_numericamente_y_los_filtros_no_se_quitan(): void
    {
        foreach ([2, 10, 3] as $id) DB::connection('sqlsrvM')->table('catalogo_cliente_maestro')->insert(['id_Cliente' => $id, 'Nombre' => 'MISMO NOMBRE', 'status' => 'CLIENTE']);
        DB::connection('sqlsrvM')->table('catalogo_cliente_maestro')->insert(['id_Cliente' => 1, 'Nombre' => 'BAJA', 'status' => 'BAJA']);
        $query = Cliente::activos();
        $where = $query->getQuery()->wheres;
        OrdenListado::aplicar($query, $this->peticion(['orden' => 'id', 'direccion' => 'asc']), 'clientes');
        $this->assertSame($where, $query->getQuery()->wheres);
        $this->assertSame([2, 3, 10], $query->pluck('id_Cliente')->all());
        $duplicados = OrdenListado::aplicar(Cliente::activos(), $this->peticion(['orden' => 'cliente']), 'clientes')->pluck('id_Cliente')->all();
        $this->assertSame([2, 3, 10], $duplicados);
    }

    public function test_ajax_de_clientes_agrupa_relaciones_y_no_carga_catalogos_del_formulario(): void
    {
        DB::connection('sqlsrvM')->table('crm_cat_intereses')->insert(['id_interes' => 1, 'Descripcion' => 'CUIDADO PERSONAL']);
        foreach (range(1, 40) as $id) {
            DB::connection('sqlsrvM')->table('catalogo_cliente_maestro')->insert(['id_Cliente' => $id, 'Nombre' => 'CLIENTE '.str_pad((string) $id, 2, '0', STR_PAD_LEFT), 'status' => 'CLIENTE']);
            DB::connection('sqlsrv')->table('crm_patologia_asociada')->insert(['id_cliente_maestro' => $id, 'patologia' => 'DIABETES', 'status' => 1]);
            DB::connection('sqlsrv')->table('crm_cliente_intereses')->insert(['id_cliente' => $id, 'id_interes' => 1, 'activo' => 1]);
        }
        foreach (['sqlsrv', 'sqlsrvM'] as $conexion) { DB::connection($conexion)->enableQueryLog(); DB::connection($conexion)->flushQueryLog(); }
        $respuesta = (new ClienteController)->index($this->peticion(['orden' => 'id', 'direccion' => 'desc', 'per_page' => 20]));
        $datos = $respuesta->getData(true);
        $this->assertStringContainsString('CLIENTE 40', $datos['html']);
        $this->assertStringNotContainsString('CLIENTE 01', $datos['html']);
        $this->assertStringContainsString('DIABETES', $datos['html']);
        $this->assertStringContainsString('CUIDADO PERSONAL', $datos['html']);
        $this->assertStringContainsString('data-orden-listado="cliente"', $datos['html']);
        $this->assertStringContainsString('direccion=desc', $datos['html']);
        $consultas = count(DB::connection('sqlsrv')->getQueryLog()) + count(DB::connection('sqlsrvM')->getQueryLog());
        $this->assertLessThanOrEqual(5, $consultas, 'Cargar 20 clientes no debe ejecutar una consulta de relaciones por fila.');
    }

    public function test_busqueda_ordenada_mantiene_solo_clientes_y_prospectos(): void
    {
        foreach (['CLIENTE', 'PROSPECTO', 'BAJA', 'BLOQUEADO'] as $indice => $status) {
            DB::connection('sqlsrvM')->table('catalogo_cliente_maestro')->insert([
                'id_Cliente' => $indice + 1, 'Nombre' => 'PRUEBA', 'apPaterno' => $status, 'status' => $status,
            ]);
        }
        $html = (new ClienteController)->index($this->peticion(['q' => 'PRUEBA', 'orden' => 'cliente']))->getData(true)['html'];
        $this->assertStringContainsString('PRUEBA CLIENTE', $html);
        $this->assertStringContainsString('PRUEBA PROSPECTO', $html);
        $this->assertStringNotContainsString('PRUEBA BAJA', $html);
        $this->assertStringNotContainsString('PRUEBA BLOQUEADO', $html);
    }

    public function test_listado_y_buscador_excluyen_tarjetas_del_support_sin_ocultar_clientes_sin_tarjeta(): void
    {
        $casos = [
            [1, 'VISIBLE', 'CLIENTE', '0000000030000'],
            [2, 'EXCLUIDO UNO', 'CLIENTE', ClienteFiltro::IDS_EXCLUIDOS[0]],
            [3, 'EXCLUIDO DOS', 'PROSPECTO', ClienteFiltro::IDS_EXCLUIDOS[1]],
            [4, 'SIN TARJETA', 'PROSPECTO', null],
            [5, 'BLOQUEADO', 'BLOQUEADO', '0000000030001'],
            [6, 'BAJA', 'BAJA', '0000000030002'],
        ];
        foreach ($casos as [$id, $apellido, $status, $tarjeta]) {
            DB::connection('sqlsrvM')->table('catalogo_cliente_maestro')->insert([
                'id_Cliente' => $id, 'Nombre' => 'PRUEBA', 'apPaterno' => $apellido,
                'status' => $status, 'idtarjetaclientefrecuente' => $tarjeta,
            ]);
        }
        $controller = new ClienteController;
        foreach ([[], ['q' => 'PRUEBA', 'orden' => 'cliente', 'direccion' => 'desc']] as $parametros) {
            $html = $controller->index($this->peticion($parametros))->getData(true)['html'];
            $this->assertStringContainsString('PRUEBA VISIBLE', $html);
            $this->assertStringContainsString('PRUEBA SIN TARJETA', $html);
            foreach (['EXCLUIDO UNO', 'EXCLUIDO DOS', 'BLOQUEADO', 'BAJA'] as $oculto) {
                $this->assertStringNotContainsString('PRUEBA '.$oculto, $html);
            }
        }
        $datos = $controller->search($this->peticion(['q' => 'PRUEBA']))->getData(true);
        $this->assertTrue($datos['success']);
        $this->assertEqualsCanonicalizing([1, 4], array_column($datos['data'], 'id_Cliente'));
    }

    public function test_ordenes_relacionados_compilan_para_sql_server_sin_consultas_extra(): void
    {
        foreach (['sqlsrv' => 'fp_central_crm', 'sqlsrvM' => 'fp_central_matriz'] as $conexion => $base) {
            config(['database.connections.'.$conexion => ['driver' => 'sqlsrv', 'database' => $base]]);
            DB::purge($conexion);
            DB::connection($conexion)->beforeExecuting(function () { $this->fail('Construir el orden no debe consultar la base de datos.'); });
        }
        foreach ([['cotizaciones', 'cliente'], ['cotizaciones', 'clasificacion'], ['pedidos', 'cliente'], ['pedidos', 'cotizacion'], ['pedidos', 'repartidor'], ['agenda', 'cliente'], ['agenda', 'tipo']] as [$modulo, $orden]) {
            $query = match ($modulo) {
                'pedidos' => OrdenPedido::query(),
                'agenda' => AgendaContacto::query(),
                default => Cotizacion::query(),
            };
            $query->where('activo', 1);
            $filtros = $query->getQuery()->wheres;
            OrdenListado::aplicar($query, $this->peticion(['orden' => $orden, 'direccion' => 'desc']), $modulo);
            $sql = $query->toSql();
            $this->assertStringContainsString('left join (select', $sql);
            $this->assertStringContainsString('desc', $sql);
            $this->assertStringContainsString('where [activo] = ?', $sql);
            $this->assertSame($filtros, $query->getQuery()->wheres);
            $this->assertSame([1], $query->getBindings());
        }
    }

    public function test_seguridad_conserva_busqueda_y_filtro_de_activos_al_ordenar(): void
    {
        DB::connection('sqlsrvM')->getSchemaBuilder()->create('personal_empresa', function (Blueprint $t) {
            $t->integer('id_personal_empresa')->primary(); $t->boolean('Activo');
            foreach (['Nombre', 'ApPaterno', 'ApMaterno', 'usuario', 'TelefonoMovil', 'TelefonoFijo', 'contacto'] as $campo) $t->string($campo)->nullable();
        });
        foreach ([[1, 'ZETA', 'zeta', 1], [2, 'ALFA', 'alfa', 1], [3, 'INACTIVO', 'inactivo', 0]] as [$id, $apellido, $usuario, $activo]) {
            DB::connection('sqlsrvM')->table('personal_empresa')->insert(['id_personal_empresa' => $id, 'Nombre' => 'ANA', 'ApPaterno' => $apellido, 'usuario' => $usuario, 'Activo' => $activo]);
        }
        $parametros = ['q' => 'ANA', 'orden' => 'usuario', 'direccion' => 'asc'];
        $html = (new UsuarioController)->index($this->peticion($parametros))->getData(true)['html'];
        $this->assertLessThan(strpos($html, 'ANA ZETA'), strpos($html, 'ANA ALFA'));
        $this->assertStringNotContainsString('ANA INACTIVO', $html);
        $html = (new UsuarioController)->index($this->peticion($parametros + ['inactivos' => 1]))->getData(true)['html'];
        $this->assertStringContainsString('ANA INACTIVO', $html);
        $this->assertStringNotContainsString('ANA ALFA', $html);
        $html = (new PermisoController)->index($this->peticion($parametros + ['inactivos' => 1]))->getData(true)['html'];
        $this->assertStringContainsString('ANA ALFA', $html);
        $this->assertStringNotContainsString('ANA INACTIVO', $html);
    }

    public function test_catalogos_ordenan_fechas_e_ids_reales_en_el_listado_filtrado(): void
    {
        DB::connection('sqlsrvM')->getSchemaBuilder()->create('crm_cat_patologias', function (Blueprint $t) {
            $t->integer('id_patologia')->primary(); $t->string('descripcion'); $t->dateTime('fecha_creacion');
        });
        DB::connection('sqlsrvM')->getSchemaBuilder()->table('crm_cat_intereses', fn (Blueprint $t) => $t->dateTime('fecha_creacion')->nullable());
        foreach ([[2, 'PRUEBA NUEVA', '2026-11-01'], [10, 'PRUEBA ANTERIOR', '2025-12-01'], [20, 'OTRO', '2027-01-01']] as [$id, $descripcion, $fecha]) {
            DB::connection('sqlsrvM')->table('crm_cat_patologias')->insert(['id_patologia' => $id, 'descripcion' => $descripcion, 'fecha_creacion' => $fecha]);
            DB::connection('sqlsrvM')->table('crm_cat_intereses')->insert(['id_interes' => $id, 'Descripcion' => $descripcion, 'fecha_creacion' => $fecha]);
        }
        foreach ([new EnfermedadController, new InteresController] as $controller) {
            $html = $controller->index($this->peticion(['q' => 'PRUEBA', 'orden' => 'fecha', 'direccion' => 'desc']))->getData(true)['html'];
            $this->assertLessThan(strpos($html, 'PRUEBA ANTERIOR'), strpos($html, 'PRUEBA NUEVA'));
            $this->assertStringNotContainsString('>OTRO<', $html);
            $html = $controller->index($this->peticion(['q' => 'PRUEBA', 'orden' => 'id', 'direccion' => 'desc']))->getData(true)['html'];
            $this->assertLessThan(strpos($html, 'PRUEBA NUEVA'), strpos($html, 'PRUEBA ANTERIOR'));
            $this->assertStringContainsString('>10</span>', $html);
        }
    }
}
