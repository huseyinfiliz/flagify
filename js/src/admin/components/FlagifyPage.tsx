import app from "flarum/admin/app";
import ExtensionPage, {
  type ExtensionPageAttrs,
} from "flarum/admin/components/ExtensionPage";
import Form from "flarum/common/components/Form";
import Icon from "flarum/common/components/Icon";
import Tabs, { type TabItem } from "flarum/common/components/Tabs";
import extractText from "flarum/common/utils/extractText";
import type ItemList from "flarum/common/utils/ItemList";
import type Mithril from "mithril";

const THRESHOLD_SETTING = "huseyinfiliz-flagify.threshold";
const ACTION_MODE_SETTING = "huseyinfiliz-flagify.action_mode";
const FIRST_POST_SETTING = "huseyinfiliz-flagify.first_post_behavior";
const AUTO_RESTORE_SETTING = "huseyinfiliz-flagify.auto_restore_on_dismiss";

export default class FlagifyPage extends ExtensionPage {
  private defaultValues: Record<string, string> = {};

  private ensureSettings() {
    const thresholdFallback = String(
      app.forum.attribute<number>("flagifyThreshold") || 3,
    );
    const actionModeFallback =
      app.forum.attribute<string>("flagifyActionMode") || "hide";
    const firstPostFallback =
      app.forum.attribute<string>("flagifyFirstPostBehavior") ||
      "hide_discussion";
    const autoRestoreFallback =
      app.forum.attribute<boolean>("flagifyAutoRestoreOnDismiss") === false
        ? "0"
        : "1";

    this.defaultValues[THRESHOLD_SETTING] = thresholdFallback;
    this.setting(
      THRESHOLD_SETTING,
      thresholdFallback,
      app.translator.trans(
        "huseyinfiliz-flagify.admin.settings.threshold_label",
      ),
    );

    this.defaultValues[ACTION_MODE_SETTING] = actionModeFallback;
    this.setting(
      ACTION_MODE_SETTING,
      actionModeFallback,
      app.translator.trans(
        "huseyinfiliz-flagify.admin.settings.action_mode_label",
      ),
    );

    this.defaultValues[FIRST_POST_SETTING] = firstPostFallback;
    this.setting(
      FIRST_POST_SETTING,
      firstPostFallback,
      app.translator.trans(
        "huseyinfiliz-flagify.admin.settings.first_post_behavior_label",
      ),
    );

    this.defaultValues[AUTO_RESTORE_SETTING] = autoRestoreFallback;
    this.setting(
      AUTO_RESTORE_SETTING,
      autoRestoreFallback,
      app.translator.trans(
        "huseyinfiliz-flagify.admin.settings.auto_restore_label",
      ),
    );
  }

  dirty(): Record<string, string> {
    const dirty: Record<string, string> = {};

    Object.keys(this.settings).forEach((key) => {
      const value = this.settings[key]();
      const baseline = app.data.settings[key] ?? this.defaultValues[key] ?? "";

      if (key === AUTO_RESTORE_SETTING) {
        const currentBool = Boolean(value && value !== "0");
        const baselineBool = Boolean(baseline && baseline !== "0");
        if (currentBool !== baselineBool) {
          dirty[key] = currentBool ? "1" : "0";
        }
      } else if (String(value ?? "") !== String(baseline ?? "")) {
        dirty[key] = String(value ?? "");
      }
    });

    return dirty;
  }

  unsavedTabs(): Set<string> {
    const result = super.unsavedTabs();
    if (Object.keys(this.dirty()).length > 0) {
      result.add("settings");
    }

    return result;
  }

  pageTabItems(): ItemList<TabItem> {
    this.ensureSettings();

    const items = super.pageTabItems();
    const unsaved = this.unsavedTabs();
    const unsavedLabel = extractText(
      app.translator.trans("core.admin.extension.unsaved_changes"),
    );

    items.add(
      "settings",
      {
        id: "settings",
        label: app.translator.trans(
          "huseyinfiliz-flagify.admin.settings.tab_label",
        ),
        icon: "fas fa-cog",
        indicator: unsaved.has("settings"),
        indicatorLabel: unsaved.has("settings") ? unsavedLabel : undefined,
      },
      20,
    );

    return items;
  }

