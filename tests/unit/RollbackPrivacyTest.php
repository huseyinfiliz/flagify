<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify\Tests\Unit;

use Flarum\Discussion\Discussion;
use Flarum\Post\CommentPost;
use huseyinfiliz\Flagify\QuarantineManager;
use Illuminate\Container\Container;
use Illuminate\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class RollbackPrivacyTest extends TestCase
{
    public function test_rollback_preserves_other_privacy_rules(): void
    {
        $db = new SQLiteConnection(new PDO('sqlite::memory:'));
        $schema = $db->getSchemaBuilder();
        $original = Container::getInstance();
        $container = new Container();
        $otherChecker = fn ($model) => $model->id === 2;
        $container->instance('flarum.database.model_private_checkers', [
            CommentPost::class => [QuarantineManager::markQuarantinedPostAsPrivate(...), $otherChecker],
            Discussion::class => [QuarantineManager::markQuarantinedDiscussionAsPrivate(...), $otherChecker],
        ]);

        Container::setInstance($container);

        try {
            $migrations = [
                'posts' => '2026_12_28_000000_add_flagify_columns_to_posts_table.php',
                'discussions' => '2026_12_28_000001_add_flagify_hidden_at_to_discussions_table.php',
            ];

            foreach ($migrations as $table => $file) {
                $schema->create($table, function ($columns) use ($table) {
                    $columns->increments('id');
                    $columns->boolean('is_private')->default(true);
                    if ($table === 'posts') {
                        $columns->string('type')->default('comment');
                    }
                });

                $migration = require __DIR__.'/../../migrations/'.$file;
                $migration['up']($schema);
                $hidden = ['flagify_hidden_at' => '2026-12-28 00:00:00'];
                if ($table === 'posts') {
                    $hidden['flagify_mode'] = 'hide';
                }

                $db->table($table)->insert([$hidden, $hidden]);
                $db->table($table)->insert(['flagify_hidden_at' => null]);
                if ($table === 'posts') {
                    $db->table($table)->insert(['flagify_mode' => 'warn'] + $hidden);
                    $db->table($table)->insert(['type' => 'event'] + $hidden);
                }

                $migration['down']($schema);

                $this->assertSame([1], $db->table($table)->where('is_private', false)->pluck('id')->all());
                $this->assertFalse($schema->hasColumn($table, 'flagify_hidden_at'));
            }
        } finally {
            Container::setInstance($original);
        }
    }
}
