<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeRequest;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeAction;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeResourceId;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeResourceType;
use Innobrain\OnOfficeAdapter\Facades\EstateRepository;
use Innobrain\OnOfficeAdapter\Facades\Query;
use Innobrain\OnOfficeAdapter\Facades\Testing\RecordFactories\AddressFactory;
use Innobrain\OnOfficeAdapter\Tests\Stubs\GetQualifiedSuitorsResponse;

describe('fake responses', function () {
    test('get', function () {
        Http::preventStrayRequests();
        EstateRepository::fake(EstateRepository::response([
            EstateRepository::page(
                actionId: OnOfficeAction::Get,
                resourceType: OnOfficeResourceType::QualifiedSuitors,
                recordFactories: [
                    AddressFactory::make()->id(191)->data(['percentage' => 100, 'deviated' => [[]], 'searchcriteria' => 521]),
                    AddressFactory::make()->id(205)->data(['percentage' => 50, 'deviated' => [['strasse' => 0]], 'searchcriteria' => 517]),
                ],
            ),
        ]));

        $response = EstateRepository::matchingAddresses(['plz' => '52074'])->get();

        expect($response->pluck('id')->all())->toBe([191, 205])
            ->and($response->last()['elements']['searchcriteria'])->toBe(517);

        EstateRepository::assertSentCount(1);
    });

    test('first', function () {
        Http::preventStrayRequests();
        EstateRepository::fake(EstateRepository::response([
            EstateRepository::page(
                actionId: OnOfficeAction::Get,
                resourceType: OnOfficeResourceType::QualifiedSuitors,
                recordFactories: [
                    AddressFactory::make()->id(191)->data(['percentage' => 100, 'deviated' => [[]], 'searchcriteria' => 521]),
                ],
            ),
        ]));

        $record = EstateRepository::matchingAddresses(['plz' => '52074'])->first();

        expect($record)->toBeArray()
            ->and($record['id'])->toBe(191)
            ->and($record['elements']['percentage'])->toBe(100);

        EstateRepository::assertSentCount(1);
    });
});

describe('toRequest', function () {
    test('builds the qualifiedsuitors request without sending it', function () {
        $request = EstateRepository::matchingAddresses(['plz' => '52074', 'ort' => 'Aachen'])->toRequest();

        expect($request->actionId)->toBe(OnOfficeAction::Get)
            ->and($request->resourceType)->toBe(OnOfficeResourceType::QualifiedSuitors)
            ->and($request->resourceId)->toBe(OnOfficeResourceId::None)
            ->and($request->parameters)->toBe([
                'estatedata' => ['plz' => '52074', 'ort' => 'Aachen'],
            ]);
    });

    test('the estate data is sent even when it is empty', function () {
        $request = EstateRepository::matchingAddresses([])->toRequest();

        expect($request->parameters)->toBe([
            'estatedata' => [],
        ]);
    });

    test('custom parameters are sent', function () {
        $request = EstateRepository::matchingAddresses(['plz' => '52074'])
            ->parameter('foo', 'bar')
            ->toRequest();

        expect($request->parameters)->toBe([
            'estatedata' => ['plz' => '52074'],
            'foo' => 'bar',
        ]);
    });

    test('select, where, orderBy, limit and offset leave the request untouched', function () {
        $request = EstateRepository::matchingAddresses(['plz' => '52074'])
            ->select(['Vorname'])
            ->where('Ort', 'Aachen')
            ->orderBy('Name')
            ->limit(10)
            ->offset(20)
            ->toRequest();

        expect($request->parameters)->toBe([
            'estatedata' => ['plz' => '52074'],
        ]);
    });

    test('address match builders can be batched', function () {
        Query::fake(Query::response([
            Query::page(actionId: OnOfficeAction::Get, resourceType: OnOfficeResourceType::QualifiedSuitors, recordFactories: [
                AddressFactory::make()->id(191),
            ]),
            Query::page(actionId: OnOfficeAction::Get, resourceType: OnOfficeResourceType::QualifiedSuitors, recordFactories: [
                AddressFactory::make()->id(205),
            ]),
        ]));

        $results = Query::batch([
            EstateRepository::matchingAddresses(['plz' => '52074']),
            EstateRepository::matchingAddresses(['plz' => '50667']),
        ])->once();

        expect($results)->toHaveCount(2)
            ->and(data_get($results[0], 'data.records.0.id'))->toBe(191)
            ->and(data_get($results[1], 'data.records.0.id'))->toBe(205);

        Query::assertSent(fn (OnOfficeRequest $request) => $request->resourceType === OnOfficeResourceType::QualifiedSuitors
            && $request->parameters['estatedata'] === ['plz' => '52074']);
        Query::assertSent(fn (OnOfficeRequest $request) => $request->parameters['estatedata'] === ['plz' => '50667']);
    });
});

describe('real responses', function () {
    test('get returns the matching addresses from the response', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => GetQualifiedSuitorsResponse::make(),
        ]);

        EstateRepository::record();

        $records = EstateRepository::matchingAddresses(['plz' => '52074', 'ort' => 'Aachen'])->get();

        expect($records->pluck('id')->all())->toBe([191, 205])
            ->and($records->pluck('elements.percentage')->all())->toBe([100, 50])
            ->and($records->pluck('elements.searchcriteria')->all())->toBe([521, 517])
            ->and($records->last()['elements']['deviated'])->toBe([['strasse' => 0]]);

        EstateRepository::assertSent(fn (OnOfficeRequest $request) => $request->actionId === OnOfficeAction::Get
            && $request->resourceType === OnOfficeResourceType::QualifiedSuitors
            && $request->parameters === ['estatedata' => ['plz' => '52074', 'ort' => 'Aachen']]);
        EstateRepository::assertSentCount(1);
    });

    test('get sends a single request although the response reports more records than it holds', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => GetQualifiedSuitorsResponse::make(countAbsolute: 900),
        ]);

        EstateRepository::matchingAddresses(['plz' => '52074'])->get();

        Http::assertSentCount(1);
    });

    test('first returns the first matching address from the response', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => GetQualifiedSuitorsResponse::make(),
        ]);

        EstateRepository::record();

        $record = EstateRepository::matchingAddresses(['plz' => '52074'])->first();

        expect($record)->toBeArray()
            ->and($record['id'])->toBe(191);

        EstateRepository::assertSentCount(1);
    });
});
