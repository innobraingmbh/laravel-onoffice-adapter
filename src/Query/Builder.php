<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Query;

use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Conditionable;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeApiCredentials;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeRequest;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeResponse;
use Innobrain\OnOfficeAdapter\Dtos\OnOfficeResponsePage;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeAction;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeResourceType;
use Innobrain\OnOfficeAdapter\Exceptions\OnOfficeException;
use Innobrain\OnOfficeAdapter\Exceptions\StrayRequestException;
use Innobrain\OnOfficeAdapter\Facades\BaseRepository as BaseRepositoryFacade;
use Innobrain\OnOfficeAdapter\Query\Concerns\BuilderInterface;
use Innobrain\OnOfficeAdapter\Repositories\BaseRepository;
use Innobrain\OnOfficeAdapter\Services\OnOfficeResponsePath;
use Innobrain\OnOfficeAdapter\Services\OnOfficeService;
use JsonException;
use LogicException;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\VarDumper\VarDumper;
use Throwable;

class Builder implements BuilderInterface
{
    use Conditionable;

    /**
     * An array of columns to be selected.
     *
     * @var array<int, string>
     */
    public array $columns = [];

    /**
     * An array of filters.
     *
     * @var array<string, array<int, array{0: string, 1: mixed}>>
     */
    public array $filters = [];

    /**
     * An array of modify parameters.
     *
     * @var array<string, mixed>
     */
    public array $modifies = [];

    /**
     * The limit for the result.
     */
    public int $limit = -1;

    /**
     * The page size for the result.
     */
    public int $pageSize = 500;

    /**
     * An array of columns to order by.
     * Each element should be an array with the column name and the direction.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    public array $orderBy = [];

    /**
     * The offset for the query.
     */
    public int $offset = 0;

    /**
     * An array of custom parameters.
     *
     * @var array<string, mixed>
     */
    public array $customParameters = [];

    /**
     * Whether the resource's read endpoint accepts a listoffset parameter.
     * Most do; a few (e.g. the task endpoint) reject it outright, so their
     * builders opt out and reads are bounded to a single listlimit page.
     */
    protected bool $supportsListOffset = true;

    /**
     * The stub callables that will be used to fake the responses.
     *
     * @var Collection<int, OnOfficeResponse>
     */
    protected Collection $stubCallables;

    /**
     * Indicates that an exception should be thrown
     * if a request is made without a stub callable.
     */
    protected bool $preventStrayRequests = false;

    protected bool $readOnly = false;

    /**
     * The OnOffice service.
     */
    protected OnOfficeService $onOfficeService;

    /**
     * The repository that created the builder.
     */
    protected BaseRepository $repository;

    /**
     * The before sending middlewares.
     *
     * @var array<int, callable>
     */
    protected array $beforeSendingCallbacks = [];

    /**
     * The after sending middlewares.
     *
     * @var array<int, callable|array<int, mixed>>
     */
    protected array $afterSendingCallbacks = [];

    /**
     * Seconds to wait for the API, overriding the configured timeout.
     */
    protected ?int $timeout = null;

    /**
     * How many times to try each request, overriding the configured retry count.
     */
    protected ?int $retryCount = null;

    /**
     * The last request that was made. Needed for the stubbing.
     */
    private ?OnOfficeRequest $requestCache = null;

    /**
     * The last stub response.
     */
    private ?OnOfficeResponse $responseCache = null;

    public function __construct(
        protected ?OnOfficeApiCredentials $credentials = null
    ) {}

    public function withCredentials(string|OnOfficeApiCredentials $token, string $secret = '', string $apiClaim = '', bool $readOnly = false): static
    {
        if ($readOnly) {
            $this->readOnly();
        }

        if ($token instanceof OnOfficeApiCredentials) {
            $this->credentials = $token;

            return $this;
        }

        $this->credentials = new OnOfficeApiCredentials(token: $token, secret: $secret, apiClaim: $apiClaim, readOnly: $readOnly);

        return $this;
    }

    public function readOnly(): static
    {
        $this->readOnly = true;

        return $this;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly || ($this->credentials->readOnly ?? false);
    }

    public function getCredentials(): ?OnOfficeApiCredentials
    {
        return $this->credentials;
    }

    public function timeout(int $seconds): static
    {
        $this->timeout = $seconds;

        return $this;
    }

