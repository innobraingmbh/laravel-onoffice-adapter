<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Innobrain\OnOfficeAdapter\Facades\SettingRepository;
use Innobrain\OnOfficeAdapter\Query\Builder;
use Innobrain\OnOfficeAdapter\Services\OnOfficeService;

describe('select', function () {
    it('should set the columns property to the given columns', function () {
        $builder = new Builder;

        $builder->select(['ID', 'Name']);

        expect($builder->columns)->toBe(['ID', 'Name']);
    });

    it('should wrap the given columns in an array if it is a string', function () {
        $builder = new Builder;

        $builder->select('ID');

        expect($builder->columns)->toBe(['ID']);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->select('ID');

        expect($result)->toBeInstanceOf(Builder::class);
    });

    it('should add the given column to the columns property', function () {
        $builder = new Builder;

        $builder->select('ID');
        $builder->addSelect('Name');

        expect($builder->columns)->toBe(['ID', 'Name']);
    });

    it('should wrap the given column in an array if it is a string', function () {
        $builder = new Builder;

        $builder->select('ID');
        $builder->addSelect('Name');

        expect($builder->columns)->toBe(['ID', 'Name']);
    });
});

describe('modifies', function () {
    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->addModify('Name', 'Foo');

        expect($result)->toBeInstanceOf(Builder::class);
    });

    it('should add modifies parameters', function () {
        $builder = new Builder;

        $builder->addModify('Name', 'Foo');

        expect($builder->modifies)->toBe(['Name' => 'Foo']);
    });

    it('should add multiple modifies parameters', function () {
        $builder = new Builder;

        $builder->addModify('Name', 'Foo');
        $builder->addModify('ID', 1);

        expect($builder->modifies)->toBe(['Name' => 'Foo', 'ID' => 1]);
    });

    it('should add multiple modifies parameters with the same key', function () {
        $builder = new Builder;

        $builder->addModify('Name', 'Foo');
        $builder->addModify('Name', 'Bar');

        expect($builder->modifies)->toBe(['Name' => 'Bar']);
    });

    it('should add multiple modifies parameters as array', function () {
        $builder = new Builder;

        $builder->addModify([
            'Name' => 'Foo',
            'ID' => 1,
        ]);

        expect($builder->modifies)->toBe(['Name' => 'Foo', 'ID' => 1]);
    });
});

