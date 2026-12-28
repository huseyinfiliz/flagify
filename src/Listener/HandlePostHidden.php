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

use Flarum\Post\CommentPost;
use Flarum\Post\Event\Hidden;
use huseyinfiliz\Flagify\QuarantineManager;

class HandlePostHidden
{
    public function __construct(
        protected QuarantineManager $manager
    ) {
    }

    public function handle(Hidden $event): void
    {
        $post = $event->post;

        if (! ($post instanceof CommentPost) || $post->flagify_hidden_at === null) {
            return;
        }

        $this->manager->restore($post, $event->actor, markReviewed: true, clearUserFlags: false);
    }
}
