<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Flarum\Discussion\Discussion;
use huseyinfiliz\Flagify\RollbackPrivacy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('discussions', function (Blueprint $table) use ($schema) {
            if (! $schema->hasColumn('discussions', 'flagify_hidden_at')) {
                $table->dateTime('flagify_hidden_at')->nullable()->index();
            }
        });
    },

    'down' => function (Builder $schema) {
        if ($schema->hasColumn('discussions', 'flagify_hidden_at')) {
            $records = $schema->getConnection()
                ->table('discussions')
                ->whereNotNull('flagify_hidden_at');

            RollbackPrivacy::restore($records, Discussion::class);
        }

        $schema->table('discussions', function (Blueprint $table) use ($schema) {
            if ($schema->hasColumn('discussions', 'flagify_hidden_at')) {
                $table->dropIndex(['flagify_hidden_at']);
                $table->dropColumn('flagify_hidden_at');
            }
        });
    },
];
