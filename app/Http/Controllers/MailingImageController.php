<?php

namespace App\Http\Controllers;

use App\Traits\ApiResponser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

/**
 * Images used in mailings (header image and images inside the message).
 *
 * Email practice: images are hosted here and referenced by absolute URL (no
 * base64/attachments, which Gmail and Outlook strip), limited to email-safe
 * formats, downscaled to 1200px wide (2x the 600px email column) and
 * re-encoded so EXIF/GPS metadata is dropped. Files are never deleted
 * automatically: emails already delivered keep pointing at them.
 */
class MailingImageController extends Controller
{
    use ApiResponser;

    private const DIR = 'images/mailings';
    private const MAX_WIDTH = 1200;
    private const MAX_UPLOAD_KB = 10240;
    private const MAX_GIF_KB = 3072;
    private const JPEG_QUALITY = 82;

    /** POST api/mailings/images (admin) — multipart field "upload". */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'upload' => 'required|file|mimes:jpeg,jpg,png,gif,webp|max:' . self::MAX_UPLOAD_KB,
        ], [
            'upload.mimes' => 'Only JPEG, PNG, GIF or WebP images are allowed.',
            'upload.max' => 'The image may not be larger than 10 MB.',
        ]);
        if ($validator->fails()) {
            return $this->errorResponse($validator->messages(), 422);
        }

        $file = $request->file('upload');
        $mime = $file->getMimeType();

        try {
            if ($mime === 'image/gif') {
                if ($file->getSize() > self::MAX_GIF_KB * 1024) {
                    return $this->errorResponse(['upload' => ['Animated GIFs may not be larger than 3 MB.']], 422);
                }
                [$width, $height] = getimagesize($file->getRealPath()) ?: [null, null];
                $path = $file->storeAs(self::DIR, Str::uuid() . '.gif', 'public');
            } else {
                $manager = new ImageManager(['driver' => 'gd']);
                $img = $manager->make($file->getRealPath());
                try {
                    $img->orientate(); // honour phone camera rotation before EXIF is dropped
                } catch (\Throwable $e) {
                    // No/invalid EXIF.
                }
                $img->resize(self::MAX_WIDTH, null, function ($c) {
                    $c->aspectRatio();
                    $c->upsize();
                });

                // PNG keeps transparency (logos); everything else becomes JPEG
                // (WebP is not supported by Outlook desktop).
                $ext = $mime === 'image/png' ? 'png' : 'jpg';
                if ($ext === 'jpg') {
                    $img = $manager->canvas($img->width(), $img->height(), '#ffffff')->insert($img);
                }
                $encoded = (string) $img->encode($ext, self::JPEG_QUALITY);
                $width = $img->width();
                $height = $img->height();

                $path = self::DIR . '/' . Str::uuid() . '.' . $ext;
                Storage::disk('public')->put($path, $encoded);
            }
        } catch (\Throwable $e) {
            Log::warning('Mailing image upload failed: ' . $e->getMessage());
            return $this->errorResponse('The image could not be processed.', 422);
        }

        return $this->successResponse([
            'url' => rtrim(config('app.url'), '/') . '/storage/' . $path,
            'path' => $path,
            'width' => $width,
            'height' => $height,
        ], 'Image uploaded.', 201);
    }
}
