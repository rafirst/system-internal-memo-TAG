<?php

namespace App\Http\Controllers;

use App\Models\Memo;
use App\Models\MemoAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function preview(Memo $memo, MemoAttachment $attachment): StreamedResponse
    {
        $this->authorizeAttachmentAccess($memo, $attachment);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        $mimeType = Storage::disk('local')->mimeType($attachment->path);
        abort_unless(in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);

        return Storage::disk('local')->response(
            $attachment->path,
            $attachment->original_name,
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    public function download(Memo $memo, MemoAttachment $attachment)
    {
        $this->authorizeAttachmentAccess($memo, $attachment);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    private function authorizeAttachmentAccess(Memo $memo, MemoAttachment $attachment): void
    {
        if (in_array($attachment->type, ['payment_proof', 'payment_document'], true)) {
            Gate::authorize('viewPayment', $memo);

            return;
        }

        Gate::authorize('view', $memo);
    }
}
