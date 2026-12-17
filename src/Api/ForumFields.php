<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;

/** What the forum payload carries for us. The actor's groups are already loaded: no query. */
class ForumFields
{
    /** @return list<Schema\Boolean> */
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('estuaryCanCreate')
                ->get(fn (object $forum, Context $context): bool => $context->getActor()->can('ernestdefoe-estuary.create')),
        ];
    }
}
