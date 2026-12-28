# Flagify

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/huseyinfiliz/flagify.svg)](https://packagist.org/packages/huseyinfiliz/flagify) [![Total Downloads](https://img.shields.io/packagist/dt/huseyinfiliz/flagify.svg)](https://packagist.org/packages/huseyinfiliz/flagify)

A [Flarum](https://flarum.org) 2.1 extension that automatically quarantines or adds a collapsible warning notice to posts when community user flags reach a configurable threshold.

## Features

- **Standalone Quarantine Mode (`hide`)**: Uses Flarum's native `ModelPrivate` and `ModelVisibility` APIs without modifying `flarum/approval` state. Quarantined posts are visible only to their author and moderators with `viewFlags` permission, and discussion, user, and tag counters stay accurate.
- **Collapsible Warning Mode (`warn`)**: Keeps flagged posts publicly accessible behind a warning banner with an accessible **Show post anyway** toggle.
- **Opening Post Controls**: Choose whether opening posts reaching the threshold quarantine the entire discussion, quarantine only the first post, or remain exempt.
- **User Flags Only**: Counts only `type = 'user'` flags—system flags created by extensions such as `flarum/approval` or `flarum/akismet` are ignored.
- **Auto-Restore on Dismiss**: Listens to Flarum 2.1's `Flarum\Flags\Event\Cleared` event to restore posts cleanly when moderators dismiss flags below the threshold (configurable).
- **Review Immunity**: After a post is restored or its flags are dismissed, it cannot be re-quarantined unless the author edits the post afterward. Moderator edits do not reset immunity.
- **Bypass Permission**: Grant `discussion.bypassFlagify` to exempt trusted groups from automatic quarantine.
- **Optional Audit Integration**: Logs `flagify.post_quarantined` and `flagify.post_restored` events automatically when `flarum/audit` is enabled.

## Requirements

- PHP `^8.3`
- Flarum `^2.1`
- `flarum/flags` `^2.1`

> **Note:** `flarum/approval` is no longer required in Flagify 2.x.

## Installation

```sh
composer require huseyinfiliz/flagify:"^2.0"
```

## Updating

```sh
composer update huseyinfiliz/flagify
php flarum migrate
php flarum cache:clear
```

## Configuration

Open **Admin → Extensions → Flagify** to configure:

- **Flag threshold** (default: `3`)
- **Action mode** (`hide` or `warn`)
- **Opening post behavior** (`hide_discussion`, `hide_post_only`, or `exempt`)
- **Automatically restore when flags are dismissed** (default: enabled)

Configure the **Exempt from automatic Flagify quarantine** (`discussion.bypassFlagify`) permission under the **Permissions** tab.

> **Important:** Before disabling or uninstalling Flagify, review and restore any quarantined posts so they are not left hidden in the database while the extension is inactive. Rolling back migrations (`php flarum migrate:reset`) resets `is_private` on Flagify-quarantined rows before dropping the columns.

## Translations

Translations are managed externally on Weblate. Only the source English file (`locale/en.yml`) is maintained in this repository.

## Development

```sh
composer test
composer analyse
cd js && yarn install && yarn format-check && yarn build && yarn check-typings
```

## Links

- [Packagist](https://packagist.org/packages/huseyinfiliz/flagify)
- [GitHub](https://github.com/huseyinfiliz/flagify)
- [Discuss](https://discuss.flarum.org/d/36703-flagify-flag-to-unapprove-extension)
