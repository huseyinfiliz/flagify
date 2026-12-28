import { extend } from "flarum/common/extend";
import app from "flarum/forum/app";
import Badge from "flarum/common/components/Badge";
import Button from "flarum/common/components/Button";
import Icon from "flarum/common/components/Icon";
import type Model from "flarum/common/Model";
import Discussion from "flarum/common/models/Discussion";
import Post from "flarum/common/models/Post";
import classList from "flarum/common/utils/classList";
import Comment from "flarum/forum/components/Comment";
import CommentPost from "flarum/forum/components/CommentPost";
import DiscussionListItem from "flarum/forum/components/DiscussionListItem";
import PostComponent from "flarum/forum/components/Post";
import PostControls from "flarum/forum/utils/PostControls";

type FlagModel = Model & {
  type: () => string;
};

type FlagifyPost = Post & {
  flagifyHidden: () => boolean;
  flagifyMode: () => "hide" | "warn" | null;
  flagifyHiddenAt: () => Date | null;
  canManageFlagify: () => boolean;
  flags?: () => Array<FlagModel | null> | false;
};

type FlagifyDiscussion = Discussion & {
  flagifyHidden: () => boolean;
};

type FlagifyCommentPostComponent = CommentPost & {
  flagifyRevealed: boolean;
  commentVnode?: {
    attrs: Record<string, unknown>;
  };
};

type FlagifyCommentAttrs = {
  flagifyRevealed?: boolean;
  onFlagifyToggle?: () => void;
};

function forgetUserFlags(post: FlagifyPost): void {
  const flags = post.flags?.();

  if (flags && flags.some((flag) => Boolean(flag) && flag!.type() === "user")) {
    const remaining = flags.filter(
      (flag) => Boolean(flag) && flag!.type() !== "user",
    );
    post.pushData({
      relationships: {
        flags: remaining as unknown as Model[],
      },
    });
  }

  (app as unknown as { flags?: { clear: () => void } }).flags?.clear();
  m.redraw();
}

