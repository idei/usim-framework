<?php

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Upload\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Upload Controller
 *
 * Maneja uploads temporales de archivos
 */
class UploadController extends Controller
{
    /**
     * Upload archivo a storage temporal
     *
     * POST /api/upload/temporary
     */
    public function uploadTemporary(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file',
            'component_id' => 'required|string',
        ]);

        $file = $request->file('file');
        $componentId = $request->input('component_id');
        $userId = Auth::id();

        // Detectar MIME real primero para evitar extensiones inconsistentes (ej. JPEG recortado con nombre .svg)
        $mimeType = $this->detectUploadedMimeType($file);

        // Generar nombres únicos
        $tempId = (string) Str::uuid();
        $originalFilename = $file->getClientOriginalName();
        $extension = $this->resolveSafeExtension($file, $mimeType);
        $storedFilename = $tempId.'.'.$extension;

        // Guardar en storage temporal (directorio único temp/)
        $path = $file->storeAs(
            'temp',
            $storedFilename,
            'local'
        );

        // Detectar tipo y extraer metadata
        $type = UploadService::detectFileType($mimeType);
        $metadata = UploadService::extractMetadata($file);

        // Guardar registro en BD
        DB::table('temporary_uploads')->insert([
            'id' => $tempId,
            'user_id' => $userId,
            'component_id' => $componentId,
            'original_filename' => $originalFilename,
            'stored_filename' => $storedFilename,
            'path' => $path,
            'mime_type' => $mimeType,
            'size' => $file->getSize(),
            'type' => $type,
            'metadata' => json_encode($metadata),
            'expires_at' => now()->addHours(24),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Retornar info del archivo
        return response()->json([
            'success' => true,
            'data' => [
                'temp_id' => $tempId,
                'original_filename' => $originalFilename,
                'stored_filename' => $storedFilename,
                'size' => $file->getSize(),
                'size_formatted' => UploadService::formatFileSize($file->getSize()),
                'mime_type' => $mimeType,
                'type' => $type,
                'metadata' => $metadata,
            ],
        ]);
    }

    /**
     * Eliminar archivo temporal
     *
     * DELETE /api/upload/temporary/{id}
     *
     * @param  string  $id  UUID del temporary_upload
     */
    public function deleteTemporary(string $id): JsonResponse
    {
        $userId = Auth::id();

        // Buscar registro temporal
        $temp = DB::table('temporary_uploads')
            ->where('id', $id)
            ->where('user_id', $userId) // Verificar que sea del mismo usuario
            ->first();

        if (! $temp) {
            return response()->json([
                'success' => false,
                'message' => 'File not found or access denied',
            ], 404);
        }

        // Eliminar archivo del storage
        Storage::delete($temp->path);

        // Eliminar registro de BD
        DB::table('temporary_uploads')->where('id', $id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'File deleted successfully',
        ]);
    }

    /**
     * Servir archivo almacenado
     *
     * GET /storage/{path}
     *
     * @param  string  $path  Ruta del archivo
     * @return Response
     */
    public function serveFile(string $path)
    {
        // Limpiar y validar path
        $path = ltrim($path, '/');

        // Verificar que el archivo existe en el disco 'uploads'
        $uploadDiskConfig = config('usim.upload_disk', 'local');
        $uploadDisk = is_string($uploadDiskConfig) || $uploadDiskConfig instanceof \UnitEnum
            ? $uploadDiskConfig
            : 'local';
        if (! Storage::disk($uploadDisk)->exists($path)) {
            abort(404, 'File not found');
        }

        // Obtener el archivo
        $file = Storage::disk($uploadDisk)->get($path);
        $content = is_string($file) ? $file : '';
        $mimeType = $this->detectServedMimeType($path, $content);

        // Retornar con el tipo MIME correcto
        return response($content, 200)->header('Content-Type', $mimeType);
    }

    /**
     * Detect the actual MIME type of an uploaded file from its bytes, falling back to
     * Symfony/Laravel detection for text-based formats (such as inline SVG).
     */
    private function detectUploadedMimeType(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();
        if (is_string($realPath) && $realPath !== '' && is_file($realPath)) {
            $bytes = file_get_contents($realPath);
            if (is_string($bytes) && $bytes !== '') {
                $detectedFromBytes = $this->detectTrustedBinaryMime($bytes);
                if ($detectedFromBytes !== null) {
                    return $detectedFromBytes;
                }
            }
        }

        return $file->getMimeType() ?? 'application/octet-stream';
    }

    /**
     * Resolve a stored file extension consistent with the detected MIME type.
     */
    private function resolveSafeExtension(UploadedFile $file, string $mimeType): string
    {
        $canonicalByMime = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
            'image/avif' => 'avif',
            'application/pdf' => 'pdf',
            'audio/mpeg' => 'mp3',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
        ];

        $normalizedMime = strtolower(trim($mimeType));
        $clientExt = strtolower(trim($file->getClientOriginalExtension()));

        if (isset($canonicalByMime[$normalizedMime])) {
            if ($normalizedMime === 'image/jpeg' && $clientExt === 'jpeg') {
                return 'jpeg';
            }

            return $canonicalByMime[$normalizedMime];
        }

        $guessed = $file->guessExtension();
        if (is_string($guessed) && $guessed !== '') {
            return strtolower($guessed);
        }

        return $clientExt !== '' ? $clientExt : 'bin';
    }

    /**
     * Detect the real MIME type of a served file from its bytes, falling back to extension
     * when finfo reports generic text/xml (such as inline SVG without XML prolog).
     */
    private function detectServedMimeType(string $path, string $content): string
    {
        $detectedFromBytes = $this->detectTrustedBinaryMime($content);
        if ($detectedFromBytes !== null) {
            return $detectedFromBytes;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'avif' => 'image/avif',
            'pdf' => 'application/pdf',
            'mp3' => 'audio/mpeg',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
        ];

        return $mimeTypes[$extension] ?? 'application/octet-stream';
    }

    private function detectTrustedBinaryMime(string $content): ?string
    {
        if ($content === '' || ! class_exists(\finfo::class)) {
            return null;
        }

        $trustedBinaryMimes = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/avif',
            'image/svg+xml',
            'application/pdf',
            'audio/mpeg',
            'video/mp4',
            'video/webm',
        ];

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->buffer($content);
        if (is_string($detected) && in_array(strtolower($detected), $trustedBinaryMimes, true)) {
            return strtolower($detected);
        }

        return null;
    }
}
