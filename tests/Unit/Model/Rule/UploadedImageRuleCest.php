<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\UploadedImageRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Utils\ImageType;
use Tests\Support\UnitTester;

class UploadedImageRuleCest
{
    /** the header and the screen of a GIF without a global color table */
    private const string HEADER = "GIF89a\x01\x00\x01\x00\x00\x00\x00";

    /** an image of one pixel: the descriptor, the minimum code size, one sub-block and the terminator */
    private const string FRAME = ",\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00";

    /** a graphic control extension */
    private const string EXTENSION = "!\xF9\x04\x00\x0A\x00\x00\x00";

    public function onlyJpegPngGifAndWebpAreTaken(UnitTester $I) : void
    {
        $rule = new UploadedImageRule();

        foreach ([ImageType::JPEG, ImageType::PNG, ImageType::GIF, ImageType::WEBP] as $type) {
            $I->assertTrue($rule->isAllowedType($type));
        }

        $I->assertFalse($rule->isAllowedType(ImageType::BMP));
        $I->assertFalse($rule->isAllowedType(null));
    }

    public function neitherSideMayExceedTheLimit(UnitTester $I) : void
    {
        $rule = new UploadedImageRule();

        $I->assertFalse($rule->isTooBig(100, 50, 100, 50));
        $I->assertTrue($rule->isTooBig(101, 50, 100, 50));
        $I->assertTrue($rule->isTooBig(100, 51, 100, 50));
    }

    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('gifs')]
    public function theFramesOfGifAreCounted(UnitTester $I, Example $example) : void
    {
        [$content, $animated] = [$example[0], $example[1]];
        assert(is_string($content));

        $I->assertSame($animated, new UploadedImageRule()->isAnimatedGif($content));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    protected function gifs() : array
    {
        return [
            'one frame' => [self::HEADER . self::EXTENSION . self::FRAME . ';', false],
            'two frames' => [self::HEADER . self::FRAME . self::FRAME . ';', true],
            'two frames with extensions' => [self::HEADER . self::EXTENSION . self::FRAME . self::EXTENSION . self::FRAME . ';', true],
            // the global color table (2 colors) is jumped over, a "," in it is no frame
            'comma in the color table' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00,,,,,," . self::FRAME . ';', false],
            'two frames after the color table' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00,,,,,," . self::FRAME . self::FRAME . ';', true],
            'behind the trailer' => [self::HEADER . self::FRAME . ';' . self::FRAME, false],
            'cut in the descriptor' => [self::HEADER . ',', false],
            'too short' => ['GIF89a', false],
        ];
    }
}
