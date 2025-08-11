<?php

namespace App\Http\Controllers;

use App\Models\Cnbd2023;

use Carbon\Carbon;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use App\Models\Tram_documento;
use App\Models\Tram_documentomain;
use App\Models\Operacion;
use App\Models\Depedencia;
use App\Models\DocumentoExterno;
use App\Models\Archivos;
use setasign\Fpdi\Fpdi;// para agregar contenido al PDF
use Illuminate\Support\Str;// para generar clave de 6 digitos
// use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use App\Mail\SolicitudTramite;

class Cnbd2023Controller extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

     public function __construct()
     {
         //Aqui se verifica si esta logueado
         $this->middleware('auth', ['except' => ['buscarexpediente', 'buscarDocumento','printPdf','buscardocumentofile']]);
     }
    public function index()
    {
        //
    }

    public function enprocesos(Request $request)
    {
        ini_set('memory_limit', '-1');
        $depeid = Auth::user();
        
        $where = [
            ['o.oper_procesado', '=', 0],
            // ['o.oper_iddependencia', '=', $depeid->depe_id],
            // ['td.idtdoc', '<>', env("TIPO_DOC_PAPELETA")],
        ];
        if (is_numeric($request->iddocumento) || $request->iddocumento == null)
            $request->iddocumento = intval($request->iddocumento);
        else
            return json_encode((Object)['current_page' => 1, 'data' => [], 'total' => 0]);
            
        // if ($request->idadmin != null)
        //     $where[] = ['o.oper_idusuario', $request->idadmin];
        if ($request->iddocumento != null)
            $where[] = ['iddocumento', $request->iddocumento];
        if ($request->oper_idtope != null)
            $where[] = ['o.oper_idtope', $request->oper_idtope];
        if ($request->docu_digital != null)
            $where[] = ['docu_digital', $request->docu_digital];

        if ($request->iddepe != null)/// agregado wilmer
            $where[] = ['o.oper_iddependencia', '=', $depeid->depe_id];
            // $where[] = ['docu_idtipodocumento', $request->iddepe];

        if ($request->tipdoc != null)/// agregado wilmer
            $where[] = ['docu_idtipodocumento', $request->tipdoc];
        
        if ($request->numdoc != null)/// agregado wilmer
            $where[] = ['docu_numero_doc', $request->numdoc];
        
        if ($request->asuntodoc != null)/// agregado wilmer
            $where[] = ['docu_asunto', $request->asuntodoc];

            return DB::connection('pgsqlsecond')->table('tram_documento')
            ->select([
                    'o.idoperacion',
                    'iddocumento',
                    'docu_idexma',
                    'docu_origen',
                    'docu_fecha_doc',
                    'o.oper_forma',
                    'o.oper_acciones',
                    'o.oper_detalledestino',
                    'docu_folios',
                    'td.tdoc_descripcion',
                    'docu_numero_doc',
                    'docu_siglas_doc',
                    'docu_firma',
                    'docu_cargo',
                    'docu_asunto',
                    'docu_iddependencia as depe_origen',// oficina emisor
                    'ddest.depe_nombre as depe_nombre_origen',
                    'o.oper_idtope',
                    'o.oper_depeid_d as depe_destino',// oficina destino
                    'ddoc.depe_nombre as depe_nombre_destino',
                    'o.oper_usuid_d',// usuario destino a quien se deriva
                    'docu_idtipodocumento',
                    'u1.adm_name as nameuser_destino',
                    'u1.adm_lastname as lastnameuser_destino',
                    'docu_idusuario',
                    //'u.depe_id',
                    'o.oper_idusuario',
                    'u1.adm_estado',
                    'docu_doc_generado',
                    'docu_firma_electronica',
                    'docu_digital',
                    'depe.depe_recibetramite',
                    'o.created_at',
                ])
            ->join('tram_operacion as o', 'iddocumento', '=', 'o.oper_iddocumento')
            ->join('tram_tipodocumento as td', 'docu_idtipodocumento', '=', 'td.idtdoc')
            ->leftJoin('tram_dependencia AS depe', 'o.oper_iddependencia', '=', 'depe.iddependencia')
            ->leftJoin('tram_dependencia as ddoc', 'o.oper_depeid_d', '=', 'ddoc.iddependencia')
            ->leftJoin('tram_dependencia as ddest', 'docu_iddependencia', '=', 'ddest.iddependencia')
            //->leftJoin('admin as u', 'oper_usuid_d', '=', 'u.id')
            ->leftJoin('admin as u1', 'o.oper_usuid_d', '=', 'u1.id')
            ->where($where)
            ->where(function ($query) {
                $query->where('o.oper_idtope', '=', 1)
                    ->orWhere('o.oper_idtope', '=', 2);
            })
            ->orderBy('o.idoperacion', 'desc')
            ->paginate(10);//DB::table('pgsqlsecond.tram_documento')->get();

        

    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function buscarDocumento(Request $request)
    {
        
        
        $documento = DB::connection('pgsqlsecond')->table('tram_documento')->select(
            [
                'iddocumento',
                'docu_idexma as expediente',
                'docu_origen',
                'docu_tipo',
                'tdo.tdoc_descripcion',
                'docu_numero_doc',
                'docu_siglas_doc',
                'docu_fecha_doc',
                'docu_folios',
                'docu_asunto',
                'docu_iddependencia',
                'td.depe_nombre as unidad',
                'td2.depe_nombre as dependencia',
                'docu_firma',
                'docu_cargo',
                'docu_domic',
                'docu_ruc',
                'docu_dni',
                'docu_idtipodocumento',
                'docu_idusuario',
                'docu_proyectado',
                'docu_emailorigen',
                'docu_telef',
            ])
            ->join('tram_tipodocumento as tdo', 'docu_idtipodocumento', '=', 'tdo.idtdoc')
            ->join('admin as a', 'docu_idusuario', '=', 'a.id')
            ->join('tram_dependencia as td', 'docu_iddependencia', '=', 'td.iddependencia')
            ->leftJoin('tram_dependencia as td2', 'td.depe_depende', '=', 'td2.iddependencia')
            ->where('iddocumento', $request->iddocumento)
            ->first();
        if ($request->only_document)
            return $documento;


        $relacionados = Tram_documento::select(
            [
                'iddocumento',
                'tdo.tdoc_descripcion',
                'docu_numero_doc',
                'docu_siglas_doc',
                'docu_asunto',
                'docu_archivo',
            ])
            ->join('tram_tipodocumento as tdo', 'docu_idtipodocumento', '=', 'tdo.idtdoc')
            ->join('tram_operacion', 'oper_iddocumento', '=', 'iddocumento')
            ->where('oper_iddocumento_adj', $request->iddocumento)
            ->get();

        $operaciones = DB::connection('pgsqlsecond')->table('tram_operacion')->select([
            'td2.depe_abreviado as dependencia',
            'tram_operacion.created_at',
            DB::raw('(SELECT op.created_at FROM tram_operacion AS op WHERE op.oper_idprocesado = tram_operacion.idoperacion LIMIT 1) as fecha_procesado'),
            'tram_operacion.oper_idtope',
            'ta.arch_nombre',
            'ta.arch_periodo',
            'tram_operacion.oper_forma',
            'td.depe_nombre as unidad',
            // 'a.adm_name as nombre',
            // 'a.adm_lastname as apellido',
            'td3.depe_nombre as depe_destino',
            'td3.depe_representante as dest_representante',
            // 'a2.adm_name as adm_name_destino',
            // 'a2.adm_lastname as adm_lastname_destino',
            'tram_operacion.oper_detalledestino',
            'tram_operacion.oper_acciones',
            'tram_operacion.oper_iddocumento_adj',
            'tram_operacion.idoperacion',
            'tram_operacion.oper_procesado',
            'tram_operacion.oper_idprocesado',
        ])
            // ->join('admin as a', 'tram_operacion.oper_idusuario', '=', 'a.id')
            ->join('tram_dependencia as td', 'tram_operacion.oper_iddependencia', '=', 'td.iddependencia')
            ->leftJoin('tram_dependencia as td2', 'td.depe_depende', '=', 'td2.iddependencia')
            ->leftJoin('tram_dependencia as td3', 'tram_operacion.oper_depeid_d', '=', 'td3.iddependencia')
            // ->leftJoin('admin as a2', 'tram_operacion.oper_usuid_d', '=', 'a2.id')
            ->leftJoin('tram_archivador as ta', 'tram_operacion.oper_idarchivador', '=', 'ta.idarch')
            ->where('tram_operacion.oper_iddocumento', $request->iddocumento)
            ->orderBy('idoperacion', 'asc')
            ->get();


        $digitales   = Archivos::select('id', 'file_url', 'file_name', 'file_tipo', 'file_size', 'file_mostrar', 'file_principal', 'id_documento','created_at')
            ->where('id_documento', '=', $request->iddocumento)
            ->get();

        // la lista de las unidades
        $dependencias=DB::connection('pgsqlsecond')->table('tram_dependencia')->whereNotNull('depe_sigla')->whereNotNull('depe_depende')->where('depe_estado',1)->orderBy('depe_nombre','asc')->get();

        return json_encode((Object)[
            "documento"    => $documento,
            "operaciones"  => $operaciones,
            'relacionados' => $relacionados,
            'digitales'    => $digitales,
            'dependencias'    => $dependencias,

        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Cnbd2023  $cnbd2023
     * @return \Illuminate\Http\Response
     */
    public function tipodocumento()
    {
        $datos=DB::connection('pgsqlsecond')->table('tram_tipodocumento')->orderBy('tdoc_descripcion','asc')->get();

      
        return ['listadoc'=>$datos];
    }

    public function oficinasanterior()
    {
        $nomdepe=DB::connection('pgsqlsecond')->table('tram_dependencia')->get();
        return $nomdepe;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Cnbd2023  $cnbd2023
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Cnbd2023 $cnbd2023)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Cnbd2023  $cnbd2023
     * @return \Illuminate\Http\Response
     */
    public function destroy(Cnbd2023 $cnbd2023)
    {
        //
    }
}
