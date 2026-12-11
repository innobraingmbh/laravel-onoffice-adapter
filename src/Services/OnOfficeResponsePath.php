<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Services;

/**
 * Dot-notation paths into the onOffice API JSON response envelope.
 *
 * onOffice wraps every payload in a fixed `response.results.0` structure.
 * These constants name the spots inside that envelope we read from, so the
 * shape lives in one place instead of being copy-pasted as a magic string
 * into every builder. Use with Laravel's `Response::json($path)` accessor.
 */
final class OnOfficeResponsePath
{
    /**
     * The result blocks onOffice returns for a request: one per action sent.
     *
     * Resolves to `response.results`.
     */
    public const string RESULTS = 'response.results';

    /**
     * The single result block onOffice returns for a request.
     *
     * Resolves to `response.results.0`.
     */
    public const string FIRST_RESULT = self::RESULTS.'.0';

    /**
     * All records of the first result block.
     *
     * Resolves to `response.results.0.data.records`.
     */
    public const string RECORDS = self::FIRST_RESULT.'.data.records';

    /**
     * The ids of every record in the first result block.
     *
     * Resolves to `response.results.0.data.records.*.id`.
     */
    public const string RECORD_IDS = self::RECORDS.'.*.id';

    /**
     * The first record of the first result block.
     *
     * Resolves to `response.results.0.data.records.0`.
     */
    public const string FIRST_RECORD = self::RECORDS.'.0';

    /**
     * The elements payload of the first record.
     *
     * Resolves to `response.results.0.data.records.0.elements`.
     */
    public const string FIRST_RECORD_ELEMENTS = self::FIRST_RECORD.'.elements';

    /**
     * Whether the first record's action succeeded (write endpoints).
     *
     * Resolves to `response.results.0.data.records.0.elements.success`.
     */
    public const string FIRST_RECORD_ELEMENTS_SUCCESS = self::FIRST_RECORD_ELEMENTS.'.success';

    /**
     * The temporary upload id returned when uploading a file.
     *
     * Resolves to `response.results.0.data.records.0.elements.tmpUploadId`.
     */
    public const string FIRST_RECORD_ELEMENTS_TMP_UPLOAD_ID = self::FIRST_RECORD_ELEMENTS.'.tmpUploadId';

    /**
     * The bytes onOffice has stored for a temporary upload so far.
     *
     * Resolves to `response.results.0.data.records.0.elements.filesize`.
     */
    public const string FIRST_RECORD_ELEMENTS_FILESIZE = self::FIRST_RECORD_ELEMENTS.'.filesize';

    /**
     * The resolved text returned when expanding a macro.
     *
     * Resolves to `response.results.0.data.records.0.elements.resolvedtext`.
     */
    public const string FIRST_RECORD_ELEMENTS_RESOLVED_TEXT = self::FIRST_RECORD_ELEMENTS.'.resolvedtext';

    /**
     * The absolute record count of the first result block (pagination).
     *
     * Resolves to `response.results.0.data.meta.cntabsolute`.
     */
    public const string META_COUNT_ABSOLUTE = self::FIRST_RESULT.'.data.meta.cntabsolute';

    /**
     * The HTTP-level status code of the whole request envelope.
     *
     * This is the status of the overall API call, not of a single action's
     * result — for the latter use statusErrorCode() / statusMessage(), which
     * read a status block inside `response.results`.
     *
     * Resolves to `status.code`.
     */
    public const string STATUS_CODE = 'status.code';

    /**
     * The error code of the whole request envelope's status.
     *
     * Resolves to `status.errorcode`.
     */
    public const string STATUS_ERROR_CODE = 'status.errorcode';

    /**
     * The message of the whole request envelope's status.
     *
     * Resolves to `status.message`.
     */
    public const string STATUS_MESSAGE = 'status.message';

    /**
     * The result block at the given index.
     *
     * A batch request returns one result block per action, so the index
     * is not always `0` like the constants above assume.
     *
     * Resolves to `response.results.{index}`.
     */
    public static function result(int $index): string
    {
        return self::RESULTS.'.'.$index;
    }

    /**
     * The error code of the given result block's status.
     *
     * Resolves to `response.results.{index}.status.errorcode`.
     */
    public static function statusErrorCode(int $index): string
    {
        return self::result($index).'.status.errorcode';
    }

    /**
     * The message of the given result block's status.
     *
     * Resolves to `response.results.{index}.status.message`.
     */
    public static function statusMessage(int $index): string
    {
        return self::result($index).'.status.message';
    }
}
