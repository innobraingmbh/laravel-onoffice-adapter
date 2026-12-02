<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Tests\Stubs;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

class GetQualifiedSuitorsResponse
{
    public static function make(int $countAbsolute = 2): PromiseInterface
    {
        return Http::response([
            'status' => [
                'code' => 200,
                'errorcode' => 0,
                'message' => 'OK',
            ],
            'response' => [
                'results' => [
                    [
                        'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:get',
                        'resourceid' => '',
                        'resourcetype' => 'qualifiedsuitors',
                        'cacheable' => true,
                        'identifier' => '',
                        'data' => [
                            'meta' => [
                                'cntabsolute' => $countAbsolute,
                            ],
                            'records' => [
                                [
                                    'id' => 191,
                                    'type' => '',
                                    'elements' => [
                                        'percentage' => 100,
                                        'deviated' => [[]],
                                        'searchcriteria' => 521,
                                    ],
                                ],
                                [
                                    'id' => 205,
                                    'type' => '',
                                    'elements' => [
                                        'percentage' => 50,
                                        'deviated' => [['strasse' => 0]],
                                        'searchcriteria' => 517,
                                    ],
                                ],
                            ],
                        ],
                        'status' => [
                            'errorcode' => 0,
                            'message' => 'OK',
                        ],
                    ],
                ],
            ],
        ]);
    }
}
