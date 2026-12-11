<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Facades;

use Innobrain\OnOfficeAdapter\Dtos\OnOfficeResponse;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeResponsePage;
use Innobrain\OnOfficeAdapter\Query\AddressMatchBuilder;
use Innobrain\OnOfficeAdapter\Query\EstateBuilder;
use Innobrain\OnOfficeAdapter\Query\EstateFileBuilder;
use Innobrain\OnOfficeAdapter\Query\EstateLanguageBuilder;
use Innobrain\OnOfficeAdapter\Query\EstatePictureBuilder;
use Innobrain\OnOfficeAdapter\Repositories\EstateRepository as RootRepository;

/**
 * @see RootRepository
 *
 * @method static EstateBuilder query()
 * @method static EstateFileBuilder files(int $estateId)
 * @method static EstatePictureBuilder pictures(int|array<int, int> $estateId)
 * @method static EstateLanguageBuilder languages(int $estateId)
 * @method static AddressMatchBuilder matchingAddresses(array<string, mixed> $estateData)
 */
class EstateRepository extends BaseRepository
{
    /**
     * @param  OnOfficeResponsePage|OnOfficeResponse|array<int, OnOfficeResponsePage|OnOfficeResponse|array<int, OnOfficeResponsePage>>|null  $stubCallables
     */
    public static function fake(OnOfficeResponsePage|OnOfficeResponse|array|null $stubCallables): RootRepository
    {
        return tap(static::getFacadeRoot(), static function (RootRepository $fake) use ($stubCallables) {
            static::swap($fake->fake($stubCallables));
        });
    }

    protected static function getFacadeAccessor(): string
    {
        return RootRepository::class;
    }
}
