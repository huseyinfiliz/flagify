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

use Flarum\Flags\Event\Created;
use Flarum\Post\CommentPost;
use huseyinfiliz\Flagify\QuarantineManager;

class HandleFlagCreated
{
    public function __construct(
        protected QuarantineManager $manager
    ) {
    }

    public function handle(Created $event): void
    {
        if ($event->flag->type !== 'user') {
            return;
        }

        $post = $event->flag->post;

        if (! ($post instanceof CommentPost)) {
            return;
        }

        if ($this->manager->shouldQuarantine($post)) {
            $this->manager->quarantine($post, $this->manager->countQualifyingFlags($post));
        }
    }
}