    public function retry(int $times): static
    {
        $this->retryCount = $times;

        return $this;
    }

    /**
     * Whether this builder must not hit the live API: its repository
     * queued fake responses or opted into stray-request prevention.
     */
    public function preventsStrayRequests(): bool
    {
        return $this->preventStrayRequests || ($this->stubCallables ?? collect())->isNotEmpty();
    }

    protected function getOnOfficeService(): OnOfficeService
    {
        return tap($this->onOfficeService ?? $this->createOnOfficeService(),
            fn (OnOfficeService $service) => $service
                ->setCredentials($this->credentials)
                ->setTimeout($this->timeout)
                ->setRetryCount($this->retryCount)
                ->setReadOnly($this->readOnly)
        );
    }

    protected function createOnOfficeService(): OnOfficeService
    {
        return resolve(OnOfficeService::class);
    }

    public function setRepository(BaseRepository $repository): static
    {
        $this->repository = $repository;

        return $this;
    }

    /**
     * @param  Collection<int, OnOfficeResponse>  $stubCallable
     */
    public function stub(Collection $stubCallable): self
    {
        $this->stubCallables = $stubCallable;

        return $this;
    }

    public function preventStrayRequests(bool $value = true): static
    {
        $this->preventStrayRequests = $value;

        return $this;
    }

    public function before(callable $callback): static
    {
        $this->beforeSendingCallbacks[] = $callback;

        return $this;
    }

    /**
     * If $callback is an array, the first element
     * is considered the callable, and the rest are parameters to be passed to the callable.
     *
     * @param  callable|array<int, mixed>  $callback
     * @return $this
     */
    public function after(callable|array $callback): static
    {
        $this->afterSendingCallbacks[] = $callback;

        return $this;
    }

    public function dump(): static
    {
        return $this->before(static function (OnOfficeRequest $request) {
            VarDumper::dump($request);
        });
    }

    public function dd(): static
    {
        return $this->before(static function (OnOfficeRequest $request) {
            VarDumper::dump($request);

            exit(1);
        });
    }

    public function raw(): static
    {
        return $this->before(static function (OnOfficeRequest $request) {
            VarDumper::dump($request->toRequestArray());

            exit(1);
        });
    }

    /**
     * @throws OnOfficeException
     * @throws Throwable
     */
    public function requestApi(OnOfficeRequest $request): Response
    {
        $request = $this->runBeforeSendingCallbacks($request);

        $service = $this->getOnOfficeService();

        $service->ensureRequestIsAllowed($request);

        $response = $this->getStubCallable($request);

        if (is_null($response)) {
            throw_if($this->preventStrayRequests, StrayRequestException::class, request: $request);

            $response = $service->requestApi($request);
        } else {
            $service->throwIfResponseIsFailed($response);
        }

        $this->repository->recordRequestResponsePair($request, $response->json());

        return $this->runAfterSendingCallbacks($response);
    }

    /**
     * Sends the request like requestApi(), but hands back the response body
     * unread. Errors are not checked, as that would read the body, and a query
     * with after-sending callbacks, such as checkUserRecordsRight(), throws.
     * A real request is recorded with an empty response.
     *
     * @throws Throwable
     */
    public function requestApiStream(OnOfficeRequest $request): StreamInterface
    {
        throw_if($this->afterSendingCallbacks !== [], LogicException::class, 'A streamed request cannot run after-sending callbacks such as checkUserRecordsRight().');

        $request = $this->runBeforeSendingCallbacks($request);

        $service = $this->getOnOfficeService();

        $service->ensureRequestIsAllowed($request);

        $response = $this->getStubCallable($request);

        if (is_null($response)) {
            throw_if($this->preventStrayRequests, StrayRequestException::class, request: $request);

            $this->repository->recordRequestResponsePair($request, []);

            return $service->requestApiStream($request);
        }

        $this->repository->recordRequestResponsePair($request, $response->json());

        return tap($response->toPsrResponse()->getBody())->rewind();
    }

    protected function runBeforeSendingCallbacks(OnOfficeRequest $request): OnOfficeRequest
    {
        return tap($request, function (OnOfficeRequest &$request) {
            collect($this->beforeSendingCallbacks)->each(function (callable $callback) use (&$request) {
                $result = $callback($request);

                if ($result instanceof OnOfficeRequest) {
                    $request = $result;
                }
            });
        });
    }

