<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Carbon\Carbon;
use Flarum\Api\Client;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Flags\Event\Cleared;
use Flarum\Flags\Flag;
use Flarum\Group\Group;
use Flarum\Group\Permission;
use Flarum\Post\CommentPost;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;
use Flarum\User\Guest;
use Flarum\User\User;
use huseyinfiliz\Flagify\Settings;
use Illuminate\Contracts\Events\Dispatcher;

$root = getenv('FLARUM_ROOT') ?: dirname(__DIR__, 3);
$container = (require $root.'/site.php')->bootApp()->getContainer();

$db = $container->make('db')->connection();
$api = $container->make(Client::class);
$settings = $container->make(SettingsRepositoryInterface::class);
$extensions = $container->make(ExtensionManager::class);
$events = $container->make(Dispatcher::class);

$checks = 0;

function check(bool $condition, string $label): void
{
    global $checks;

    if (! $condition) {
        throw new RuntimeException("FAILED: {$label}");
    }

    $checks++;
}

function makeUser(string $label, array $groupIds = []): User
{
    $user = new User;
    $user->username = 'fg-test-'.$label.'-'.bin2hex(random_bytes(4));
    $user->email = $user->username.'@example.invalid';
    $user->password = bin2hex(random_bytes(20));
    $user->is_email_confirmed = true;
    $user->save();

    if ($groupIds) {
        $user->groups()->attach($groupIds);
    }

    return User::findOrFail($user->id);
}

function makeGroup(string $label, array $permissions): Group
{
    $group = new Group;
    $group->name_singular = $group->name_plural = 'FlagifyTest-'.$label.'-'.bin2hex(random_bytes(3));
    $group->save();

    foreach ($permissions as $permission) {
        Permission::insert(['group_id' => $group->id, 'permission' => $permission]);
    }

    return $group;
}

function makeDiscussionWithFirstPost(User $author, ?Tag $tag, string $title, string $content = 'Opening post body.'): array
{
    $discussion = Discussion::start($title, $author);
    $discussion->created_at = Carbon::now();
    $discussion->last_posted_at = Carbon::now();
    $discussion->save();

    $post = new CommentPost;
    $post->discussion_id = $discussion->id;
    $post->user_id = $author->id;
    $post->created_at = Carbon::now();
    $post->setContentAttribute($content, $author);
    $post->save();

    $discussion->first_post_id = $post->id;
    $discussion->last_post_id = $post->id;
    $discussion->last_post_number = $post->number;
    $discussion->last_posted_user_id = $author->id;
    $discussion->refreshCommentCount();
    $discussion->refreshParticipantCount();
    $discussion->save();

    if ($tag) {
        $discussion->tags()->attach($tag->id);
        $tag->discussion_count = (int) $tag->discussion_count + 1;
        $tag->setLastPostedDiscussion($discussion);
        $tag->save();
    }

    $author->refreshDiscussionCount()->refreshCommentCount()->save();

    return [$discussion->fresh(), $post->fresh()];
}

function makeReply(Discussion $discussion, User $author, string $content = 'Reply body.'): CommentPost
{
    $post = new CommentPost;
    $post->discussion_id = $discussion->id;
    $post->user_id = $author->id;
    $post->created_at = Carbon::now();
    $post->setContentAttribute($content, $author);
    $post->save();

    $discussion->refreshCommentCount();
    $discussion->refreshParticipantCount();
    $discussion->refreshLastPost();
    $discussion->save();

    $author->refreshCommentCount()->save();

    return $post->fresh();
}

function flagPost(Client $api, User $actor, CommentPost $post, string $reason = 'spam'): int
{
    $response = $api->withActor($actor)->withQueryParams([])->withBody([
        'data' => [
            'type' => 'flags',
            'attributes' => ['reason' => $reason],
            'relationships' => [
                'post' => ['data' => ['type' => 'posts', 'id' => (string) $post->id]],
            ],
        ],
    ])->post('/flags');

    return $response->getStatusCode();
}

function canSeePost(Client $api, User $actor, CommentPost $post): bool
{
    $response = $api->withActor($actor)->withQueryParams([])->get('/posts/'.$post->id);

    return $response->getStatusCode() === 200;
}

function canSeeDiscussion(Client $api, User $actor, Discussion $discussion): bool
{
    $response = $api->withActor($actor)->withQueryParams([])->get('/discussions/'.$discussion->id);

    return $response->getStatusCode() === 200;
}

