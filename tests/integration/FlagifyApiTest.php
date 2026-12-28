<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify\Tests\Integration;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Flags\Event\Cleared;
use Flarum\Flags\Flag;
use Flarum\Group\Group;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use huseyinfiliz\Flagify\Settings;
use Illuminate\Contracts\Events\Dispatcher;

class FlagifyApiTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-flags');
        $this->extension('huseyinfiliz-flagify');

        $this->setting(Settings::THRESHOLD, '2');
        $this->setting(Settings::ACTION_MODE, Settings::MODE_HIDE);
        $this->setting(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_DISCUSSION);
        $this->setting(Settings::AUTO_RESTORE_ON_DISMISS, '1');
        $this->setting('allow_post_editing', '-1');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                array_merge($this->normalUser(), ['id' => 3, 'username' => 'viewer', 'email' => 'viewer@machine.local']),
                array_merge($this->normalUser(), ['id' => 4, 'username' => 'moderator', 'email' => 'mod@machine.local']),
                array_merge($this->normalUser(), ['id' => 5, 'username' => 'bypass', 'email' => 'bypass@machine.local']),
                array_merge($this->normalUser(), ['id' => 6, 'username' => 'flagger1', 'email' => 'f1@machine.local']),
                array_merge($this->normalUser(), ['id' => 7, 'username' => 'flagger2', 'email' => 'f2@machine.local']),
                array_merge($this->normalUser(), ['id' => 8, 'username' => 'flagger3', 'email' => 'f3@machine.local']),
            ],
            Group::class => [
                ['id' => 10, 'name_singular' => 'Bypass', 'name_plural' => 'Bypass'],
            ],
            'group_user' => [
                ['user_id' => 4, 'group_id' => Group::MODERATOR_ID],
                ['user_id' => 5, 'group_id' => 10],
            ],
            'group_permission' => [
                ['group_id' => 10, 'permission' => 'discussion.bypassFlagify'],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Main Discussion', 'slug' => 'main-discussion', 'created_at' => '2026-12-28 11:00:00', 'last_posted_at' => '2026-12-28 11:07:00', 'user_id' => 2, 'first_post_id' => 1, 'last_post_id' => 5, 'last_post_number' => 4, 'comment_count' => 4, 'participant_count' => 3, 'is_private' => false],
                ['id' => 2, 'title' => 'Solo Opening Discussion', 'slug' => 'solo-opening', 'created_at' => '2026-12-28 11:00:00', 'last_posted_at' => '2026-12-28 11:00:00', 'user_id' => 2, 'first_post_id' => 3, 'last_post_id' => 3, 'last_post_number' => 1, 'comment_count' => 1, 'participant_count' => 1, 'is_private' => false],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'created_at' => '2026-12-28 11:00:00', 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>First post.</p></t>', 'is_private' => false],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'created_at' => '2026-12-28 11:05:00', 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Reply post.</p></t>', 'is_private' => false],
                ['id' => 3, 'discussion_id' => 2, 'number' => 1, 'created_at' => '2026-12-28 11:00:00', 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Opening post.</p></t>', 'is_private' => false],
                ['id' => 4, 'discussion_id' => 1, 'number' => 3, 'created_at' => '2026-12-28 11:06:00', 'user_id' => 5, 'type' => 'comment', 'content' => '<t><p>Bypass user post.</p></t>', 'is_private' => false],
                ['id' => 5, 'discussion_id' => 1, 'number' => 4, 'created_at' => '2026-12-28 11:07:00', 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Admin post.</p></t>', 'is_private' => false],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function flagPost(int $actorId, int $postId, string $reason = 'spam')
    {
        return $this->send(
            $this->request('POST', '/api/flags', [
                'authenticatedAs' => $actorId,
                'json' => [
                    'data' => [
                        'type' => 'flags',
                        'attributes' => ['reason' => $reason],
                        'relationships' => [
                            'post' => ['data' => ['type' => 'posts', 'id' => (string) $postId]],
                        ],
                    ],
                ],
            ])
        );
    }

    public function test_reply_hide_quarantine_and_visibility(): void
    {
        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $post = CommentPost::findOrFail(2);
        $this->assertFalse((bool) $post->is_private);
        $this->assertNull($post->flagify_hidden_at);

        $this->assertSame(201, $this->flagPost(7, 2)->getStatusCode());
        $post->refresh();
        $discussion = Discussion::findOrFail(1);

        $this->assertTrue((bool) $post->is_private);
        $this->assertNotNull($post->flagify_hidden_at);
        $this->assertSame(Settings::MODE_HIDE, $post->flagify_mode);
        $this->assertSame(3, (int) $discussion->comment_count);

        $this->assertSame(404, $this->send($this->request('GET', '/api/posts/2'))->getStatusCode());
        $this->assertSame(404, $this->send($this->request('GET', '/api/posts/2', ['authenticatedAs' => 3]))->getStatusCode());
        $this->assertSame(200, $this->send($this->request('GET', '/api/posts/2', ['authenticatedAs' => 2]))->getStatusCode());

        $modResp = $this->send($this->request('GET', '/api/posts/2', ['authenticatedAs' => 4]));
        $this->assertSame(200, $modResp->getStatusCode());
        $attrs = json_decode((string) $modResp->getBody(), true)['data']['attributes'];
        $this->assertTrue($attrs['flagifyHidden']);
        $this->assertSame('hide', $attrs['flagifyMode']);
    }

    public function test_system_flags_do_not_count_toward_threshold(): void
    {
        $this->app();

        foreach (['approval', 'akismet'] as $type) {
            $flag = new Flag;
            $flag->post_id = 2;
            $flag->type = $type;
            $flag->created_at = Carbon::now();
            $flag->save();
        }

        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $post = CommentPost::findOrFail(2);
        $this->assertNull($post->flagify_hidden_at);
        $this->assertFalse((bool) $post->is_private);
    }

    public function test_bypass_permission_and_admin_are_exempt(): void
    {
        $this->assertSame(201, $this->flagPost(6, 4)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 4)->getStatusCode());
        $this->assertNull(CommentPost::findOrFail(4)->flagify_hidden_at);

        $this->assertSame(201, $this->flagPost(6, 5)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 5)->getStatusCode());
        $this->assertNull(CommentPost::findOrFail(5)->flagify_hidden_at);
    }

    public function test_warn_mode_keeps_post_public_and_counts_intact(): void
    {
        $this->setting(Settings::ACTION_MODE, Settings::MODE_WARN);
        $this->app();
        $beforeCount = (int) Discussion::findOrFail(1)->comment_count;

        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 2)->getStatusCode());

        $post = CommentPost::findOrFail(2);
        $this->assertFalse((bool) $post->is_private);
        $this->assertNotNull($post->flagify_hidden_at);
        $this->assertSame(Settings::MODE_WARN, $post->flagify_mode);
        $this->assertSame($beforeCount, (int) Discussion::findOrFail(1)->comment_count);

        $viewerResp = $this->send($this->request('GET', '/api/posts/2', ['authenticatedAs' => 3]));
        $this->assertSame(200, $viewerResp->getStatusCode());
        $attrs = json_decode((string) $viewerResp->getBody(), true)['data']['attributes'];
        $this->assertTrue($attrs['flagifyHidden']);
        $this->assertSame('warn', $attrs['flagifyMode']);

        // Regular member gets 403 trying to clear warning.
        $clearResp = $this->send($this->request('PATCH', '/api/posts/2', [
            'authenticatedAs' => 3,
            'json' => ['data' => ['type' => 'posts', 'id' => '2', 'attributes' => ['flagifyHidden' => false]]],
        ]));
        $this->assertSame(403, $clearResp->getStatusCode());
    }

    public function test_opening_post_exempt(): void
    {
        $this->setting(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_EXEMPT);
        $this->assertSame(201, $this->flagPost(6, 3)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 3)->getStatusCode());
        $this->assertNull(CommentPost::findOrFail(3)->flagify_hidden_at);
    }

    public function test_opening_post_hide_discussion_and_restore(): void
    {
        $this->setting(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_DISCUSSION);
        $this->assertSame(201, $this->flagPost(6, 3)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 3)->getStatusCode());

        $this->assertTrue((bool) Discussion::findOrFail(2)->is_private);
        $this->assertSame(404, $this->send($this->request('GET', '/api/discussions/2', ['authenticatedAs' => 3]))->getStatusCode());
        $this->assertSame(200, $this->send($this->request('GET', '/api/discussions/2', ['authenticatedAs' => 2]))->getStatusCode());
        $this->assertSame(200, $this->send($this->request('GET', '/api/discussions/2', ['authenticatedAs' => 4]))->getStatusCode());

        // Restore discussion via post #1
        $restoreResp = $this->send($this->request('PATCH', '/api/posts/3', [
            'authenticatedAs' => 4,
            'json' => ['data' => ['type' => 'posts', 'id' => '3', 'attributes' => ['flagifyHidden' => false]]],
        ]));
        $this->assertSame(200, $restoreResp->getStatusCode());
        $this->assertFalse((bool) Discussion::findOrFail(2)->is_private);
        $this->assertNull(Discussion::findOrFail(2)->flagify_hidden_at);
    }

    public function test_hide_post_only_keeps_solo_discussion_visible_via_view_empty(): void
    {
        $this->setting(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_POST_ONLY);
        $this->assertSame(201, $this->flagPost(6, 3)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 3)->getStatusCode());

        $this->assertTrue((bool) CommentPost::findOrFail(3)->is_private);
        $this->assertFalse((bool) Discussion::findOrFail(2)->is_private);
        $this->assertSame(404, $this->send($this->request('GET', '/api/discussions/2', ['authenticatedAs' => 3]))->getStatusCode());
        $this->assertSame(200, $this->send($this->request('GET', '/api/discussions/2', ['authenticatedAs' => 2]))->getStatusCode());
        $this->assertSame(200, $this->send($this->request('GET', '/api/discussions/2', ['authenticatedAs' => 4]))->getStatusCode());
    }

    public function test_dismissing_three_flags_auto_restores_and_edit_immunity(): void
    {
        $base = Carbon::create(2026, 12, 28, 12, 0, 0, 'UTC');
        Carbon::setTestNow($base);

        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 2)->getStatusCode());
        $this->assertNotNull(CommentPost::findOrFail(2)->flagify_hidden_at);

        // Simulate concurrent / pre-threshold 3rd user flag.
        $extra = new Flag;
        $extra->post_id = 2;
        $extra->user_id = 8;
        $extra->type = 'user';
        $extra->reason = 'spam';
        $extra->created_at = $base;
        $extra->save();

        // Cleared while 3 user flags remain must NOT restore.
        $this->app()->getContainer()->make(Dispatcher::class)->dispatch(
            new Cleared(CommentPost::findOrFail(2), User::findOrFail(4))
        );
        $this->assertNotNull(CommentPost::findOrFail(2)->flagify_hidden_at);

        // Dismiss all flags -> auto-restores & sets reviewed timestamp.
        $this->assertSame(204, $this->send($this->request('DELETE', '/api/posts/2/flags', ['authenticatedAs' => 4]))->getStatusCode());
        $post = CommentPost::findOrFail(2);
        $this->assertNull($post->flagify_hidden_at);
        $this->assertFalse((bool) $post->is_private);
        $this->assertNotNull($post->flagify_reviewed_at);

        // Unedited reviewed post stays immune.
        Carbon::setTestNow($base->copy()->addSeconds(5));
        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 2)->getStatusCode());
        $this->assertNull(CommentPost::findOrFail(2)->flagify_hidden_at);
        Flag::query()->where('post_id', 2)->delete();

        // Moderator edit preserves immunity.
        Carbon::setTestNow($base->copy()->addSeconds(15));
        $this->assertSame(200, $this->send($this->request('PATCH', '/api/posts/2', [
            'authenticatedAs' => 4,
            'json' => ['data' => ['type' => 'posts', 'id' => '2', 'attributes' => ['content' => 'Moderator edit.']]],
        ]))->getStatusCode());
        Carbon::setTestNow($base->copy()->addSeconds(17));
        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 2)->getStatusCode());
        $this->assertNull(CommentPost::findOrFail(2)->flagify_hidden_at);
        Flag::query()->where('post_id', 2)->delete();

        // Author edit resets immunity and allows re-quarantine.
        Carbon::setTestNow($base->copy()->addSeconds(30));
        $this->assertSame(200, $this->send($this->request('PATCH', '/api/posts/2', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'posts', 'id' => '2', 'attributes' => ['content' => 'Author edit.']]],
        ]))->getStatusCode());
        Carbon::setTestNow($base->copy()->addSeconds(32));
        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 2)->getStatusCode());
        $this->assertNotNull(CommentPost::findOrFail(2)->flagify_hidden_at);

        // Unauthorized restore attempts.
        $this->assertSame(404, $this->send($this->request('PATCH', '/api/posts/2', [
            'authenticatedAs' => 3,
            'json' => ['data' => ['type' => 'posts', 'id' => '2', 'attributes' => ['flagifyHidden' => false]]],
        ]))->getStatusCode());
        $this->assertSame(403, $this->send($this->request('PATCH', '/api/posts/2', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'posts', 'id' => '2', 'attributes' => ['flagifyHidden' => false]]],
        ]))->getStatusCode());
    }

    public function test_auto_restore_disabled_and_soft_hide_clears_quarantine(): void
    {
        $this->setting(Settings::AUTO_RESTORE_ON_DISMISS, '0');
        $this->assertSame(201, $this->flagPost(6, 2)->getStatusCode());
        $this->assertSame(201, $this->flagPost(7, 2)->getStatusCode());
        $this->assertSame(204, $this->send($this->request('DELETE', '/api/posts/2/flags', ['authenticatedAs' => 4]))->getStatusCode());
        $this->assertNotNull(CommentPost::findOrFail(2)->flagify_hidden_at);

        $this->assertSame(200, $this->send($this->request('PATCH', '/api/posts/2', [
            'authenticatedAs' => 4,
            'json' => ['data' => ['type' => 'posts', 'id' => '2', 'attributes' => ['isHidden' => true]]],
        ]))->getStatusCode());
        $post = CommentPost::findOrFail(2);
        $this->assertNotNull($post->hidden_at);
        $this->assertNull($post->flagify_hidden_at);
        $this->assertNull($post->flagify_mode);
    }
}