    protected function runAfterSendingCallbacks(Response $response): Response
    {
        return tap($response, function (Response &$response) {
            collect($this->afterSendingCallbacks)->each(function (callable|array $callback) use (&$response) {
                // if the callback is an array, we assume the first element is the callable
                // and the rest are parameters to be passed to the callable
                $params = [];
                if (is_array($callback)) {
                    $params = $callback;
                    array_shift($params);
                    $callback = $callback[0];
                }
                $result = $callback($response, ...$params);

                if ($result instanceof Response) {
                    $response = $result;
                }
            });
        });
    }

    /**
     * Will check for each record in the response if the user has the right to access it.
     * Will remove every record that the user does not have access to from the response.
     * Checks for each record in the response if the user has the right to access it.
     * Removes every record that the user does not have access to from the response,
     * but does not change anything else in the response (e.g. count_absolute).
     *
     * @param  string  $action  The action to check rights for (e.g. 'get', 'edit').
     * @param  string  $module  The module name to check rights in (e.g. 'estate', 'address').
     * @param  int  $userId  The ID of the user whose rights are being checked.
     * @param  string  $resultPath  The dot-notated path to the records in the response body.
     *                              Defaults to OnOfficeResponsePath::RECORDS.
     * @return self Returns the current Builder instance for method chaining.
     */
    public function checkUserRecordsRight(string $action, string $module, int $userId, string $resultPath = OnOfficeResponsePath::RECORDS): self
    {
        return $this->after([
            function (Response $response, string $action, string $module, int $userId) use ($resultPath): ?Response {
                if ($response->failed()) {
                    return null;
                }

                $ids = $response->json(OnOfficeResponsePath::RECORD_IDS, []);

                if ($ids === []) {
                    return $this->replaceRecordsAt($response, $resultPath, []);
                }

                $userRightsResponse = BaseRepositoryFacade::query()
                    ->when($this->credentials, fn (Builder $query, OnOfficeApiCredentials $credentials) => $query->withCredentials($credentials))
                    ->when($this->readOnly, fn (Builder $query) => $query->readOnly())
                    ->requestApi(new OnOfficeRequest(
                        actionId: OnOfficeAction::Get,
                        resourceType: OnOfficeResourceType::CheckUserRecordsRight,
                        parameters: [
                            'action' => $action,
                            'module' => $module,
                            'userid' => $userId,
                            'recordIds' => $ids,
                        ],
                    ));

                $allowedIds = $userRightsResponse->json(OnOfficeResponsePath::FIRST_RECORD_ELEMENTS, []);
                $allowedIds = array_map(static fn (string $element): int => (int) $element, $allowedIds);

                /** @var array<int, array{id: string|int}> $records */
                $records = $response->json($resultPath, []);

                $records = array_filter($records, static fn (array $record): bool => in_array((int) $record['id'], $allowedIds, true));

                return $this->replaceRecordsAt($response, $resultPath, array_values($records));
            },
            $action,
            $module,
            $userId,
        ]);
    }

    /**
     * Rebuild the response with the records at the given path replaced, leaving
     * every other field in the response body (e.g. count_absolute) untouched.
     *
     * @param  array<int, mixed>  $records
     *
     * @throws JsonException
     */
    private function replaceRecordsAt(Response $response, string $resultPath, array $records): Response
    {
        $responseBody = $response->json();
        data_set($responseBody, $resultPath, $records);
        $psrResponse = $response->toPsrResponse();

        return new Response(new Psr7Response(
            $psrResponse->getStatusCode(),
            $psrResponse->getHeaders(),
            json_encode($responseBody, JSON_THROW_ON_ERROR),
            $psrResponse->getProtocolVersion(),
            $psrResponse->getReasonPhrase(),
        ));
    }

