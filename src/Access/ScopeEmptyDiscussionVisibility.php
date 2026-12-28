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
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Keeps discussions visible to their author and flag moderators when
 * hide_post_only hides the opening post of a single-post discussion.
 * Uses direct posts subqueries to avoid recursive visibility scoping.
 */
class ScopeEmptyDiscussionVisibility
{
    public function __construct(
        protected ExtensionManager $extensions
    ) {
    }

    public function __invoke(User $actor, Builder $query): void
    {
        if (! $actor->id) {
            return;
        }

        $query->orWhere(function (Builder $query) use ($actor) {
            $quarantinedComment = function (QueryBuilder $query) {
                $query->selectRaw('1')
                    ->from('posts')
                    ->whereColumn('posts.discussion_id', 'discussions.id')
                    ->where('posts.type', 'comment')
                    ->whereNotNull('posts.flagify_hidden_at')
                    ->where('posts.flagify_mode', Settings::MODE_HIDE)
                    ->whereNull('posts.hidden_at');
            };

            $query->where('discussions.is_private', false)
                ->whereExists($quarantinedComment)
                ->where(function (Builder $query) use ($actor, $quarantinedComment) {
                    $query->whereExists(function (QueryBuilder $query) use ($actor, $quarantinedComment) {
                        $quarantinedComment($query);
                        $query->where('posts.user_id', $actor->id);
                    })->orWhere(fn (Builder $query) => WhereCanViewFlags::apply($actor, $query, $this->extensions));
                });
        });
    }
}
