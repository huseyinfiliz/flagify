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

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Flags\Event\Cleared;
use Flarum\Flags\Flag;
use Flarum\Post\CommentPost;
use Flarum\Tags\Tag;
use Flarum\User\User;
use huseyinfiliz\Flagify\Event\PostQuarantined;
use huseyinfiliz\Flagify\Event\PostRestored;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Query\Expression;

class QuarantineManager
{
    public function __construct(
        protected Settings $settings,
        protected ExtensionManager $extensions,
        protected Dispatcher $events
    ) {
    }

    public static function markQuarantinedPostAsPrivate(CommentPost $post): ?bool
    {
        if ($post->flagify_hidden_at !== null && $post->getAttribute('flagify_mode') === Settings::MODE_HIDE) {
            return true;
        }

        return null;
    }

    public static function markQuarantinedDiscussionAsPrivate(Discussion $discussion): ?bool
    {
        if ($discussion->flagify_hidden_at !== null) {
            return true;
        }

        return null;
    }

    public function isImmuneAfterReview(CommentPost $post): bool
    {
        if ($post->flagify_reviewed_at === null) {
            return false;
        }

        if ($post->edited_at === null || $post->edited_at->lte($post->flagify_reviewed_at)) {
            return true;
        }

        // Edits by a moderator or another user do not reset the author's review immunity.
        if ($post->edited_user_id !== null && $post->user_id !== null && (int) $post->edited_user_id !== (int) $post->user_id) {
            return true;
        }

        return false;
    }

    public function countQualifyingFlags(CommentPost $post): int
    {
        $query = Flag::query()
            ->where('post_id', $post->id)
            ->where('type', 'user');

        if ($post->flagify_reviewed_at !== null) {
            $query->where('created_at', '>', $post->flagify_reviewed_at);
        }

        return $query->count();
    }

    public function shouldQuarantine(CommentPost $post): bool
    {
        if ($post->hidden_at !== null || $post->flagify_hidden_at !== null || $post->is_private) {
            return false;
        }

        $discussion = $post->discussion;

        if (! $discussion) {
            return false;
        }

        if ($post->user && $post->user->can('bypassFlagify', $discussion)) {
            return false;
        }

        if ((int) $post->number === 1 && $this->settings->firstPostBehavior() === Settings::FIRST_POST_EXEMPT) {
            return false;
        }

        if ($this->isImmuneAfterReview($post)) {
            return false;
        }

        return $this->countQualifyingFlags($post) >= $this->settings->threshold();
    }

    public function quarantine(CommentPost $post, int $flagCount): void
    {
        $now = Carbon::now();
        $mode = $this->settings->actionMode();

        $post->flagify_hidden_at = $now;
        $post->setAttribute('flagify_mode', $mode);
        $post->save();

        if ($mode === Settings::MODE_HIDE && ($discussion = $post->discussion)) {
            $hideDiscussion = ((int) $post->number === 1)
                && $this->settings->firstPostBehavior() === Settings::FIRST_POST_HIDE_DISCUSSION;

            if ($hideDiscussion) {
                $wasPublic = ! $discussion->is_private && $discussion->hidden_at === null;
                $discussion->flagify_hidden_at = $now;
                $discussion->refreshCommentCount();
                $discussion->refreshParticipantCount();
                $discussion->refreshLastPost();
                $discussion->save();

                $discussion->user?->refreshDiscussionCount()->save();
                $post->user?->refreshCommentCount()->save();

                if ($this->extensions->isEnabled('flarum-tags') && $wasPublic) {
                    /** @var iterable<Tag> $tags */
                    $tags = $discussion->getRelationValue('tags') ?? [];
                    foreach ($tags as $tag) {
                        $this->adjustTagDiscussionCount($tag, -1);

                        if ((int) $tag->last_posted_discussion_id === (int) $discussion->id) {
                            $tag->refreshLastPostedDiscussion();
                        }

                        $tag->save();
                    }
                }
            } else {
                $discussion->refreshCommentCount();
                $discussion->refreshParticipantCount();
                $discussion->refreshLastPost();
                $discussion->save();

                $post->user?->refreshCommentCount()->save();

                if ($this->extensions->isEnabled('flarum-tags')) {
                    /** @var iterable<Tag> $tags */
                    $tags = $discussion->getRelationValue('tags') ?? [];
                    foreach ($tags as $tag) {
                        if ((int) $tag->last_posted_discussion_id === (int) $discussion->id) {
                            $tag->refreshLastPostedDiscussion()->save();
                        }
                    }
                }
            }
        }

        $this->events->dispatch(new PostQuarantined($post, $mode, $flagCount));
    }

