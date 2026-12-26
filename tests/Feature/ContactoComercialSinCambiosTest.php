<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Services\Ventas\GestionContactoComercial;
use App\Services\Ventas\PieMensajeContacto;
use Carbon\Carbon;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ContactoComercialSinCambiosTest extends TestCase
{
    private GestionContactoComercial $gestion;
    private Cliente $cliente;
    private GenericUser $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['sqlsrv','sqlsrvM','sqlsrvV'] as $conexion) {
            config(['database.connections.'.$conexion=>['driver'=>'sqlite','database'=>':memory:']]);
            DB::purge($conexion);
        }
        Carbon::setTestNow('2026-12-24 10:00:00');
        $schema=DB::connection('sqlsrv')->getSchemaBuilder();
        $schema->create('crm_contactos_comerciales',function(Blueprint $t) {
            $t->increments('id'); $t->integer('id_cliente')->unique();
            foreach (['creado_por','preparado_por','confirmado_por','id_sucursal','id_plantilla','id_preferencia'] as $campo) $t->integer($campo)->nullable();
            foreach (['tipo','telefono_campo','telefono_original','telefono_destino','estado','resultado','preferencia_contacto'] as $campo) $t->string($campo)->nullable();
            $t->text('mensaje')->nullable(); $t->text('mensaje_base')->nullable(); $t->boolean('no_contactar')->default(false);
            $t->integer('version')->default(1);
            foreach (['creado_en','actualizado_en','envio_confirmado_en'] as $campo) $t->dateTime($campo)->nullable();
        });
        $schema->create('crm_contacto_articulos',function(Blueprint $t) {
            $t->increments('id'); $t->integer('id_contacto'); $t->string('ean'); $t->string('descripcion');
        });
        $schema->create('crm_contacto_historial',function(Blueprint $t) {
            $t->increments('id'); $t->integer('id_contacto'); $t->integer('id_colaborador'); $t->integer('id_sucursal');
            $t->string('evento'); $t->string('resultado'); $t->text('detalle')->nullable(); $t->dateTime('registrado_en');
        });
        $schema->create('crm_contacto_anotaciones',function(Blueprint $t) {
            $t->increments('id'); $t->integer('id_contacto'); $t->text('anotacion'); $t->integer('id_colaborador'); $t->integer('id_sucursal'); $t->dateTime('created_at');
        });
        $schema->create('crm_contacto_plantillas',function(Blueprint $t) {
            $t->increments('id'); $t->string('tipo'); $t->boolean('activo');
        });
        $schema->create('crm_contacto_pies_mensaje',function(Blueprint $t) {
            $t->increments('id'); $t->text('mensaje'); $t->boolean('activo');
        });
        $schema->create('cat_agenda_tipos',function(Blueprint $t) {
            $t->integer('id_tipo'); $t->string('nombre'); $t->boolean('activo'); $t->integer('orden');
        });
        foreach (['cat_contacto_resultados','cat_contacto_preferencias'] as $tabla) {
            $schema->create($tabla,function(Blueprint $t) {$t->string('codigo'); $t->string('nombre'); $t->boolean('activo'); $t->integer('orden');});
        }
        $db=DB::connection('sqlsrv');
        $db->table('crm_contacto_plantillas')->insert(['id'=>1,'tipo'=>'complementarios','activo'=>1]);
        $db->table('crm_contacto_pies_mensaje')->insert(['id'=>1,'mensaje'=>'Atiende {nombre}, sucursal {sucursal}','activo'=>0]);
        $db->table('cat_agenda_tipos')->insert(['id_tipo'=>3,'nombre'=>'WhatsApp','activo'=>1,'orden'=>1]);
        foreach (['pendiente','respondio'] as $codigo) $db->table('cat_contacto_resultados')->insert(['codigo'=>$codigo,'nombre'=>$codigo,'activo'=>1,'orden'=>1]);
        foreach (['sin_preferencia','no_contactar','acepta_futuros_contactos'] as $codigo) $db->table('cat_contacto_preferencias')->insert(['codigo'=>$codigo,'nombre'=>$codigo,'activo'=>1,'orden'=>1]);
        $matriz=DB::connection('sqlsrvM');
        $matriz->statement('CREATE TABLE sucursales (id_sucursal INTEGER, nombre TEXT, activo INTEGER)');
        $matriz->statement('CREATE TABLE catalogo_maestro (EAN TEXT, descripcion TEXT)');
        $matriz->statement('CREATE TABLE catalogo_general (ean TEXT, id_sucursal INTEGER, inventario NUMERIC)');
        $matriz->table('sucursales')->insert([['id_sucursal'=>1,'nombre'=>'JARDIN','activo'=>1],['id_sucursal'=>2,'nombre'=>'MERCADO','activo'=>1]]);
        foreach (['0000000000001','0000000000002'] as $ean) {
            $matriz->table('catalogo_maestro')->insert(['EAN'=>$ean,'descripcion'=>'ARTICULO '.$ean]);
            foreach ([1,2] as $sucursal) $matriz->table('catalogo_general')->insert(['ean'=>$ean,'id_sucursal'=>$sucursal,'inventario'=>10]);
        }
        $this->gestion=new GestionContactoComercial(new PieMensajeContacto);
        $this->cliente=(new Cliente)->forceFill(['id_Cliente'=>1,'Nombre'=>'ANA','telefono1'=>'4831109033','telefono2'=>'4831234567']);
        $this->usuario=new GenericUser(['id'=>10,'sucursal_asignada'=>2,'nombre_completo'=>'OPERADOR PRUEBA']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function datos(int $version=0): array
    {
        return ['tipo'=>'complementarios','telefono_campo'=>'telefono1','mensaje_base'=>"¡Hola, ANA! 😊\n\nOferta 🎄.",
            'articulos'=>['0000000000001','0000000000002'],'id_plantilla'=>1,'id_preferencia'=>3,'version'=>$version];
    }

    private function preparar(array $datos): object
    {
        return $this->gestion->preparar($this->cliente,$this->usuario,$datos);
    }

    private function historial()
    {
        return DB::connection('sqlsrv')->table('crm_contacto_historial')->orderBy('id')->get();
    }

    public function test_borrador_identico_no_escribe_historial_ni_fecha_version_o_articulos(): void
    {
        $primero=$this->preparar($this->datos());
        $antes=DB::connection('sqlsrv')->table('crm_contacto_articulos')->get()->toArray();
        Carbon::setTestNow('2026-12-24 12:00:00');
        $datos=$this->datos($primero->version);
        $datos['id_plantilla']='1'; $datos['id_preferencia']='3';
        $this->usuario=new GenericUser(['id'=>'10','sucursal_asignada'=>'2']);
        $datos['articulos']=array_reverse($datos['articulos']);
        $segundo=$this->preparar($datos);
        self::assertSame($primero->version,$segundo->version);
        self::assertSame($primero->actualizado_en,$segundo->actualizado_en);
        self::assertSame(1,$this->historial()->count());
        self::assertEquals($antes,DB::connection('sqlsrv')->table('crm_contacto_articulos')->get()->toArray());
        self::assertSame('',$segundo->pie_mensaje);
    }

    public function test_cambios_de_texto_y_articulos_generan_eventos_y_conservan_espacios(): void
    {
        $primero=$this->preparar($this->datos());
        $datos=$this->datos($primero->version); $datos['mensaje_base'].=' ';
        $segundo=$this->preparar($datos);
        self::assertSame(2,$this->historial()->count()); self::assertStringEndsWith(' ',$segundo->mensaje_base);
        $datos['version']=$segundo->version; $datos['articulos']=['0000000000002'];
        $tercero=$this->preparar($datos);
        self::assertSame(3,$this->historial()->count()); self::assertSame(3,$tercero->version);
    }

    public function test_cambio_de_descripcion_catalogo_se_conserva_aunque_el_texto_editado_sea_igual(): void
    {
        $primero=$this->preparar($this->datos());
        DB::connection('sqlsrvM')->table('catalogo_maestro')->where('EAN','0000000000001')->update(['descripcion'=>'DESCRIPCION NUEVA']);
        $this->preparar($this->datos($primero->version));
        self::assertSame(2,$this->historial()->count());
        $detalle=json_decode($this->historial()[1]->detalle,true);
        self::assertSame('DESCRIPCION NUEVA',$detalle['articulos'][0]['descripcion']);
    }

    public function test_otra_persona_preparando_es_un_cambio_real_de_responsable(): void
    {
        $primero=$this->preparar($this->datos());
        $this->usuario=new GenericUser(['id'=>11,'sucursal_asignada'=>2]);
        $segundo=$this->preparar($this->datos($primero->version));
        self::assertSame(11,$segundo->preparado_por); self::assertSame(2,$this->historial()->count());
        $confirmado=$this->gestion->confirmar($this->cliente,$this->usuario,$segundo->version);
        self::assertSame('confirmado',$confirmado->estado);
    }

    public function test_cambio_de_sucursal_crm_se_registra_aunque_el_mensaje_sea_igual(): void
    {
        $this->usuario=new GenericUser(['id'=>10,'sucursal_asignada'=>0]);
        $datos=$this->datos()+['id_sucursal_mensaje'=>2];
        $primero=$this->preparar($datos);
        $datos['version']=$primero->version;
        self::assertSame($primero->version,$this->preparar($datos)->version);
        $datos['id_sucursal_mensaje']=1;
        $segundo=$this->preparar($datos);
        self::assertSame($primero->mensaje,$segundo->mensaje); self::assertSame(2,$this->historial()->count());
        self::assertSame(1,json_decode($this->historial()[1]->detalle,true)['id_sucursal_mensaje']);
    }

    public function test_pie_sin_cambios_se_devuelve_sin_repetir_historial_y_un_cambio_de_pie_si_se_guarda(): void
    {
        DB::connection('sqlsrv')->table('crm_contacto_pies_mensaje')->update(['activo'=>1]);
        $primero=$this->preparar($this->datos());
        $segundo=$this->preparar($this->datos($primero->version));
        self::assertSame($primero->pie_mensaje,$segundo->pie_mensaje); self::assertSame(1,$this->historial()->count());
        DB::connection('sqlsrv')->table('crm_contacto_pies_mensaje')->update(['mensaje'=>'Nuevo pie {sucursal}']);
        $tercero=$this->preparar($this->datos($segundo->version));
        self::assertNotSame($segundo->mensaje,$tercero->mensaje); self::assertSame(2,$this->historial()->count());
    }

    public function test_cambio_de_identificador_de_pie_se_registra_aunque_el_texto_sea_igual(): void
    {
        $db=DB::connection('sqlsrv');
        $db->table('crm_contacto_pies_mensaje')->update(['activo'=>1]);
        $primero=$this->preparar($this->datos());
        $pie=$db->table('crm_contacto_pies_mensaje')->first();
        $db->table('crm_contacto_pies_mensaje')->update(['activo'=>0]);
        $db->table('crm_contacto_pies_mensaje')->insert(['id'=>2,'mensaje'=>$pie->mensaje,'activo'=>1]);
        $segundo=$this->preparar($this->datos($primero->version));
        self::assertSame($primero->mensaje,$segundo->mensaje);
        self::assertSame(2,$this->historial()->count());
        self::assertSame(2,json_decode($this->historial()[1]->detalle,true)['id_pie_mensaje']);
    }

    public function test_resultado_y_preferencia_identicos_no_cambian_fecha_ni_version(): void
    {
        $contacto=$this->preparar($this->datos());
        $datos=['resultado'=>'pendiente','preferencia_contacto'=>'sin_preferencia','id_preferencia'=>'3','version'=>$contacto->version];
        Carbon::setTestNow('2026-12-24 12:00:00');
        $sinCambios=$this->gestion->resultado($this->cliente,$this->usuario,$datos);
        self::assertSame(1,$this->historial()->count()); self::assertSame($contacto->version,$sinCambios->version);
        self::assertSame($contacto->actualizado_en,$sinCambios->actualizado_en);
        $datos['preferencia_contacto']='acepta_futuros_contactos';
        $cambiado=$this->gestion->resultado($this->cliente,$this->usuario,$datos);
        self::assertSame(2,$this->historial()->count()); self::assertSame(2,$cambiado->version);
        $datos['version']=$cambiado->version;
        $this->gestion->resultado($this->cliente,$this->usuario,$datos);
        self::assertSame(2,$this->historial()->count());
    }

    public function test_confirmaciones_y_recontacto_con_texto_repetido_conservan_el_historico(): void
    {
        $preparado=$this->preparar($this->datos());
        $confirmado=$this->gestion->confirmar($this->cliente,$this->usuario,$preparado->version);
        $this->gestion->confirmar($this->cliente,$this->usuario,$preparado->version);
        self::assertSame(2,$this->historial()->count());
        $original=$this->historial()[1];
        $nuevo=$this->preparar($this->datos($confirmado->version));
        self::assertSame(['borrador_guardado','envio_confirmado','recontacto_iniciado','borrador_guardado'],$this->historial()->pluck('evento')->all());
        self::assertSame($original->detalle,$this->historial()[1]->detalle);
        $this->gestion->confirmar($this->cliente,$this->usuario,$nuevo->version);
        self::assertSame(2,$this->historial()->where('evento','envio_confirmado')->count());
    }

    public function test_cambiar_resultado_confirmado_no_duplica_eventos_al_repetir_ni_modifica_el_envio_original(): void
    {
        $preparado=$this->preparar($this->datos());
        $confirmado=$this->gestion->confirmar($this->cliente,$this->usuario,$preparado->version);
        $evidencia=$this->historial()[1]->detalle;
        $datos=['resultado'=>'respondio','preferencia_contacto'=>'no_contactar','id_preferencia'=>3,'version'=>$confirmado->version];
        $respuesta=$this->gestion->resultado($this->cliente,$this->usuario,$datos);
        self::assertSame(3,$this->historial()->count());
        $datos['version']=$respuesta->version;
        $this->gestion->resultado($this->cliente,$this->usuario,$datos);
        self::assertSame(3,$this->historial()->count());
        self::assertSame($evidencia,$this->historial()[1]->detalle);
        $this->expectException(ValidationException::class);
        $this->preparar($this->datos($respuesta->version));
    }

    public function test_anotaciones_independientes_y_primera_captura_de_resultado_se_conservan(): void
    {
        $this->gestion->anotar($this->cliente,$this->usuario,'Contactar por la mañana.');
        self::assertSame(0,$this->historial()->count());
        $resultado=$this->gestion->resultado($this->cliente,$this->usuario,[
            'resultado'=>'pendiente','preferencia_contacto'=>'acepta_futuros_contactos','id_preferencia'=>null,'version'=>0,
        ]);
        self::assertSame(1,$this->historial()->count());
        $sinCambios=$this->gestion->resultado($this->cliente,$this->usuario,[
            'resultado'=>'pendiente','preferencia_contacto'=>'acepta_futuros_contactos','id_preferencia'=>null,'version'=>$resultado->version,
        ]);
        self::assertSame($resultado->version,$sinCambios->version);
        self::assertSame(1,$this->historial()->count());
        self::assertSame('Contactar por la mañana.',DB::connection('sqlsrv')->table('crm_contacto_anotaciones')->value('anotacion'));
    }

    public function test_un_borrador_identico_no_salta_el_control_de_version(): void
    {
        $this->preparar($this->datos());
        $this->expectException(ValidationException::class);
        $this->preparar($this->datos(0));
    }

    public function test_resultado_identico_no_salta_el_control_de_version(): void
    {
        $this->preparar($this->datos());
        $this->expectException(ValidationException::class);
        $this->gestion->resultado($this->cliente,$this->usuario,['resultado'=>'pendiente','preferencia_contacto'=>'sin_preferencia','id_preferencia'=>3,'version'=>0]);
    }
}
