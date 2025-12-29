<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class BackupController extends Controller
{
    // Buat backup database
    public function create(Request $request)
    {
        $request->validate([
            'nama_backup' => 'nullable|string|max:100'
        ]);
        
        try {
            $timestamp = Carbon::now()->format('Y-m-d_H-i-s');
            $namaBackup = $request->nama_backup ?: "backup_{$timestamp}";
            $filename = "{$namaBackup}.sql";
            
            // Config database
            $database = config('database.connections.mysql.database');
            $username = config('database.connections.mysql.username');
            $password = config('database.connections.mysql.password');
            $host = config('database.connections.mysql.host');
            
            // Command mysqldump
            $command = "mysqldump --user={$username} --password={$password} --host={$host} {$database} > " . storage_path("app/backups/{$filename}");
            
            // Execute command
            exec($command, $output, $returnVar);
            
            if ($returnVar !== 0) {
                throw new \Exception('Gagal membuat backup database');
            }
            
            // Simpan informasi backup
            $backupInfo = [
                'filename' => $filename,
                'size' => filesize(storage_path("app/backups/{$filename}")),
                'created_at' => $timestamp,
                'database' => $database
            ];
            
            // Simpan metadata
            $metadataFile = "backup_metadata.json";
            $metadata = [];
            
            if (Storage::disk('local')->exists($metadataFile)) {
                $metadata = json_decode(Storage::disk('local')->get($metadataFile), true);
            }
            
            $metadata[] = $backupInfo;
            Storage::disk('local')->put($metadataFile, json_encode($metadata, JSON_PRETTY_PRINT));
            
            return response()->json([
                'success' => true,
                'message' => 'Backup database berhasil dibuat',
                'data' => $backupInfo
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // List backup
    public function list()
    {
        try {
            $metadataFile = "backup_metadata.json";
            
            if (!Storage::disk('local')->exists($metadataFile)) {
                return response()->json([
                    'success' => true,
                    'data' => []
                ]);
            }
            
            $metadata = json_decode(Storage::disk('local')->get($metadataFile), true);
            
            // Cek file masih ada
            $validBackups = [];
            foreach ($metadata as $backup) {
                if (file_exists(storage_path("app/backups/{$backup['filename']}"))) {
                    $validBackups[] = $backup;
                }
            }
            
            // Update metadata
            Storage::disk('local')->put($metadataFile, json_encode($validBackups, JSON_PRETTY_PRINT));
            
            return response()->json([
                'success' => true,
                'count' => count($validBackups),
                'data' => $validBackups
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Restore backup
    public function restore($filename)
    {
        try {
            // Verifikasi file exists
            $filePath = storage_path("app/backups/{$filename}");
            
            if (!file_exists($filePath)) {
                return response()->json([
                    'success' => false,
                    'message' => 'File backup tidak ditemukan'
                ], 404);
            }
            
            // Config database
            $database = config('database.connections.mysql.database');
            $username = config('database.connections.mysql.username');
            $password = config('database.connections.mysql.password');
            $host = config('database.connections.mysql.host');
            
            // Command mysql restore
            $command = "mysql --user={$username} --password={$password} --host={$host} {$database} < {$filePath}";
            
            // Execute command
            exec($command, $output, $returnVar);
            
            if ($returnVar !== 0) {
                throw new \Exception('Gagal restore database');
            }
            
            return response()->json([
                'success' => true,
                'message' => 'Database berhasil di-restore',
                'data' => [
                    'filename' => $filename,
                    'restored_at' => Carbon::now()->format('Y-m-d H:i:s')
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    // Delete backup
    public function delete($filename)
    {
        try {
            $filePath = storage_path("app/backups/{$filename}");
            
            if (!file_exists($filePath)) {
                return response()->json([
                    'success' => false,
                    'message' => 'File backup tidak ditemukan'
                ], 404);
            }
            
            // Hapus file
            unlink($filePath);
            
            // Update metadata
            $metadataFile = "backup_metadata.json";
            
            if (Storage::disk('local')->exists($metadataFile)) {
                $metadata = json_decode(Storage::disk('local')->get($metadataFile), true);
                $metadata = array_filter($metadata, function($backup) use ($filename) {
                    return $backup['filename'] !== $filename;
                });
                
                Storage::disk('local')->put($metadataFile, json_encode(array_values($metadata), JSON_PRETTY_PRINT));
            }
            
            return response()->json([
                'success' => true,
                'message' => 'Backup berhasil dihapus'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
}