function getPostApi(Client $api, User $actor, CommentPost $post): array
{
    $response = $api->withActor($actor)->withQueryParams([])->get('/posts/'.$post->id);
    check($response->getStatusCode() === 200, "GET /posts/{$post->id} HTTP ".$response->getStatusCode());

    return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
}

$tagsEnabled = $extensions->isEnabled('flarum-tags');
$baseTime = Carbon::create(2026, 12, 28, 12, 0, 0, 'UTC');

$db->beginTransaction();

try {
    Carbon::setTestNow($baseTime);

    $settings->set(Settings::THRESHOLD, '2');
    $settings->set(Settings::ACTION_MODE, Settings::MODE_HIDE);
    $settings->set(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_DISCUSSION);
    $settings->set(Settings::AUTO_RESTORE_ON_DISMISS, '1');
    $settings->set('allow_post_editing', '-1');

    // Dedicated groups avoid leaking permissions into live forum groups.
    $memberGroup = makeGroup('member', ['viewForum', 'discussion.reply', 'discussion.flagPosts']);
    $modGroup = makeGroup('mod', ['viewForum', 'discussion.reply', 'discussion.flagPosts', 'discussion.viewFlags', 'discussion.editPosts', 'discussion.hidePosts']);
    $bypassGroup = makeGroup('bypass', ['viewForum', 'discussion.reply', 'discussion.flagPosts', 'discussion.bypassFlagify']);

    $author = makeUser('author', [$memberGroup->id]);
    $viewer = makeUser('viewer', [$memberGroup->id]);
    $moderator = makeUser('mod', [$modGroup->id]);
    $admin = makeUser('admin', [Group::ADMINISTRATOR_ID]);
    $bypassUser = makeUser('bypass', [$bypassGroup->id]);
    $flaggers = [
        makeUser('f1', [$memberGroup->id]),
        makeUser('f2', [$memberGroup->id]),
        makeUser('f3', [$memberGroup->id]),
        makeUser('f4', [$memberGroup->id]),
    ];
    $guest = new Guest;

    $openTag = null;
    if ($tagsEnabled) {
        $openTag = Tag::build('Flagify Test', 'flagify-test-'.bin2hex(random_bytes(3)), 'Test tag', '#3498db', '', false);
        $openTag->is_primary = true;
        $openTag->is_restricted = false;
        $openTag->discussion_count = 0;
        $openTag->save();
    }

    // ------------------------------------------------------------------
    // Scenario 1 & 2: Reply below threshold vs reaching threshold (hide)
    // ------------------------------------------------------------------
    [$disc1] = makeDiscussionWithFirstPost($author, $openTag, 'Flagify Hide Reply Test');
    $reply1 = makeReply($disc1, $author, 'Reply to be quarantined.');
    $initialDiscComments = (int) $disc1->fresh()->comment_count;
    $initialAuthorComments = (int) $author->fresh()->comment_count;

    check(flagPost($api, $flaggers[0], $reply1) === 201, 'First flag created');
    $reply1->refresh();
    check(! $reply1->is_private && $reply1->flagify_hidden_at === null, 'Below threshold reply stays public');
    check(canSeePost($api, $viewer, $reply1), 'Other member can see reply below threshold');

    check(flagPost($api, $flaggers[1], $reply1) === 201, 'Second flag triggers hide quarantine');
    $reply1->refresh();
    $disc1->refresh();
    $author->refresh();

    check($reply1->is_private && $reply1->flagify_hidden_at !== null && $reply1->flagify_mode === 'hide', 'Reply marked private with hide mode');
    check(! canSeePost($api, $guest, $reply1), 'Guest cannot see quarantined reply');
    check(! canSeePost($api, $viewer, $reply1), 'Other member cannot see quarantined reply');
    check(canSeePost($api, $author, $reply1), 'Author can still see quarantined reply');
    check(canSeePost($api, $moderator, $reply1), 'Flag moderator can still see quarantined reply');
    check((int) $disc1->comment_count === $initialDiscComments - 1, 'Discussion comment_count decremented on hide');
    check((int) $author->comment_count === $initialAuthorComments - 1, 'Author comment_count decremented on hide');

    $reply1Data = getPostApi($api, $moderator, $reply1)['data']['attributes'];
    check($reply1Data['flagifyHidden'] === true && $reply1Data['flagifyMode'] === 'hide', 'Moderator API exposes flagifyHidden and flagifyMode');

    // ------------------------------------------------------------------
    // Scenario 3: System flags (approval/akismet) do NOT count
    // ------------------------------------------------------------------
    $replySys = makeReply($disc1, $author, 'Reply with system flags.');
    foreach (['approval', 'akismet'] as $sysType) {
        $sysFlag = new Flag;
        $sysFlag->post_id = $replySys->id;
        $sysFlag->type = $sysType;
        $sysFlag->created_at = Carbon::now();
        $sysFlag->save();
    }
    check(flagPost($api, $flaggers[0], $replySys) === 201, 'One user flag alongside system flags');
    $replySys->refresh();
    check($replySys->flagify_hidden_at === null && ! $replySys->is_private, 'System flags do not count toward threshold');

    // ------------------------------------------------------------------
    // Scenario 4: Bypass permission (group & admin)
    // ------------------------------------------------------------------
    $bypassReply = makeReply($disc1, $bypassUser, 'Bypass permission post.');
    check(flagPost($api, $flaggers[0], $bypassReply) === 201, 'Bypass flag 1');
    check(flagPost($api, $flaggers[1], $bypassReply) === 201, 'Bypass flag 2');
    $bypassReply->refresh();
    check($bypassReply->flagify_hidden_at === null && ! $bypassReply->is_private, 'Bypass permission prevents auto-quarantine');

    $adminReply = makeReply($disc1, $admin, 'Admin post.');
    check(flagPost($api, $flaggers[0], $adminReply) === 201, 'Admin flag 1');
    check(flagPost($api, $flaggers[1], $adminReply) === 201, 'Admin flag 2');
    $adminReply->refresh();
    check($adminReply->flagify_hidden_at === null && ! $adminReply->is_private, 'Admin post is exempt via bypassFlagify');

    // ------------------------------------------------------------------
    // Scenario 5: Warn mode keeps post public & counts unchanged
    // ------------------------------------------------------------------
    $settings->set(Settings::ACTION_MODE, Settings::MODE_WARN);
    $warnReply = makeReply($disc1, $author, 'Warn mode reply.');
    $beforeWarnComments = (int) $disc1->fresh()->comment_count;

    check(flagPost($api, $flaggers[0], $warnReply) === 201, 'Warn flag 1');
    check(flagPost($api, $flaggers[1], $warnReply) === 201, 'Warn flag 2');
    $warnReply->refresh();
    $disc1->refresh();

    check(! $warnReply->is_private && $warnReply->flagify_hidden_at !== null && $warnReply->flagify_mode === 'warn', 'Warn mode sets flagify_mode=warn without making post private');
    check((int) $disc1->comment_count === $beforeWarnComments, 'Warn mode leaves discussion comment_count unchanged');
    $warnJson = getPostApi($api, $viewer, $warnReply)['data']['attributes'];
    check($warnJson['flagifyHidden'] === true && $warnJson['flagifyMode'] === 'warn', 'Other member sees warned post with flagifyMode=warn');
    $settings->set(Settings::ACTION_MODE, Settings::MODE_HIDE);

    // ------------------------------------------------------------------
    // Scenario 6a: Opening post — exempt
    // ------------------------------------------------------------------
    $settings->set(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_EXEMPT);
    [$discExempt, $firstExempt] = makeDiscussionWithFirstPost($author, $openTag, 'Exempt Opening Post');
    check(flagPost($api, $flaggers[0], $firstExempt) === 201 && flagPost($api, $flaggers[1], $firstExempt) === 201, 'Flags added to exempt opening post');
    $firstExempt->refresh();
    $discExempt->refresh();
    check($firstExempt->flagify_hidden_at === null && ! $discExempt->is_private, 'Exempt opening post is not quarantined');

    // ------------------------------------------------------------------
    // Scenario 6b: Opening post — hide_discussion (+ tag count check)
    // ------------------------------------------------------------------
    $settings->set(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_DISCUSSION);
    [$discFull, $firstFull] = makeDiscussionWithFirstPost($author, $openTag, 'Hide Full Discussion');
    $tagCountBeforeHide = $openTag ? (int) $openTag->fresh()->discussion_count : 0;

    check(flagPost($api, $flaggers[0], $firstFull) === 201 && flagPost($api, $flaggers[1], $firstFull) === 201, 'Flags added to opening post (hide_discussion)');
    $firstFull->refresh();
    $discFull->refresh();
    check($firstFull->is_private && $discFull->is_private && $discFull->flagify_hidden_at !== null, 'Opening post and discussion both marked private');
    check(! canSeeDiscussion($api, $guest, $discFull) && ! canSeeDiscussion($api, $viewer, $discFull), 'Guest and member cannot see quarantined discussion');
    check(canSeeDiscussion($api, $author, $discFull) && canSeeDiscussion($api, $moderator, $discFull), 'Author and flag moderator can see quarantined discussion');
    if ($openTag) {
        check((int) $openTag->fresh()->discussion_count === $tagCountBeforeHide - 1, 'Tag discussion_count decremented when discussion is quarantined');
    }

    // Restore full discussion via explicit PATCH
    $resp = $api->withActor($moderator)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $firstFull->id, 'attributes' => ['flagifyHidden' => false]],
    ])->patch('/posts/'.$firstFull->id);
    check($resp->getStatusCode() === 200, 'Moderator restores quarantined opening post');
    $discFull->refresh();
    $firstFull->refresh();
    check(! $firstFull->is_private && ! $discFull->is_private && $discFull->flagify_hidden_at === null, 'Restoring post #1 restores discussion');
    if ($openTag) {
        check((int) $openTag->fresh()->discussion_count === $tagCountBeforeHide, 'Tag discussion_count restored when discussion is restored');
    }

    // ------------------------------------------------------------------
    // Scenario 6c: Opening post — hide_post_only (with and without reply)
    // ------------------------------------------------------------------
    $settings->set(Settings::FIRST_POST_BEHAVIOR, Settings::FIRST_POST_HIDE_POST_ONLY);
    [$discSolo, $firstSolo] = makeDiscussionWithFirstPost($author, $openTag, 'Solo Opening Post Hide Only');
    check(flagPost($api, $flaggers[0], $firstSolo) === 201 && flagPost($api, $flaggers[1], $firstSolo) === 201, 'Flags added to solo opening post');
    $discSolo->refresh();
    $firstSolo->refresh();
    check($firstSolo->is_private && ! $discSolo->is_private && $discSolo->flagify_hidden_at === null, 'hide_post_only hides only post #1');
    check(! canSeeDiscussion($api, $viewer, $discSolo), 'Single-post discussion with comment_count=0 hidden from regular members');
    check(canSeeDiscussion($api, $author, $discSolo), 'Single-post discussion stays visible to author via viewEmpty');
    check(canSeeDiscussion($api, $moderator, $discSolo), 'Single-post discussion stays visible to flag moderator via viewEmpty');

    // Add a visible reply — discussion becomes public while post #1 stays private
    $replyInSolo = makeReply($discSolo, $viewer, 'Visible reply in hide_post_only discussion.');
    check(canSeeDiscussion($api, $viewer, $discSolo), 'Discussion stays public when replies exist');
    check(! canSeePost($api, $viewer, $firstSolo) && canSeePost($api, $viewer, $replyInSolo), 'Post #1 remains hidden while reply is visible');

    // ------------------------------------------------------------------
    // Scenario 7: Dismissing 3+ flags auto-restores (regression for v0.1 bug)
    // ------------------------------------------------------------------
    [$discDismiss] = makeDiscussionWithFirstPost($author, $openTag, 'Dismiss 3+ Flags Test');
    $replyDismiss = makeReply($discDismiss, $author, 'Post receiving 3 flags.');
    check(flagPost($api, $flaggers[0], $replyDismiss) === 201, '3-flag test: flag 1');
    check(flagPost($api, $flaggers[1], $replyDismiss) === 201, '3-flag test: flag 2');
    $replyDismiss->refresh();
    check($replyDismiss->flagify_hidden_at !== null && $replyDismiss->is_private, 'Post quarantined after 2 flags');

    // A third member cannot flag an already-quarantined post via HTTP, so simulate
    // a concurrent flag or lowered threshold by inserting a 3rd user flag directly.
    check(flagPost($api, $flaggers[2], $replyDismiss) !== 201, 'Quarantined post cannot be flagged by another regular member');
    $extraFlag = new Flag;
    $extraFlag->post_id = $replyDismiss->id;
    $extraFlag->user_id = $flaggers[2]->id;
    $extraFlag->type = 'user';
    $extraFlag->reason = 'spam';
    $extraFlag->created_at = Carbon::now();
    $extraFlag->save();
    check(Flag::query()->where('post_id', $replyDismiss->id)->where('type', 'user')->count() === 3, 'Post now has 3 user flags');

    // Simulate non-user Cleared while 3 user flags remain — must stay quarantined.
    $events->dispatch(new Cleared($replyDismiss, $moderator));
    $replyDismiss->refresh();
    check($replyDismiss->flagify_hidden_at !== null, 'Cleared event ignored while remaining user flags >= threshold');

    $delResp = $api->withActor($moderator)->withQueryParams([])->delete('/posts/'.$replyDismiss->id.'/flags');
    check($delResp->getStatusCode() === 204, 'DELETE /posts/{id}/flags returns 204');
    $replyDismiss->refresh();
    check($replyDismiss->flagify_hidden_at === null && ! $replyDismiss->is_private && $replyDismiss->flagify_reviewed_at !== null, 'Dismissing 3 flags auto-restores and sets flagify_reviewed_at');

    // ------------------------------------------------------------------
    // Scenario 8: Edit-based re-quarantine immunity
    // ------------------------------------------------------------------
    Carbon::setTestNow($baseTime->copy()->addSeconds(5));
    check(flagPost($api, $flaggers[0], $replyDismiss) === 201 && flagPost($api, $flaggers[1], $replyDismiss) === 201, 'Re-flagging unedited reviewed post');
    $replyDismiss->refresh();
    check($replyDismiss->flagify_hidden_at === null && ! $replyDismiss->is_private, 'Unedited reviewed post cannot be re-quarantined');

    // Clear those flags before testing moderator edit
    Flag::query()->where('post_id', $replyDismiss->id)->delete();

    // Moderator edit does NOT break author's immunity
    Carbon::setTestNow($baseTime->copy()->addSeconds(10));
    $modEditResp = $api->withActor($moderator)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $replyDismiss->id, 'attributes' => ['content' => 'Edited by moderator.']],
    ])->patch('/posts/'.$replyDismiss->id);
    check($modEditResp->getStatusCode() === 200, 'Moderator edits reviewed post');
    Carbon::setTestNow($baseTime->copy()->addSeconds(12));
    check(flagPost($api, $flaggers[0], $replyDismiss) === 201 && flagPost($api, $flaggers[1], $replyDismiss) === 201, 'Flagging after moderator edit');
    $replyDismiss->refresh();
    check($replyDismiss->flagify_hidden_at === null, 'Moderator edit preserves review immunity');

    Flag::query()->where('post_id', $replyDismiss->id)->delete();

    // Author edit DOES reset immunity -> new flags re-quarantine
    Carbon::setTestNow($baseTime->copy()->addSeconds(30));
    $authorEditResp = $api->withActor($author)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $replyDismiss->id, 'attributes' => ['content' => 'Edited by author after review.']],
    ])->patch('/posts/'.$replyDismiss->id);
    check($authorEditResp->getStatusCode() === 200, 'Author edits reviewed post');
    Carbon::setTestNow($baseTime->copy()->addSeconds(32));
    check(flagPost($api, $flaggers[0], $replyDismiss) === 201 && flagPost($api, $flaggers[1], $replyDismiss) === 201, 'Flagging after author edit');
    $replyDismiss->refresh();
    check($replyDismiss->flagify_hidden_at !== null && $replyDismiss->is_private, 'Author edit resets immunity and allows re-quarantine');

    // ------------------------------------------------------------------
    // Scenario 9: Explicit restore authorization (404/403 vs 200)
    // ------------------------------------------------------------------
    $hiddenRestoreResp = $api->withActor($viewer)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $replyDismiss->id, 'attributes' => ['flagifyHidden' => false]],
    ])->patch('/posts/'.$replyDismiss->id);
    check($hiddenRestoreResp->getStatusCode() === 404, 'Regular member gets 404 on quarantined post restore');

    $authorRestoreResp = $api->withActor($author)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $replyDismiss->id, 'attributes' => ['flagifyHidden' => false]],
    ])->patch('/posts/'.$replyDismiss->id);
    check($authorRestoreResp->getStatusCode() === 403, 'Post author gets 403 on flagifyHidden restore');

    $warnRestoreResp = $api->withActor($viewer)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $warnReply->id, 'attributes' => ['flagifyHidden' => false]],
    ])->patch('/posts/'.$warnReply->id);
    check($warnRestoreResp->getStatusCode() === 403, 'Regular member gets 403 on warned post flagifyHidden clear');

    $authResp = $api->withActor($moderator)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $replyDismiss->id, 'attributes' => ['flagifyHidden' => false]],
    ])->patch('/posts/'.$replyDismiss->id);
    check($authResp->getStatusCode() === 200, 'Moderator restores post via PATCH flagifyHidden=false');
    $replyDismiss->refresh();
    check($replyDismiss->flagify_hidden_at === null && ! $replyDismiss->is_private, 'Explicit restore clears quarantine');
    check(Flag::query()->where('post_id', $replyDismiss->id)->where('type', 'user')->count() === 0, 'Explicit restore clears user flags');

    // ------------------------------------------------------------------
    // Scenario 10: auto_restore_on_dismiss = false
    // ------------------------------------------------------------------
    $settings->set(Settings::AUTO_RESTORE_ON_DISMISS, '0');
    Carbon::setTestNow($baseTime->copy()->addSeconds(50));
    $replyKeep = makeReply($discDismiss, $author, 'Manual restore required.');
    check(flagPost($api, $flaggers[0], $replyKeep) === 201 && flagPost($api, $flaggers[1], $replyKeep) === 201, 'Manual restore reply quarantined');
    check($api->withActor($moderator)->withQueryParams([])->delete('/posts/'.$replyKeep->id.'/flags')->getStatusCode() === 204, 'Flags dismissed with auto_restore disabled');
    $replyKeep->refresh();
    check($replyKeep->flagify_hidden_at !== null && $replyKeep->is_private, 'Post stays quarantined when auto_restore_on_dismiss is false');

    // ------------------------------------------------------------------
    // Scenario 11: Soft-hiding a quarantined post clears flagify_hidden_at
    // ------------------------------------------------------------------
    $hideResp = $api->withActor($moderator)->withQueryParams([])->withBody([
        'data' => ['type' => 'posts', 'id' => (string) $replyKeep->id, 'attributes' => ['isHidden' => true]],
    ])->patch('/posts/'.$replyKeep->id);
    check($hideResp->getStatusCode() === 200, 'Moderator soft-hides quarantined post');
    $replyKeep->refresh();
    check($replyKeep->hidden_at !== null && $replyKeep->flagify_hidden_at === null && $replyKeep->flagify_mode === null, 'Soft-hiding clears Flagify quarantine state');

    // ------------------------------------------------------------------
    // Scenario 12: Restricted-tag scoping (WhereCanViewFlags)
    // ------------------------------------------------------------------
    if ($tagsEnabled) {
        $restrictedTag = Tag::build('Flagify Restricted', 'flagify-test-restricted-'.bin2hex(random_bytes(3)), 'Restricted tag', '#e74c3c', '', false);
        $restrictedTag->is_primary = true;
        $restrictedTag->is_restricted = true;
        $restrictedTag->discussion_count = 0;
        $restrictedTag->save();

        $tagMemberGroup = makeGroup('tag-member', ['viewForum', "tag{$restrictedTag->id}.viewForum", "tag{$restrictedTag->id}.discussion.reply", "tag{$restrictedTag->id}.discussion.flagPosts"]);
        $tagModGroup = makeGroup('tag-mod', ['viewForum', "tag{$restrictedTag->id}.viewForum", "tag{$restrictedTag->id}.discussion.viewFlags"]);

        $tagAuthor = makeUser('tag-author', [$tagMemberGroup->id]);
        $tagMod = makeUser('tag-mod', [$tagModGroup->id]);
        $tagF1 = makeUser('tag-f1', [$tagMemberGroup->id]);
        $tagF2 = makeUser('tag-f2', [$tagMemberGroup->id]);

        [$discRestricted] = makeDiscussionWithFirstPost($tagAuthor, $restrictedTag, 'Restricted Tag Flagify Test');
        $replyRestricted = makeReply($discRestricted, $tagAuthor, 'Quarantined inside restricted tag.');

        check(flagPost($api, $tagF1, $replyRestricted) === 201 && flagPost($api, $tagF2, $replyRestricted) === 201, 'Flags created in restricted tag');
        $replyRestricted->refresh();
        check($replyRestricted->is_private && $replyRestricted->flagify_hidden_at !== null, 'Reply in restricted tag is quarantined');
        check(canSeePost($api, $tagMod, $replyRestricted), 'Tag-scoped flag moderator can see quarantined post');
        check(! canSeePost($api, $moderator, $replyRestricted), 'Global moderator without restricted tag access cannot see quarantined post');
        check(! canSeePost($api, $tagF1, $replyRestricted), 'Regular restricted-tag member cannot see quarantined post');
    }

    echo "OK: {$checks} integration checks passed.\n";
} finally {
    Carbon::setTestNow();
    if ($db->transactionLevel() > 0) {
        $db->rollBack();
    }
}
