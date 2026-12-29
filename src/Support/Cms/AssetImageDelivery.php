<?php

namespace Pilot\Core\Support\Cms;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class AssetImageDelivery
{
    /**
     * @param  array<string, string>  $headers
     */
    public function respond(Request $request, string $diskName, string $path, string $filename, array $headers): Response
    {
        $disk = Storage::disk($diskName);
        $accel = $this->accelRedirect($request, $diskName, $disk, $path);

        if ($accel === null) {
            return $disk->response($path, $filename, $headers);
        }

        $response = new Response('', 200, $headers);
        $response->headers->set('X-Accel-Redirect', $accel);
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(
                ResponseHeaderBag::DISPOSITION_INLINE,
                $filename,
                $this->fallbackFilename($filename),
            ),
        );
        // nginx must set the real length after the internal redirect.
        $response->headers->remove('Content-Length');

        return $response;
    }

    protected function accelRedirect(Request $request, string $diskName, mixed $disk, string $path): ?string
    {
        $prefix = trim((string) config('cms.images.accel_redirect', ''));

        if ($prefix === '' || $path === '' || str_contains($path, '..') || str_contains($path, '\\')) {
            return null;
        }

        // Fail closed unless nginx marked this request. An env-only enable
        // would otherwise return an empty 200 with no image body.
        if ($request->headers->get('X-Pilot-Accel') !== '1') {
            return null;
        }

        if ((config("filesystems.disks.{$diskName}.driver") ?? null) !== 'local') {
            return null;
        }

        if (! $disk instanceof FilesystemAdapter) {
            return null;
        }

        $root = realpath($disk->path(''));
        $accelRoot = realpath((string) (config('filesystems.disks.public.root') ?: storage_path('app/public')));

        if ($root === false || $accelRoot === false || $root !== $accelRoot) {
            return null;
        }

        if (! $disk->exists($path)) {
            return null;
        }

        $encoded = implode('/', array_map(rawurlencode(...), explode('/', ltrim($path, '/'))));

        return '/'.trim($prefix, '/').'/'.$encoded;
    }

    protected function fallbackFilename(string $filename): string
    {
        return str_replace('%', '', Str::ascii($filename));
    }
}
