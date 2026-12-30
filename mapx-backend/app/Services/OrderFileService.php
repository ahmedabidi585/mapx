<?php

namespace App\Services;

use App\Exceptions\InvalidOrderStateException;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderFileService
{
    public function diskName(): string
    {
        return (string) config('files.disk', 'order_files');
    }

    public function maxSizeKb(): int
    {
        return max(1, (int) config('files.max_size_kb', 51200));
    }

    /** @return list<string> */
    public function allowedExtensions(): array
    {
        return config('files.allowed_extensions', [
            'bin', 'ori', 'mod', 'ecu', 'hex', 's19', 'ols', 'kp', 'map', 'zip', 'rar', '7z', 'dat', 'fls', 'mpc', 'epr',
        ]);
    }

    public function signedUrlTtlMinutes(): int
    {
        return max(1, (int) config('files.signed_url_ttl_minutes', 10));
    }

    /** @return array{max_size_kb:int,max_size_bytes:int,allowed_extensions:list<string>,signed_url_ttl_minutes:int} */
    public function publicConfig(): array
    {
        $maxKb = $this->maxSizeKb();

        return [
            'max_size_kb' => $maxKb,
            'max_size_bytes' => $maxKb * 1024,
            'allowed_extensions' => $this->allowedExtensions(),
            'signed_url_ttl_minutes' => $this->signedUrlTtlMinutes(),
        ];
    }

    public function validateFile(UploadedFile $file, string $field = 'file'): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $field => 'The uploaded file is corrupted or incomplete.',
            ]);
        }

        $maxBytes = $this->maxSizeKb() * 1024;
        if ($file->getSize() > $maxBytes) {
            $maxMb = round($this->maxSizeKb() / 1024, 1);
            throw ValidationException::withMessages([
                $field => "File exceeds the maximum allowed size of {$maxMb} MB.",
            ]);
        }

        if ($file->getSize() <= 0) {
            throw ValidationException::withMessages([
                $field => 'The uploaded file is empty.',
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === '' || ! in_array($extension, $this->allowedExtensions(), true)) {
            $list = implode(', ', array_map(fn ($e) => ".{$e}", $this->allowedExtensions()));
            throw ValidationException::withMessages([
                $field => "Unsupported file extension '.{$extension}'. Allowed extensions: {$list}.",
            ]);
        }
    }

    /**
     * Store the customer's original ECU file privately without ever overwriting an existing original file.
     */
    public function storeOriginalFile(Order $order, UploadedFile $file, User $actor, ?Request $request = null): Order
    {
        if ($order->hasOriginalFile()) {
            throw new InvalidOrderStateException('An original ECU file is already attached to this order and cannot be overwritten.');
        }

        $this->validateFile($file, 'original_file');

        $stored = $this->persistPrivate($order, $file, 'original');

        $order->update([
            'file_path' => $stored['path'],
            'original_filename' => $stored['filename'],
            'original_file_size' => $stored['size'],
            'original_file_mime' => $stored['mime'],
            'original_file_sha256' => $stored['sha256'],
            'original_file_uploaded_at' => now(),
        ]);

        AuditLog::create([
            'actor_id' => $actor->id,
            'action' => 'order.original_file_uploaded',
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'reason' => "Uploaded original ECU file {$stored['filename']}",
            'metadata' => [
                'filename' => $stored['filename'],
                'size' => $stored['size'],
                'sha256' => $stored['sha256'],
                'path' => $stored['path'],
                'ip' => $request?->ip(),
            ],
        ]);

        return $order->refresh();
    }

    /**
     * Store a processed result file privately under a new unique object key (never overwrites original or previous files).
     */
    public function storeResultFile(Order $order, UploadedFile $file, User $actor, ?Request $request = null): Order
    {
        if ($order->status->isTerminal()) {
            throw new InvalidOrderStateException('Cannot upload a processed file to a finalized order.');
        }

        $this->validateFile($file, 'result_file');

        $stored = $this->persistPrivate($order, $file, 'result');

        $previousPath = $order->result_file_path;

        $order->update([
            'result_file_path' => $stored['path'],
            'result_filename' => $stored['filename'],
            'result_file_size' => $stored['size'],
            'result_file_mime' => $stored['mime'],
            'result_file_sha256' => $stored['sha256'],
            'result_file_uploaded_at' => now(),
        ]);

        AuditLog::create([
            'actor_id' => $actor->id,
            'action' => 'order.result_file_uploaded',
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'reason' => "Uploaded processed result file {$stored['filename']}",
            'metadata' => [
                'filename' => $stored['filename'],
                'size' => $stored['size'],
                'sha256' => $stored['sha256'],
                'path' => $stored['path'],
                'replaced_previous_key' => $previousPath,
                'ip' => $request?->ip(),
            ],
        ]);

        return $order->refresh();
    }

    public function resultFileExistsOnDisk(Order $order): bool
    {
        return ! empty($order->result_file_path)
            && Storage::disk($this->diskName())->exists($order->result_file_path);
    }

    public function originalFileExistsOnDisk(Order $order): bool
    {
        return ! empty($order->file_path)
            && Storage::disk($this->diskName())->exists($order->file_path);
    }

    public function createSignedDownloadUrl(Order $order, string $type, User $viewer): string
    {
        $this->assertValidType($type);
        $this->assertFileExists($order, $type);

        return URL::temporarySignedRoute(
            'api.orders.files.signed',
            now()->addMinutes($this->signedUrlTtlMinutes()),
            [
                'order' => $order->id,
                'type' => $type,
                'uid' => $viewer->id,
            ],
        );
    }

    public function streamDownload(Order $order, string $type, User $actor, ?Request $request = null): StreamedResponse
    {
        $this->assertValidType($type);
        [$path, $filename, $mime] = $this->assertFileExists($order, $type);

        AuditLog::create([
            'actor_id' => $actor->id,
            'action' => $type === 'original' ? 'order.original_file_downloaded' : 'order.result_file_downloaded',
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'reason' => "Downloaded {$type} ECU file {$filename}",
            'metadata' => [
                'type' => $type,
                'filename' => $filename,
                'path' => $path,
                'ip' => $request?->ip(),
            ],
        ]);

        $safeName = $this->sanitizeFilename($filename);

        return Storage::disk($this->diskName())->download($path, $safeName, [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, must-revalidate',
        ]);
    }

    /** @return array{path:string,filename:string,size:int,mime:string,sha256:string} */
    private function persistPrivate(Order $order, UploadedFile $file, string $folder): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $originalName = $this->sanitizeFilename($file->getClientOriginalName() ?: "{$folder}-{$order->id}.{$extension}");
        $uniqueName = now()->format('YmdHis').'_'.Str::uuid()->toString().'.'.$extension;
        $directory = "orders/{$order->id}/{$folder}";

        $disk = Storage::disk($this->diskName());
        $path = "{$directory}/{$uniqueName}";

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages([$folder.'_file' => 'Unable to read uploaded file stream.']);
        }

        try {
            $written = $disk->put($path, $stream, ['visibility' => 'private']);
        } finally {
            fclose($stream);
        }

        if (! $written) {
            throw ValidationException::withMessages([$folder.'_file' => 'Failed to store file in private storage.']);
        }

        return [
            'path' => $path,
            'filename' => $originalName,
            'size' => (int) $file->getSize(),
            'mime' => (string) ($file->getClientMimeType() ?: 'application/octet-stream'),
            'sha256' => hash_file('sha256', $file->getRealPath()) ?: '',
        ];
    }

    private function assertValidType(string $type): void
    {
        if (! in_array($type, ['original', 'result'], true)) {
            abort(404, 'Unknown file type.');
        }
    }

    /** @return array{0:string,1:string,2:string} */
    private function assertFileExists(Order $order, string $type): array
    {
        $path = $type === 'original' ? $order->file_path : $order->result_file_path;
        $filename = $type === 'original'
            ? ($order->original_filename ?: "order-{$order->id}-original.bin")
            : ($order->result_filename ?: "order-{$order->id}-result.bin");
        $mime = $type === 'original'
            ? ($order->original_file_mime ?: 'application/octet-stream')
            : ($order->result_file_mime ?: 'application/octet-stream');

        if (empty($path) || ! Storage::disk($this->diskName())->exists($path)) {
            abort(404, ucfirst($type).' ECU file is not available.');
        }

        return [$path, $filename, $mime];
    }

    private function sanitizeFilename(string $name): string
    {
        $name = basename(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $name));
        $name = preg_replace('/[^\w.\- ()]/u', '_', $name) ?: 'ecu-file.bin';

        return Str::limit($name, 180, '');
    }
}
