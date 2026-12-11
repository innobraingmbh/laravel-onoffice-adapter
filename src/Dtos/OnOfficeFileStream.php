<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Dtos;

use Generator;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Response;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeError;
use Innobrain\OnOfficeAdapter\Exceptions\OnOfficeException;
use Innobrain\OnOfficeAdapter\Services\OnOfficeResponsePath;
use Innobrain\OnOfficeAdapter\Services\OnOfficeService;
use JsonException;
use LogicException;
use Psr\Http\Message\StreamInterface;

/**
 * One file read by its id while its content is still on the wire.
 *
 * onOffice sends a file's elements before its base64 content, so they are
 * known before the first byte of the file is read, and the content is decoded
 * chunk by chunk instead of being held in memory whole.
 */
final class OnOfficeFileStream
{
    private const int READ_SIZE = 65_536;

    private const int MAX_HEAD_SIZE = 1_048_576;

    private bool $contentRead = false;

    /**
     * @param  array<string, mixed>  $elements  The elements onOffice sent before the content.
     */
    private function __construct(
        public readonly array $elements,
        private readonly StreamInterface $body,
        private readonly ?string $contentStart,
    ) {}

    /**
     * @throws OnOfficeException
     */
    public static function read(StreamInterface $body, OnOfficeService $service): self
    {
        $head = '';

        while (! preg_match('/"content"\s*:\s*(\S)/', $head, $content, PREG_OFFSET_CAPTURE) && ! $body->eof()) {
            throw_if(strlen($head) > self::MAX_HEAD_SIZE, OnOfficeException::class, 'onOffice sent more than 1 MiB before the file content.');

            $head .= $body->read(self::READ_SIZE);
        }

        if ($content === []) {
            return self::withoutContent($head, $body, $service);
        }

        [$firstCharacter, $firstCharacterOffset] = $content[1];

        return new self(
            self::elementsIn(substr($head, 0, $content[0][1])),
            $body,
            $firstCharacter === '"' ? substr($head, $firstCharacterOffset + 1) : null,
        );
    }

    /**
     * The decoded content, chunk by chunk. It can be read once.
     *
     * @return Generator<int, string>
     *
     * @throws OnOfficeException
     */
    public function chunks(): Generator
    {
        throw_if($this->contentRead, LogicException::class, 'The content of a file stream can only be read once.');

        $this->contentRead = true;

        if ($this->contentStart === null) {
            $this->body->close();

            return;
        }

        $base64 = $this->contentStart;

        while (true) {
            $end = strpos($base64, '"');
            $isLast = $end !== false;

            if ($isLast) {
                $base64 = substr($base64, 0, $end);
            }

            $base64 = str_replace('\/', '/', $base64);
            $carry = ! $isLast && str_ends_with($base64, '\\') ? '\\' : '';
            $base64 = substr($base64, 0, strlen($base64) - strlen($carry));

            throw_if(str_contains($base64, '\\'), OnOfficeException::class, 'The file content holds an escape sequence other than \/.');

            $decodable = $isLast ? strlen($base64) : intdiv(strlen($base64), 4) * 4;
            $decoded = base64_decode(substr($base64, 0, $decodable), true);

            throw_if($decoded === false, OnOfficeException::class, 'The file content is not valid base64.');

            if ($decoded !== '') {
                yield $decoded;
            }

            if ($isLast) {
                $this->body->close();

                return;
            }

            throw_if($this->body->eof(), OnOfficeException::class, 'The file content ended before its closing quote.');

            $base64 = substr($base64, $decodable).$carry.$this->body->read(self::READ_SIZE);
        }
    }

    /**
     * @throws OnOfficeException
     */
    private static function withoutContent(string $json, StreamInterface $body, OnOfficeService $service): self
    {
        $response = new Response(new Psr7Response(200, [], $json));

        $service->throwIfResponseIsFailed($response);

        $elements = $response->json(OnOfficeResponsePath::FIRST_RECORD_ELEMENTS);

        if (! is_array($elements)) {
            throw new OnOfficeException(OnOfficeError::File_Not_Found->toString(), OnOfficeError::File_Not_Found->value, isResponseError: true);
        }

        return new self($elements, $body, null);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws OnOfficeException
     */
    private static function elementsIn(string $head): array
    {
        throw_unless(preg_match('/"elements"\s*:\s*\{/', $head, $elements, PREG_OFFSET_CAPTURE),
            OnOfficeException::class,
            'onOffice sent the file content before its elements.');

        $fields = rtrim(substr($head, $elements[0][1] + strlen($elements[0][0])), " \t\r\n,");

        try {
            return json_decode('{'.$fields.'}', true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new OnOfficeException('The elements before the file content are not valid JSON.', previous: $e);
        }
    }
}
