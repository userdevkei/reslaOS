<?php

namespace App\Http\Controllers;

use App\Services\Files\FileServer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /files/{path} — public folders only (config/files.php).
 *
 * Registered outside the "web" middleware group (routes/files.php) on purpose:
 * no session means image requests can't overwrite the session's "previous URL",
 * which would otherwise make back() after a failed form submit redirect to a logo.
 */
class FileController extends Controller
{
    public function __construct(private FileServer $files) {}

    public function show(Request $request, string $path): BinaryFileResponse
    {
        $path = $this->files->normalise($path);

        abort_unless($this->files->isPublic($path), 404);

        return $this->files->response($request, $path, public: true, download: $request->boolean('download'));
    }
}