  pageTabs(
    vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>,
    tabs: TabItem[],
  ): Mithril.Children {
    if (tabs.length <= 1) {
      return super.pageTabs(vnode, tabs);
    }

    const active = tabs.find((tab) => tab.id === this.activePageTab)
      ? this.activePageTab!
      : tabs[0].id;
    this.shownTab = active;

    return (
      <div className="ExtensionPage-tabs">
        <div className="container">
          <div className="Flagify-tabsWrap">
            <Tabs
              tabs={tabs}
              active={active}
              idPrefix={`${this.extension.id}-settings`}
              onchange={this.changePageTab.bind(this)}
            >
              {this.pageTabContent(active, vnode)}
            </Tabs>
          </div>
        </div>
      </div>
    );
  }

  pageTabContent(
    tab: string,
    vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>,
  ): Mithril.Children {
    if (tab !== "settings") {
      return super.pageTabContent(tab, vnode);
    }

    this.ensureSettings();

    return (
      <div className="FlagifyPage">
        <Form className="Flagify-form">
          <div className="Flagify-settingsContent">
            {this.moderationSettings()}
          </div>
          <div className="Flagify-saveControls">
            {this.submitButton()}
            {this.resetButton(undefined, undefined, this.extension.id)}
          </div>
        </Form>
      </div>
    );
  }

  private moderationSettings(): Mithril.Children {
    const actionMode =
      this.setting(ACTION_MODE_SETTING)() === "warn" ? "warn" : "hide";
    const firstPostMode =
      this.setting(FIRST_POST_SETTING)() || "hide_discussion";

    return (
      <div className="Flagify-generalSettings">
        <h3>
          {app.translator.trans("huseyinfiliz-flagify.admin.settings.heading")}
        </h3>
        <p className="helpText Flagify-introduction">
          {app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.introduction",
          )}
        </p>

        {this.buildSettingComponent({
          setting: THRESHOLD_SETTING,
          containerClassName: "Flagify-thresholdSetting",
          type: "number",
          min: 1,
          max: 1000,
          label: app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.threshold_label",
          ),
          help: app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.threshold_help",
          ),
          default: 3,
        })}

        {this.buildSettingComponent({
          setting: ACTION_MODE_SETTING,
          containerClassName: "Flagify-actionModeSetting",
          type: "select",
          label: app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.action_mode_label",
          ),
          help: app.translator.trans(
            `huseyinfiliz-flagify.admin.settings.action_mode_help_${actionMode}`,
          ),
          options: {
            hide: app.translator.trans(
              "huseyinfiliz-flagify.admin.settings.action_mode_hide",
            ),
            warn: app.translator.trans(
              "huseyinfiliz-flagify.admin.settings.action_mode_warn",
            ),
          },
          default: "hide",
        })}

        <div className="Flagify-infoBox" role="note">
          <Icon
            name={
              actionMode === "hide"
                ? "fas fa-shield-alt"
                : "fas fa-exclamation-triangle"
            }
          />
          <div>
            <p>
              {app.translator.trans(
                `huseyinfiliz-flagify.admin.settings.info_mode_${actionMode}`,
              )}
            </p>
            <p>
              {app.translator.trans(
                `huseyinfiliz-flagify.admin.settings.info_first_post_${firstPostMode}`,
              )}
            </p>
            <p>
              {app.translator.trans(
                "huseyinfiliz-flagify.admin.settings.info_review_immunity",
              )}
            </p>
          </div>
        </div>

        {this.buildSettingComponent({
          setting: FIRST_POST_SETTING,
          containerClassName: "Flagify-firstPostSetting",
          type: "select",
          label: app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.first_post_behavior_label",
          ),
          help: app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.first_post_behavior_help",
          ),
          options: {
            hide_discussion: app.translator.trans(
              "huseyinfiliz-flagify.admin.settings.first_post_hide_discussion",
            ),
            hide_post_only: app.translator.trans(
              "huseyinfiliz-flagify.admin.settings.first_post_hide_post_only",
            ),
            exempt: app.translator.trans(
              "huseyinfiliz-flagify.admin.settings.first_post_exempt",
            ),
          },
          default: "hide_discussion",
        })}

        {this.buildSettingComponent({
          setting: AUTO_RESTORE_SETTING,
          containerClassName: "Flagify-autoRestoreSetting",
          type: "bool",
          label: app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.auto_restore_label",
          ),
          help: app.translator.trans(
            "huseyinfiliz-flagify.admin.settings.auto_restore_help",
          ),
          default: true,
        })}
      </div>
    );
  }
}
