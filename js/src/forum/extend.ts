import Extend from "flarum/common/extenders";
import Discussion from "flarum/common/models/Discussion";
import Post from "flarum/common/models/Post";

export default [
  new Extend.Model(Discussion).attribute("flagifyHidden"),
  new Extend.Model(Post)
    .attribute("flagifyHidden")
    .attribute("flagifyMode")
    .attribute("flagifyHiddenAt", (value: string | null) =>
      value ? new Date(value) : null,
    )
    .attribute("canManageFlagify"),
];
