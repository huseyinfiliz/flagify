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

use Flarum\Discussion\Discussion;
use Flarum\Post\CommentPost;
use Illuminate\Database\Query\Builder;

final class RollbackPrivacy
{
    /** @param class-string<CommentPost|Discussion> $modelClass */
    public static function restore(Builder $records, string $modelClass): void
    {
        // Mirror core's saving check without firing model events during uninstall.
        $checkers = resolve('flarum.database.model_private_checkers')[$modelClass] ?? [];
        $records->where('is_private', true);

        if (! $checkers) {
            $records->update(['is_private' => false]);

            return;
        }

        (clone $records)->chunkById(200, function ($rows) use ($records, $modelClass, $checkers) {
            $ids = [];

            foreach ($rows as $row) {
                $model = new $modelClass();
                $model->exists = true;
                $model->setRawAttributes((array) $row, true);
                $model->flagify_hidden_at = null;
                if ($model instanceof CommentPost) {
                    $model->setAttribute('flagify_mode', null);
                }

                foreach ($checkers as $checker) {
                    if ($checker($model) === true) {
                        continue 2;
                    }
                }

                $ids[] = $row->id;
            }

            if ($ids) {
                (clone $records)->whereIn('id', $ids)->update(['is_private' => false]);
            }
        });
    }
}
