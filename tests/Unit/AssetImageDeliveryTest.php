<?php

namespace Pilot\Core\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Pilot\Core\Support\Cms\AssetImageDelivery;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__.'/../../src/Support/Cms/AssetImageDelivery.php';

class AssetImageDeliveryTest extends TestCase
{
    private Container $previousContainer;

    private mixed $previousFacadeApplication;

    private string $publicRoot;

    private string $otherRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();

        $this->publicRoot = sys_get_temp_dir().'/pilot-accel-public-'.bin2hex(random_bytes(4));
        $this->otherRoot = sys_get_temp_dir().'/pilot-accel-other-'.bin2hex(random_bytes(4));
        mkdir($this->publicRoot.'/assets/transforms/42', 0777, true);
        mkdir($this->otherRoot, 0777, true);
        file_put_contents($this->publicRoot.'/assets/transforms/42/variant.webp', 'webp-bytes');

        $container = new Container;
        $container->instance('config', new Repository([
            'cms' => [
                'images' => [
                    'accel_redirect' => '/internal-pilot-assets',
                ],
            ],
            'filesystems' => [
                'default' => 'public',
                'disks' => [
                    'public' => [
                        'driver' => 'local',
                        'root' => $this->publicRoot,
                    ],
                    'other' => [
                        'driver' => 'local',
                        'root' => $this->otherRoot,
                    ],
                ],
            ],
        ]));
        $container->instance('app', $container);
        $container->singleton('filesystem', fn (Container $app): FilesystemManager => new FilesystemManager($app));
        Container::setInstance($container);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($container);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousFacadeApplication);
        Container::setInstance($this->previousContainer);

        $this->deleteTree($this->publicRoot);
        $this->deleteTree($this->otherRoot);

        parent::tearDown();
    }

    public function test_it_streams_through_php_when_the_nginx_handshake_is_missing(): void
    {
        $response = $this->deliver(Request::create('/assets/42/photo.jpg'));

        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
        $this->assertSame('webp-bytes', $this->streamedContent($response));
    }

    public function test_it_hands_a_public_disk_file_to_nginx_when_accel_is_ready(): void
    {
        $request = Request::create('/assets/42/photo.jpg');
        $request->headers->set('X-Pilot-Accel', '1');

        $response = $this->deliver($request);

        $this->assertSame('', $response->getContent());
        $this->assertSame('/internal-pilot-assets/assets/transforms/42/variant.webp', $response->headers->get('X-Accel-Redirect'));
        $this->assertFalse($response->headers->has('Content-Length'));
        $this->assertSame('image/webp', $response->headers->get('Content-Type'));
    }

    public function test_it_keeps_php_streaming_when_accel_is_disabled(): void
    {
        config(['cms.images.accel_redirect' => '']);
        $request = Request::create('/assets/42/photo.jpg');
        $request->headers->set('X-Pilot-Accel', '1');

        $response = $this->deliver($request);

        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
        $this->assertSame('webp-bytes', $this->streamedContent($response));
    }

    public function test_it_refuses_accel_for_a_disk_outside_the_public_root(): void
    {
        file_put_contents($this->otherRoot.'/secret.webp', 'nope');
        $request = Request::create('/assets/42/photo.jpg');
        $request->headers->set('X-Pilot-Accel', '1');

        $response = (new AssetImageDelivery)->respond(
            $request,
            'other',
            'secret.webp',
            'secret.webp',
            ['Content-Type' => 'image/webp'],
        );

        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
        $this->assertSame('nope', $this->streamedContent($response));
    }

    public function test_it_refuses_accel_for_path_traversal(): void
    {
        $request = Request::create('/assets/42/photo.jpg');
        $request->headers->set('X-Pilot-Accel', '1');

        $response = (new AssetImageDelivery)->respond(
            $request,
            'public',
            'assets/transforms/42/../42/variant.webp',
            'variant.webp',
            ['Content-Type' => 'image/webp'],
        );

        $this->assertFalse($response->headers->has('X-Accel-Redirect'));
    }

    public function test_it_refuses_accel_when_the_file_is_missing(): void
    {
        $request = Request::create('/assets/42/photo.jpg');
        $request->headers->set('X-Pilot-Accel', '1');

        $this->expectException(\Throwable::class);

        (new AssetImageDelivery)->respond(
            $request,
            'public',
            'assets/transforms/42/missing.webp',
            'missing.webp',
            ['Content-Type' => 'image/webp'],
        );
    }

    private function deliver(Request $request): Response
    {
        return (new AssetImageDelivery)->respond(
            $request,
            'public',
            'assets/transforms/42/variant.webp',
            'variant.webp',
            ['Content-Type' => 'image/webp'],
        );
    }

    private function streamedContent(Response $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    private function deleteTree(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($path);
    }
}
