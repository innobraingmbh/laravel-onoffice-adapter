<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Stream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Http;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeFileStream;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeRequest;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeError;
use Innobrain\OnOfficeAdapter\Exceptions\OnOfficeException;
use Innobrain\OnOfficeAdapter\Facades\EstateRepository;
use Innobrain\OnOfficeAdapter\Facades\Testing\RecordFactories\FileFactory;
use Innobrain\OnOfficeAdapter\Services\OnOfficeService;

/**
 * @param  array<string, mixed>  $elements
 */
function singleFileResponse(array $elements): string
{
    return json_encode(EstateRepository::page(recordFactories: [
        FileFactory::make()->id(10205)->data($elements),
    ])->toResponse(), JSON_THROW_ON_ERROR);
}

/**
 * @return array<string, mixed>
 */
function storedFileElements(string $content): array
{
    return [
        'type' => 'Expose',
        'originalname' => 'Exposé Hauptstraße.pdf',
        'filename' => 'cd0ec6a9-2e3f-40c8-9078-c8cae4712f2a.pdf',
        'fileSize' => strlen($content),
        'category' => 'external',
        'ispublishedonhomepage' => '1',
        'content' => base64_encode($content),
        'imageUrl' => '',
    ];
}

function streamReadingAtMost(int $bytes, string $contents): Stream
{
    return new class(Utils::streamFor($contents)->detach(), $bytes) extends Stream
    {
        public function __construct($resource, private readonly int $bytes)
        {
            parent::__construct($resource);
        }

        public function read($length): string
        {
            return parent::read(min($length, $this->bytes));
        }
    };
}

function contentOf(OnOfficeFileStream $file): string
{
    return implode('', iterator_to_array($file->chunks(), false));
}

it('streams a file from a fake response', function () {
    EstateRepository::fake(EstateRepository::response([
        EstateRepository::page(recordFactories: [
            FileFactory::make()->id(12)->data(storedFileElements('%PDF-1.4 exposé')),
        ]),
    ]));

    $file = EstateRepository::files(100)->stream(12);

    expect($file->elements)->toBe([
        'type' => 'Expose',
        'originalname' => 'Exposé Hauptstraße.pdf',
        'filename' => 'cd0ec6a9-2e3f-40c8-9078-c8cae4712f2a.pdf',
        'fileSize' => 16,
        'category' => 'external',
        'ispublishedonhomepage' => '1',
    ])->and(contentOf($file))->toBe('%PDF-1.4 exposé');

    EstateRepository::assertSent(fn (OnOfficeRequest $request): bool => $request->parameters['estateid'] === 100
        && $request->parameters['fileid'] === 12);
});

it('decodes a large file chunk by chunk although onOffice escapes its slashes', function () {
    $content = random_bytes(300_000);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(singleFileResponse(storedFileElements($content)))]);

    $chunks = iterator_to_array(EstateRepository::files(4765)->stream(10205)->chunks(), false);

    expect(implode('', $chunks))->toBe($content)
        ->and(count($chunks))->toBeGreaterThan(1);
});

it('decodes the content wherever the response is split', function (int $bytesPerRead) {
    $content = random_bytes(500);
    $body = streamReadingAtMost($bytesPerRead, singleFileResponse(storedFileElements($content)));

    $file = OnOfficeFileStream::read($body, resolve(OnOfficeService::class));

    expect(contentOf($file))->toBe($content)
        ->and($file->elements['ispublishedonhomepage'])->toBe('1');
})->with([1, 2, 3, 5, 7]);

it('has no content when onOffice sends none', function () {
    EstateRepository::fake(EstateRepository::response([
        EstateRepository::page(recordFactories: [
            FileFactory::make()->id(12)->data(['type' => 'Link', 'url' => 'https://tours.example.com/608', 'content' => null]),
        ]),
    ]));

    $file = EstateRepository::files(100)->stream(12);

    expect($file->elements)->toBe(['type' => 'Link', 'url' => 'https://tours.example.com/608'])
        ->and(contentOf($file))->toBe('');
});

it('throws file not found when onOffice returns no record', function () {
    EstateRepository::fake(EstateRepository::response([EstateRepository::page(recordFactories: [])]));

    EstateRepository::files(100)->stream(12);
})->throws(OnOfficeException::class, OnOfficeError::File_Not_Found->toString());

it('throws the error onOffice answers with', function () {
    EstateRepository::fake(EstateRepository::response([
        EstateRepository::page(recordFactories: [], errorCodeResult: 201, messageResult: 'Parameter "extendedclaim" is outdated'),
    ]));

    EstateRepository::files(100)->stream(12);
})->throws(OnOfficeException::class, 'Parameter "extendedclaim" is outdated');

it('refuses to stream a query that checks the record rights of a user', function () {
    EstateRepository::fake(EstateRepository::response([
        EstateRepository::page(recordFactories: [FileFactory::make()->id(12)->data(storedFileElements('exposé'))]),
    ]));

    EstateRepository::files(100)->checkUserRecordsRight('read', 'estate', 5)->stream(12);
})->throws(LogicException::class, 'A streamed request cannot run after-sending callbacks such as checkUserRecordsRight().');

it('reads the content only once', function () {
    $file = OnOfficeFileStream::read(Utils::streamFor(singleFileResponse(storedFileElements('exposé'))), resolve(OnOfficeService::class));

    contentOf($file);
    contentOf($file);
})->throws(LogicException::class);

it('refuses a response that sends the content before the elements', function () {
    $body = Utils::streamFor('{"response":{"results":[{"data":{"records":[{"id":1,"content":"QUJD","elements":{}}]}}]}}');

    OnOfficeFileStream::read($body, resolve(OnOfficeService::class));
})->throws(OnOfficeException::class, 'onOffice sent the file content before its elements.');

it('keeps the code of a JSON error out of the onOffice error code when the elements are not valid JSON', function () {
    $body = Utils::streamFor('{"response":{"results":[{"data":{"records":[{"id":1,"elements":{"type": nope,"content":"QUJD"}}]}}]}}');

    expect(fn () => OnOfficeFileStream::read($body, resolve(OnOfficeService::class)))
        ->toThrow(fn (OnOfficeException $e) => expect($e->getMessage())->toBe('The elements before the file content are not valid JSON.')
            ->and($e->getCode())->toBe(0));
});

it('refuses content that is not base64', function () {
    $elements = [...storedFileElements(''), 'content' => 'not base64!'];

    contentOf(OnOfficeFileStream::read(Utils::streamFor(singleFileResponse($elements)), resolve(OnOfficeService::class)));
})->throws(OnOfficeException::class, 'The file content is not valid base64.');

it('refuses content that is cut off before its closing quote', function () {
    $response = singleFileResponse(storedFileElements(random_bytes(200_000)));
    $truncated = substr($response, 0, intdiv(strlen($response), 2));

    contentOf(OnOfficeFileStream::read(Utils::streamFor($truncated), resolve(OnOfficeService::class)));
})->throws(OnOfficeException::class, 'The file content ended before its closing quote.');
