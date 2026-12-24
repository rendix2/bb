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
     * Every size of a color table, with the other bits of its byte both off and on. The table is filled with ";" (the trailer): a
     * table counted shorter ends the walk in it, one counted longer jumps over the frame behind it.
     */
    public function theColorTablesOfEverySizeAreJumpedOver(UnitTester $I) : void
    {
        $rule = new UploadedImageRule();

        foreach (range(0, 7) as $size) {
            foreach ([0x80 | $size, 0xF8 | $size] as $packed) {
                $table = str_repeat(';', 3 * 2 ** ($size + 1));
                $global = 'GIF89a' . "\x01\x00\x01\x00" . chr($packed) . "\x00\x00" . $table;
                $local = ",\x00\x00\x00\x00\x01\x00\x01\x00" . chr($packed) . $table . "\x02\x02D\x01\x00";

                $I->assertTrue($rule->isAnimatedGif($global . self::FRAME . self::FRAME . ';'), 'global ' . $packed);
                $I->assertFalse($rule->isAnimatedGif($global . self::FRAME . ';'), 'global ' . $packed);
                $I->assertTrue($rule->isAnimatedGif(self::HEADER . $local . self::FRAME . ';'), 'local ' . $packed);
                $I->assertFalse($rule->isAnimatedGif(self::HEADER . $local . ';'), 'local ' . $packed);
            }
        }

        // without the flag there is no table, whatever the other bits say
        $header = "GIF89a\x01\x00\x01\x00\x7F\x00\x00";
        $I->assertTrue($rule->isAnimatedGif($header . self::FRAME . self::FRAME . ';'));
        $frame = ",\x00\x00\x00\x00\x01\x00\x01\x00\x7F\x02\x02D\x01\x00";
        $I->assertTrue($rule->isAnimatedGif(self::HEADER . $frame . self::FRAME . ';'));
    }

    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('gifs')]
    public function theFramesOfGifAreCounted(UnitTester $I, Example $example) : void
    {
        [$encoded, $animated] = [$example[0], $example[1]];
        assert(is_string($encoded));
        $content = base64_decode($encoded, true);
        assert(is_string($content));

        $I->assertSame($animated, new UploadedImageRule()->isAnimatedGif($content));
    }

    /**
     * The files are in base64: Codeception writes the values of an example into the name of the test in junit.xml, raw bytes make it
     * invalid XML and `make infection` stops.
     *
     * @return array<string, array{string, bool}>
     */
    protected function gifs() : array
    {
        return array_map(
            static fn (array $case) : array => [base64_encode($case[0]), $case[1]],
            [
                'one frame' => [self::HEADER . self::EXTENSION . self::FRAME . ';', false],
                'two frames' => [self::HEADER . self::FRAME . self::FRAME . ';', true],
                'two frames with extensions' => [self::HEADER . self::EXTENSION . self::FRAME . self::EXTENSION . self::FRAME . ';', true],
                // the global color table (2 colors) is jumped over, a "," in it is no frame
                'comma in the color table' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00,,,,,," . self::FRAME . ';', false],
                'two frames after the color table' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00,,,,,," . self::FRAME . self::FRAME . ';', true],
                'behind the trailer' => [self::HEADER . self::FRAME . ';' . self::FRAME, false],
                'cut in the descriptor' => [self::HEADER . ',', false],
                // nothing is read behind the end of a file that is cut (a warning fails the test)
                'no trailer' => [self::HEADER . self::FRAME, false],
                'cut before the terminator' => [self::HEADER . substr(self::FRAME, 0, -1), false],
                'the descriptor one byte short' => [self::HEADER . substr(self::FRAME, 0, 9), false],
                // whatever follows the trailer is not walked, even behind a gap of its own length
                'a frame far behind the trailer' => [self::HEADER . self::FRAME . ';' . str_repeat("\x00", 60) . self::FRAME, false],
                'too short' => ['GIF89a', false],
            ],
        );
    }
}
