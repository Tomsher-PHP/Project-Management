<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AttachmentController extends Controller
{
    public function view(Request $request, Attachment $attachment, AttachmentService $attachmentService): Response
    {
        return $attachmentService->viewAttachment($attachment, $request->user());
    }
}