    /**
     * Apply the list window (limit and, where supported, offset) to a read request.
     *
     * A resource whose endpoint rejects listoffset omits it and can therefore
     * only read the first page; requesting a later page (a non-zero offset) is a
     * hard error rather than a silent first-page result.
     *
     * @throws OnOfficeException
     */
    protected function applyListWindow(OnOfficeRequest $request, int $listLimit, int $offset): void
    {
        data_set($request->parameters, OnOfficeService::LISTLIMIT, $listLimit);

        if ($this->supportsListOffset) {
            data_set($request->parameters, OnOfficeService::LISTOFFSET, $offset);

            return;
        }

        throw_if($offset > 0, new OnOfficeException(
            'This resource does not support offset pagination; only the first page can be read.'
        ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     *
     * @throws OnOfficeException
     */
    protected function requestAll(OnOfficeRequest $request): Collection
    {
        return $this->getOnOfficeService()->requestAll(/**
         * @throws OnOfficeException
         * @throws Throwable
         */ function (int $pageSize, int $offset) use ($request) {
            $this->applyListWindow($request, $pageSize, $offset);

            return $this->requestApi($request);
        }, pageSize: $this->pageSize, offset: $this->offset, limit: $this->limit, pageOverwrite: $this->getPageOverwrite());
    }

    /**
     * To have a more flexible way to overwrite the page sizes
     * in stub responses.
     * We need to determine the page size by
     * counting the number of pages in the stub response.
     */
    private function getPageOverwrite(): ?int
    {
        /** @var ?OnOfficeResponse $stub */
        $stub = ($this->stubCallables ?? collect())->first();

        return $stub?->count();
    }

    /**
     * @throws OnOfficeException
     */
    protected function requestAllChunked(OnOfficeRequest $request, callable $callback): void
    {
        $this->getOnOfficeService()->requestAllChunked(/**
         * @throws OnOfficeException
         * @throws Throwable
         */ function (int $pageSize, int $offset) use ($request) {
            $this->applyListWindow($request, $pageSize, $offset);

            return $this->requestApi($request);
        }, $callback, pageSize: $this->pageSize, offset: $this->offset, limit: $this->limit, pageOverwrite: $this->getPageOverwrite());
    }

    /**
     * @throws JsonException
     */
    protected function getStubCallable(OnOfficeRequest $request): ?Response
    {
        // if the request is different from the last one, reset the response cache
        if ($this->requestCache !== $request) {
            $this->requestCache = $request;
            $this->responseCache = ($this->stubCallables ?? collect())->shift();
        }

        /** @var ?OnOfficeResponsePage $response */
        $response = $this->responseCache?->shift();

        if (is_null($response)) {
            return null;
        }

        $response = $response->toResponse();

        $response = new Psr7Response(200, [], json_encode($response, JSON_THROW_ON_ERROR));

        return new Response($response);
    }

    /**
     * @param  array<int, string>|string  $columns
     */
    public function select(array|string $columns = ['ID']): static
    {
        $this->columns = Arr::wrap($columns);

        return $this;
    }

    /**
     * @param  array<int, string>|string  $column
     */
    public function addSelect(array|string $column): static
    {
        $column = Arr::wrap($column);

        $this->columns = array_merge($this->columns, $column);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): static
    {
        $direction = Str::upper($direction);

        $this->orderBy[] = [$column, $direction];

        return $this;
    }

    public function orderByDesc(string $column): static
    {
        return $this->orderBy($column, 'desc');
    }

    /**
     * @param  string|array<string, mixed>  $column
     */
    public function addModify(string|array $column, mixed $value = null): static
    {
        if (is_array($column)) {
            $this->modifies = array_merge($this->modifies, $column);

            return $this;
        }

        $this->modifies[$column] = $value;

        return $this;
    }

    public function offset(int $value): static
    {
        $this->offset = max(0, $value);

        return $this;
    }

    /**
     * Be aware that the limit is capped at 500.
     */
    public function limit(int $value): static
    {
        $this->limit = max(-1, $value);

        return $this;
    }

    /**
     * Be aware that the page size is capped at 500.
     */
    public function pageSize(int $value): static
    {
        $this->pageSize = min(500, $value);
        $this->pageSize = max(1, $this->pageSize);

        return $this;
    }

    public function where(string $column, mixed $operator, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        $this->filters[$column][] = [$operator, $value];

        return $this;
    }

    public function whereNot(string $column, int|string $value): static
    {
        return $this->where($column, '!=', $value);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    public function whereIn(string $column, array $values): static
    {
        return $this->where($column, 'in', $values);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    public function whereNotIn(string $column, array $values): static
    {
        return $this->where($column, 'not in', $values);
    }

    public function whereBetween(string $column, int|string $start, int|string $end): static
    {
        return $this->where($column, 'between', [$start, $end]);
    }

    public function whereLike(string $column, string $value): static
    {
        return $this->where($column, 'like', $value);
    }

    public function whereNotLike(string $column, string $value): static
    {
        return $this->where($column, 'not like', $value);
    }

    /**
     * @return array<string, array<int, array{op: string, val: mixed}>>
     */
    protected function getFilters(): array
    {
        return collect($this->filters)->mapWithKeys(fn (array $value, string $column) => [
            $column => collect($value)->map(function ($filter) {
                [$operator, $value] = $filter;

                return [
                    'op' => $operator,
                    'val' => $value,
                ];
            })->all(),
        ])->all();
    }

    /**
     * @return array<string, string>
     */
    protected function getOrderBy(): array
    {
        return collect($this->orderBy)->mapWithKeys(function ($value) {
            [$column, $direction] = $value;

            return [
                $column => $direction,
            ];
        })->all();
    }

    /**
     * The sort parameter for endpoints that take `sortby` as a
     * `{column: direction}` map: the estate, user and activity reads. This is
     * the only encoding that preserves multi-column ordering, but it is not
     * universal — the address read silently ignores it and the search
     * endpoints reject it, so those use getSplitSortParameters() instead.
     *
     * @return array<string, array<string, string>>
     */
    protected function getSortByParameter(): array
    {
        return [
            OnOfficeService::SORTBY => $this->getOrderBy(),
        ];
    }

    /**
     * The sort parameters for endpoints that take `sortby` as a column name
     * with the direction in a separate `sortorder`: the address read (which
     * silently ignores the map form) and the search endpoints (which reject
     * it). This encoding can only express a single sort column.
     *
     * @return array<string, string|null>
     */
    protected function getSplitSortParameters(): array
    {
        $orderBy = $this->getOrderBy();

        $column = array_key_first($orderBy);

        return [
            OnOfficeService::SORTBY => $column,
            OnOfficeService::SORTORDER => $column === null ? null : $orderBy[$column],
        ];
    }

    public function parameter(string $key, mixed $value): static
    {
        $this->customParameters[$key] = $value;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function parameters(array $parameters): static
    {
        $this->customParameters = array_replace_recursive($this->customParameters, $parameters);

        return $this;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     *
     * @throws OnOfficeException
     */
    public function get(): Collection
    {
        throw new OnOfficeException('Not implemented');
    }

    /**
     * Build the request this builder would send, without sending it.
     * Useful for sending multiple requests in one batch.
     *
     * @throws OnOfficeException
     */
    public function toRequest(): OnOfficeRequest
    {
        throw new OnOfficeException('Not implemented');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     *
     * @throws OnOfficeException
     */
    public function call(OnOfficeRequest $request): Collection
    {
        return $this->requestAll($request);
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws OnOfficeException
     */
    public function first(): ?array
    {
        throw new OnOfficeException('Not implemented');
    }

    /**
     * @throws Throwable<OnOfficeException>
     */
    public function once(OnOfficeRequest $request): Response
    {
        return $this->requestApi($request);
    }

    /**
     * Build a request to read a single record by its id. This is the one place
     * single-record requests are constructed, so the eager find() and the
     * batch-deferred read produce the same request.
     */
    protected function singleRecordRequest(OnOfficeAction $action, OnOfficeResourceType $resourceType, int|string $id): OnOfficeRequest
    {
        return new OnOfficeRequest(
            $action,
            $resourceType,
            $id,
            parameters: [
                OnOfficeService::DATA => $this->columns,
                ...$this->customParameters,
            ],
        );
    }

    /**
     * Send the request and return the first record of the response,
     * or null when there is none.
     *
     * @return array<string, mixed>|null
     *
     * @throws OnOfficeException
     * @throws Throwable
     */
    protected function requestFirstRecord(OnOfficeRequest $request): ?array
    {
        return $this->requestApi($request)->json(OnOfficeResponsePath::FIRST_RECORD);
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws OnOfficeException
     */
    public function find(int $id): ?array
    {
        throw new OnOfficeException('Not implemented');
    }

    /**
     * @throws OnOfficeException
     */
    public function each(callable $callback): void
    {
        throw new OnOfficeException('Not implemented');
    }

    /**
     * @throws OnOfficeException
     */
    public function chunked(OnOfficeRequest $request, callable $callback): void
    {
        $this->requestAllChunked($request, $callback);
    }

    /**
     * @throws OnOfficeException
     */
    public function modify(int $id): bool
    {
        throw new OnOfficeException('Not implemented');
    }
}
