<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\DefaultLanguageService;
use App\Model\Entity\LanguageEntity;
use DateTimeImmutable;
use Ramsey\Uuid\Uuid;
use Tests\Support\MutationTester;

/**
 * The language of a new user is found by its file name, not by its place in the table; of two with that name the older one.
 * Every test runs in a transaction that is rolled back.
 *
 * Target: app/Core/DefaultLanguageService.php
 * Missed because: the default language is also the first one of the fixtures
 * Found: 2026-12-23 by `make infection`
 */
class DefaultLanguageCest
{
    public function _before(MutationTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(MutationTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function itIsFoundByItsFileNameAndTheOlderOfTwo(MutationTester $I) : void
    {
        $service = $I->grabService(DefaultLanguageService::class);
        $first = $service->get();
        $fileName = $first->fileName;

        // the first row of the table is not the default any more
        $first->fileName = 'renamed';
        $I->em()->flush();
        $older = $this->addLanguage($I, $fileName, 'xa');
        $this->addLanguage($I, $fileName, 'xb');

        $I->assertSame($older->id, $service->get()->id);

        // an updated row is at the end of the table: without the order the newer one would come first
        $older->name = 'Updated';
        $I->em()->flush();

        $I->assertSame($older->id, $service->get()->id);
    }

    private function addLanguage(MutationTester $I, string $fileName, string $locale) : LanguageEntity
    {
        $language = new LanguageEntity(new DateTimeImmutable());
        $language->uuid = Uuid::uuid4();
        $language->name = 'Mutation';
        $language->fileName = $fileName;
        $language->locale = $locale;

        $I->em()->persist($language);
        $I->em()->flush();

        return $language;
    }
}