app.initializers.add(
  "huseyinfiliz-flagify",
  () => {
    const discussionProto = Discussion.prototype as FlagifyDiscussion;
    discussionProto.flagifyHidden = Discussion.attribute("flagifyHidden");

    const postProto = Post.prototype as FlagifyPost;
    postProto.flagifyHidden = Post.attribute("flagifyHidden");
    postProto.flagifyMode = Post.attribute("flagifyMode");
    postProto.flagifyHiddenAt = Post.attribute("flagifyHiddenAt", (value) =>
      value ? new Date(value as string) : null,
    );
    postProto.canManageFlagify = Post.attribute("canManageFlagify");

    extend(Discussion.prototype, "badges", function (items) {
      if ((this as FlagifyDiscussion).flagifyHidden() && !items.has("hidden")) {
        items.add(
          "flagifyHidden",
          <Badge
            type="flagifyHidden"
            icon="fas fa-flag"
            label={app.translator.trans(
              "huseyinfiliz-flagify.forum.badge.quarantined_tooltip",
            )}
            tabindex="0"
          />,
        );
      }
    });

    extend(DiscussionListItem.prototype, "elementAttrs", function (attrs) {
      const discussion = this.attrs.discussion as FlagifyDiscussion;
      if (discussion.flagifyHidden()) {
        attrs.className = classList(
          attrs.className as string,
          "DiscussionListItem--flagifyHidden",
        );
      }
    });

    extend(CommentPost.prototype, "oninit", function () {
      const component = this as FlagifyCommentPostComponent;
      component.flagifyRevealed = false;
      component.subtree.check(() => component.flagifyRevealed);
    });

    extend(PostComponent.prototype, "elementAttrs", function (attrs) {
      const post = this.attrs.post as FlagifyPost;

      if (!post.flagifyHidden() || post.isHidden()) {
        return;
      }

      const revealed = Boolean(
        (this as unknown as Partial<FlagifyCommentPostComponent>)
          .flagifyRevealed,
      );

      if (post.flagifyMode() === "warn") {
        attrs.className = classList(
          attrs.className as string,
          "Post--flagifyWarned",
          {
            "Post--flagifyRevealed": revealed,
          },
        );
      } else {
        attrs.className = classList(
          attrs.className as string,
          "Post--flagifyHidden",
        );
      }
    });

    extend(CommentPost.prototype, "headerItems", function (items) {
      const post = this.attrs.post as FlagifyPost;

      if (!post.flagifyHidden() || post.isHidden()) {
        return;
      }

      const mode = post.flagifyMode() === "warn" ? "warn" : "hidden";

      items.add(
        "flagifyStatus",
        <span className={`Flagify-headerStatus Flagify-headerStatus--${mode}`}>
          <Icon
            name={
              mode === "warn" ? "fas fa-exclamation-triangle" : "fas fa-flag"
            }
          />{" "}
          {app.translator.trans(
            `huseyinfiliz-flagify.forum.post.status_${mode}`,
          )}
        </span>,
        5,
      );
    });

    extend(CommentPost.prototype, "content", function () {
      const component = this as FlagifyCommentPostComponent;
      const commentVnode = component.commentVnode;

      if (commentVnode?.attrs) {
        commentVnode.attrs.flagifyRevealed = component.flagifyRevealed;
        commentVnode.attrs.onFlagifyToggle = () => {
          component.flagifyRevealed = !component.flagifyRevealed;
        };
      }
    });

    extend(Comment.prototype, "view", function (vnodes) {
      const post = this.attrs.post as Partial<FlagifyPost> | undefined;

      if (
        !post ||
        typeof post.flagifyHidden !== "function" ||
        !post.flagifyHidden() ||
        this.attrs.isHidden ||
        this.attrs.isEditing
      ) {
        return;
      }

      if (!Array.isArray(vnodes)) {
        return;
      }

      const attrs = this.attrs as unknown as FlagifyCommentAttrs;
      const revealed = Boolean(attrs.flagifyRevealed);

      const notice =
        typeof post.flagifyMode === "function" &&
        post.flagifyMode() === "warn" ? (
          <div className="Flagify-notice Flagify-notice--warn" role="note">
            <div className="Flagify-notice-message">
              <Icon name="fas fa-exclamation-triangle" />
              <span>
                {app.translator.trans(
                  "huseyinfiliz-flagify.forum.post.warned_notice",
                )}
              </span>
            </div>
            <Button
              className="Button Flagify-notice-toggle"
              aria-expanded={revealed ? "true" : "false"}
              onclick={() => attrs.onFlagifyToggle?.()}
            >
              {app.translator.trans(
                revealed
                  ? "huseyinfiliz-flagify.forum.post.hide_button"
                  : "huseyinfiliz-flagify.forum.post.show_anyway_button",
              )}
            </Button>
          </div>
        ) : (
          <div className="Flagify-notice Flagify-notice--hidden" role="note">
            <div className="Flagify-notice-message">
              <Icon name="fas fa-flag" />
              <span>
                {app.translator.trans(
                  "huseyinfiliz-flagify.forum.post.quarantined_notice",
                )}
              </span>
            </div>
          </div>
        );

      // Insert directly after <header className="Post-header"> and before <div className="Post-body">.
      vnodes.splice(1, 0, notice);
    });

    const postProtoWithFlags = PostComponent.prototype as PostComponent & {
      dismissFlag?: () => unknown;
    };
    if (typeof postProtoWithFlags.dismissFlag === "function") {
      extend(
        postProtoWithFlags as PostComponent & { dismissFlag: () => unknown },
        "dismissFlag",
        function () {
          if (!app.forum.attribute<boolean>("flagifyAutoRestoreOnDismiss")) {
            return;
          }

          const post = this.attrs.post as FlagifyPost;

          if (!post.flagifyHidden()) {
            return;
          }

          post.pushAttributes({ flagifyHidden: false, flagifyMode: null });

          if (post.number() === 1) {
            const discussion = post.discussion() as FlagifyDiscussion | false;
            if (discussion) {
              discussion.pushAttributes({ flagifyHidden: false });
            }
          }

          this.subtree.invalidate();
        },
      );
    }

    extend(PostControls, "destructiveControls", function (items, post) {
      const flagifyPost = post as FlagifyPost;

      if (!flagifyPost.flagifyHidden() || !flagifyPost.canManageFlagify()) {
        return;
      }

      const labelKey =
        flagifyPost.flagifyMode() === "warn"
          ? "huseyinfiliz-flagify.forum.post_controls.clear_warning_button"
          : "huseyinfiliz-flagify.forum.post_controls.restore_button";

      items.add(
        "flagifyRestore",
        <Button
          icon="fas fa-check"
          onclick={() => {
            flagifyPost.save({ flagifyHidden: false }).then(() => {
              if (flagifyPost.number() === 1) {
                const discussion = flagifyPost.discussion() as
                  FlagifyDiscussion | false;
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
        10,
      );
    });
  },
  -10,
);
