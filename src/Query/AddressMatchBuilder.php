<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Query;

use Innobrain\OnOfficeAdapter\Dtos\OnOfficeRequest;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeAction;
use Innobrain\OnOfficeAdapter\Enums\OnOfficeResourceType;
use Innobrain\OnOfficeAdapter\Query\Concerns\NonFilterable;
use Innobrain\OnOfficeAdapter\Query\Concerns\NonOrderable;
use Innobrain\OnOfficeAdapter\Query\Concerns\NonSelectable;
use Innobrain\OnOfficeAdapter\Query\Concerns\ReadsInSingleRequest;
use Innobrain\OnOfficeAdapter\Services\OnOfficeService;
use Override;

/**
 * The endpoint ignores limits and offsets, so the addresses are read with a
 * single request rather than through requestAll().
 */
class AddressMatchBuilder extends Builder
{
    use NonFilterable;
    use NonOrderable;
    use NonSelectable;
    use ReadsInSingleRequest;

    /**
     * @param  array<string, mixed>  $estateData
     */
    public function __construct(
        public array $estateData,
    ) {
        parent::__construct();
    }

    #[Override]
    public function toRequest(): OnOfficeRequest
    {
        return new OnOfficeRequest(
            OnOfficeAction::Get,
            OnOfficeResourceType::QualifiedSuitors,
            parameters: [
                OnOfficeService::ESTATEDATA => $this->estateData,
                ...$this->customParameters,
            ],
        );
    }
}
