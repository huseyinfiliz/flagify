<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify\Event;

use Flarum\Post\CommentPost;

class PostQuarantined
{
    public function __construct(
        public CommentPost $post,
        public string $mode,
        public int $flagCount
    ) {
    }
}
