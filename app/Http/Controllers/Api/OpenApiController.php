<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class OpenApiController extends Controller
{
    public function show(): Response
    {
        $yaml = str_replace(
            ['{{SERVER_URL}}', '{{APP_NAME}}'],
            [rtrim(url('/api/v1'), '/'), config('app.name')],
            file_get_contents(resource_path('openapi/v1.yaml'))
        );

        return response($yaml, 200, ['Content-Type' => 'application/yaml; charset=UTF-8']);
    }
}
