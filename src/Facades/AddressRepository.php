<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Facades;

use Innobrain\OnOfficeAdapter\Dtos\OnOfficeResponse;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeResponsePage;
use Innobrain\OnOfficeAdapter\Query\AddressBuilder;
use Innobrain\OnOfficeAdapter\Query\AddressFileBuilder;
use Innobrain\OnOfficeAdapter\Query\AddressHierarchyContactBuilder;
use Innobrain\OnOfficeAdapter\Repositories\AddressRepository as RootRepository;

/**
 * @see RootRepository
 *
 * @method static AddressBuilder query()
 * @method static AddressFileBuilder files(int $addressId)
 * @method static AddressHierarchyContactBuilder hierarchyContacts(int $addressId)
 */
class AddressRepository extends BaseRepository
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
