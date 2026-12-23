<?php declare(strict_types=1);

namespace Tests\Unit;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * Every text exists in every complete language and every localised mail template in every language (the test of web-project).
 *
 * Slovak texts of the interface are NOT complete (decided 2026-12-22: only the Slovak mails were written; 870 keys wait for the
 * user to decide whether bb needs Slovak). So `sk` is left out of the comparison of the keys: what is missing falls back to
 * Czech. A Slovak file may still not contain a key that Czech does not have. When the texts are written, move `sk` to
 * CompleteLocales.
 */
class TranslationsAreCompleteCest
{
    /** languages that have every text */
    private const array CompleteLocales = ['cs', 'en'];

    /** languages with only a part of the texts */
    private const array PartialLocales = ['sk'];

    /** keys of the code that are finished at run time (`ERROR_UPLOAD . '.' . $reason`) */
    private const array KeyPrefixes = ['admin-rank.error.image'];

    public function everyTranslationKeyExistsInEveryCompleteLanguage(UnitTester $I) : void
    {
        $problems = [];
        $domains = $this->localised('json');

        $I->assertNotSame([], $domains);

        foreach ($domains as $domain) {
            $keys = [];

            foreach (self::CompleteLocales as $locale) {
                $path = $domain . '.' . $locale . '.json';

                if (!is_file($path)) {
                    $problems[] = $path . ': missing';

                    continue;
                }

                $keys[$locale] = $this->keysOfFile($I, $path);
            }

            $all = array_unique(array_merge([], ...array_values($keys)));

            foreach ($keys as $locale => $present) {
                foreach (array_diff($all, $present) as $missing) {
                    $problems[] = $domain . '.' . $locale . '.json: missing key ' . $missing;
                }
            }

            foreach (self::PartialLocales as $locale) {
                $path = $domain . '.' . $locale . '.json';

                foreach (is_file($path) ? array_diff($this->keysOfFile($I, $path), $all) : [] as $unknown) {
                    $problems[] = $path . ': unknown key ' . $unknown;
                }
            }
        }

        $I->assertSame([], $problems, implode("\n", $problems));
    }

    public function everyLocalisedTemplateExistsInEveryLanguage(UnitTester $I) : void
    {
        $problems = [];
        $templates = $this->localised('latte');

        $I->assertNotSame([], $templates);

        foreach ($templates as $template) {
            foreach ([...self::CompleteLocales, ...self::PartialLocales] as $locale) {
                if (!is_file($template . '.' . $locale . '.latte')) {
                    $problems[] = $template . '.' . $locale . '.latte is missing';
                }
            }
        }

        $I->assertSame([], $problems, implode("\n", $problems));
    }

    public function everyKeyWrittenInTheCodeIsTranslated(UnitTester $I) : void
    {
        $translated = [];

        foreach ($this->localised('json') as $domain) {
            foreach ($this->keysOfFile($I, $domain . '.cs.json') as $key) {
                $translated[basename($domain) . '.' . $key] = true;
            }
        }

        $problems = [];
        $used = 0;

        foreach ($this->files() as $file) {
            if (!in_array($file->getExtension(), ['php', 'latte'], true)) {
                continue;
            }

            // a literal key of a page or of the shared messages; a key ending with a dot is finished at run time
            preg_match_all(
                '~(?:[\'"]|\{_)((?:(?:admin|web|forum)-[A-Za-z]+(?:-[A-Za-z]+)*|messages|forms)\.[A-Za-z0-9_.]*[A-Za-z0-9_])(?=[\'"}|,])~',
                (string) file_get_contents($file->getPathname()),
                $matches
            );

            foreach ($matches[1] as $key) {
                $used++;

                if (!isset($translated[$key]) && !in_array($key, self::KeyPrefixes, true)) {
                    $problems[] = $file->getFilename() . ': ' . $key;
                }
            }
        }

        $I->assertGreaterThan(100, $used);
        $I->assertSame([], $problems, implode("\n", $problems));
    }

    public function czechTextsHaveNoKnownTypos(UnitTester $I) : void
    {
        $problems = [];
        $typos = ['Přechozí', '"Cancel"', 'andresu', ' is povinn', 'obsahovat číslicí', 'použite,'];

        foreach ($this->localised('json') as $domain) {
            $content = (string) file_get_contents($domain . '.cs.json');

            foreach ($typos as $typo) {
                if (str_contains($content, $typo)) {
                    $problems[] = $domain . '.cs.json: ' . $typo;
                }
            }
        }

        $I->assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * Nested objects of a file are the parts of a dotted key.
     *
     * @return list<string>
     */
    private function keysOfFile(UnitTester $I, string $path) : array
    {
        $content = json_decode((string) file_get_contents($path), true);
        $I->assertIsArray($content, $path . ' is not valid JSON');

        return $this->keys($content);
    }

    /**
     * @param array<mixed> $content
     * @return list<string>
     */
    private function keys(array $content, string $prefix = '') : array
    {
        $keys = [];

        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $keys = [...$keys, ...$this->keys($value, $prefix . $key . '.')];
            } else {
                $keys[] = $prefix . $key;
            }
        }

        return $keys;
    }

    /**
     * @return list<SplFileInfo>
     */
    private function files() : array
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/app', RecursiveDirectoryIterator::SKIP_DOTS));

        return array_values(iterator_to_array($files, false));
    }

    /**
     * @return list<string> paths without the `.<locale>.<extension>` end
     */
    private function localised(string $extension) : array
    {
        $found = [];
        $pattern = '~\.(' . implode('|', [...self::CompleteLocales, ...self::PartialLocales]) . ')\.' . $extension . '$~';

        foreach ($this->files() as $file) {
            $base = preg_replace($pattern, '', $file->getPathname(), -1, $count);

            if ($count === 1 && $base !== null) {
                $found[$base] = $base;
            }
        }

        return array_values($found);
    }
}
