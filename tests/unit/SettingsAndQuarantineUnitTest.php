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

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Post\CommentPost;
use Flarum\Settings\SettingsRepositoryInterface;
use huseyinfiliz\Flagify\QuarantineManager;
use huseyinfiliz\Flagify\Settings;
use Illuminate\Contracts\Events\Dispatcher;
use Mockery;
use PHPUnit\Framework\TestCase;

class SettingsAndQuarantineUnitTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function makeSettings(array $values): Settings
    {
        $repo = Mockery::mock(SettingsRepositoryInterface::class);
        $repo->shouldReceive('get')->andReturnUsing(
            fn (string $key, mixed $default = null) => array_key_exists($key, $values) ? $values[$key] : $default
        );

        return new Settings($repo);
    }

    private function makeManager(): QuarantineManager
    {
        return new QuarantineManager(
            $this->makeSettings([]),
            Mockery::mock(ExtensionManager::class),
            Mockery::mock(Dispatcher::class)
        );
    }

    public function test_settings_defaults(): void
    {
        $settings = $this->makeSettings([]);

        $this->assertSame(Settings::DEFAULT_THRESHOLD, $settings->threshold());
        $this->assertSame(Settings::MODE_HIDE, $settings->actionMode());
        $this->assertSame(Settings::FIRST_POST_HIDE_DISCUSSION, $settings->firstPostBehavior());
        $this->assertTrue($settings->autoRestoreOnDismiss());
    }

    public function test_threshold_falls_back_to_legacy_key_and_clamps_minimum(): void
    {
        $legacy = $this->makeSettings([Settings::LEGACY_THRESHOLD => '5']);
        $this->assertSame(5, $legacy->threshold());

        $clamped = $this->makeSettings([Settings::THRESHOLD => '0']);
        $this->assertSame(1, $clamped->threshold());

        $negative = $this->makeSettings([Settings::THRESHOLD => -4]);
        $this->assertSame(1, $negative->threshold());
    }

    public function test_invalid_modes_and_booleans_fall_back_safely(): void
    {
        $settings = $this->makeSettings([
            Settings::ACTION_MODE => 'invalid',
            Settings::FIRST_POST_BEHAVIOR => 'unknown',
            Settings::AUTO_RESTORE_ON_DISMISS => '0',
        ]);

        $this->assertSame(Settings::MODE_HIDE, $settings->actionMode());
        $this->assertSame(Settings::FIRST_POST_HIDE_DISCUSSION, $settings->firstPostBehavior());
        $this->assertFalse($settings->autoRestoreOnDismiss());
    }

    public function test_valid_settings_values_are_returned(): void
    {
        $settings = $this->makeSettings([
            Settings::THRESHOLD => '4',
            Settings::ACTION_MODE => Settings::MODE_WARN,
            Settings::FIRST_POST_BEHAVIOR => Settings::FIRST_POST_HIDE_POST_ONLY,
            Settings::AUTO_RESTORE_ON_DISMISS => '1',
        ]);

        $this->assertSame(4, $settings->threshold());
        $this->assertSame(Settings::MODE_WARN, $settings->actionMode());
        $this->assertSame(Settings::FIRST_POST_HIDE_POST_ONLY, $settings->firstPostBehavior());
        $this->assertTrue($settings->autoRestoreOnDismiss());
    }

    public function test_model_private_checkers(): void
    {
        $now = Carbon::parse('2026-12-28 12:00:00');

        $hiddenPost = new CommentPost;
        $hiddenPost->flagify_hidden_at = $now;
        $hiddenPost->flagify_mode = Settings::MODE_HIDE;
        $this->assertTrue(QuarantineManager::markQuarantinedPostAsPrivate($hiddenPost));

        $warnedPost = new CommentPost;
        $warnedPost->flagify_hidden_at = $now;
        $warnedPost->flagify_mode = Settings::MODE_WARN;
        $this->assertNull(QuarantineManager::markQuarantinedPostAsPrivate($warnedPost));

        $normalPost = new CommentPost;
        $this->assertNull(QuarantineManager::markQuarantinedPostAsPrivate($normalPost));

        $hiddenDiscussion = new Discussion;
        $hiddenDiscussion->flagify_hidden_at = $now;
        $this->assertTrue(QuarantineManager::markQuarantinedDiscussionAsPrivate($hiddenDiscussion));

        $normalDiscussion = new Discussion;
        $this->assertNull(QuarantineManager::markQuarantinedDiscussionAsPrivate($normalDiscussion));
    }

    private function makePost(array $attributes = []): CommentPost
    {
        $post = new class extends CommentPost {
            protected $dateFormat = 'Y-m-d H:i:s';
        };

        foreach ($attributes as $key => $value) {
            $post->setAttribute($key, $value);
        }

        return $post;
    }

    public function test_review_immunity_logic(): void
    {
        $manager = $this->makeManager();
        $reviewedAt = Carbon::parse('2026-12-28 12:00:00');

        $unreviewed = $this->makePost();
        $this->assertFalse($manager->isImmuneAfterReview($unreviewed));

        $unedited = $this->makePost(['flagify_reviewed_at' => $reviewedAt]);
        $this->assertTrue($manager->isImmuneAfterReview($unedited));

        $editedBefore = $this->makePost([
            'user_id' => 10,
            'edited_user_id' => 10,
            'flagify_reviewed_at' => $reviewedAt,
            'edited_at' => $reviewedAt->copy()->subSecond(),
        ]);
        $this->assertTrue($manager->isImmuneAfterReview($editedBefore));

        $editedByMod = $this->makePost([
            'user_id' => 10,
            'edited_user_id' => 4,
            'flagify_reviewed_at' => $reviewedAt,
            'edited_at' => $reviewedAt->copy()->addMinute(),
        ]);
        $this->assertTrue($manager->isImmuneAfterReview($editedByMod));

        $editedByAuthor = $this->makePost([
            'user_id' => 10,
            'edited_user_id' => 10,
            'flagify_reviewed_at' => $reviewedAt,
            'edited_at' => $reviewedAt->copy()->addMinute(),
        ]);
        $this->assertFalse($manager->isImmuneAfterReview($editedByAuthor));
    }
}
