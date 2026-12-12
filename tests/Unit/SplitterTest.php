<?php

declare(strict_types=1);

namespace Intervention\Gif\Tests\Unit;

use GdImage;
use Generator;
use Intervention\Gif\Builder;
use Intervention\Gif\Decoder;
use Intervention\Gif\DisposalMethod;
use Intervention\Gif\GifDataStream;
use Intervention\Gif\Splitter;
use Intervention\Gif\Tests\BaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class SplitterTest extends BaseTestCase
{
    public function testCreate(): void
    {
        $splitter = Splitter::create(new GifDataStream());
        $this->assertInstanceOf(Splitter::class, $splitter);
    }

    public function testDecode(): void
    {
        $splitter = Splitter::decode($this->imagePath('animation1.gif'));
        $this->assertInstanceOf(Splitter::class, $splitter);
    }

    public function testIterator(): void
    {
        $splitter = Splitter::decode($this->imagePath('animation1.gif'))->split();

        foreach ($splitter as $item) {
            $this->assertInstanceOf(GifDataStream::class, $item);
        }

        foreach ($splitter->flatten() as $item) {
            $this->assertInstanceOf(GdImage::class, $item);
        }
    }

    public function testSplit(): void
    {
        $decoded = Decoder::decode($this->imagePath('animation1.gif'));
        $splitter = Splitter::create($decoded)->split();
        $this->assertCount(8, $splitter->frames());
        foreach ($splitter->frames() as $gif) {
            $this->assertInstanceOf(GifDataStream::class, $gif);
            $this->assertEquals(20, $gif->logicalScreenDescriptor()->width());
            $this->assertEquals(15, $gif->logicalScreenDescriptor()->height());
            $this->assertInstanceOf(GifDataStream::class, Decoder::decode($gif->encode()));
        }

        foreach ($splitter->flatten() as $gif) {
            $this->assertInstanceOf(GdImage::class, $gif);
        }
    }

    public function testEach(): void
    {
        $count = 0;
        Splitter::decode($this->imagePath('animation2.gif'))
            ->split()
            ->each(function () use (&$count): void {
                $count++;
            });

        $this->assertEquals(6, $count);
    }

    public function testGetDelays(): void
    {
        $decoded = Decoder::decode($this->imagePath('animation2.gif'));
        $delays = Splitter::create($decoded)->split()->delays();
        $this->assertEquals($delays, array_fill(0, 6, 13));
    }

    public function testGetLoopCount(): void
    {
        // 2 repetitions in gif means 3 loops
        $decoded = Decoder::decode($this->imagePath('animation1.gif'));
        $this->assertEquals(3, Splitter::create($decoded)->split()->loops());

        // 0 repetitions in gif means 0 (aka infinite) loops
        $decoded = Decoder::decode($this->imagePath('animation2.gif'));
        $this->assertEquals(0, Splitter::create($decoded)->split()->loops());

        // no repetitions in gif means one single loop
        $decoded = Decoder::decode($this->imagePath('static.gif'));
        $this->assertEquals(1, Splitter::create($decoded)->split()->loops());
    }

    public function testSplitStatic(): void
    {
        $decoded = Decoder::decode($this->imagePath('static.gif'));
        $splitter = Splitter::create($decoded)->split();
        $this->assertCount(1, $splitter->frames());
        foreach ($splitter->frames() as $gif) {
            $this->assertInstanceOf(GifDataStream::class, $gif);
            $this->assertEquals(16, $gif->logicalScreenDescriptor()->width());
            $this->assertEquals(10, $gif->logicalScreenDescriptor()->height());
            $this->assertInstanceOf(GifDataStream::class, Decoder::decode($gif->encode()));
        }

        foreach ($splitter->flatten() as $frame) {
            $this->assertInstanceOf(GdImage::class, $frame);
        }
    }

    public function testGetDelaysStatic(): void
    {
        $decoded = Decoder::decode($this->imagePath('static.gif'));
        $delays = Splitter::create($decoded)->split()->delays();
        $this->assertEquals($delays, [0]);
    }

    /**
     * @param array{red: int, green: int, blue: int, alpha: int} $expected
     */
    #[DataProvider('disposalMethodProvider')]
    public function testFlattenDisposalMethod(DisposalMethod $disposalMethod, array $expected): void
    {
        $gif = Builder::canvas(30, 20)
            ->addFrame($this->gifData(30, 20, 0, 0, 255))
            ->addFrame($this->gifData(10, 10, 255, 0, 0))
            ->addFrame($this->gifData(10, 10, 0, 255, 0), left: 20, top: 10)
            ->gifDataStream();

        $gif->frames()[0]->graphicControlExtension()->setDisposalMethod(DisposalMethod::NONE);
        $gif->frames()[1]->graphicControlExtension()->setDisposalMethod($disposalMethod);

        $frames = Splitter::create($gif)->split()->flatten()->frames();

        // second frame on top of first frame
        $this->assertGdColor(['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0], $frames[1], 5, 5);
        $this->assertGdColor(['red' => 0, 'green' => 0, 'blue' => 255, 'alpha' => 0], $frames[1], 15, 5);

        // third frame on top of what is left of the first two frames
        $this->assertGdColor($expected, $frames[2], 5, 5);
        $this->assertGdColor(['red' => 0, 'green' => 0, 'blue' => 255, 'alpha' => 0], $frames[2], 15, 5);
        $this->assertGdColor(['red' => 0, 'green' => 255, 'blue' => 0, 'alpha' => 0], $frames[2], 25, 15);
    }

    public static function disposalMethodProvider(): Generator
    {
        yield 'undefined' => [
            DisposalMethod::UNDEFINED,
            ['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0],
        ];
        yield 'none' => [
            DisposalMethod::NONE,
            ['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0],
        ];
        yield 'background' => [
            DisposalMethod::BACKGROUND,
            ['red' => 255, 'green' => 0, 'blue' => 255, 'alpha' => 127],
        ];
        yield 'previous' => [
            DisposalMethod::PREVIOUS,
            ['red' => 0, 'green' => 0, 'blue' => 255, 'alpha' => 0],
        ];
    }

    public function testFlattenFirstFrameSmallerThanCanvas(): void
    {
        $builder = Builder::canvas(30, 20)->addFrame($this->gifData(10, 10, 255, 0, 0), left: 5, top: 5);

        foreach ([1, 2] as $count) {
            $frames = Splitter::create($builder->gifDataStream())->split()->flatten()->frames();

            $this->assertCount($count, $frames);
            $this->assertEquals(30, imagesx($frames[0]));
            $this->assertEquals(20, imagesy($frames[0]));
            $this->assertEquals(127, imagecolorsforindex($frames[0], imagecolorat($frames[0], 4, 4))['alpha']);
            $this->assertGdColor(['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0], $frames[0], 5, 5);
            $this->assertGdColor(['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0], $frames[0], 14, 14);

            $builder->addFrame($this->gifData(10, 10, 0, 255, 0), left: 20, top: 10);
        }
    }

    public function testFlattenKeepsTransparencyInOutput(): void
    {
        $gif = Builder::canvas(30, 20)
            ->addFrame($this->gifData(10, 10, 255, 0, 0))
            ->addFrame($this->gifData(10, 10, 0, 255, 0), left: 20, top: 10)
            ->gifDataStream();

        foreach (Splitter::create($gif)->split()->flatten()->frames() as $frame) {
            ob_start();
            imagepng($frame);
            $png = imagecreatefromstring((string) ob_get_clean());

            $this->assertInstanceOf(GdImage::class, $png);
            $this->assertEquals(127, imagecolorsforindex($png, imagecolorat($png, 15, 5))['alpha']);
        }
    }

    public function testFlattenWithoutGraphicControlExtension(): void
    {
        $gif = Decoder::decode($this->imagePath('red.gif'));
        $gif->addFrame(Decoder::decode($this->imagePath('green.gif'))->firstFrame());

        $this->assertNull($gif->frames()[0]->graphicControlExtension());
        $this->assertNull($gif->frames()[1]->graphicControlExtension());

        $frames = Splitter::create($gif)->split()->flatten()->frames();

        $this->assertCount(2, $frames);
        $this->assertContainsOnlyInstancesOf(GdImage::class, $frames);
    }

    /**
     * Create gif data in given size and color.
     */
    private function gifData(int $width, int $height, int $red, int $green, int $blue): string
    {
        $gd = imagecreate($width, $height);
        imagecolorallocate($gd, $red, $green, $blue); // first color is background color

        ob_start();
        imagegif($gd);

        return (string) ob_get_clean();
    }

    /**
     * @param array{red: int, green: int, blue: int, alpha: int} $expected
     */
    private function assertGdColor(array $expected, GdImage $gd, int $x, int $y): void
    {
        $this->assertEquals($expected, imagecolorsforindex($gd, imagecolorat($gd, $x, $y)));
    }
}