describe('orderBy', function () {
    it('should add the given column and direction to the orderBy property', function () {
        $builder = new Builder;

        $builder->orderBy('ID');

        expect($builder->orderBy)->toBe([['ID', 'ASC']]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->orderBy('ID');

        expect($result)->toBeInstanceOf(Builder::class);
    });

    it('should convert the direction to uppercase', function () {
        $builder = new Builder;

        $builder->orderBy('ID', 'desc');

        expect($builder->orderBy)->toBe([['ID', 'DESC']]);
    });

    it('should add multiple order by columns', function () {
        $builder = new Builder;

        $builder->orderBy('ID', 'desc');
        $builder->orderBy('Name');

        expect($builder->orderBy)->toBe([['ID', 'DESC'], ['Name', 'ASC']]);
    });

    it('should order desc', function () {
        $builder = new Builder;

        $builder->orderByDesc('ID');

        expect($builder->orderBy)->toBe([['ID', 'DESC']]);
    });
});

describe('offset', function () {
    it('should set the offset property to the given value', function () {
        $builder = new Builder;

        $builder->offset(10);

        expect($builder->offset)->toBe(10);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->offset(10);

        expect($result)->toBeInstanceOf(Builder::class);
    });

    it('should not allow negative values', function () {
        $builder = new Builder;

        $builder->offset(-10);

        expect($builder->offset)->toBe(0);
    });
});

describe('limit', function () {
    it('should set the limit property to the given value', function () {
        $builder = new Builder;

        $builder->limit(10);

        expect($builder->limit)->toBe(10);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->limit(10);

        expect($result)->toBeInstanceOf(Builder::class);
    });

    it('should not allow negative values', function () {
        $builder = new Builder;

        $builder->limit(-10);

        expect($builder->limit)->toBe(-1);
    });
});

describe('where', function () {
    it('should add the given filter to the filters property', function () {
        $builder = new Builder;

        $builder->where('ID', '=', 1);

        expect($builder->filters)->toBe([
            'ID' => [
                ['=', 1],
            ],
        ]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->where('ID', '=', 1);

        expect($result)->toBeInstanceOf(Builder::class);
    });

    it('should add multiple filters', function () {
        $builder = new Builder;

        $builder->where('ID', '=', 1);
        $builder->where('Name', '=', 'John');

        expect($builder->filters)->toBe([
            'ID' => [
                ['=', 1],
            ],
            'Name' => [
                ['=', 'John'],
            ],
        ]);
    });

    it('should add multiple filters with different operators', function () {
        $builder = new Builder;

        $builder->where('ID', '=', 1);
        $builder->where('Name', 'LIKE', 'John');

        expect($builder->filters)->toBe([
            'ID' => [
                ['=', 1],
            ],
            'Name' => [
                ['LIKE', 'John'],
            ],
        ]);
    });

    it('should default the operator to equality', function () {
        $builder = new Builder;

        $builder->where('ID', 1);

        expect($builder->filters)->toBe([
            'ID' => [
                ['=', 1],
            ],
        ]);
    });

    it('should keep the operator when the value is null', function () {
        $builder = new Builder;

        $builder->where('Name', '!=', null);

        expect($builder->filters)->toBe([
            'Name' => [
                ['!=', null],
            ],
        ]);
    });
});

describe('whereNot', function () {
    it('should add a not equal filter to the filters property', function () {
        $builder = new Builder;

        $builder->whereNot('ID', 1);

        expect($builder->filters)->toBe([
            'ID' => [
                ['!=', 1],
            ],
        ]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->whereNot('ID', 1);

        expect($result)->toBeInstanceOf(Builder::class);
    });
});

describe('whereIn', function () {
    it('should add an in filter to the filters property', function () {
        $builder = new Builder;

        $builder->whereIn('ID', [1, 2, 3]);

        expect($builder->filters)->toBe([
            'ID' => [
                ['in', [1, 2, 3]],
            ],
        ]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->whereIn('ID', [1, 2, 3]);

        expect($result)->toBeInstanceOf(Builder::class);
    });
});

describe('whereNotIn', function () {
    it('should add a not in filter to the filters property', function () {
        $builder = new Builder;

        $builder->whereNotIn('ID', [1, 2, 3]);

        expect($builder->filters)->toBe([
            'ID' => [
                ['not in', [1, 2, 3]],
            ],
        ]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->whereNotIn('ID', [1, 2, 3]);

        expect($result)->toBeInstanceOf(Builder::class);
    });
});

describe('whereBetween', function () {
    it('should add a between filter to the filters property', function () {
        $builder = new Builder;

        $builder->whereBetween('ID', 1, 10);

        expect($builder->filters)->toBe([
            'ID' => [
                ['between', [1, 10]],
            ],
        ]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->whereBetween('ID', 1, 10);

        expect($result)->toBeInstanceOf(Builder::class);
    });

    it('should work with string values', function () {
        $builder = new Builder;

        $builder->whereBetween('date', '2023-01-01', '2023-12-31');

        expect($builder->filters)->toBe([
            'date' => [
                ['between', ['2023-01-01', '2023-12-31']],
            ],
        ]);
    });
});

describe('whereLike', function () {
    it('should add a like filter to the filters property', function () {
        $builder = new Builder;

        $builder->whereLike('Name', 'John');

        expect($builder->filters)->toBe([
            'Name' => [
                ['like', 'John'],
            ],
        ]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->whereLike('Name', 'John');

        expect($result)->toBeInstanceOf(Builder::class);
    });
});

describe('whereNotLike', function () {
    it('should add a not like filter to the filters property', function () {
        $builder = new Builder;

        $builder->whereNotLike('Name', 'John');

        expect($builder->filters)->toBe([
            'Name' => [
                ['not like', 'John'],
            ],
        ]);
    });

    it('should return the builder instance', function () {
        $builder = new Builder;

        $result = $builder->whereNotLike('Name', 'John');

        expect($result)->toBeInstanceOf(Builder::class);
    });
});

describe('getFilters', function () {
    it('should return the filters property', function () {
        $builder = new Builder;

        $builder->where('ID', '=', 1);

        $m = new ReflectionMethod($builder, 'getFilters');
        $filters = $m->invoke($builder);

        expect($filters)->toBe([
            'ID' => [
                [
                    'op' => '=',
                    'val' => 1,
                ],
            ],
        ]);
    });

    it('should return the filters property with multiple filters', function () {
        $builder = new Builder;

        $builder->where('ID', '=', 1);
        $builder->where('Name', 'LIKE', 'John');

        $m = new ReflectionMethod($builder, 'getFilters');
        $filters = $m->invoke($builder);

        expect($filters)->toBe([
            'ID' => [
                [
                    'op' => '=',
                    'val' => 1,
                ],
            ],
            'Name' => [
                [
                    'op' => 'LIKE',
                    'val' => 'John',
                ],
            ],
        ]);
    });
});

describe('getOrderBy', function () {
    it('should return the orderBy property', function () {
        $builder = new Builder;

        $builder->orderBy('ID', 'desc');

        $m = new ReflectionMethod($builder, 'getOrderBy');
        $orderBy = $m->invoke($builder);

        expect($orderBy)->toBe([
            'ID' => 'DESC',
        ]);
    });

    it('should return the orderBy property with multiple columns', function () {
        $builder = new Builder;

        $builder->orderBy('ID', 'desc');
        $builder->orderBy('Name');

        $m = new ReflectionMethod($builder, 'getOrderBy');
        $orderBy = $m->invoke($builder);

        expect($orderBy)->toBe([
            'ID' => 'DESC',
            'Name' => 'ASC',
        ]);
    });
});

describe('timeout', function () {
    $regionsResponse = fn (): GuzzleResponse => new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode([
        'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
        'response' => ['results' => [[
            'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:get',
            'resourceid' => '',
            'resourcetype' => 'regions',
            'cacheable' => true,
            'identifier' => '',
            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
            'status' => ['errorcode' => 0, 'message' => 'OK'],
        ]]],
    ]));

    it('sends the query with its own timeout', function () use ($regionsResponse) {
        $handler = new MockHandler([$regionsResponse()]);
        app()->instance(OnOfficeService::HTTP_HANDLER, $handler);

        SettingRepository::regions()->timeout(120)->get();

        expect($handler->getLastOptions()['timeout'])->toBe(120);
    });

    it('does not leak its timeout into the next query', function () use ($regionsResponse) {
        $handler = new MockHandler([$regionsResponse(), $regionsResponse()]);
        app()->instance(OnOfficeService::HTTP_HANDLER, $handler);

        SettingRepository::regions()->timeout(120)->get();
        SettingRepository::regions()->get();

        expect($handler->getLastOptions()['timeout'])->toBe(30);
    });
});

describe('retry', function () {
    $connectionFailure = fn (): ConnectException => new ConnectException('Operation timed out', new GuzzleRequest('POST', 'https://api.onoffice.de'));
    $regionsResponse = fn (): GuzzleResponse => new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode([
        'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
        'response' => ['results' => [[
            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
            'status' => ['errorcode' => 0, 'message' => 'OK'],
        ]]],
    ]));

    beforeEach(fn () => Config::set(['onoffice.retry.count' => 3, 'onoffice.retry.delay' => 1]));

    it('tries the query only as often as asked', function () use ($connectionFailure, $regionsResponse) {
        $handler = new MockHandler([$connectionFailure(), $regionsResponse()]);
        app()->instance(OnOfficeService::HTTP_HANDLER, $handler);

        expect(fn () => SettingRepository::regions()->retry(1)->get())->toThrow(ConnectionException::class)
            ->and($handler->count())->toBe(1);
    });

    it('does not leak its retry count into the next query', function () use ($connectionFailure, $regionsResponse) {
        $handler = new MockHandler([$connectionFailure(), $connectionFailure(), $regionsResponse()]);
        app()->instance(OnOfficeService::HTTP_HANDLER, $handler);

        rescue(fn () => SettingRepository::regions()->retry(1)->get(), report: false);
        SettingRepository::regions()->get();

        expect($handler->count())->toBe(0);
    });
});
