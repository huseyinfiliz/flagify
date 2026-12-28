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

use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use huseyinfiliz\Flagify\Settings;

class FlagifyTagsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags');
        $this->extension('flarum-flags');
        $this->extension('huseyinfiliz-flagify');

        $this->setting(Settings::THRESHOLD, '2');
        $this->setting(Settings::ACTION_MODE, Settings::MODE_HIDE);
        $this->setting(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_DISCUSSION);

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                array_merge($this->normalUser(), ['id' => 3, 'username' => 'tagmod', 'email' => 'tagmod@machine.local']),
                array_merge($this->normalUser(), ['id' => 4, 'username' => 'globalmod', 'email' => 'gmod@machine.local']),
                array_merge($this->normalUser(), ['id' => 5, 'username' => 'flagger1', 'email' => 'f1@machine.local']),
                array_merge($this->normalUser(), ['id' => 6, 'username' => 'flagger2', 'email' => 'f2@machine.local']),
            ],
            Group::class => [
                ['id' => 10, 'name_singular' => 'TagMember', 'name_plural' => 'TagMembers'],
                ['id' => 11, 'name_singular' => 'TagMod', 'name_plural' => 'TagMods'],
            ],
            'group_user' => [
                ['user_id' => 2, 'group_id' => 10],
                ['user_id' => 3, 'group_id' => 11],
                ['user_id' => 4, 'group_id' => Group::MODERATOR_ID],
                ['user_id' => 5, 'group_id' => 10],
                ['user_id' => 6, 'group_id' => 10],
            ],
            Tag::class => [
                ['id' => 1, 'name' => 'Public', 'slug' => 'public', 'position' => 0, 'is_restricted' => false, 'discussion_count' => 1],
                ['id' => 2, 'name' => 'Restricted', 'slug' => 'restricted', 'position' => 1, 'is_restricted' => true, 'discussion_count' => 1],
            ],
            'group_permission' => [
                ['group_id' => 10, 'permission' => 'tag2.viewForum'],
                ['group_id' => 10, 'permission' => 'tag2.discussion.reply'],
                ['group_id' => 10, 'permission' => 'tag2.discussion.flagPosts'],
                ['group_id' => 11, 'permission' => 'tag2.viewForum'],
                ['group_id' => 11, 'permission' => 'tag2.discussion.viewFlags'],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Public Discussion', 'slug' => 'public-disc', 'created_at' => '2026-12-28 11:00:00', 'last_posted_at' => '2026-12-28 11:00:00', 'user_id' => 2, 'first_post_id' => 1, 'last_post_id' => 1, 'last_post_number' => 1, 'comment_count' => 1, 'participant_count' => 1, 'is_private' => false],
                ['id' => 2, 'title' => 'Restricted Discussion', 'slug' => 'restricted-disc', 'created_at' => '2026-12-28 11:00:00', 'last_posted_at' => '2026-12-28 11:05:00', 'user_id' => 2, 'first_post_id' => 2, 'last_post_id' => 3, 'last_post_number' => 2, 'comment_count' => 2, 'participant_count' => 1, 'is_private' => false],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
                ['discussion_id' => 2, 'tag_id' => 2],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'created_at' => '2026-12-28 11:00:00', 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Public opening post.</p></t>', 'is_private' => false],
                ['id' => 2, 'discussion_id' => 2, 'number' => 1, 'created_at' => '2026-12-28 11:00:00', 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Restricted opening post.</p></t>', 'is_private' => false],
                ['id' => 3, 'discussion_id' => 2, 'number' => 2, 'created_at' => '2026-12-28 11:05:00', 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Restricted reply.</p></t>', 'is_private' => false],
            ],
        ]);
    }

    private function flagPost(int $actorId, int $postId)
    {
        return $this->send(
            $this->request('POST', '/api/flags', [
                'authenticatedAs' => $actorId,
                'json' => [
                    'data' => [
                        'type' => 'flags',
                        'attributes' => ['reason' => 'spam'],
                        'relationships' => [
                            'post' => ['data' => ['type' => 'posts', 'id' => (string) $postId]],
                        ],
                    ],
                ],
            ])
        );
    }

    public function test_tag_discussion_count_updates_on_quarantine_and_restore(): void
    {
        $this->assertSame(201, $this->flagPost(5, 1)->getStatusCode());
        $this->assertSame(201, $this->flagPost(6, 1)->getStatusCode());

        $this->assertTrue((bool) Discussion::findOrFail(1)->is_private);
        $this->assertSame(0, (int) Tag::findOrFail(1)->discussion_count);

        $this->assertSame(200, $this->send($this->request('PATCH', '/api/posts/1', [
            'authenticatedAs' => 4,
            'json' => ['data' => ['type' => 'posts', 'id' => '1', 'attributes' => ['flagifyHidden' => false]]],
        ]))->getStatusCode());

        $this->assertFalse((bool) Discussion::findOrFail(1)->is_private);
        $this->assertSame(1, (int) Tag::findOrFail(1)->discussion_count);
    }

    public function test_restricted_tag_moderator_scoping(): void
    {
        $this->assertSame(201, $this->flagPost(5, 3)->getStatusCode());
        $this->assertSame(201, $this->flagPost(6, 3)->getStatusCode());
        $this->assertTrue((bool) CommentPost::findOrFail(3)->is_private);

        $this->assertSame(200, $this->send($this->request('GET', '/api/posts/3', ['authenticatedAs' => 3]))->getStatusCode());
        $this->assertSame(404, $this->send($this->request('GET', '/api/posts/3', ['authenticatedAs' => 4]))->getStatusCode());
        $this->assertSame(404, $this->send($this->request('GET', '/api/posts/3', ['authenticatedAs' => 5]))->getStatusCode());
    }
}
