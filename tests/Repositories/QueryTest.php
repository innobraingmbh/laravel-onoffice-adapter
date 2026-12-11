<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeRequest;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeAction;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeResourceType;
use Innobrain\OnOfficeAdapter\Exceptions\OnOfficeException;
use Innobrain\OnOfficeAdapter\Exceptions\StrayRequestException;
use Innobrain\OnOfficeAdapter\Facades\AddressRepository;
use Innobrain\OnOfficeAdapter\Facades\EstateRepository;
use Innobrain\OnOfficeAdapter\Facades\Query;
use Innobrain\OnOfficeAdapter\Facades\SettingRepository;
use Innobrain\OnOfficeAdapter\Facades\TaskRepository;
use Innobrain\OnOfficeAdapter\Facades\Testing\RecordFactories\AddressFactory;
use Innobrain\OnOfficeAdapter\Facades\Testing\RecordFactories\EstateFactory;
use Innobrain\OnOfficeAdapter\Services\OnOfficeService;

describe('fake responses', function () {
    test('once returns one result per action', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
            Query::page(resourceType: OnOfficeResourceType::Address, recordFactories: [
                AddressFactory::make()->id(2),
            ]),
        ]));

        $results = Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address),
        ])->once();

        expect($results)->toHaveCount(2)
            ->and(data_get($results[0], 'resourcetype'))->toBe('estate')
            ->and(data_get($results[0], 'data.records.0.id'))->toBe(1)
            ->and(data_get($results[1], 'resourcetype'))->toBe('address')
            ->and(data_get($results[1], 'data.records.0.id'))->toBe(2);
    });

    test('each action is recorded with its own result', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
            Query::page(resourceType: OnOfficeResourceType::Address, recordFactories: [
                AddressFactory::make()->id(2),
            ]),
        ]));

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address),
        ])->once();

        Query::assertSentCount(2);
        Query::assertSent(fn (OnOfficeRequest $request) => $request->resourceType === OnOfficeResourceType::Address);

        expect(data_get(Query::lastRecordedResponse(), 'response.results.0.data.records.0.id'))->toBe(2);
    });

    test('builders can be added directly', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
        ]));

        $results = Query::batch([
            EstateRepository::query()->select('kaufpreis')->limit(5),
        ])->once();

        expect($results)->toHaveCount(1);

        Query::assertSent(fn (OnOfficeRequest $request) => $request->actionId === OnOfficeAction::Read
            && $request->resourceType === OnOfficeResourceType::Estate
            && data_get($request->parameters, 'data') === ['kaufpreis']
            && data_get($request->parameters, 'listlimit') === 5);
    });

    test('a single record can be read in a batch via withId', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(5),
            ]),
        ]));

        $results = Query::batch([
            EstateRepository::query()->withId(5),
        ])->once();

        expect(data_get($results[0], 'data.records.0.id'))->toBe(5);

        Query::assertSent(fn (OnOfficeRequest $request) => $request->resourceId === 5
            && ! array_key_exists('listlimit', $request->parameters)
            && ! array_key_exists('listoffset', $request->parameters));
    });

    test('batching a non-zero offset on a resource without offset support throws', function () {
        Query::batch([
            TaskRepository::query()->offset(50),
        ]);
    })->throws(OnOfficeException::class, 'This resource does not support offset pagination; only the first page can be read.');

    test('sending an empty batch throws', function () {
        Query::fake(null);

        Query::batch()->once();
    })->throws(OnOfficeException::class, 'Cannot send an empty batch');

    test('stray requests are prevented', function () {
        Query::preventStrayRequests();

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
        ])->once();
    })->throws(StrayRequestException::class);

    test('a failed action throws', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
            Query::page(resourceType: OnOfficeResourceType::Address, errorCodeResult: 137, messageResult: 'Error'),
        ]));

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address),
        ])->once();
    })->throws(OnOfficeException::class, 'Error');

    test('a failing status on a non-first faked page throws', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
            Query::page(resourceType: OnOfficeResourceType::Address, status: 500, errorCode: 137, message: 'Error'),
        ]));

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address),
        ])->once();
    })->throws(OnOfficeException::class, 'A batch response has a single top-level status, taken from the first faked page. Fail a single action with errorCodeResult/messageResult instead.');

    test('faking fewer pages than batch actions throws', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
        ]));

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address),
        ])->once();
    })->throws(OnOfficeException::class, 'Batch response result count (1) does not match the number of actions sent (2).');

    test('faking more pages than batch actions throws', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
            Query::page(resourceType: OnOfficeResourceType::Address),
        ]));

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
        ])->once();
    })->throws(OnOfficeException::class, 'Batch response result count (2) does not match the number of actions sent (1).');

    test('a builder from a faked repository does not hit the live API', function () {
        EstateRepository::fake(EstateRepository::response());

        Query::batch([
            EstateRepository::query()->select('kaufpreis'),
        ])->once();
    })->throws(StrayRequestException::class);

    test('a builder from a stray-preventing repository does not hit the live API', function () {
        EstateRepository::preventStrayRequests();

        Query::batch([
            EstateRepository::query()->select('kaufpreis'),
        ])->once();
    })->throws(StrayRequestException::class);

    test('a builder from a faked repository can be batched when the batch itself is faked', function () {
        EstateRepository::fake(EstateRepository::response());
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
        ]));

        $results = Query::batch([
            EstateRepository::query()->select('kaufpreis'),
        ])->once();

        expect($results)->toHaveCount(1)
            ->and(data_get($results[0], 'data.records.0.id'))->toBe(1);
    });

    test('builders with equal credentials can be batched', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
            Query::page(recordFactories: [
                EstateFactory::make()->id(2),
            ]),
        ]));

        $results = Query::batch([
            EstateRepository::query()->withCredentials('tenant-token', 'tenant-secret'),
            EstateRepository::query()->withCredentials('tenant-token', 'tenant-secret'),
        ])->once();

        expect($results)->toHaveCount(2);
    });

    test('builders with different credentials cannot be batched', function () {
        Query::batch([
            EstateRepository::query()->withCredentials('token-a', 'secret-a'),
            AddressRepository::query()->withCredentials('token-b', 'secret-b'),
        ]);
    })->throws(OnOfficeException::class, 'All requests in a batch are sent in one API call and cannot use different credentials.');

    test('batch credentials cannot conflict with builder credentials', function () {
        Query::batch([
            EstateRepository::query()->withCredentials('token-a', 'secret-a'),
        ])->withCredentials('token-b', 'secret-b');
    })->throws(OnOfficeException::class, 'All requests in a batch are sent in one API call and cannot use different credentials.');

    test('batch credentials equal to builder credentials are accepted', function () {
        Query::fake(Query::response([
            Query::page(recordFactories: [
                EstateFactory::make()->id(1),
            ]),
        ]));

        $results = Query::batch([
            EstateRepository::query()->withCredentials('tenant-token', 'tenant-secret'),
        ])->withCredentials('tenant-token', 'tenant-secret')->once();

        expect($results)->toHaveCount(1);
    });
});

