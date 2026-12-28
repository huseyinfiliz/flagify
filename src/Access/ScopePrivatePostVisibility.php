<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify\Access;

use Flarum\Extension\ExtensionManager;
use Flarum\User\User;
use huseyinfiliz\Flagify\Settings;
use Illuminate\Database\Eloquent\Builder;

class ScopePrivatePostVisibility
{
    public function __construct(
        protected ExtensionManager $extensions
    ) {
    }

    public function __invoke(User $actor, Builder $query): void
    {
        $query->orWhere(function (Builder $query) use ($actor) {
            $query->whereNotNull('posts.flagify_hidden_at')
                ->where('posts.flagify_mode', Settings::MODE_HIDE)
                ->where(function (Builder $query) use ($actor) {
                    if ($actor->id) {
                        $query->where('posts.user_id', $actor->id)
                            ->orWhereExists($this->discussionWhereCanViewFlags($actor));
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                });
        });
    }

    private function discussionWhereCanViewFlags(User $actor): \Closure
    {
        return function ($query) use ($actor) {
            $query->selectRaw('1')
                ->from('discussions')
                ->whereColumn('discussions.id', 'posts.discussion_id')
                ->where(fn ($query) => WhereCanViewFlags::apply($actor, $query, $this->extensions));
        };
    }
}
