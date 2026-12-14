<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Query\Concerns;

use Illuminate\Support\Collection;
use Innobrain\OnOfficeAdapter\Exceptions\OnOfficeException;
use Innobrain\OnOfficeAdapter\Services\OnOfficeResponsePath;

/**
 * Reads an endpoint that reports no absolute count to page by, so every record
 * comes back from a single request rather than through requestAll(). The
 * builder only supplies toRequest().
 */
trait ReadsInSingleRequest
{
    /**
     * @return Collection<int, array<string, mixed>>
     *
     * @throws OnOfficeException
     */
    public function get(): Collection
    {
        /** @var array<int, array<string, mixed>> $records */
        $records = $this->requestApi($this->toRequest())
            ->json(OnOfficeResponsePath::RECORDS, []);

        return collect($records);
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws OnOfficeException
     */
    public function first(): ?array
    {
        return $this->requestFirstRecord($this->toRequest());
    }
}
