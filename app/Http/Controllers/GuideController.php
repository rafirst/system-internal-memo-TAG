<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GuideController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $path = storage_path('app/private/docs/Panduan-System-IM.pdf');

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename=Panduan-System-IM.pdf',
        ]);
    }
}
