<?php

namespace App\Services\Files;

use App\Models\EvidenceFile;
use App\Models\User;
use App\Services\Workflow\Flow;
use App\Services\Workflow\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * FND-05 evidence files. Stored under /files/evidence/YYYY/MM with a SHA-256 fingerprint taken from the upload and
 * re-checked after writing; every download re-hashes the file and refuses to serve one that no longer matches.
 * Files are never deleted — they are voided with a reason (retention rules decide when they may be purged).
 */
class EvidenceService
{
    public function __construct(private FileServer $files) {}

    public function store(UploadedFile $upload, string $category, ?Model $owner, ?User $by): EvidenceFile
    {
        $hash = hash_file('sha256', $upload->getRealPath());
        $ext  = strtolower($upload->getClientOriginalExtension() ?: ($upload->guessExtension() ?: 'bin'));
        $disk = Storage::disk(FileServer::DISK);
        $path = $disk->putFileAs('evidence/' . now()->format('Y/m'), $upload, Str::random(40) . '.' . $ext);

        if (! $path || hash_file('sha256', $disk->path($path)) !== $hash) {
            $path && $disk->delete($path);
            throw ValidationException::withMessages(['file' => 'The file could not be stored intact. Please upload it again.']);
        }

        $file = EvidenceFile::create([
            'category'      => $category,
            'owner_type'    => $owner?->getMorphClass(),
            'owner_id'      => $owner?->getKey(),
            'original_name' => mb_substr($upload->getClientOriginalName(), 0, 190),
            'path'          => $path,
            'mime'          => $upload->getMimeType(),
            'size'          => $upload->getSize(),
            'sha256'        => $hash,
            'integrity'     => 'ok',
            'verified_at'   => now(),
            'uploaded_by'   => $by?->id,
        ]);
        audit('evidence.uploaded', "Evidence {$file->original_name} stored (SHA-256 {$file->shortHash()}…)", $owner ?? $file, [], [],
            ['evidence_file_id' => $file->id, 'sha256' => $hash, 'category' => $category]);

        return $file;
    }

    /** Attach to the owner after the owner row exists. */
    public function attach(EvidenceFile $file, Model $owner): void
    {
        $file->forceFill(['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()])->save();
    }

    /** Re-hash the stored file. Returns ok | mismatch | missing (and records the result; alerts on failure). */
    public function verify(EvidenceFile $file): string
    {
        $disk   = Storage::disk(FileServer::DISK);
        $result = ! $disk->exists($file->path) ? 'missing' : (hash_file('sha256', $disk->path($file->path)) === $file->sha256 ? 'ok' : 'mismatch');
        $was    = $file->integrity;
        $file->forceFill(['integrity' => $result, 'verified_at' => now()])->save();

        if ($result !== 'ok' && $was !== $result) {
            audit('evidence.integrity_failed', "Evidence {$file->original_name} failed its integrity check ({$result})", $file->owner ?? $file, [], [],
                ['evidence_file_id' => $file->id, 'expected_sha256' => $file->sha256, 'result' => $result]);
            Flow::event('evidence.integrity_failed', $file, ['result' => $result, 'path' => $file->path]);
            app(Notifier::class)->send(User::where('is_platform_admin', true)->where('is_active', true)->get(),
                'Evidence file failed its integrity check', "{$file->original_name} ({$result}). Category {$file->category}, ID {$file->id}.", null, 'danger', true, 'alert');
        }

        return $result;
    }

    /** Serve after re-checking the fingerprint; a tampered or missing file is never served. */
    public function response(Request $request, EvidenceFile $file, bool $download = false): BinaryFileResponse
    {
        abort_if($file->isVoided() && ! $request->user()?->is_platform_admin, 410, 'This file was voided.');
        $result = $this->verify($file);
        abort_if($result !== 'ok', 409, $result === 'missing' ? 'The file is missing from storage.' : 'The file no longer matches its fingerprint and will not be served. Administrators have been alerted.');

        return $this->files->response($request, $file->path, public: false, download: $download);
    }

    public function void(EvidenceFile $file, string $reason, User $by): void
    {
        if ($file->isVoided()) {
            return;
        }
        $file->forceFill(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => mb_substr($reason, 0, 255)])->save();
        audit('evidence.voided', "Evidence {$file->original_name} voided: {$reason}", $file->owner ?? $file, [], [], ['evidence_file_id' => $file->id]);
    }
}
