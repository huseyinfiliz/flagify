import { extend } from 'flarum/common/extend';
import app from 'flarum/forum/app';
import Badge from 'flarum/common/components/Badge';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import type Model from 'flarum/common/Model';
import Discussion from 'flarum/common/models/Discussion';
import Post from 'flarum/common/models/Post';
import classList from 'flarum/common/utils/classList';
import CommentPost from 'flarum/forum/components/CommentPost';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import PostComponent from 'flarum/forum/components/Post';
import PostControls from 'flarum/forum/utils/PostControls';

type FlagModel = Model & {
  type: () => string;
};

type FlagifyPost = Post & {
  flagifyHidden: () => boolean;
  flagifyMode: () => 'hide' | 'warn' | null;
  flagifyHiddenAt: () => Date | null;
  canManageFlagify: () => boolean;
  flags?: () => Array<FlagModel | null> | false;
};

type FlagifyDiscussion = Discussion & {
  flagifyHidden: () => boolean;
};

type FlagifyCommentPostComponent = CommentPost & {
  flagifyRevealed: boolean;
};

function forgetUserFlags(post: FlagifyPost): void {
  const flags = post.flags?.();

  if (flags && flags.some((flag): flag is FlagModel => flag !== null && flag.type() === 'user')) {
    const remaining = flags.filter((flag): flag is FlagModel => flag !== null && flag.type() !== 'user');
    post.pushData({
      relationships: {
        flags: remaining,
      },
    });
  }

  (app as unknown as { flags?: { clear: () => void } }).flags?.clear();
  m.redraw();
}

app.initializers.add(
  'huseyinfiliz-flagify',
  () => {
    const discussionProto = Discussion.prototype as FlagifyDiscussion;
    discussionProto.flagifyHidden = Discussion.attribute('flagifyHidden');

    const postProto = Post.prototype as FlagifyPost;
    postProto.flagifyHidden = Post.attribute('flagifyHidden');
    postProto.flagifyMode = Post.attribute('flagifyMode');
    postProto.flagifyHiddenAt = Post.attribute('flagifyHiddenAt', (value) => (value ? new Date(value as string) : null));
    postProto.canManageFlagify = Post.attribute('canManageFlagify');

    extend(Discussion.prototype, 'badges', function (items) {
      if ((this as FlagifyDiscussion).flagifyHidden() && !items.has('hidden')) {
        items.add(
          'flagifyHidden',
          <Badge
            type="flagifyHidden"
            icon="fas fa-flag"
            label={app.translator.trans('huseyinfiliz-flagify.forum.badge.quarantined_tooltip')}
            tabindex="0"
          />
        );
      }
    });

    extend(DiscussionListItem.prototype, 'elementAttrs', function (attrs) {
      const discussion = this.attrs.discussion as FlagifyDiscussion;
      if (discussion.flagifyHidden()) {
        attrs.className = classList(attrs.className as string, 'DiscussionListItem--flagifyHidden');
      }
    });

    extend(CommentPost.prototype, 'oninit', function () {
      const component = this as FlagifyCommentPostComponent;
      component.flagifyRevealed = false;
      component.subtree.check(() => component.flagifyRevealed);
    });

    extend(PostComponent.prototype, 'elementAttrs', function (attrs) {
      const post = this.attrs.post as FlagifyPost;

      if (!post.flagifyHidden() || post.isHidden()) {
        return;
      }

      const revealed = Boolean((this as unknown as Partial<FlagifyCommentPostComponent>).flagifyRevealed);

      if (post.flagifyMode() === 'warn') {
        attrs.className = classList(attrs.className as string, 'Post--flagifyWarned', {
          'Post--flagifyRevealed': revealed,
        });
      } else {
        attrs.className = classList(attrs.className as string, 'Post--flagifyHidden');
      }
    });

    extend(CommentPost.prototype, 'headerItems', function (items) {
      const post = this.attrs.post as FlagifyPost;

      if (!post.flagifyHidden() || post.isHidden()) {
        return;
      }

      const mode = post.flagifyMode() === 'warn' ? 'warn' : 'hidden';

      items.add(
        'flagifyStatus',
        <span className={`Flagify-headerStatus Flagify-headerStatus--${mode}`}>
          <Icon name={mode === 'warn' ? 'fas fa-exclamation-triangle' : 'fas fa-flag'} />{' '}
          {app.translator.trans(`huseyinfiliz-flagify.forum.post.status_${mode}`)}
        </span>,
        5
      );
    });

    extend(CommentPost.prototype, 'content', function (items) {
      const component = this as FlagifyCommentPostComponent;
      const post = component.attrs.post as FlagifyPost;

      if (!post.flagifyHidden() || post.isHidden() || component.isEditing()) {
        return;
      }

      if (post.flagifyMode() === 'warn') {
        items.unshift(
          <div className="Flagify-notice Flagify-notice--warn" role="note">
            <div className="Flagify-notice-message">
              <Icon name="fas fa-exclamation-triangle" />
              <span>{app.translator.trans('huseyinfiliz-flagify.forum.post.warned_notice')}</span>
            </div>
            <Button
              className="Button Flagify-notice-toggle"
              aria-expanded={component.flagifyRevealed ? 'true' : 'false'}
              onclick={() => {
                component.flagifyRevealed = !component.flagifyRevealed;
              }}
            >
              {app.translator.trans(
                component.flagifyRevealed ? 'huseyinfiliz-flagify.forum.post.hide_button' : 'huseyinfiliz-flagify.forum.post.show_anyway_button'
              )}
            </Button>
          </div>
        );
      } else {
        items.unshift(
          <div className="Flagify-notice Flagify-notice--hidden" role="note">
            <div className="Flagify-notice-message">
              <Icon name="fas fa-flag" />
              <span>{app.translator.trans('huseyinfiliz-flagify.forum.post.quarantined_notice')}</span>
            </div>
          </div>
        );
      }
    });

    extend(PostControls, 'destructiveControls', function (items, post) {
      const flagifyPost = post as FlagifyPost;

      if (!flagifyPost.flagifyHidden() || !flagifyPost.canManageFlagify()) {
        return;
      }

      const labelKey =
        flagifyPost.flagifyMode() === 'warn'
          ? 'huseyinfiliz-flagify.forum.post_controls.clear_warning_button'
          : 'huseyinfiliz-flagify.forum.post_controls.restore_button';

      items.add(
        'flagifyRestore',
        <Button
          icon="fas fa-check"
          onclick={() => {
            flagifyPost.save({ flagifyHidden: false }).then(() => {
              if (flagifyPost.number() === 1) {
                const discussion = flagifyPost.discussion() as FlagifyDiscussion | false;
                if (discussion) {
                  discussion.pushAttributes({ flagifyHidden: false });
                }
              }

              forgetUserFlags(flagifyPost);
            });
          }}
        >
          {app.translator.trans(labelKey)}
        </Button>,
        10
      );
    });
  },
  -10
);
