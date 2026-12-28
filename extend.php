<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify;

use Flarum\Api\Resource;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Flags\Event\Cleared as FlagCleared;
use Flarum\Flags\Event\Created as FlagCreated;
use Flarum\Post\CommentPost;
use Flarum\Post\Event\Hidden as PostHidden;
use Flarum\Post\Post;
use huseyinfiliz\Flagify\Access\ScopeEmptyDiscussionVisibility;
use huseyinfiliz\Flagify\Access\ScopePrivateDiscussionVisibility;
use huseyinfiliz\Flagify\Access\ScopePrivatePostVisibility;
use huseyinfiliz\Flagify\Api\DiscussionResourceFields;
use huseyinfiliz\Flagify\Api\PostResourceFields;
use huseyinfiliz\Flagify\Event\PostQuarantined;
use huseyinfiliz\Flagify\Event\PostRestored;
use huseyinfiliz\Flagify\Listener\HandleFlagCreated;
use huseyinfiliz\Flagify\Listener\HandleFlagsCleared;
use huseyinfiliz\Flagify\Listener\HandlePostHidden;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Model(Post::class))
        ->cast('flagify_hidden_at', 'datetime')
        ->cast('flagify_reviewed_at', 'datetime'),

    (new Extend\Model(Discussion::class))
        ->cast('flagify_hidden_at', 'datetime'),

    (new Extend\Settings())
        ->default(Settings::THRESHOLD, Settings::DEFAULT_THRESHOLD)
        ->default(Settings::ACTION_MODE, Settings::MODE_HIDE)
        ->default(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_DISCUSSION)
        ->default(Settings::AUTO_RESTORE_ON_DISMISS, true)
        ->serializeToForum('flagifyThreshold', Settings::THRESHOLD, fn ($value) => max(1, (int) ($value ?: Settings::DEFAULT_THRESHOLD)))
        ->serializeToForum('flagifyActionMode', Settings::ACTION_MODE, fn ($value) => in_array($value, [Settings::MODE_HIDE, Settings::MODE_WARN], true) ? $value : Settings::MODE_HIDE)
        ->serializeToForum('flagifyFirstPostBehavior', Settings::FIRST_POST_BEHAVIOR, fn ($value) => in_array($value, [Settings::FIRST_POST_HIDE_DISCUSSION, Settings::FIRST_POST_HIDE_POST_ONLY, Settings::FIRST_POST_EXEMPT], true) ? $value : Settings::FIRST_POST_HIDE_DISCUSSION)
        ->serializeToForum('flagifyAutoRestoreOnDismiss', Settings::AUTO_RESTORE_ON_DISMISS, 'boolval'),

    (new Extend\ModelPrivate(CommentPost::class))
        ->checker(QuarantineManager::markQuarantinedPostAsPrivate(...)),

    (new Extend\ModelPrivate(Discussion::class))
        ->checker(QuarantineManager::markQuarantinedDiscussionAsPrivate(...)),

    (new Extend\ModelVisibility(Post::class))
        ->scope(ScopePrivatePostVisibility::class, 'viewPrivate'),

    (new Extend\ModelVisibility(Discussion::class))
        ->scope(ScopePrivateDiscussionVisibility::class, 'viewPrivate')
        ->scope(ScopeEmptyDiscussionVisibility::class, 'viewEmpty'),

    (new Extend\ApiResource(Resource\PostResource::class))
        ->fields(PostResourceFields::class),

    (new Extend\ApiResource(Resource\DiscussionResource::class))
        ->fields(DiscussionResourceFields::class),

    (new Extend\Event())
        ->listen(FlagCreated::class, HandleFlagCreated::class)
        ->listen(FlagCleared::class, HandleFlagsCleared::class)
        ->listen(PostHidden::class, HandlePostHidden::class),

    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-audit', fn () => [
            (new \Flarum\Audit\Extend\Audit())
                ->listen(PostQuarantined::class, 'flagify.post_quarantined', fn (PostQuarantined $e) => [
                    'discussion_id' => $e->post->discussion_id,
                    'post_id' => $e->post->id,
                    'mode' => $e->mode,
                    'flag_count' => $e->flagCount,
                ])
                ->listen(PostRestored::class, 'flagify.post_restored', fn (PostRestored $e) => [
                    'discussion_id' => $e->post->discussion_id,
                    'post_id' => $e->post->id,
                ]),
        ]),
];
