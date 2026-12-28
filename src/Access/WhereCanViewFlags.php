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
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Mirrors flarum/tags' DiscussionPolicy::can($actor, 'viewFlags', $discussion)
 * because ScopeDiscussionVisibilityForAbility skips abilities starting with 'view'.
 */
class WhereCanViewFlags
{
    public static function apply(User $actor, EloquentBuilder|QueryBuilder $query, ExtensionManager $extensions): void
    {
        if ($actor->isAdmin()) {
            $query->whereRaw('1 = 1');

            return;
        }

        $hasGlobalPermission = $actor->hasPermission('discussion.viewFlags');

        if (! $extensions->isEnabled('flarum-tags')) {
            $query->whereRaw($hasGlobalPermission ? '1 = 1' : '1 = 0');

            return;
        }

        $permittedTagIds = collect($actor->getPermissions())
            ->map(fn (string $permission) => preg_match('/^tag(\d+)\.discussion\.viewFlags$/', $permission, $matches) ? (int) $matches[1] : null)
            ->filter()
            ->values()
            ->all();

        if (! $hasGlobalPermission && empty($permittedTagIds)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($query) use ($hasGlobalPermission, $permittedTagIds) {
            $query->whereNotIn('discussions.id', function ($sub) use ($permittedTagIds) {
                $sub->select('discussion_tag.discussion_id')
                    ->from('discussion_tag')
                    ->join('tags', 'tags.id', '=', 'discussion_tag.tag_id')
                    ->where('tags.is_restricted', true);

                if (! empty($permittedTagIds)) {
                    $sub->whereNotIn('discussion_tag.tag_id', $permittedTagIds);
                }
            });

            if (! $hasGlobalPermission) {
                $query->whereIn('discussions.id', function ($sub) use ($permittedTagIds) {
                    $sub->select('discussion_tag.discussion_id')
                        ->from('discussion_tag')
                        ->join('tags', 'tags.id', '=', 'discussion_tag.tag_id')
                        ->where('tags.is_restricted', true)
                        ->whereIn('discussion_tag.tag_id', $permittedTagIds);
                });
            }
        });
    }
}
