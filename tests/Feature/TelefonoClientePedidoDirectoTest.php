<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\PersonalEmpresa;
use App\Services\Ventas\TelefonoClientePedidoDirecto;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TelefonoClientePedidoDirectoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array']);
        foreach (['sqlsrv','sqlsrvM','sqlsrvV'] as $conexion) {
            config(['database.connections.'.$conexion=>['driver'=>'sqlite','database'=>':memory:']]);
            DB::purge($conexion);
        }
        DB::connection('sqlsrvM')->getSchemaBuilder()->create('catalogo_cliente_maestro', function (Blueprint $t) {
            $t->increments('id_Cliente');
            foreach (['Nombre','apPaterno','apMaterno','telefono1','telefono2','status','idtarjetaclientefrecuente','Domicilio'] as $columna) $t->string($columna)->nullable();
            $t->integer('sucursal_origen')->nullable(); $t->integer('id_operador')->nullable(); $t->dateTime('fecha_creacion')->nullable();
        });
        $this->withoutMiddleware();
        $this->actingAs((new PersonalEmpresa)->forceFill(['id_personal_empresa'=>10,'sucursal_asignada'=>2]));
    }

    private function datos(string $telefono): array
    {
        return ['Nombre'=>'Persona','apPaterno'=>'Prueba','telefono1'=>$telefono];
    }

    private function registrar(string $telefono): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/ventas/sobre-pedido/clientes', $this->datos($telefono));
    }

    public function test_rechaza_incompletos_extranjeros_y_asteriscos_intermedios(): void
    {
        foreach (['4831109','524831109033','+524831109033','48311*9033','48311090331','483110903a','*4831109033'] as $telefono) {
            $this->registrar($telefono)->assertUnprocessable()->assertJsonValidationErrors('telefono1');
        }
        self::assertSame(0, Cliente::count());
    }

    public function test_consulta_desde_siete_digitos_con_nombre_completo_y_eleccion_de_activos(): void
    {
        Cliente::create(['Nombre'=>'ANA','apPaterno'=>'PEREZ','apMaterno'=>'LOPEZ','telefono1'=>'4831109033','status'=>'CLIENTE']);
        Cliente::create(['Nombre'=>'BERTA','apPaterno'=>'RUIZ','telefono2'=>'4831109999','status'=>'BAJA']);
        $this->getJson('/ventas/sobre-pedido/clientes/telefonos?telefono=483110')
            ->assertUnprocessable();
        $this->getJson('/ventas/sobre-pedido/clientes/telefonos?telefono=4831109')
            ->assertOk()->assertJsonCount(2,'clientes')->assertJsonPath('clientes.0.nombre','ANA PEREZ LOPEZ')
            ->assertJsonPath('clientes.0.seleccionable',true)->assertJsonPath('clientes.1.seleccionable',false)
            ->assertJsonPath('telefono_sugerido',null);
    }

    public function test_al_guardar_duplicado_devuelve_coincidencias_sin_crear_otro(): void
    {
        $this->registrar('4831109033')->assertCreated();
        $this->registrar('4831109033')->assertUnprocessable()->assertJsonValidationErrors('telefono1')
            ->assertJsonPath('telefono_sugerido','4831109033*')->assertJsonCount(1,'clientes');
        self::assertSame(1,Cliente::count());
    }

    public function test_compartidos_exigen_sufijo_consecutivo_y_conservan_tarjeta_y_sucursal(): void
    {
        foreach (['4831109033','4831109033*','4831109033**','4831109033***'] as $telefono) {
            $this->registrar($telefono)->assertCreated();
        }
        $this->registrar('4831109033*')->assertUnprocessable()->assertJsonPath('telefono_sugerido','4831109033****');
        self::assertSame(4,Cliente::count());
        self::assertSame(4,Cliente::distinct()->count('idtarjetaclientefrecuente'));
        self::assertSame([2],Cliente::query()->distinct()->pluck('sucursal_origen')->all());
        self::assertSame(['4831109033','4831109033*','4831109033**','4831109033***'],Cliente::orderBy('id_Cliente')->pluck('telefono1')->all());
    }

    public function test_reconoce_telefono_secundario_formato_anterior_y_clientes_inactivos(): void
    {
        Cliente::create(['Nombre'=>'EXISTENTE','telefono1'=>'7711234567','telefono2'=>'+52 (483) 110-9033*','status'=>'BAJA']);
        $datos=(new TelefonoClientePedidoDirecto)->consultar('4831109033');
        self::assertSame('4831109033**',$datos['telefono_sugerido']);
        self::assertFalse($datos['clientes'][0]['seleccionable']);
        $prefijo=(new TelefonoClientePedidoDirecto)->consultar('4831109');
        self::assertSame(1,$prefijo['total']);
        $this->registrar('4831109033**')->assertCreated();
    }

    public function test_prefijos_que_empiezan_con_52_no_confunden_el_codigo_de_pais(): void
    {
        Cliente::create(['Nombre'=>'NACIONAL','telefono1'=>'5212345678','status'=>'CLIENTE']);
        Cliente::create(['Nombre'=>'CON PREFIJO','telefono1'=>'+52 (521) 234-5678*','status'=>'CLIENTE']);
        Cliente::create(['Nombre'=>'OTRO NUMERO','telefono1'=>'521234567890','status'=>'CLIENTE']);
        $servicio=new TelefonoClientePedidoDirecto;
        self::assertSame(2,$servicio->consultar('5212345')['total']);
        self::assertSame('5212345678**',$servicio->consultar('5212345678')['telefono_sugerido']);
    }

    public function test_no_permite_asteriscos_sin_coincidencia_y_revalida_una_sugerencia_antigua(): void
    {
        $this->registrar('4831109033*')->assertUnprocessable()->assertJsonPath('telefono_sugerido','4831109033');
        $this->registrar('4831109033')->assertCreated();
        $this->getJson('/ventas/sobre-pedido/clientes/telefonos?telefono=4831109033')->assertJsonPath('telefono_sugerido','4831109033*');
        $this->registrar('4831109033*')->assertCreated();
        $this->registrar('4831109033*')->assertUnprocessable()->assertJsonPath('telefono_sugerido','4831109033**');
        self::assertSame(2,Cliente::count());
    }

    public function test_respetar_capacidad_de_la_columna_y_no_modificar_registros_anteriores(): void
    {
        $anterior='4831109033'.str_repeat('*',40);
        Cliente::create(['Nombre'=>'EXISTENTE','telefono1'=>$anterior,'status'=>'CLIENTE']);
        $this->registrar('4831109033*')->assertUnprocessable()->assertJsonPath('limite_alcanzado',true);
        self::assertSame($anterior,Cliente::first()->telefono1);
        self::assertSame(1,Cliente::count());
    }
}
