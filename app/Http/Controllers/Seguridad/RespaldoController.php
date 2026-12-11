<?php
// app/Http/Controllers/Seguridad/RespaldoController.php

namespace App\Http\Controllers\Seguridad;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log; 
use Illuminate\Validation\Rule;
use Symfony\Component\Process\Process;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RespaldoController extends Controller
{
    /**
     * Ruta donde se almacenan los respaldos
     */
    protected $backupPath;

    public function __construct()
    {
        // Aplicar middleware auth
        $this->middleware('auth');
        
        // Verificar permiso después de autenticación
        $this->middleware(function ($request, $next) {
            if (!auth()->user() || !auth()->user()->puede('seguridad', 'respaldos', 'ver')) {
                abort(403, 'No tienes permiso para acceder a esta sección');
            }
            return $next($request);
        });
        
        // Ruta fija para respaldos
        $this->backupPath = storage_path('app/backups');
        
        // Crear carpeta si no existe
        if (!is_dir($this->backupPath)) {
            mkdir($this->backupPath, 0755, true);
        }
    }

    /**
     * Muestra la lista de respaldos disponibles
     */
    public function index()
    {
        $backups = $this->getBackupsList();
        $databases = $this->getAvailableDatabases();
        
        return view('seguridad.respaldos.index', compact('backups', 'databases'));
    }

    /**
     * Genera un nuevo respaldo
     */
    public function create(Request $request)
    {
        abort_unless($request->user()->puede('seguridad', 'respaldos', 'crear'), 403);
        $validated = $request->validate([
            'databases' => 'required|array|min:1',
            'databases.*' => ['required', 'string', 'distinct', Rule::in($this->getAvailableDatabases())],
        ], ['databases.required' => 'Selecciona al menos una base de datos.',
            'databases.*.in' => 'Selecciona una base de datos disponible en el listado.']);
        set_time_limit(0);
        try {
            $selectedDatabases = $validated['databases'];
            
            $backupDir = $this->backupPath; 
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            
            $fecha = date('Y-m-d_H-i-s');
            $generados = [];
            $errores = [];
            
            $dbConfig = config('database.connections.sqlsrvM');
            $sqlcmd = 'C:\Program Files\SqlCmd\sqlcmd.exe';
            
            if (!file_exists($sqlcmd)) {
                $sqlcmd = 'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\170\Tools\Binn\SQLCMD.EXE';
            }
            
            foreach ($selectedDatabases as $database) {
                $filename = "backup_{$database}_{$fecha}_".bin2hex(random_bytes(4)).".bak";
                $backupPath = $backupDir . DIRECTORY_SEPARATOR . $filename;
                
                // El archivo solo se publica como .bak cuando SQL Server termina correctamente.
                $partialPath = $backupPath.'.partial';
                $nombreSql = str_replace(']', ']]', $database);
                $rutaSql = str_replace("'", "''", $partialPath);
                $sql = "BACKUP DATABASE [{$nombreSql}] TO DISK = N'{$rutaSql}' WITH COPY_ONLY, CHECKSUM";
                $process = new Process([
                    $sqlcmd, '-S', $dbConfig['host'].','.$dbConfig['port'],
                    '-U', $dbConfig['username'], '-b', '-l', '15', '-t', '0', '-Q', $sql,
                ], null, $this->entornoSqlcmd($dbConfig['password']), null, null);
                $process->run();
                clearstatcache(true, $partialPath);

                if ($process->isSuccessful() && is_file($partialPath) && filesize($partialPath) > 0
                    && rename($partialPath, $backupPath)) {
                    $generados[] = $filename;
                } else {
                    $errores[] = $database;
                    Log::error('Error al generar respaldo', [
                        'database' => $database,
                        'salida' => $process->getOutput().$process->getErrorOutput(),
                    ]);
                }
            }
            
            if (empty($generados)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo generar ningún respaldo: ' . implode(', ', $errores)
                ], 500);
            }
            
            $mensaje = 'Respaldos generados correctamente: ' . implode(', ', $generados);
            if (!empty($errores)) {
                $mensaje .= '. Error en: ' . implode(', ', $errores);
            }
            
            return response()->json([
                'success' => true,
                'message' => $mensaje,
                'files' => $generados
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error en respaldo: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'No se pudo completar el respaldo. Revisa el listado antes de volver a generarlo.'
            ], 500);
        }
    }

    private function entornoSqlcmd(string $password): array
    {
        $environment = ['SQLCMDPASSWORD' => $password];

        // En Windows, Process puede omitir variables que no estén en $_SERVER.
        // sqlcmd necesita SystemRoot para Winsock y USERPROFILE para su configuración.
        // Solo se heredan variables del sistema; no se modifica el entorno compartido de PHP.
        foreach (['SystemRoot', 'WINDIR', 'USERPROFILE', 'TEMP', 'TMP'] as $name) {
            $value = getenv($name);
            if ($value !== false && $value !== '') {
                $environment[$name] = $value;
            }
        }

        return $environment;
    }

    /**
     * Descarga binaria por bloques con soporte de reanudación HTTP.
     */
    public function download(Request $request, string $filename): BinaryFileResponse
    {
        abort_unless($request->user()->puede('seguridad', 'respaldos', 'editar'), 403);
        $filePath = $this->resolverArchivo($filename);
        set_time_limit(0);
        if (!headers_sent()) {
            ini_set('zlib.output_compression', '0');
        }
        clearstatcache(true, $filePath);

        // BinaryFileResponse procesa Range/If-Range y devuelve 206 o 416 según corresponda.
        // No se calcula un hash del archivo completo para iniciar la descarga.
        $response = new BinaryFileResponse($filePath, 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store, no-transform',
            'X-Content-Type-Options' => 'nosniff',
            'X-Accel-Buffering' => 'no',
        ], false);
        $response->setContentDisposition('attachment', $filename);
        $response->setEtag(hash('sha256', $filename.'|'.filesize($filePath).'|'.filemtime($filePath)));
        $response->setChunkSize(1024 * 1024);

        return $response;
    }

    private function resolverArchivo(string $filename): string
    {
        abort_if(str_contains($filename, '/') || str_contains($filename, chr(92))
            || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'bak', 404);
        $base = realpath($this->backupPath);
        $path = realpath($this->backupPath.DIRECTORY_SEPARATOR.$filename);
        abort_unless($base && $path && dirname($path) === $base && is_file($path) && is_readable($path), 404);

        return $path;
    }

    public function size($filename)
    {
        $filePath = $this->resolverArchivo($filename);
        
        return response('', 200, [
            'Content-Length' => filesize($filePath)
        ]);
    }

    /**
     * Elimina un respaldo
     */
    public function destroy(Request $request, string $filename)
    {
        abort_unless($request->user()->puede('seguridad', 'respaldos', 'eliminar'), 403);
        $path = $this->resolverArchivo($filename);
        try {
            
            if (!file_exists($path)) {
                \Log::error('Archivo no encontrado: ' . $path);
                return response()->json([
                    'success' => false,
                    'message' => 'Archivo no encontrado'
                ], 404);
            }
            
            unlink($path);
            
            return response()->json([
                'success' => true,
                'message' => 'Respaldo eliminado correctamente'
            ]);
        } catch (\Exception $e) {
            \Log::error('Error al eliminar: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtiene la lista de bases de datos disponibles en el servidor
     */
    private function getAvailableDatabases()
    {
        try {
            // Usar la conexión sqlsrvM como base para consultar sys.databases
            $databases = DB::connection('sqlsrvM')->select("
                SELECT name 
                FROM sys.databases 
                WHERE database_id > 4  -- Excluye system DBs (master, tempdb, model, msdb)
                AND name NOT IN ('reportserver', 'reportservertempdb')  -- Excluir BD de reportes
                ORDER BY name
            ");
            
            $list = collect($databases)->pluck('name')->toArray();
            
            // Si la lista está vacía, devolver array vacío en lugar de fallback
            if (empty($list)) {
                \Log::warning('No se encontraron bases de datos en sys.databases');
                return [];
            }
            
            return $list;
            
        } catch (\Exception $e) {
            \Log::error('Error al obtener lista de bases de datos: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtiene la lista de respaldos disponibles
     */
    private function getBackupsList()
    {
        $backupPath = $this->backupPath;
        
        if (!is_dir($backupPath)) {
            // Crear la carpeta si no existe
            mkdir($backupPath, 0755, true);
        }
        
        $files = glob($backupPath . '/*.bak');
        $backups = [];
        
        foreach ($files as $file) {
            $filename = basename($file);
            $size = filesize($file);
            $date = date('Y-m-d H:i:s', filemtime($file));
            
            // Extraer nombre de la base de datos del nombre del archivo
            // Formato: backup_NOMBRE_BD_FECHA.bak
            preg_match('/backup_(.*?)_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}(?:_[a-f0-9]{8})?\.bak$/', $filename, $matches);
            $databaseName = $matches[1] ?? 'desconocida';
            
            $backups[] = [
                'filename' => $filename,
                'database' => $databaseName,
                'size' => $this->formatSize($size),
                'date' => $date,
                'path' => $file
            ];
        }
        
        usort($backups, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });
        
        return $backups;
    }

    /**
     * Formatea el tamaño del archivo
     */
    private function formatSize($bytes)
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        
        return $bytes . ' bytes';
    }
}
