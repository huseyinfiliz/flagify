<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify\Api;

use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;

class DiscussionResourceFields
{
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('flagifyHidden')
                ->description('Whether this discussion is currently quarantined by Flagify.')
                ->get(fn (Discussion $discussion) => $discussion->flagify_hidden_at !== null),
        ];
    }
}
