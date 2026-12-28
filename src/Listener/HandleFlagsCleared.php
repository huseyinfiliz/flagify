<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify\Listener;

use Flarum\Flags\Event\Cleared;
use Flarum\Flags\Flag;
use Flarum\Post\CommentPost;
use huseyinfiliz\Flagify\QuarantineManager;
use huseyinfiliz\Flagify\Settings;

class HandleFlagsCleared
{
    public function __construct(
        protected QuarantineManager $manager,
        protected Settings $settings
    ) {
    }

    public function handle(Cleared $event): void
    {
        if (! $this->settings->autoRestoreOnDismiss()) {
            return;
        }

        $post = $event->post;

        if (! ($post instanceof CommentPost) || ! $post->exists || $post->flagify_hidden_at === null) {
            return;
        }

        if ($event->actor && $post->discussion && ! $event->actor->can('viewFlags', $post->discussion)) {
            return;
        }

        // Ignore Cleared events triggered when only non-user flags (e.g. approval/akismet)
        // are removed while user flags still meet or exceed the threshold.
        $remainingUserFlags = Flag::query()
            ->where('post_id', $post->id)
            ->where('type', 'user')
            ->count();

        if ($remainingUserFlags >= $this->settings->threshold()) {
            return;
        }

        $this->manager->restore($post, $event->actor, markReviewed: true, clearUserFlags: false);
    }
}