describe('real responses', function () {
    test('once posts all actions in one request', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => Http::response([
                'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
                'response' => [
                    'results' => [
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'estate',
                            'identifier' => 'estates',
                            'data' => ['meta' => ['cntabsolute' => 1], 'records' => [['id' => 1, 'type' => 'estate', 'elements' => []]]],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'address',
                            'identifier' => 'addresses',
                            'data' => ['meta' => ['cntabsolute' => 1], 'records' => [['id' => 2, 'type' => 'address', 'elements' => []]]],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                    ],
                ],
            ]),
        ]);

        $results = Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate, identifier: 'estates'),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address, identifier: 'addresses'),
        ])->once();

        expect($results)->toHaveCount(2)
            ->and(data_get($results->firstWhere('identifier', 'addresses'), 'data.records.0.id'))->toBe(2);

        Http::assertSent(function (Request $request) {
            $actions = data_get($request->data(), 'request.actions');

            return count($actions) === 2
                && data_get($actions, '0.resourcetype') === 'estate'
                && data_get($actions, '0.identifier') === 'estates'
                && data_get($actions, '0.hmac') !== ''
                && data_get($actions, '1.resourcetype') === 'address';
        });

        Http::assertSentCount(1);
    });

    test('the signature is generated on once(), not when the batch is built', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => Http::response([
                'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
                'response' => [
                    'results' => [
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'estate',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                    ],
                ],
            ]),
        ]);

        Illuminate\Support\Facades\Date::setTestNow('2026-01-01 12:00:00');

        $batch = Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
        ]);

        Illuminate\Support\Facades\Date::setTestNow('2026-01-01 12:30:00');

        $batch->once();

        $dispatchedAt = Illuminate\Support\Facades\Date::parse('2026-01-01 12:30:00')->timestamp;

        Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'request.actions.0.timestamp') === $dispatchedAt);

        Illuminate\Support\Facades\Date::setTestNow();
    });

    test('a failed action throws', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => Http::response([
                'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
                'response' => [
                    'results' => [
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'estate',
                            'data' => ['meta' => ['cntabsolute' => 1], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'address',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 137, 'message' => 'Some error'],
                        ],
                    ],
                ],
            ]),
        ]);

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address),
        ])->once();
    })->throws(OnOfficeException::class, 'Some error');

    test('a response with fewer results than actions throws', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => Http::response([
                'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
                'response' => [
                    'results' => [
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'estate',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                    ],
                ],
            ]),
        ]);

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Address),
        ])->once();
    })->throws(OnOfficeException::class, 'Batch response result count (1) does not match the number of actions sent (2).');

    test('builder credentials are used for the whole batch', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => Http::response([
                'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
                'response' => [
                    'results' => [
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'estate',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'address',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                    ],
                ],
            ]),
        ]);

        Query::batch([
            EstateRepository::query()->withCredentials('tenant-token', 'tenant-secret'),
            AddressRepository::query()->withCredentials('tenant-token', 'tenant-secret'),
        ])->once();

        Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'token') === 'tenant-token');
    });

    test('the api claim is sent with every batch action', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => Http::response([
                'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
                'response' => [
                    'results' => [
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'estate',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'address',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                    ],
                ],
            ]),
        ]);

        Query::batch([
            EstateRepository::query()->withCredentials('tenant-token', 'tenant-secret', 'tenant-claim'),
            AddressRepository::query(),
        ])->once();

        Http::assertSent(function (Request $request): bool {
            $actions = data_get($request->data(), 'request.actions');

            return data_get($actions, '0.parameters.extendedclaim') === 'tenant-claim'
                && data_get($actions, '1.parameters.extendedclaim') === 'tenant-claim';
        });
    });

    test('batch credentials sign raw requests', function () {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.onoffice.de/api/stable/api.php' => Http::response([
                'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
                'response' => [
                    'results' => [
                        [
                            'actionid' => OnOfficeAction::Read->value,
                            'resourcetype' => 'estate',
                            'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                            'status' => ['errorcode' => 0, 'message' => 'OK'],
                        ],
                    ],
                ],
            ]),
        ]);

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
        ])->withCredentials('tenant-token', 'tenant-secret', 'tenant-claim')->once();

        Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'token') === 'tenant-token'
            && data_get($request->data(), 'request.actions.0.parameters.extendedclaim') === 'tenant-claim');
    });

    test('a batch does not inherit the timeout or retry count of an earlier query', function () {
        Config::set(['onoffice.retry.count' => 3, 'onoffice.retry.delay' => 1]);

        $emptyResult = fn (): GuzzleResponse => new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'status' => ['code' => 200, 'errorcode' => 0, 'message' => 'OK'],
            'response' => ['results' => [[
                'data' => ['meta' => ['cntabsolute' => 0], 'records' => []],
                'status' => ['errorcode' => 0, 'message' => 'OK'],
            ]]],
        ]));

        $handler = new MockHandler([
            $emptyResult(),
            new ConnectException('Operation timed out', new GuzzleRequest('POST', 'https://api.onoffice.de')),
            $emptyResult(),
        ]);
        app()->instance(OnOfficeService::HTTP_HANDLER, $handler);

        SettingRepository::regions()->timeout(90)->retry(1)->get();

        Query::batch([
            new OnOfficeRequest(OnOfficeAction::Read, OnOfficeResourceType::Estate),
        ])->once();

        expect($handler->count())->toBe(0)
            ->and($handler->getLastOptions()['timeout'])->toBe(30);
    });
});
