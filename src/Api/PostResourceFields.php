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

use Carbon\Carbon;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use huseyinfiliz\Flagify\QuarantineManager;
use huseyinfiliz\Flagify\Settings;

class PostResourceFields
{
    public function __construct(
        protected QuarantineManager $manager
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('flagifyHidden')
                ->description('Whether this post is currently quarantined or flagged with a warning by Flagify. Set to false to restore it.')
                ->get(fn (Post $post) => $post->flagify_hidden_at !== null)
                ->writable(fn (Post $post, Context $context) => $context->updating()
                    && $post instanceof CommentPost
                    && $post->discussion !== null
                    && $context->getActor()->can('viewFlags', $post->discussion))
                ->set(function (Post $post, bool $value, Context $context) {
                    if ($value === false && $post instanceof CommentPost && $post->flagify_hidden_at !== null) {
                        $wasHideMode = $post->getAttribute('flagify_mode') === Settings::MODE_HIDE;

                        $post->flagify_hidden_at = null;
                        $post->setAttribute('flagify_mode', null);
                        $post->flagify_reviewed_at = Carbon::now();

                        $actor = $context->getActor();

                        $post->afterSave(function (Post $saved) use ($wasHideMode, $actor) {
                            if ($saved instanceof CommentPost) {
                                $this->manager->afterRestoreMetadata($saved, $wasHideMode, $actor, clearUserFlags: true);
                            }
                        });
                    }
                }),
            Schema\Str::make('flagifyMode')
                ->description('The active Flagify moderation mode (hide or warn) while the post is restricted.')
                ->visible(fn (Post $post) => $post->flagify_hidden_at !== null)
                ->get(fn (Post $post) => $post->getAttribute('flagify_mode')),
            Schema\DateTime::make('flagifyHiddenAt')
                ->description('When Flagify quarantined or warned on this post.')
                ->visible(fn (Post $post) => $post->flagify_hidden_at !== null)
                ->get(fn (Post $post) => $post->flagify_hidden_at),
            Schema\Boolean::make('canManageFlagify')
                ->description('Whether the current user can restore or clear Flagify restrictions on this post.')
                ->get(fn (Post $post, Context $context) => $post instanceof CommentPost
                    && $post->discussion !== null
                    && $context->getActor()->can('viewFlags', $post->discussion)),
        ];
    }
}