    public function restore(CommentPost $post, ?User $actor = null, bool $markReviewed = true, bool $clearUserFlags = false): void
    {
        if ($post->flagify_hidden_at === null) {
            return;
        }

        $wasHideMode = $post->getAttribute('flagify_mode') === Settings::MODE_HIDE;

        $post->flagify_hidden_at = null;
        $post->setAttribute('flagify_mode', null);

        if ($markReviewed) {
            $post->flagify_reviewed_at = Carbon::now();
        }

        $post->save();

        $this->afterRestoreMetadata($post, $wasHideMode, $actor, $clearUserFlags);
    }

    public function afterRestoreMetadata(CommentPost $post, bool $wasHideMode, ?User $actor = null, bool $clearUserFlags = false): void
    {
        if ($wasHideMode && ($discussion = $post->discussion)) {
            if ($discussion->flagify_hidden_at !== null) {
                $wasPrivate = (bool) $discussion->is_private;
                $discussion->flagify_hidden_at = null;
                $discussion->refreshCommentCount();
                $discussion->refreshParticipantCount();
                $discussion->refreshLastPost();
                $discussion->save();

                $discussion->user?->refreshDiscussionCount()->save();
                $post->user?->refreshCommentCount()->save();

                if ($this->extensions->isEnabled('flarum-tags') && $wasPrivate && ! $discussion->is_private && $discussion->hidden_at === null) {
                    /** @var iterable<Tag> $tags */
                    $tags = $discussion->getRelationValue('tags') ?? [];
                    foreach ($tags as $tag) {
                        $this->adjustTagDiscussionCount($tag, 1);
                        $tag->refreshLastPostedDiscussion()->save();
                    }
                }
            } else {
                $discussion->refreshCommentCount();
                $discussion->refreshParticipantCount();
                $discussion->refreshLastPost();
                $discussion->save();

                $post->user?->refreshCommentCount()->save();

                if ($this->extensions->isEnabled('flarum-tags')) {
                    /** @var iterable<Tag> $tags */
                    $tags = $discussion->getRelationValue('tags') ?? [];
                    foreach ($tags as $tag) {
                        $tag->refreshLastPostedDiscussion()->save();
                    }
                }
            }
        }

        if ($clearUserFlags) {
            // Query directly instead of $post->flags()->delete() to avoid firing
            // flarum/audit's dismissal macro and deleting approval/akismet flags.
            if (Flag::query()->where('post_id', $post->id)->where('type', 'user')->delete() > 0) {
                $this->events->dispatch(new Cleared($post, $actor));
            }
        }

        $this->events->dispatch(new PostRestored($post, $actor));
    }

    /**
     * Atomically updates tag discussion_count, clamped at zero for unsigned columns.
     */
    protected function adjustTagDiscussionCount(Tag $tag, int $delta): void
    {
        $before = max(0, (int) $tag->discussion_count);
        $tag->discussion_count = max(0, $before + $delta);
        $tag->syncOriginalAttribute('discussion_count');
        $change = $tag->discussion_count - $before;

        if ($change === 0) {
            return;
        }

        $query = $tag->newQuery()->whereKey($tag->getKey())->toBase();
        $column = $query->getGrammar()->wrap('discussion_count');
        $amount = abs($change);

        $query->update([
            'discussion_count' => new Expression(
                $change > 0
                    ? "$column + $amount"
                    : "case when $column > $amount then $column - $amount else 0 end"
            ),
        ]);
    }
}
