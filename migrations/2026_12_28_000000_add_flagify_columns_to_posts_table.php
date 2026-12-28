<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('posts', function (Blueprint $table) use ($schema) {
            if (! $schema->hasColumn('posts', 'flagify_hidden_at')) {
                $table->dateTime('flagify_hidden_at')->nullable()->index();
            }

            if (! $schema->hasColumn('posts', 'flagify_mode')) {
                $table->string('flagify_mode', 16)->nullable();
            }

            if (! $schema->hasColumn('posts', 'flagify_reviewed_at')) {
                $table->dateTime('flagify_reviewed_at')->nullable();
            }
        });
    },

    'down' => function (Builder $schema) {
        if ($schema->hasColumn('posts', 'flagify_hidden_at') && $schema->hasColumn('posts', 'flagify_mode')) {
            $schema->getConnection()
                ->table('posts')
                ->whereNotNull('flagify_hidden_at')
                ->where('flagify_mode', 'hide')
                ->update(['is_private' => false]);
        }

        $schema->table('posts', function (Blueprint $table) use ($schema) {
            if ($schema->hasColumn('posts', 'flagify_hidden_at')) {
                $table->dropIndex(['flagify_hidden_at']);
                $table->dropColumn('flagify_hidden_at');
            }

            if ($schema->hasColumn('posts', 'flagify_mode')) {
                $table->dropColumn('flagify_mode');
            }

            if ($schema->hasColumn('posts', 'flagify_reviewed_at')) {
                $table->dropColumn('flagify_reviewed_at');
            }
        });
    },
];
