<?php

namespace Pilot\Core\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pilot\Core\Support\Cms\AssetImageTransformation;

require_once __DIR__.'/../../src/Support/Cms/AssetImageTransformation.php';

class AssetImageTransformationTest extends TestCase
{
    private Container $previousContainer;

    private mixed $previousFacadeApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();
        $container = new Container;
        $container->instance('config', new Repository);
        $container->instance('validator', new Factory(new Translator(new ArrayLoader, 'en'), $container));
        Container::setInstance($container);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($container);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousFacadeApplication);
        Container::setInstance($this->previousContainer);

        parent::tearDown();
    }

    #[DataProvider('sizes')]
    public function test_it_scales_to_the_processing_limits(string $size, array $limits, array $expected): void
    {
        config($limits);
        $image = $this->transformation($size);

        $this->assertSame($expected, [$image->width, $image->height]);
        $this->assertLessThanOrEqual(config('cms.images.max_width', 4096), $image->width);
        $this->assertLessThanOrEqual(config('cms.images.max_height', 4096), $image->height);
        $this->assertLessThanOrEqual(config('cms.images.max_pixels', 16777216), $image->width * $image->height);
        $this->assertSame('contain', $image->fit);
        $this->assertSame('jpeg', $image->format);
        $this->assertSame(75, $image->quality);
    }

    public static function sizes(): array
    {
        return [
            'unchanged' => ['800x600', [], [800, 600]],
            'at the limit' => ['4096x4096', [], [4096, 4096]],
            'VisitMT hero' => ['4118x659', [], [4096, 655]],
            'portrait' => ['659x4118', [], [655, 4096]],
            'both dimensions' => ['8000x6000', [], [4096, 3072]],
            'custom width' => ['800x600', ['cms.images.max_width' => 400], [400, 300]],
            'custom height' => ['800x600', ['cms.images.max_height' => 300], [400, 300]],
            'pixel budget' => ['800x600', ['cms.images.max_pixels' => 120000], [400, 300]],
            'fractional pixel budget' => ['800x600', ['cms.images.max_pixels' => 100000], [365, 273]],
            'thin landscape' => ['99999x1', ['cms.images.max_pixels' => 10], [10, 1]],
            'thin portrait' => ['1x99999', ['cms.images.max_pixels' => 10], [1, 10]],
            'one pixel budget' => ['800x600', ['cms.images.max_pixels' => 1], [1, 1]],
        ];
    }

    public function test_normalized_requests_reuse_the_same_variant_key(): void
    {
        $this->assertSame(
            $this->transformation('4096x655')->cacheKey(),
            $this->transformation('4118x659')->cacheKey(),
        );
    }

    #[DataProvider('invalidQueries')]
    public function test_it_still_rejects_invalid_requests(array $query): void
    {
        $this->expectException(ValidationException::class);

        AssetImageTransformation::fromRequest(Request::create('/assets/1/photo.jpg', 'GET', $query), 'image/jpeg');
    }

    public static function invalidQueries(): array
    {
        return [
            'missing size' => [[]],
            'zero width' => [['size' => '0x600']],
            'negative height' => [['size' => '800x-1']],
            'invalid size' => [['size' => 'large']],
            'invalid fit' => [['size' => '4118x659', 'fit' => 'stretch']],
            'invalid format' => [['size' => '4118x659', 'format' => 'gif']],
            'invalid quality' => [['size' => '4118x659', 'quality' => 100]],
        ];
    }

    private function transformation(string $size): AssetImageTransformation
    {
        return AssetImageTransformation::fromRequest(Request::create('/assets/1/photo.jpg', 'GET', [
            'size' => $size,
            'fit' => 'contain',
            'format' => 'jpeg',
            'quality' => 75,
        ]), 'image/jpeg');
    }
}
