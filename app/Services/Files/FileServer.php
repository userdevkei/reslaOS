<?php

namespace App\Services\Files;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves files stored under <project-root>/files.
 *
 * Public folders (config/files.php) are served by the session-less /files route.
 * Private files must be served by the owning module's controller, after its own
 * record-level permission check:  return app(FileServer::class)->response($request, $path, public: false);
 */
class FileServer
{
    public const DISK = 'files';

    /** Types a browser could execute or render as a document: always downloaded, never inline. */
    private const FORCE_DOWNLOAD = [
        'text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'application/xml',
        'application/javascript', 'text/javascript',
    ];

    public function isPublic(string $path): bool
    {
        $first = explode('/', $path, 2)[0];

        return in_array($first, config('files.public', []), true);
    }

    /** Rejects traversal, hidden files, absolute paths and null bytes. Returns a clean relative path. */
    public function normalise(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        if ($path === ''
            || str_contains($path, "\0")
            || preg_match('#(^|/)\.#', $path)          // "..", "./", ".env", ".gitignore"
            || preg_match('#^[A-Za-z]:#', $path)) {    // Windows drive letters
            throw new NotFoundHttpException();
        }

        return $path;
    }

    public function response(Request $request, string $path, bool $public, bool $download = false): BinaryFileResponse
    {
        $path = $this->normalise($path);
        $disk = Storage::disk(self::DISK);

        $root = realpath($disk->path(''));
        $real = realpath($disk->path($path));

        // Resolve symlinks and confirm the file really sits inside /files.
        if ($root === false || $real === false || ! is_file($real)
            || ! str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            throw new NotFoundHttpException();
        }

        $response = new BinaryFileResponse($real, 200, [
            'X-Content-Type-Options'  => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ], $public, null, true, true);

        $mime = $response->getFile()->getMimeType() ?? 'application/octet-stream';
        $disposition = ($download || in_array($mime, self::FORCE_DOWNLOAD, true))
            ? ResponseHeaderBag::DISPOSITION_ATTACHMENT
            : ResponseHeaderBag::DISPOSITION_INLINE;
        $response->setContentDisposition($disposition, basename($real));

        if ($public) {
            // Uploads get random file names, so a URL never changes content: cache hard.
            $response->setPublic();
            $response->setMaxAge((int) config('files.max_age', 31536000));
            $response->setImmutable();
        } else {
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
        }

        $response->isNotModified($request); // turns into 304 when ETag/Last-Modified match

        return $response;
    }
}
